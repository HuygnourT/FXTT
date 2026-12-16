<?php
/**
 * Full content export / import (1.4.9): production -> staging in one file.
 *
 * Tools > Content export / import (administrators only).
 *
 * Export (read-only for content): one .zip with
 *   manifest.json          format, versions, source URLs, counts
 *   data/terms.json        terms of every exported taxonomy (+ term meta)
 *   data/users.json        authors (login, names, profile meta)
 *   data/options.json      FX Trading Today settings, theme mods (menu
 *                          locations, logo), front page / posts page, sticky posts
 *   data/attachments-N.json, data/posts-N.json
 *                          every post of every content type (posts, pages,
 *                          Broker Reviews, Test Evidence, reusable blocks,
 *                          menus, other custom post types) with Gutenberg
 *                          content, status, slug, dates, author, parent,
 *                          all post meta (Broker data, account types, country
 *                          eligibility, score weights, evidence data, source
 *                          labels...) and terms
 *   media/...              files of the attachments the content uses
 *                          (original, scaled original and generated sizes)
 * Built in batches (AJAX) into a private folder; only the export file is
 * written. Nothing in the database changes.
 *
 * Import (on the staging site):
 *   1. upload in chunks (any upload size), 2. validate the archive,
 *   3. preview: create / update / skip per record, 4. confirm, 5. import in
 *   batches with a progress bar and a log, 6. roll back if needed.
 * Records are matched with stable identifiers: the export identifier stored
 * on earlier imports, then the WordPress GUID with the same creation date
 * (copies of the same site), then the type + slug. Repeated imports update
 * the same posts, media and terms: nothing is duplicated, unchanged records
 * are skipped. IDs (parents, featured images, galleries, evidence images,
 * broker links, menu items, block attributes, settings pages) are remapped;
 * production URLs become staging URLs; other URLs (affiliate links,
 * sources) are kept. Staging-only content is kept unless "Move staging-only
 * content to the Trash" is ticked. Every changed record is saved first in a
 * checkpoint, so an import can be rolled back.
 *
 * Archive data is JSON only (never unserialized); file names are checked,
 * only media types allowed by WordPress are written, PHP and other
 * executable files are refused.
 *
 * @package FXT\Core
 */

namespace FXT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Content export / import.
 */
class Sync {

	const FORMAT     = 'fxt-content-export';
	const VERSION    = 1;
	const CAP        = 'manage_options';
	const PAGE       = 'fxt-content-sync';
	const UID        = '_fxt_sync_uid';
	const HASH       = '_fxt_sync_hash';
	const STAMP      = '_fxt_sync_modified';
	const FOLDER     = 'fxt-sync';
	const BATCH      = 50;
	const BUDGET     = 10;
	const MAX_BYTES  = 4294967296; // 4 GB archive.
	const MAX_RATIO  = 200;        // Compression ratio guard (zip bombs).

	/** Post types never exported. */
	const SKIP_TYPES = array( 'revision', 'customize_changeset', 'oembed_cache', 'user_request', 'wp_font_family', 'wp_font_face', 'attachment' );

	/** Meta keys never exported or imported. */
	const SKIP_META = array( '_edit_lock', '_edit_last', '_wp_old_date', '_encloseme', '_pingme', self::UID, self::HASH, self::STAMP );

	/** @var float Start of the current request. */
	private static $start = 0.0;

	/* =====================================================================
	 * Hooks and admin page
	 * ================================================================== */

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'wp_ajax_fxt_sync', array( __CLASS__, 'ajax' ) );
		add_action( 'admin_post_fxt_sync_download', array( __CLASS__, 'download' ) );
	}

	/**
	 * Tools > Content export / import.
	 */
	public static function menu() {
		$hook = add_management_page(
			__( 'Content export / import', 'fxt-core' ),
			__( 'Content export / import', 'fxt-core' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'page' )
		);
		add_action( 'admin_print_scripts-' . $hook, array( __CLASS__, 'assets' ) );
	}

	/**
	 * Page script and style.
	 */
	public static function assets() {
		wp_enqueue_script( 'fxt-core-sync', FXT_CORE_URL . 'assets/js/sync.js', array(), fxt_core_asset_version( 'assets/js/sync.js' ), true );
		wp_enqueue_style( 'fxt-core-sync', FXT_CORE_URL . 'assets/css/sync.css', array(), fxt_core_asset_version( 'assets/css/sync.css' ) );
		wp_localize_script(
			'fxt-core-sync',
			'fxtSync',
			array(
				'ajax'     => admin_url( 'admin-ajax.php' ),
				'nonce'    => wp_create_nonce( 'fxt_sync' ),
				'chunk'    => self::chunk_size(),
				'maxBytes' => self::MAX_BYTES,
				'i18n'     => array(
					'working'      => __( 'Working…', 'fxt-core' ),
					'uploading'    => __( 'Uploading', 'fxt-core' ),
					'checking'     => __( 'Checking the file…', 'fxt-core' ),
					'failed'       => __( 'Stopped with an error:', 'fxt-core' ),
					'notZip'       => __( 'Choose the .zip file created by "Export all content".', 'fxt-core' ),
					'tooBig'       => __( 'The file is larger than 4 GB.', 'fxt-core' ),
					'create'       => __( 'Create', 'fxt-core' ),
					'update'       => __( 'Update', 'fxt-core' ),
					'skip'         => __( 'Skip', 'fxt-core' ),
					'done'         => __( 'Import finished.', 'fxt-core' ),
					'rolledBack'   => __( 'The import was rolled back.', 'fxt-core' ),
					'confirmRoll'  => __( 'Roll back this import? Created content is deleted and updated content gets its previous version back.', 'fxt-core' ),
					'exportReady'  => __( 'Export file ready.', 'fxt-core' ),
					'download'     => __( 'Download the export file', 'fxt-core' ),
					'stagingEdits' => __( 'changed on this site since the last import', 'fxt-core' ),
				),
			)
		);
	}

	/**
	 * Upload chunk size: under PHP's limits, at most 8 MB.
	 *
	 * @return int Bytes.
	 */
	private static function chunk_size() {
		$limits = array( 8 * MB_IN_BYTES, wp_convert_hr_to_bytes( (string) ini_get( 'post_max_size' ) ) - 65536, wp_convert_hr_to_bytes( (string) ini_get( 'upload_max_filesize' ) ) - 1024 );
		$limits = array_filter(
			$limits,
			static function ( $n ) {
				return $n > 0;
			}
		);
		return max( 262144, (int) min( $limits ) );
	}

	/**
	 * Admin page.
	 */
	public static function page() {
		if ( ! current_user_can( self::CAP ) ) {
			return;
		}
		$jobs = self::history();
		?>
		<div class="wrap fxt-sync">
			<h1><?php esc_html_e( 'Content export / import', 'fxt-core' ); ?></h1>
			<p class="fxt-sync__lead"><?php esc_html_e( 'Copy the latest content of one site (for example production) to another site that uses the same theme and plugin (for example the staging subdomain): export everything into one file here, then import that file on the other site. Exporting does not change any content.', 'fxt-core' ); ?></p>

			<div class="fxt-sync__grid">
				<section class="fxt-sync__card" aria-labelledby="fxt-sync-export-title" data-sync-export>
					<h2 id="fxt-sync-export-title"><?php esc_html_e( '1. Export all content', 'fxt-core' ); ?></h2>
					<p><?php esc_html_e( 'Posts, pages, Broker Reviews, Test Evidence, menus, reusable blocks and every other content type, with their Gutenberg content, Broker data, account types, country eligibility, score weights, evidence data, source labels, categories, tags, authors, FX Trading Today settings and the media files they use.', 'fxt-core' ); ?></p>
					<p><label><input type="checkbox" data-sync-all-media> <?php esc_html_e( 'Include the whole Media Library (also files no content uses)', 'fxt-core' ); ?></label></p>
					<p><button type="button" class="button button-primary" data-sync-export-start><?php esc_html_e( 'Export all content', 'fxt-core' ); ?></button></p>
					<div class="fxt-sync__progress" hidden data-sync-export-progress>
						<progress max="100" value="0"></progress>
						<p class="fxt-sync__status" aria-live="polite"></p>
					</div>
					<p class="fxt-sync__result" hidden data-sync-export-result></p>
				</section>

				<section class="fxt-sync__card" aria-labelledby="fxt-sync-import-title" data-sync-import>
					<h2 id="fxt-sync-import-title"><?php esc_html_e( '2. Import an export file', 'fxt-core' ); ?></h2>
					<p><?php esc_html_e( 'Use this on the site that should receive the content (for example staging). You see what will be created, updated or skipped before anything changes. Content that exists only on this site is kept.', 'fxt-core' ); ?></p>
					<p>
						<label for="fxt-sync-file"><strong><?php esc_html_e( 'Export file (.zip)', 'fxt-core' ); ?></strong></label><br>
						<input type="file" id="fxt-sync-file" accept=".zip,application/zip" data-sync-file>
					</p>
					<p><button type="button" class="button button-primary" data-sync-upload><?php esc_html_e( 'Upload and preview', 'fxt-core' ); ?></button></p>
					<div class="fxt-sync__progress" hidden data-sync-import-progress>
						<progress max="100" value="0"></progress>
						<p class="fxt-sync__status" aria-live="polite"></p>
					</div>
					<div class="fxt-sync__preview" hidden data-sync-preview></div>
					<div class="fxt-sync__log" hidden data-sync-log></div>
				</section>
			</div>

			<h2><?php esc_html_e( 'History', 'fxt-core' ); ?></h2>
			<?php if ( ! $jobs ) : ?>
				<p><?php esc_html_e( 'No export or import yet.', 'fxt-core' ); ?></p>
			<?php else : ?>
				<table class="widefat striped fxt-sync__history">
					<thead><tr><th><?php esc_html_e( 'Date', 'fxt-core' ); ?></th><th><?php esc_html_e( 'Type', 'fxt-core' ); ?></th><th><?php esc_html_e( 'Status', 'fxt-core' ); ?></th><th><?php esc_html_e( 'Summary', 'fxt-core' ); ?></th><th><?php esc_html_e( 'Files', 'fxt-core' ); ?></th></tr></thead>
					<tbody>
						<?php foreach ( $jobs as $job ) : ?>
							<tr>
								<td><?php echo esc_html( wp_date( 'Y-m-d H:i', (int) $job['created'] ) ); ?></td>
								<td><?php echo esc_html( 'export' === $job['kind'] ? __( 'Export', 'fxt-core' ) : __( 'Import', 'fxt-core' ) ); ?></td>
								<td><?php echo esc_html( self::status_label( $job ) ); ?></td>
								<td><?php echo esc_html( isset( $job['summary'] ) ? $job['summary'] : '' ); ?></td>
								<td>
									<?php if ( 'export' === $job['kind'] && 'done' === $job['status'] && is_file( self::dir( $job['id'] ) . 'export.zip' ) ) : ?>
										<a href="<?php echo esc_url( self::download_url( $job['id'], 'export' ) ); ?>"><?php esc_html_e( 'Export file', 'fxt-core' ); ?></a>
									<?php endif; ?>
									<?php if ( 'import' === $job['kind'] && is_file( self::dir( $job['id'] ) . 'log.txt' ) ) : ?>
										<a href="<?php echo esc_url( self::download_url( $job['id'], 'log' ) ); ?>"><?php esc_html_e( 'Import log', 'fxt-core' ); ?></a>
										<?php if ( in_array( $job['status'], array( 'done', 'failed' ), true ) && ! empty( $job['rollback'] ) ) : ?>
											| <button type="button" class="button-link" data-sync-rollback="<?php echo esc_attr( $job['id'] ); ?>"><?php esc_html_e( 'Roll back', 'fxt-core' ); ?></button>
										<?php endif; ?>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			<?php endif; ?>
			<p class="description"><?php esc_html_e( 'Export files, logs and roll-back data are kept in a private folder of the uploads directory (not reachable from the web) and removed after 14 days.', 'fxt-core' ); ?></p>
		</div>
		<?php
	}

	/**
	 * Readable status of a job.
	 *
	 * @param array $job Job.
	 * @return string
	 */
	private static function status_label( array $job ) {
		$labels = array(
			'preview'     => __( 'Previewed, not imported', 'fxt-core' ),
			'running'     => __( 'Not finished', 'fxt-core' ),
			'done'        => __( 'Done', 'fxt-core' ),
			'failed'      => __( 'Stopped with an error', 'fxt-core' ),
			'rolled back' => __( 'Rolled back', 'fxt-core' ),
		);
		return isset( $labels[ $job['status'] ] ) ? $labels[ $job['status'] ] : (string) $job['status'];
	}

	/* =====================================================================
	 * Jobs, folders, AJAX router
	 * ================================================================== */

	/**
	 * Private base folder (uploads/fxt-sync), protected from web access.
	 *
	 * @return string Path with trailing slash.
	 */
	private static function base() {
		$uploads = wp_get_upload_dir();
		$dir     = trailingslashit( $uploads['basedir'] ) . self::FOLDER . '/';
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( ! is_file( $dir . '.htaccess' ) ) {
			// phpcs:disable WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
			file_put_contents( $dir . '.htaccess', "Require all denied\nDeny from all\n" );
			file_put_contents( $dir . 'index.php', "<?php // Silence.\n" );
			file_put_contents( $dir . 'web.config', '<?xml version="1.0"?><configuration><system.webServer><authorization><deny users="*" /></authorization></system.webServer></configuration>' );
			// phpcs:enable
		}
		return $dir;
	}

	/**
	 * Folder of one job.
	 *
	 * @param string $id Job ID.
	 * @return string Path with trailing slash.
	 */
	private static function dir( $id ) {
		return self::base() . self::job_id( $id ) . '/';
	}

	/**
	 * Valid job ID or ''.
	 *
	 * @param mixed $id Raw.
	 * @return string
	 */
	private static function job_id( $id ) {
		$id = is_string( $id ) ? $id : '';
		return preg_match( '/^(exp|imp)-[a-z0-9]{24}$/', $id ) ? $id : '';
	}

	/**
	 * New job.
	 *
	 * @param string $kind export|import.
	 * @return array
	 */
	private static function new_job( $kind ) {
		self::cleanup();
		$id  = ( 'export' === $kind ? 'exp-' : 'imp-' ) . strtolower( wp_generate_password( 24, false, false ) );
		$job = array(
			'id'      => $id,
			'kind'    => $kind,
			'status'  => 'export' === $kind ? 'running' : 'preview', // Import: nothing changes before "Import now".
			'created' => time(),
			'user'    => get_current_user_id(),
		);
		wp_mkdir_p( self::dir( $id ) );
		self::save( $job );
		return $job;
	}

	/**
	 * Load a job.
	 *
	 * @param string $id Job ID.
	 * @return array|null
	 */
	private static function load( $id ) {
		$id = self::job_id( $id );
		if ( ! $id || ! is_file( self::dir( $id ) . 'job.json' ) ) {
			return null;
		}
		$job = json_decode( (string) file_get_contents( self::dir( $id ) . 'job.json' ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Save a job.
	 *
	 * @param array $job Job.
	 */
	private static function save( array $job ) {
		file_put_contents( self::dir( $job['id'] ) . 'job.json', wp_json_encode( $job ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Recent jobs, newest first.
	 *
	 * @return array[]
	 */
	private static function history() {
		$jobs = array();
		foreach ( (array) glob( self::base() . '*/job.json' ) as $file ) {
			$job = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( is_array( $job ) && isset( $job['id'], $job['kind'] ) ) {
				$jobs[] = $job;
			}
		}
		usort(
			$jobs,
			static function ( $a, $b ) {
				return $b['created'] - $a['created'];
			}
		);
		return array_slice( $jobs, 0, 20 );
	}

	/**
	 * Remove job folders older than 14 days.
	 */
	private static function cleanup() {
		foreach ( (array) glob( self::base() . '*', GLOB_ONLYDIR ) as $dir ) {
			if ( self::job_id( basename( $dir ) ) && filemtime( $dir ) < time() - 14 * DAY_IN_SECONDS ) {
				self::rmdir( $dir );
			}
		}
	}

	/**
	 * Delete a folder and its files.
	 *
	 * @param string $dir Folder.
	 */
	private static function rmdir( $dir ) {
		$items = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $items as $item ) {
			$item->isDir() ? rmdir( $item->getPathname() ) : wp_delete_file( $item->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
		}
		rmdir( $dir ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir
	}

	/**
	 * Download link (export file or import log).
	 *
	 * @param string $id   Job ID.
	 * @param string $file export|log.
	 * @return string
	 */
	private static function download_url( $id, $file ) {
		// Raw URL (escaped where printed): wp_nonce_url() would return &amp;.
		return add_query_arg(
			array(
				'action'   => 'fxt_sync_download',
				'job'      => $id,
				'file'     => $file,
				'_wpnonce' => wp_create_nonce( 'fxt_sync_download' ),
			),
			admin_url( 'admin-post.php' )
		);
	}

	/**
	 * Send an export file or a log.
	 */
	public static function download() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'fxt-core' ), 403 );
		}
		check_admin_referer( 'fxt_sync_download' );
		$job  = self::load( isset( $_GET['job'] ) ? sanitize_text_field( wp_unslash( $_GET['job'] ) ) : '' );
		$file = isset( $_GET['file'] ) && 'log' === $_GET['file'] ? 'log' : 'export';
		if ( ! $job ) {
			wp_die( esc_html__( 'This file is no longer available.', 'fxt-core' ), 404 );
		}
		$path = self::dir( $job['id'] ) . ( 'log' === $file ? 'log.txt' : 'export.zip' );
		if ( ! is_file( $path ) ) {
			wp_die( esc_html__( 'This file is no longer available.', 'fxt-core' ), 404 );
		}
		$host = sanitize_title( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		$name = 'log' === $file ? 'fxt-import-log-' . gmdate( 'Y-m-d-His', (int) $job['created'] ) . '.txt' : 'fxt-content-export-' . $host . '-' . gmdate( 'Y-m-d-His', (int) $job['created'] ) . '.zip';
		nocache_headers();
		header( 'Content-Type: ' . ( 'log' === $file ? 'text/plain; charset=utf-8' : 'application/zip' ) );
		header( 'Content-Disposition: attachment; filename="' . $name . '"' );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		while ( ob_get_level() ) {
			ob_end_clean();
		}
		$handle = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		while ( $handle && ! feof( $handle ) ) {
			echo fread( $handle, 1048576 ); // phpcs:ignore WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions.file_system_operations_fread
			flush();
		}
		if ( $handle ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		}
		exit;
	}

	/**
	 * AJAX router: one action, a step name.
	 */
	public static function ajax() {
		check_ajax_referer( 'fxt_sync', 'nonce' );
		if ( ! current_user_can( self::CAP ) ) {
			wp_send_json_error( array( 'message' => __( 'Only administrators can export or import content.', 'fxt-core' ) ), 403 );
		}
		if ( ! class_exists( 'ZipArchive' ) ) {
			wp_send_json_error( array( 'message' => __( 'The PHP zip extension is not available on this server. Ask your host to enable it.', 'fxt-core' ) ), 500 );
		}
		self::$start = microtime( true );
		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 120 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
		}
		wp_raise_memory_limit( 'admin' );
		$step = isset( $_POST['step'] ) ? sanitize_key( wp_unslash( $_POST['step'] ) ) : '';
		$id   = isset( $_POST['job'] ) ? sanitize_text_field( wp_unslash( $_POST['job'] ) ) : '';
		try {
			switch ( $step ) {
				case 'export_start':
					$result = self::export_start( ! empty( $_POST['all_media'] ) );
					break;
				case 'export_run':
					$result = self::export_run( $id );
					break;
				case 'upload':
					$result = self::upload( $id );
					break;
				case 'analyze':
					$result = self::analyze( $id );
					break;
				case 'import_run':
					$result = self::import_run(
						$id,
						array(
							'update'   => ! empty( $_POST['update'] ),
							'settings' => ! empty( $_POST['settings'] ),
							'trash'    => ! empty( $_POST['trash'] ),
							'confirm'  => ! empty( $_POST['confirm'] ),
						)
					);
					break;
				case 'rollback':
					$result = self::rollback( $id );
					break;
				default:
					throw new \RuntimeException( __( 'Unknown step.', 'fxt-core' ) );
			}
			wp_send_json_success( $result );
		} catch ( \Throwable $e ) {
			$job = self::load( $id );
			if ( $job && in_array( $job['status'], array( 'running', 'preview' ), true ) ) {
				$job['status'] = 'failed';
				$job['error']  = $e->getMessage();
				self::save( $job );
				self::log( $job, 'ERROR ' . $e->getMessage() );
			}
			wp_send_json_error( array( 'message' => $e->getMessage(), 'rollback' => $job && ! empty( $job['rollback'] ) ) );
		}
	}

	/**
	 * Still time left in this request?
	 *
	 * @return bool
	 */
	private static function has_time() {
		return microtime( true ) - self::$start < self::BUDGET;
	}

	/**
	 * Append to the job log.
	 *
	 * @param array  $job  Job.
	 * @param string $line Line.
	 */
	private static function log( array $job, $line ) {
		file_put_contents( self::dir( $job['id'] ) . 'log.txt', gmdate( 'Y-m-d H:i:s' ) . '  ' . $line . "\n", FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/**
	 * Read a JSON file of a job.
	 *
	 * @param array  $job  Job.
	 * @param string $name File name.
	 * @return mixed
	 */
	private static function read_json( array $job, $name ) {
		$path = self::dir( $job['id'] ) . $name;
		return is_file( $path ) ? json_decode( (string) file_get_contents( $path ), true ) : null; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	/**
	 * Write a JSON file of a job.
	 *
	 * @param array  $job  Job.
	 * @param string $name File name.
	 * @param mixed  $data Data.
	 */
	private static function write_json( array $job, $name, $data ) {
		$path = self::dir( $job['id'] ) . $name;
		wp_mkdir_p( dirname( $path ) );
		file_put_contents( $path, wp_json_encode( $data ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
	}

	/* =====================================================================
	 * Export
	 * ================================================================== */

	/**
	 * Exported post types.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		return array_values( array_diff( get_post_types( array(), 'names' ), self::SKIP_TYPES ) );
	}

	/**
	 * Start an export: list everything to write.
	 *
	 * @param bool $all_media Whole media library.
	 * @return array
	 */
	private static function export_start( $all_media ) {
		global $wpdb;
		$job   = self::new_job( 'export' );
		$types = self::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		$posts = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($in) AND post_status NOT IN ('auto-draft','trash','inherit') ORDER BY ID", $types ) ) );

		// Media used by the content (or all of it).
		if ( $all_media ) {
			$media = array_map( 'intval', $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' ORDER BY ID" ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		} else {
			$media = self::used_media( $posts );
		}
		$job['posts']     = $posts;
		$job['media']     = $media;
		$job['phase']     = 'meta';
		$job['pos']       = 0;
		$job['chunk']     = 0;
		$job['bytes']     = 0;
		$job['all_media'] = $all_media;
		$job['summary']   = '';
		self::save( $job );
		self::log( $job, sprintf( 'Export started by user %d: %d posts, %d media.', get_current_user_id(), count( $posts ), count( $media ) ) );
		return array(
			'job'      => $job['id'],
			'progress' => 1,
			/* translators: 1: number of posts, 2: number of media files */
			'message'  => sprintf( __( 'Found %1$d posts and %2$d media files.', 'fxt-core' ), count( $posts ), count( $media ) ),
		);
	}

	/**
	 * Attachments used by posts: featured images, media fields, galleries,
	 * block attributes, image classes, uploads URLs, attached files, author
	 * photos and the site logo.
	 *
	 * @param int[] $posts Post IDs.
	 * @return int[]
	 */
	private static function used_media( array $posts ) {
		global $wpdb;
		$ids = array();
		foreach ( array_chunk( $posts, 200 ) as $chunk ) {
			$in = implode( ',', array_map( 'intval', $chunk ) );
			// Attached to an exported post.
			foreach ( $wpdb->get_col( "SELECT ID FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_parent IN ($in)" ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ids[ (int) $id ] = true;
			}
			foreach ( $chunk as $post_id ) {
				$post = get_post( $post_id );
				foreach ( self::ids_in_content( (string) $post->post_content ) as $id ) {
					$ids[ $id ] = true;
				}
				foreach ( self::meta_media_ids( $post ) as $id ) {
					$ids[ $id ] = true;
				}
			}
		}
		// Author photos and the logo.
		foreach ( get_users( array( 'fields' => 'ID' ) ) as $user_id ) {
			$avatar = (int) get_user_meta( $user_id, 'fxt_avatar_id', true );
			if ( $avatar ) {
				$ids[ $avatar ] = true;
			}
		}
		$logo = (int) get_theme_mod( 'custom_logo' );
		if ( $logo ) {
			$ids[ $logo ] = true;
		}
		$ids = array_keys( $ids );
		$ids = array_values(
			array_filter(
				$ids,
				static function ( $id ) {
					return 'attachment' === get_post_type( $id );
				}
			)
		);
		sort( $ids );
		return $ids;
	}

	/**
	 * Attachment IDs in Gutenberg content: block attributes (id, mediaId,
	 * ids), wp-image-N classes and uploads URLs.
	 *
	 * @param string $content Content.
	 * @return int[]
	 */
	private static function ids_in_content( $content ) {
		$ids = array();
		if ( preg_match_all( '/<!-- wp:([a-z0-9-]+\/)?([a-z0-9-]+) (\{.*?\}) \/?-->/s', $content, $m, PREG_SET_ORDER ) ) {
			foreach ( $m as $block ) {
				$attrs = json_decode( $block[3], true );
				$name  = ( $block[1] ? $block[1] : 'core/' ) . $block[2];
				if ( ! is_array( $attrs ) ) {
					continue;
				}
				foreach ( self::block_media_keys( $name ) as $key ) {
					if ( isset( $attrs[ $key ] ) ) {
						foreach ( (array) $attrs[ $key ] as $id ) {
							if ( is_numeric( $id ) && (int) $id > 0 ) {
								$ids[] = (int) $id;
							}
						}
					}
				}
			}
		}
		if ( preg_match_all( '/\bwp-image-(\d+)\b/', $content, $m ) ) {
			$ids = array_merge( $ids, array_map( 'intval', $m[1] ) );
		}
		$uploads = wp_get_upload_dir();
		$base    = preg_quote( preg_replace( '#^https?:#', '', $uploads['baseurl'] ), '#' );
		if ( preg_match_all( '#(?:https?:)?' . $base . '/([^"\'\s?)<]+)#', $content, $m ) ) {
			foreach ( array_unique( $m[1] ) as $file ) {
				$id = attachment_url_to_postid( $uploads['baseurl'] . '/' . preg_replace( '/-\d+x\d+(\.[a-z0-9]+)$/i', '$1', $file ) );
				if ( $id ) {
					$ids[] = (int) $id;
				}
			}
		}
		return array_unique( $ids );
	}

	/**
	 * Block attributes holding attachment IDs.
	 *
	 * @param string $name Block name.
	 * @return string[]
	 */
	private static function block_media_keys( $name ) {
		$map = array(
			'core/image'      => array( 'id' ),
			'core/cover'      => array( 'id' ),
			'core/file'       => array( 'id' ),
			'core/video'      => array( 'id' ),
			'core/audio'      => array( 'id' ),
			'core/media-text' => array( 'mediaId' ),
			'core/gallery'    => array( 'ids' ),
			'core/site-logo'  => array(),
		);
		return isset( $map[ $name ] ) ? $map[ $name ] : array();
	}

	/**
	 * Block attributes holding post IDs (broker, reusable block, menu...).
	 *
	 * @param string $name Block name.
	 * @return string[]
	 */
	private static function block_post_keys( $name ) {
		if ( 0 === strpos( $name, 'fxt/' ) ) {
			return array( 'brokerId', 'brokers', 'postId', 'pageId', 'evidenceId' );
		}
		$map = array(
			'core/block'      => array( 'ref' ),
			'core/navigation' => array( 'ref' ),
			'core/post-title' => array(),
		);
		return isset( $map[ $name ] ) ? $map[ $name ] : array();
	}

	/**
	 * Field schema of a post type's meta (for ID fields).
	 *
	 * @param string $type Post type.
	 * @return array
	 */
	private static function schema_for( $type ) {
		if ( Content_Types::BROKER === $type ) {
			return Schema::broker();
		}
		if ( Content_Types::EVIDENCE === $type ) {
			return Schema::evidence();
		}
		return array();
	}

	/**
	 * Attachment IDs held in a post's meta (featured image, media and gallery fields).
	 *
	 * @param \WP_Post $post Post.
	 * @return int[]
	 */
	private static function meta_media_ids( $post ) {
		$ids   = array();
		$thumb = (int) get_post_meta( $post->ID, '_thumbnail_id', true );
		if ( $thumb ) {
			$ids[] = $thumb;
		}
		foreach ( self::schema_for( $post->post_type ) as $key => $field ) {
			$value = get_post_meta( $post->ID, $key, true );
			self::walk_ids(
				$value,
				$field,
				static function ( $kind, $id ) use ( &$ids ) {
					if ( 'media' === $kind ) {
						$ids[] = (int) $id;
					}
					return $id;
				}
			);
		}
		return $ids;
	}

	/**
	 * Walk a value with its field schema and map every ID it holds.
	 * The callback gets ( 'media'|'post', id ) and returns the new ID.
	 *
	 * @param mixed    $value Value.
	 * @param array    $field Field schema.
	 * @param callable $map   Callback.
	 * @return mixed New value.
	 */
	private static function walk_ids( $value, array $field, callable $map ) {
		$type = isset( $field['type'] ) ? $field['type'] : '';
		if ( 'media' === $type ) {
			return is_numeric( $value ) && (int) $value > 0 ? $map( 'media', (int) $value ) : $value;
		}
		if ( 'gallery' === $type ) {
			if ( ! is_array( $value ) ) {
				return $value;
			}
			$out = array();
			foreach ( $value as $id ) {
				$new = is_numeric( $id ) && (int) $id > 0 ? $map( 'media', (int) $id ) : 0;
				if ( $new ) {
					$out[] = $new;
				}
			}
			return $out;
		}
		if ( 'post' === $type ) {
			return is_numeric( $value ) && (int) $value > 0 ? $map( 'post', (int) $value ) : $value;
		}
		if ( 'group' === $type && is_array( $value ) && isset( $field['fields'] ) ) {
			foreach ( $field['fields'] as $key => $sub ) {
				if ( array_key_exists( $key, $value ) ) {
					$value[ $key ] = self::walk_ids( $value[ $key ], $sub, $map );
				}
			}
			return $value;
		}
		if ( 'repeater' === $type && is_array( $value ) && isset( $field['fields'] ) ) {
			foreach ( $value as $i => $row ) {
				if ( is_array( $row ) ) {
					foreach ( $field['fields'] as $key => $sub ) {
						if ( array_key_exists( $key, $row ) ) {
							$row[ $key ] = self::walk_ids( $row[ $key ], $sub, $map );
						}
					}
					$value[ $i ] = $row;
				}
			}
			return $value;
		}
		return $value;
	}

	/**
	 * Run export steps until the time budget is used.
	 *
	 * @param string $id Job ID.
	 * @return array
	 */
	private static function export_run( $id ) {
		$job = self::load( $id );
		if ( ! $job || 'export' !== $job['kind'] || 'running' !== $job['status'] ) {
			throw new \RuntimeException( __( 'This export is not running any more. Start it again.', 'fxt-core' ) );
		}
		$zip  = new \ZipArchive();
		$path = self::dir( $job['id'] ) . 'export.zip';
		if ( true !== $zip->open( $path, \ZipArchive::CREATE ) ) {
			throw new \RuntimeException( __( 'The export file could not be written (uploads folder not writable?).', 'fxt-core' ) );
		}
		do {
			switch ( $job['phase'] ) {
				case 'meta':
					$zip->addFromString( 'data/terms.json', wp_json_encode( self::export_terms( $job['posts'] ) ) );
					$zip->addFromString( 'data/users.json', wp_json_encode( self::export_users( $job['posts'] ) ) );
					$zip->addFromString( 'data/options.json', wp_json_encode( self::export_options() ) );
					$job['phase'] = 'attachments';
					$job['pos']   = 0;
					break;
				case 'attachments':
				case 'posts':
					$list  = 'attachments' === $job['phase'] ? $job['media'] : $job['posts'];
					$slice = array_slice( $list, $job['pos'], self::BATCH );
					if ( $slice ) {
						$records = array();
						foreach ( $slice as $post_id ) {
							$record = self::export_post( (int) $post_id );
							if ( $record ) {
								$records[] = $record;
							}
						}
						++$job['chunk'];
						$zip->addFromString( sprintf( 'data/%s-%05d.json', $job['phase'], $job['chunk'] ), wp_json_encode( $records ) );
						$job['pos'] += count( $slice );
					}
					if ( $job['pos'] >= count( $list ) ) {
						$job['phase'] = 'attachments' === $job['phase'] ? 'posts' : 'files';
						$job['pos']   = 0;
					}
					break;
				case 'files':
					$slice = array_slice( $job['media'], $job['pos'], 20 );
					foreach ( $slice as $att ) {
						foreach ( self::attachment_files( (int) $att ) as $rel => $abs ) {
							if ( false === $zip->locateName( 'media/' . $rel ) ) {
								$zip->addFile( $abs, 'media/' . $rel );
								$job['bytes'] += (int) filesize( $abs );
							}
						}
					}
					$job['pos'] += count( $slice );
					if ( $job['pos'] >= count( $job['media'] ) ) {
						$job['phase'] = 'manifest';
					}
					break;
				case 'manifest':
					$uploads = wp_get_upload_dir();
					$zip->addFromString(
						'manifest.json',
						wp_json_encode(
							array(
								'format'         => self::FORMAT,
								'version'        => self::VERSION,
								'plugin'         => FXT_CORE_VERSION,
								'theme'          => wp_get_theme()->get_stylesheet() . ' ' . wp_get_theme()->get( 'Version' ),
								'created'        => gmdate( 'c' ),
								'site'           => self::site_key(),
								'home'           => home_url(),
								'siteurl'        => site_url(),
								'uploads'        => $uploads['baseurl'],
								'posts'          => count( $job['posts'] ),
								'attachments'    => count( $job['media'] ),
								'chunks'         => $job['chunk'],
								'media_bytes'    => $job['bytes'],
							)
						)
					);
					$job['phase'] = 'done';
					break;
			}
		} while ( 'done' !== $job['phase'] && self::has_time() );

		if ( ! $zip->close() ) {
			throw new \RuntimeException( __( 'The export file could not be completed.', 'fxt-core' ) );
		}
		$total = max( 1, count( $job['posts'] ) + 2 * count( $job['media'] ) + 2 );
		$done  = array(
			'meta'        => 1,
			'attachments' => 1 + $job['pos'],
			'posts'       => 1 + count( $job['media'] ) + $job['pos'],
			'files'       => 1 + count( $job['media'] ) + count( $job['posts'] ) + $job['pos'],
			'manifest'    => $total - 1,
			'done'        => $total,
		);
		if ( 'done' === $job['phase'] ) {
			$job['status']  = 'done';
			$job['summary'] = sprintf( '%d posts, %d media, %s', count( $job['posts'] ), count( $job['media'] ), size_format( (int) filesize( $path ) ) );
			self::log( $job, 'Export finished: ' . $job['summary'] );
		}
		self::save( $job );
		$labels = array(
			'meta'        => __( 'Settings, terms and authors', 'fxt-core' ),
			'attachments' => __( 'Media records', 'fxt-core' ),
			'posts'       => __( 'Posts and content', 'fxt-core' ),
			'files'       => __( 'Media files', 'fxt-core' ),
			'manifest'    => __( 'Finishing', 'fxt-core' ),
			'done'        => __( 'Done', 'fxt-core' ),
		);
		return array(
			'job'      => $job['id'],
			'done'     => 'done' === $job['phase'],
			'progress' => (int) floor( 100 * $done[ $job['phase'] ] / $total ),
			'message'  => $labels[ $job['phase'] ],
			'download' => 'done' === $job['phase'] ? self::download_url( $job['id'], 'export' ) : '',
			'summary'  => $job['summary'],
		);
	}

	/**
	 * Stable key of this site (does not change the site).
	 *
	 * @return string
	 */
	private static function site_key() {
		return substr( sha1( (string) get_option( 'siteurl' ) . '|' . (string) get_option( 'admin_email' ) ), 0, 12 );
	}

	/**
	 * Export identifier of a post on this site.
	 *
	 * @param int $post_id Post ID.
	 * @return string
	 */
	private static function uid( $post_id ) {
		$stored = (string) get_post_meta( $post_id, self::UID, true );
		// A post imported earlier keeps the identifier of its origin, so a chain
		// production -> staging -> other copy still matches the same record.
		return '' !== $stored ? $stored : self::site_key() . ':' . (int) $post_id;
	}

	/**
	 * One post (or attachment) as a record.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function export_post( $post_id ) {
		global $wpdb;
		$post = get_post( $post_id );
		if ( ! $post ) {
			return null;
		}
		$meta = array();
		// Raw rows, then unserialize locally (our own database), so every value is plain JSON in the file.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $post_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( $rows as $row ) {
			if ( in_array( $row['meta_key'], self::SKIP_META, true ) ) {
				continue;
			}
			$meta[ $row['meta_key'] ][] = maybe_unserialize( $row['meta_value'] );
		}
		$terms = array();
		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$list = wp_get_object_terms( $post_id, $taxonomy, array( 'orderby' => 'term_order' ) );
			if ( ! is_wp_error( $list ) && $list ) {
				$terms[ $taxonomy ] = wp_list_pluck( $list, 'slug' );
			}
		}
		$author = $post->post_author ? get_userdata( $post->post_author ) : null;
		$record = array(
			'uid'           => self::uid( $post_id ),
			'id'            => (int) $post->ID,
			'type'          => $post->post_type,
			'status'        => $post->post_status,
			'slug'          => $post->post_name,
			'title'         => $post->post_title,
			'content'       => $post->post_content,
			'excerpt'       => $post->post_excerpt,
			'date'          => $post->post_date,
			'date_gmt'      => $post->post_date_gmt,
			'modified'      => $post->post_modified,
			'modified_gmt'  => $post->post_modified_gmt,
			'parent'        => (int) $post->post_parent,
			'menu_order'    => (int) $post->menu_order,
			'comment_status' => $post->comment_status,
			'ping_status'   => $post->ping_status,
			'password'      => $post->post_password,
			'mime'          => $post->post_mime_type,
			'guid'          => $post->guid,
			'author'        => $author ? $author->user_login : '',
			'meta'          => $meta,
			'terms'         => $terms,
		);
		if ( 'attachment' === $post->post_type ) {
			$file              = (string) get_post_meta( $post_id, '_wp_attached_file', true );
			$abs               = get_attached_file( $post_id, true );
			$record['file']    = $file;
			$record['sha1']    = $abs && is_file( $abs ) ? sha1_file( $abs ) : '';
			$record['missing'] = ! $abs || ! is_file( $abs );
		}
		$record['hash'] = self::record_hash( $record );
		return $record;
	}

	/**
	 * Content hash of a record (what an import compares).
	 *
	 * @param array $record Record.
	 * @return string
	 */
	private static function record_hash( array $record ) {
		unset( $record['hash'], $record['uid'], $record['id'], $record['guid'] );
		return sha1( (string) wp_json_encode( $record ) );
	}

	/**
	 * Files of an attachment: relative path => absolute path.
	 *
	 * @param int $att Attachment ID.
	 * @return array
	 */
	private static function attachment_files( $att ) {
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['basedir'] );
		$file    = (string) get_post_meta( $att, '_wp_attached_file', true );
		$out     = array();
		if ( '' === $file || false !== strpos( $file, '..' ) ) {
			return $out;
		}
		$dir  = dirname( $file );
		$dir  = '.' === $dir ? '' : $dir . '/';
		$list = array( $file );
		$meta = wp_get_attachment_metadata( $att );
		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['original_image'] ) ) {
				$list[] = $dir . $meta['original_image'];
			}
			foreach ( isset( $meta['sizes'] ) ? (array) $meta['sizes'] : array() as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$list[] = $dir . $size['file'];
				}
			}
		}
		foreach ( array_unique( $list ) as $rel ) {
			if ( is_file( $base . $rel ) && false === strpos( $rel, '..' ) ) {
				$out[ $rel ] = $base . $rel;
			}
		}
		return $out;
	}

	/**
	 * Terms of every exported taxonomy (all terms of those taxonomies, so
	 * countries, platforms and menus come along).
	 *
	 * @param int[] $posts Post IDs.
	 * @return array[]
	 */
	private static function export_terms( array $posts ) {
		$taxonomies = array( 'nav_menu' );
		foreach ( self::post_types() as $type ) {
			$taxonomies = array_merge( $taxonomies, get_object_taxonomies( $type ) );
		}
		$taxonomies = array_values( array_unique( array_filter( $taxonomies, 'taxonomy_exists' ) ) );
		$out        = array();
		foreach ( $taxonomies as $taxonomy ) {
			$terms = get_terms(
				array(
					'taxonomy'   => $taxonomy,
					'hide_empty' => false,
					'orderby'    => 'term_id', // Created here in the same order: same display order.
					'order'      => 'ASC',
				)
			);
			if ( is_wp_error( $terms ) ) {
				continue;
			}
			$by_id = array();
			foreach ( $terms as $term ) {
				$by_id[ $term->term_id ] = $term->slug;
			}
			foreach ( $terms as $term ) {
				$meta = array();
				foreach ( get_term_meta( $term->term_id ) as $key => $values ) {
					$meta[ $key ] = array_map( 'maybe_unserialize', $values );
				}
				$out[] = array(
					'id'          => (int) $term->term_id,
					'taxonomy'    => $taxonomy,
					'slug'        => $term->slug,
					'name'        => $term->name,
					'description' => $term->description,
					'parent'      => $term->parent && isset( $by_id[ $term->parent ] ) ? $by_id[ $term->parent ] : '',
					'meta'        => $meta,
				);
			}
		}
		return $out;
	}

	/**
	 * Authors of the exported content (and authors with a profile).
	 *
	 * @param int[] $posts Post IDs.
	 * @return array[]
	 */
	private static function export_users( array $posts ) {
		global $wpdb;
		$ids = array();
		foreach ( array_chunk( $posts, 500 ) as $chunk ) {
			$in = implode( ',', array_map( 'intval', $chunk ) );
			foreach ( $wpdb->get_col( "SELECT DISTINCT post_author FROM {$wpdb->posts} WHERE ID IN ($in)" ) as $id ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
				$ids[ (int) $id ] = true;
			}
		}
		$out = array();
		foreach ( array_keys( $ids ) as $user_id ) {
			$user = get_userdata( $user_id );
			if ( ! $user ) {
				continue;
			}
			$meta = array();
			foreach ( array( 'first_name', 'last_name', 'description' ) as $key ) {
				$meta[ $key ] = get_user_meta( $user_id, $key, true );
			}
			foreach ( get_user_meta( $user_id ) as $key => $values ) {
				if ( 0 === strpos( $key, 'fxt_' ) ) {
					$meta[ $key ] = maybe_unserialize( $values[0] );
				}
			}
			$out[] = array(
				'id'      => (int) $user_id,
				'login'   => $user->user_login,
				'email'   => $user->user_email,
				'name'    => $user->display_name,
				'nicename' => $user->user_nicename,
				'url'     => $user->user_url,
				'roles'   => array_values( (array) $user->roles ),
				'meta'    => $meta,
			);
		}
		return $out;
	}

	/**
	 * Theme and plugin settings that belong to the content.
	 *
	 * @return array
	 */
	private static function export_options() {
		$mods = get_theme_mods();
		return array(
			'fxt_settings'   => get_option( Repository::SETTINGS, array() ),
			'theme_mods'     => is_array( $mods ) ? array_intersect_key( $mods, array_flip( array( 'nav_menu_locations', 'custom_logo' ) ) ) : array(),
			'show_on_front'  => get_option( 'show_on_front' ),
			'page_on_front'  => (int) get_option( 'page_on_front' ),
			'page_for_posts' => (int) get_option( 'page_for_posts' ),
			'sticky_posts'   => array_map( 'intval', (array) get_option( 'sticky_posts', array() ) ),
		);
	}

	/* =====================================================================
	 * Import: upload and checks
	 * ================================================================== */

	/**
	 * Receive one chunk of the archive.
	 *
	 * @param string $id Job ID ('' for the first chunk).
	 * @return array
	 */
	private static function upload( $id ) {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- checked in ajax().
		$index = isset( $_POST['index'] ) ? absint( $_POST['index'] ) : 0;
		$total = isset( $_POST['total'] ) ? absint( $_POST['total'] ) : 0;
		$size  = isset( $_POST['size'] ) ? absint( $_POST['size'] ) : 0;
		// phpcs:enable
		if ( $size > self::MAX_BYTES ) {
			throw new \RuntimeException( __( 'The file is larger than 4 GB.', 'fxt-core' ) );
		}
		if ( 0 === $index ) {
			$job = self::new_job( 'import' );
			$job['phase'] = 'upload';
			$job['size']  = $size;
			self::save( $job );
			self::log( $job, sprintf( 'Upload started by user %d (%s).', get_current_user_id(), size_format( $size ) ) );
		} else {
			$job = self::load( $id );
			if ( ! $job || 'import' !== $job['kind'] || 'upload' !== $job['phase'] ) {
				throw new \RuntimeException( __( 'Upload interrupted. Start again.', 'fxt-core' ) );
			}
		}
		if ( empty( $_FILES['chunk']['tmp_name'] ) || ! is_uploaded_file( $_FILES['chunk']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			throw new \RuntimeException( __( 'A part of the file did not arrive. Try again.', 'fxt-core' ) );
		}
		$part = self::dir( $job['id'] ) . 'archive.part';
		$data = file_get_contents( $_FILES['chunk']['tmp_name'] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents, WordPress.Security.ValidatedSanitizedInput
		if ( 0 === $index && 0 !== strpos( (string) $data, "PK\x03\x04" ) ) {
			throw new \RuntimeException( __( 'This is not a .zip export file.', 'fxt-core' ) );
		}
		if ( ( is_file( $part ) ? filesize( $part ) : 0 ) + strlen( (string) $data ) > self::MAX_BYTES ) {
			throw new \RuntimeException( __( 'The file is larger than 4 GB.', 'fxt-core' ) );
		}
		file_put_contents( $part, $data, FILE_APPEND ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( $index + 1 >= $total ) {
			if ( $size && filesize( $part ) !== $size ) {
				throw new \RuntimeException( __( 'The uploaded file is incomplete. Try again.', 'fxt-core' ) );
			}
			rename( $part, self::dir( $job['id'] ) . 'archive.zip' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename
			$job['phase'] = 'uploaded';
			self::save( $job );
		}
		return array( 'job' => $job['id'] );
	}

	/**
	 * Open the uploaded archive after checking every entry.
	 *
	 * @param array $job Job.
	 * @return \ZipArchive
	 */
	private static function open_archive( array $job ) {
		$zip = new \ZipArchive();
		if ( true !== $zip->open( self::dir( $job['id'] ) . 'archive.zip', \ZipArchive::RDONLY ) ) {
			throw new \RuntimeException( __( 'The file is not a valid .zip archive.', 'fxt-core' ) );
		}
		return $zip;
	}

	/**
	 * Check the archive: names, types and sizes of every entry.
	 *
	 * @param \ZipArchive $zip Archive.
	 * @return array Media entries: relative path => size.
	 */
	private static function validate( \ZipArchive $zip ) {
		$media = array();
		$total = 0;
		$mimes = get_allowed_mime_types();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$stat = $zip->statIndex( $i );
			$name = (string) $stat['name'];
			if ( '/' === substr( $name, -1 ) ) {
				continue; // Folder entry.
			}
			if ( '' === $name || false !== strpos( $name, '..' ) || false !== strpos( $name, '\\' ) || '/' === $name[0] || preg_match( '/[\x00-\x1f]|^[a-z]:/i', $name ) ) {
				/* translators: %s: file name in the archive */
				throw new \RuntimeException( sprintf( __( 'Unsafe file name in the archive: %s', 'fxt-core' ), sanitize_text_field( $name ) ) );
			}
			$total += (int) $stat['size'];
			if ( $stat['comp_size'] > 0 && $stat['size'] / $stat['comp_size'] > self::MAX_RATIO && $stat['size'] > 50 * MB_IN_BYTES ) {
				throw new \RuntimeException( __( 'The archive looks malformed (abnormal compression).', 'fxt-core' ) );
			}
			if ( 'manifest.json' === $name || preg_match( '#^data/(terms|users|options)\.json$#', $name ) || preg_match( '#^data/(posts|attachments)-\d{5}\.json$#', $name ) ) {
				continue;
			}
			if ( 0 === strpos( $name, 'media/' ) ) {
				$rel  = substr( $name, 6 );
				$type = wp_check_filetype( $rel, $mimes );
				if ( ! $type['ext'] || preg_match( '/\.(php\d?|phtml|phar|pht|cgi|pl|py|sh|exe|js|htaccess|svgz?)$/i', $rel ) && ! isset( $mimes[ strtolower( pathinfo( $rel, PATHINFO_EXTENSION ) ) ] ) ) {
					/* translators: %s: file name */
					throw new \RuntimeException( sprintf( __( 'File type not allowed in the archive: %s', 'fxt-core' ), sanitize_text_field( $rel ) ) );
				}
				if ( preg_match( '/\.(php\d?|phtml|phar|pht)(\.|$)/i', $rel ) ) {
					/* translators: %s: file name */
					throw new \RuntimeException( sprintf( __( 'File type not allowed in the archive: %s', 'fxt-core' ), sanitize_text_field( $rel ) ) );
				}
				$media[ $rel ] = (int) $stat['size'];
				continue;
			}
			/* translators: %s: file name in the archive */
			throw new \RuntimeException( sprintf( __( 'Unexpected file in the archive: %s', 'fxt-core' ), sanitize_text_field( $name ) ) );
		}
		if ( $total > 4 * self::MAX_BYTES ) {
			throw new \RuntimeException( __( 'The archive is too large once unpacked.', 'fxt-core' ) );
		}
		return $media;
	}

	/**
	 * Read a JSON entry of the archive.
	 *
	 * @param \ZipArchive $zip  Archive.
	 * @param string      $name Entry.
	 * @return mixed
	 */
	private static function zip_json( \ZipArchive $zip, $name ) {
		$raw = $zip->getFromName( $name );
		if ( false === $raw ) {
			return null;
		}
		$data = json_decode( $raw, true, 512 );
		if ( null === $data && 'null' !== trim( $raw ) ) {
			/* translators: %s: file in the archive */
			throw new \RuntimeException( sprintf( __( 'Damaged data in the archive: %s', 'fxt-core' ), $name ) );
		}
		return $data;
	}

	/**
	 * All records of the archive.
	 *
	 * @param \ZipArchive $zip Archive.
	 * @return array { attachments: array[], posts: array[] }
	 */
	private static function zip_records( \ZipArchive $zip ) {
		$out = array( 'attachments' => array(), 'posts' => array() );
		$names = array();
		for ( $i = 0; $i < $zip->numFiles; $i++ ) {
			$names[] = $zip->getNameIndex( $i );
		}
		sort( $names );
		foreach ( $names as $name ) {
			if ( preg_match( '#^data/(posts|attachments)-\d{5}\.json$#', $name, $m ) ) {
				foreach ( (array) self::zip_json( $zip, $name ) as $record ) {
					if ( is_array( $record ) && isset( $record['uid'], $record['type'] ) && is_string( $record['uid'] ) && post_type_exists( (string) $record['type'] ) ) {
						$out[ $m[1] ][] = $record;
					}
				}
			}
		}
		return $out;
	}

	/* =====================================================================
	 * Import: preview
	 * ================================================================== */

	/**
	 * Check the archive and build the preview.
	 *
	 * @param string $id Job ID.
	 * @return array
	 */
	private static function analyze( $id ) {
		$job = self::load( $id );
		if ( ! $job || 'import' !== $job['kind'] || ! in_array( $job['phase'], array( 'uploaded', 'ready' ), true ) ) {
			throw new \RuntimeException( __( 'Upload the file again.', 'fxt-core' ) );
		}
		$zip      = self::open_archive( $job );
		$media    = self::validate( $zip );
		$manifest = self::zip_json( $zip, 'manifest.json' );
		if ( ! is_array( $manifest ) || self::FORMAT !== ( isset( $manifest['format'] ) ? $manifest['format'] : '' ) ) {
			throw new \RuntimeException( __( 'This file is not an FX Trading Today content export.', 'fxt-core' ) );
		}
		if ( (int) $manifest['version'] > self::VERSION ) {
			throw new \RuntimeException( __( 'This export was made with a newer version of FX Trading Today Core. Update the plugin on this site first.', 'fxt-core' ) );
		}
		if ( untrailingslashit( (string) $manifest['home'] ) === untrailingslashit( home_url() ) ) {
			throw new \RuntimeException( __( 'This export comes from this same site. Import it on the other site (for example staging).', 'fxt-core' ) );
		}
		$records = self::zip_records( $zip );
		$zip->close();

		$plan    = array();
		$counts  = array( 'create' => 0, 'update' => 0, 'skip' => 0, 'edited' => 0 );
		$rows    = array();
		$claimed = array();
		foreach ( array( 'attachments', 'posts' ) as $group ) {
			foreach ( $records[ $group ] as $record ) {
				$match  = self::find_match( $record, $claimed );
				$action = 'create';
				$edited = false;
				$reason = '';
				if ( $match ) {
					$claimed[ $match['id'] ] = true;
					$same   = (string) get_post_meta( $match['id'], self::HASH, true ) === (string) $record['hash'];
					$stamp  = (string) get_post_meta( $match['id'], self::STAMP, true );
					$edited = '' !== $stamp && get_post_field( 'post_modified_gmt', $match['id'] ) !== $stamp;
					$action = $same && ! $edited ? 'skip' : 'update';
					$reason = $match['by'];
				}
				if ( $edited ) {
					++$counts['edited'];
				}
				++$counts[ $action ];
				$plan[ $record['uid'] ] = array(
					'action' => $action,
					'target' => $match ? (int) $match['id'] : 0,
					'group'  => $group,
				);
				$rows[] = array(
					'action' => $action,
					'type'   => self::type_label( $record['type'] ),
					'title'  => '' !== (string) $record['title'] ? wp_strip_all_tags( (string) $record['title'] ) : '(' . __( 'no title', 'fxt-core' ) . ')',
					'slug'   => (string) $record['slug'],
					'by'     => $reason,
					'edited' => $edited,
				);
			}
		}
		// Content of the same types that exists only here.
		$types       = array_unique( wp_list_pluck( $records['posts'], 'type' ) );
		$staging_only = self::staging_only( $types, $claimed );

		$job['phase']    = 'ready';
		$job['manifest'] = $manifest;
		$job['counts']   = $counts;
		$job['staging_only'] = count( $staging_only );
		self::save( $job );
		self::write_json( $job, 'plan.json', $plan );
		self::write_json( $job, 'staging-only.json', $staging_only );
		self::log( $job, sprintf( 'Checked: from %s, created %s; %d to create, %d to update (%d changed here since the last import), %d unchanged, %d staging-only kept.', $manifest['home'], $manifest['created'], $counts['create'], $counts['update'], $counts['edited'], $counts['skip'], count( $staging_only ) ) );

		usort(
			$rows,
			static function ( $a, $b ) {
				$order = array( 'update' => 0, 'create' => 1, 'skip' => 2 );
				return $order[ $a['action'] ] - $order[ $b['action'] ];
			}
		);
		return array(
			'job'          => $job['id'],
			'source'       => $manifest['home'],
			'created'      => $manifest['created'],
			'counts'       => $counts,
			'media_files'  => count( $media ),
			'staging_only' => count( $staging_only ),
			'rows'         => array_slice( $rows, 0, 3000 ),
			'more'         => max( 0, count( $rows ) - 3000 ),
			'here'         => home_url(),
		);
	}

	/**
	 * Readable post type name.
	 *
	 * @param string $type Post type.
	 * @return string
	 */
	private static function type_label( $type ) {
		$object = get_post_type_object( $type );
		return $object ? $object->labels->singular_name : $type;
	}

	/**
	 * Find the post on this site that a record stands for.
	 *   1. same export identifier (an earlier import),
	 *   2. same GUID and creation date (this site is a copy of the source),
	 *   3. same type and address (slug; file path for media).
	 *
	 * @param array $record  Record.
	 * @param array $claimed IDs already matched to another record.
	 * @return array|null { id, by }
	 */
	private static function find_match( array $record, array $claimed ) {
		global $wpdb;
		$type = (string) $record['type'];
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value = %s AND p.post_type = %s AND p.post_status <> 'trash'", self::UID, (string) $record['uid'], $type ) );
		foreach ( $ids as $id ) {
			if ( empty( $claimed[ $id ] ) ) {
				return array( 'id' => (int) $id, 'by' => 'identifier' );
			}
		}
		$guid_path = self::guid_path( (string) $record['guid'] );
		if ( '' !== $guid_path ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_date_gmt = %s AND post_status <> 'trash' AND guid LIKE %s", $type, (string) $record['date_gmt'], '%' . $wpdb->esc_like( $guid_path ) ) );
			foreach ( $ids as $id ) {
				if ( empty( $claimed[ $id ] ) && self::guid_path( (string) get_post_field( 'guid', $id ) ) === $guid_path && '' === (string) get_post_meta( $id, self::UID, true ) ) {
					return array( 'id' => (int) $id, 'by' => 'copy' );
				}
			}
		}
		if ( 'attachment' === $type ) {
			if ( ! empty( $record['file'] ) ) {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s", (string) $record['file'] ) );
				foreach ( $ids as $id ) {
					if ( empty( $claimed[ $id ] ) && '' === (string) get_post_meta( $id, self::UID, true ) ) {
						return array( 'id' => (int) $id, 'by' => 'file' );
					}
				}
			}
			return null;
		}
		if ( '' !== (string) $record['slug'] && 'nav_menu_item' !== $type ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status NOT IN ('trash','auto-draft','inherit')", $type, (string) $record['slug'] ) );
			foreach ( $ids as $id ) {
				if ( empty( $claimed[ $id ] ) && '' === (string) get_post_meta( $id, self::UID, true ) ) {
					return array( 'id' => (int) $id, 'by' => 'address' );
				}
			}
		}
		// phpcs:enable
		return null;
	}

	/**
	 * GUID without scheme and host (copies keep the path and query).
	 *
	 * @param string $guid GUID.
	 * @return string
	 */
	private static function guid_path( $guid ) {
		$parts = wp_parse_url( $guid );
		if ( ! $parts ) {
			return '';
		}
		return ( isset( $parts['path'] ) ? $parts['path'] : '/' ) . ( isset( $parts['query'] ) ? '?' . $parts['query'] : '' );
	}

	/**
	 * Posts here of the exported types that no record matches.
	 *
	 * @param string[] $types   Post types.
	 * @param array    $claimed Matched IDs.
	 * @return int[]
	 */
	private static function staging_only( array $types, array $claimed ) {
		global $wpdb;
		$types = array_values( array_diff( $types, array( 'nav_menu_item' ) ) );
		if ( ! $types ) {
			return array();
		}
		$in  = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type IN ($in) AND post_status NOT IN ('auto-draft','trash','inherit')", $types ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_values(
			array_filter(
				array_map( 'intval', $ids ),
				static function ( $id ) use ( $claimed ) {
					return empty( $claimed[ $id ] );
				}
			)
		);
	}

	/* =====================================================================
	 * Import: run
	 * ================================================================== */

	/**
	 * Run import steps until the time budget is used.
	 *
	 * @param string $id      Job ID.
	 * @param array  $options update, settings, trash, confirm.
	 * @return array
	 */
	private static function import_run( $id, array $options ) {
		$job = self::load( $id );
		if ( ! $job || 'import' !== $job['kind'] ) {
			throw new \RuntimeException( __( 'Upload the file again.', 'fxt-core' ) );
		}
		if ( 'ready' === $job['phase'] ) {
			if ( ( $job['counts']['update'] > 0 && $options['update'] ) || $options['trash'] || $options['settings'] ) {
				if ( ! $options['confirm'] ) {
					throw new \RuntimeException( __( 'Confirm that existing content on this site may be overwritten.', 'fxt-core' ) );
				}
			}
			$job['options']  = $options;
			$job['phase']    = 'terms';
			$job['pos']      = 0;
			$job['map']      = array( 'posts' => array(), 'terms' => array(), 'users' => array(), 'files' => array() );
			$job['created_posts'] = array();
			$job['created_terms'] = array();
			$job['created_users'] = array();
			$job['stats']    = array( 'created' => 0, 'updated' => 0, 'skipped' => 0, 'files' => 0, 'trashed' => 0 );
			$job['rollback'] = true;
			$job['status']   = 'running';
			wp_mkdir_p( self::dir( $job['id'] ) . 'checkpoint' );
			self::write_json( $job, 'checkpoint/options.json', self::snapshot_options() );
			self::log( $job, 'Import started. Options: ' . wp_json_encode( $options ) );
			self::save( $job );
		}
		if ( 'running' !== $job['status'] ) {
			throw new \RuntimeException( __( 'This import is not running any more.', 'fxt-core' ) );
		}

		$zip     = self::open_archive( $job );
		$plan    = self::read_json( $job, 'plan.json' );
		wp_defer_term_counting( true );
		kses_remove_filters();
		// No revisions while importing: the checkpoint holds the previous version,
		// and a roll back leaves no trace.
		remove_action( 'post_updated', 'wp_save_post_revision', 10 );
		remove_action( 'wp_after_insert_post', 'wp_save_post_revision_on_insert', 9 );
		try {
			self::import_steps( $job, $zip, $plan );
		} catch ( \Throwable $e ) {
			// Keep what was written so far on record (roll back undoes it).
			kses_init_filters();
			$zip->close();
			$job['status'] = 'failed';
			$job['error']  = $e->getMessage();
			self::save( $job );
			self::log( $job, 'ERROR ' . $e->getMessage() . ' (phase ' . $job['phase'] . ')' );
			throw $e;
		}
		kses_init_filters();
		$zip->close();
		return self::import_progress( $job );
	}

	/**
	 * Import phases, until done or out of time. $job is updated in place.
	 *
	 * @param array       $job  Job (by reference).
	 * @param \ZipArchive $zip  Archive.
	 * @param array       $plan Plan.
	 */
	private static function import_steps( array &$job, \ZipArchive $zip, $plan ) {
		$records = null;
		do {
			switch ( $job['phase'] ) {
				case 'terms':
					self::import_terms( $job, (array) self::zip_json( $zip, 'data/terms.json' ) );
					self::import_users( $job, (array) self::zip_json( $zip, 'data/users.json' ) );
					$job['phase'] = 'attachments';
					$job['pos']   = 0;
					break;
				case 'attachments':
				case 'posts':
				case 'relink':
					if ( null === $records ) {
						$records = self::zip_records( $zip );
					}
					$group = 'relink' === $job['phase'] ? 'all' : $job['phase'];
					$list  = 'all' === $group ? array_merge( $records['attachments'], $records['posts'] ) : $records[ $group ];
					$slice = array_slice( $list, $job['pos'], 'attachments' === $group ? 10 : self::BATCH );
					foreach ( $slice as $record ) {
						$step = isset( $plan[ $record['uid'] ] ) ? $plan[ $record['uid'] ] : array( 'action' => 'create', 'target' => 0 );
						if ( 'relink' === $job['phase'] ) {
							self::relink( $job, $record, $step );
						} elseif ( 'attachments' === $group ) {
							self::import_attachment( $job, $zip, $record, $step );
						} else {
							self::import_post( $job, $record, $step );
						}
					}
					$job['pos'] += count( $slice );
					if ( $job['pos'] >= count( $list ) ) {
						$next         = array( 'attachments' => 'posts', 'posts' => 'relink', 'relink' => 'options' );
						$job['phase'] = $next[ $job['phase'] ];
						$job['pos']   = 0;
					}
					break;
				case 'options':
					if ( ! empty( $job['options']['settings'] ) ) {
						self::import_options( $job, (array) self::zip_json( $zip, 'data/options.json' ) );
					}
					$job['phase'] = 'trash';
					break;
				case 'trash':
					if ( ! empty( $job['options']['trash'] ) ) {
						foreach ( (array) self::read_json( $job, 'staging-only.json' ) as $post_id ) {
							if ( ! get_post( $post_id ) ) {
								continue;
							}
							self::checkpoint_post( $job, (int) $post_id ); // Roll back restores it.
							if ( wp_trash_post( $post_id ) ) {
								++$job['stats']['trashed'];
								self::log( $job, sprintf( 'Moved to Trash (staging only): #%d %s', $post_id, get_the_title( $post_id ) ) );
							}
						}
					}
					$job['phase'] = 'finish';
					break;
				case 'finish':
					wp_defer_term_counting( false );
					Repository::flush();
					flush_rewrite_rules( false );
					$job['phase']   = 'done';
					$job['status']  = 'done';
					$job['summary'] = sprintf( '%d created, %d updated, %d unchanged, %d media files, %d moved to Trash', $job['stats']['created'], $job['stats']['updated'], $job['stats']['skipped'], $job['stats']['files'], $job['stats']['trashed'] );
					self::log( $job, 'Import finished: ' . $job['summary'] );
					break;
			}
			self::save( $job );
		} while ( 'done' !== $job['phase'] && self::has_time() );
	}

	/**
	 * Progress answer of an import step.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	private static function import_progress( array $job ) {
		$order = array( 'terms' => 2, 'attachments' => 10, 'posts' => 45, 'relink' => 75, 'options' => 92, 'trash' => 95, 'finish' => 98, 'done' => 100 );
		$span  = array( 'attachments' => 35, 'posts' => 30, 'relink' => 17 );
		$total = isset( $job['manifest'][ 'attachments' === $job['phase'] ? 'attachments' : 'posts' ] ) ? max( 1, (int) $job['manifest'][ 'attachments' === $job['phase'] ? 'attachments' : 'posts' ] ) : 1;
		if ( 'relink' === $job['phase'] ) {
			$total = max( 1, (int) $job['manifest']['posts'] + (int) $job['manifest']['attachments'] );
		}
		$progress = $order[ $job['phase'] ] + ( isset( $span[ $job['phase'] ] ) ? (int) floor( $span[ $job['phase'] ] * min( 1, $job['pos'] / $total ) ) : 0 );
		$labels   = array(
			'terms'       => __( 'Terms and authors', 'fxt-core' ),
			'attachments' => __( 'Media', 'fxt-core' ),
			'posts'       => __( 'Posts and content', 'fxt-core' ),
			'relink'      => __( 'Links, images and relationships', 'fxt-core' ),
			'options'     => __( 'Settings and menus', 'fxt-core' ),
			'trash'       => __( 'Staging-only content', 'fxt-core' ),
			'finish'      => __( 'Finishing', 'fxt-core' ),
			'done'        => __( 'Done', 'fxt-core' ),
		);
		return array(
			'job'      => $job['id'],
			'done'     => 'done' === $job['phase'],
			'progress' => min( 100, $progress ),
			'message'  => $labels[ $job['phase'] ],
			'summary'  => isset( $job['summary'] ) ? $job['summary'] : '',
			'log'      => self::download_url( $job['id'], 'log' ),
		);
	}

	/**
	 * Terms: by taxonomy and slug; meta replaced with the exported meta.
	 *
	 * @param array $job   Job (by reference).
	 * @param array $terms Records.
	 */
	private static function import_terms( array &$job, array $terms ) {
		$pending = array();
		foreach ( $terms as $term ) {
			if ( ! is_array( $term ) || empty( $term['taxonomy'] ) || ! taxonomy_exists( (string) $term['taxonomy'] ) || '' === (string) $term['slug'] ) {
				continue;
			}
			$taxonomy = (string) $term['taxonomy'];
			$found    = get_term_by( 'slug', (string) $term['slug'], $taxonomy );
			if ( $found ) {
				$term_id = (int) $found->term_id;
				$changes = array();
				if ( $found->name !== $term['name'] || $found->description !== $term['description'] ) {
					self::write_json( $job, 'checkpoint/term-' . $term_id . '.json', array( 'name' => $found->name, 'description' => $found->description, 'meta' => get_term_meta( $term_id ) ) );
					$changes = array( 'name' => (string) $term['name'], 'description' => (string) $term['description'] );
					wp_update_term( $term_id, $taxonomy, $changes );
				}
			} else {
				$made = wp_insert_term( (string) $term['name'], $taxonomy, array( 'slug' => (string) $term['slug'], 'description' => (string) $term['description'] ) );
				if ( is_wp_error( $made ) ) {
					self::log( $job, 'Term not created: ' . $taxonomy . '/' . $term['slug'] . ': ' . $made->get_error_message() );
					continue;
				}
				$term_id                = (int) $made['term_id'];
				$job['created_terms'][] = array( $term_id, $taxonomy );
			}
			$job['map']['terms'][ (string) (int) $term['id'] ] = $term_id;
			foreach ( (array) $term['meta'] as $key => $values ) {
				if ( in_array( $key, self::SKIP_META, true ) ) {
					continue;
				}
				delete_term_meta( $term_id, $key );
				foreach ( (array) $values as $value ) {
					add_term_meta( $term_id, (string) $key, wp_slash( self::replace_urls( $job, $value ) ) );
				}
			}
			if ( '' !== (string) $term['parent'] ) {
				$pending[] = array( $term_id, $taxonomy, (string) $term['parent'] );
			}
		}
		foreach ( $pending as $item ) {
			$parent = get_term_by( 'slug', $item[2], $item[1] );
			if ( $parent ) {
				wp_update_term( $item[0], $item[1], array( 'parent' => (int) $parent->term_id ) );
			}
		}
		self::log( $job, sprintf( 'Terms: %d (%d created).', count( $terms ), count( $job['created_terms'] ) ) );
	}

	/**
	 * Authors: by login, then e-mail; missing ones are created (never as
	 * administrators, without notification).
	 *
	 * @param array $job   Job (by reference).
	 * @param array $users Records.
	 */
	private static function import_users( array &$job, array $users ) {
		foreach ( $users as $user ) {
			if ( ! is_array( $user ) || empty( $user['login'] ) ) {
				continue;
			}
			$found = get_user_by( 'login', (string) $user['login'] );
			if ( ! $found && ! empty( $user['email'] ) ) {
				$found = get_user_by( 'email', (string) $user['email'] );
			}
			if ( $found ) {
				$user_id = (int) $found->ID;
			} else {
				$role    = in_array( 'administrator', (array) $user['roles'], true ) || empty( $user['roles'] ) ? 'editor' : (string) $user['roles'][0];
				$role    = get_role( $role ) ? $role : 'author';
				$user_id = wp_insert_user(
					array(
						'user_login'    => sanitize_user( (string) $user['login'], true ),
						'user_email'    => sanitize_email( (string) $user['email'] ),
						'user_pass'     => wp_generate_password( 32 ),
						'display_name'  => sanitize_text_field( (string) $user['name'] ),
						'user_nicename' => sanitize_title( (string) $user['nicename'] ),
						'user_url'      => esc_url_raw( (string) $user['url'] ),
						'role'          => $role,
					)
				);
				if ( is_wp_error( $user_id ) ) {
					self::log( $job, 'Author not created: ' . $user['login'] . ': ' . $user_id->get_error_message() );
					continue;
				}
				$job['created_users'][] = (int) $user_id;
				self::log( $job, sprintf( 'Author created: %s (role %s).', $user['login'], $role ) );
			}
			$job['map']['users'][ (string) $user['login'] ] = (int) $user_id;
			// Profile texts (author box): stored after media so photos can be remapped in relink.
			$job['user_meta'][ (string) $user_id ] = (array) $user['meta'];
		}
	}

	/**
	 * Snapshot of a post before it changes (fields, raw meta, terms).
	 *
	 * @param array $job     Job.
	 * @param int   $post_id Post ID.
	 */
	private static function checkpoint_post( array $job, $post_id ) {
		global $wpdb;
		$file = 'checkpoint/post-' . (int) $post_id . '.json';
		if ( is_file( self::dir( $job['id'] ) . $file ) ) {
			return;
		}
		$post  = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$wpdb->posts} WHERE ID = %d", $post_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$meta  = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, meta_value FROM {$wpdb->postmeta} WHERE post_id = %d ORDER BY meta_id", $post_id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$terms = array();
		foreach ( get_object_taxonomies( (string) $post['post_type'] ) as $taxonomy ) {
			$terms[ $taxonomy ] = wp_get_object_terms( $post_id, $taxonomy, array( 'fields' => 'ids' ) );
		}
		self::write_json( $job, $file, array( 'post' => $post, 'meta' => $meta, 'terms' => $terms ) );
	}

	/**
	 * Post fields of a record for wp_insert_post().
	 *
	 * @param array $job    Job.
	 * @param array $record Record.
	 * @return array
	 */
	private static function post_fields( array $job, array $record ) {
		$author = isset( $job['map']['users'][ (string) $record['author'] ] ) ? $job['map']['users'][ (string) $record['author'] ] : (int) $job['user'];
		return array(
			'post_type'      => (string) $record['type'],
			'post_status'    => (string) $record['status'],
			'post_name'      => (string) $record['slug'],
			'post_title'     => (string) $record['title'],
			'post_content'   => (string) $record['content'],
			'post_excerpt'   => (string) $record['excerpt'],
			'post_date'      => (string) $record['date'],
			'post_date_gmt'  => (string) $record['date_gmt'],
			'menu_order'     => (int) $record['menu_order'],
			'comment_status' => (string) $record['comment_status'],
			'ping_status'    => (string) $record['ping_status'],
			'post_password'  => (string) $record['password'],
			'post_mime_type' => (string) $record['mime'],
			'post_author'    => $author,
		);
	}

	/**
	 * Media: copy the files (never over a different file), create or update the attachment.
	 *
	 * @param array       $job    Job (by reference).
	 * @param \ZipArchive $zip    Archive.
	 * @param array       $record Record.
	 * @param array       $step   Plan.
	 */
	private static function import_attachment( array &$job, \ZipArchive $zip, array $record, array $step ) {
		$uid = (string) $record['uid'];
		if ( 'skip' === $step['action'] || ( 'update' === $step['action'] && empty( $job['options']['update'] ) ) ) {
			$job['map']['posts'][ (string) (int) $record['id'] ] = (int) $step['target'];
			++$job['stats']['skipped'];
			return;
		}
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['basedir'] );
		$file    = (string) $record['file'];
		$target  = (int) $step['target'];
		$rel     = $file;
		$same    = $target && $record['sha1'] && is_file( $base . $file ) && sha1_file( $base . $file ) === $record['sha1'] && (string) get_post_meta( $target, '_wp_attached_file', true ) === $file;
		if ( '' !== $file && empty( $record['missing'] ) && ! $same ) {
			// Free path, or the same file already there: keep the path. Otherwise a private sub-folder.
			$free = ! is_file( $base . $file ) || ( $record['sha1'] && sha1_file( $base . $file ) === $record['sha1'] );
			if ( ! $free ) {
				$dir = dirname( $file );
				$rel = ( '.' === $dir ? '' : $dir . '/' ) . 'sync-' . substr( sha1( $uid . $record['sha1'] ), 0, 8 ) . '/' . basename( $file );
			}
			$written = self::copy_files( $job, $zip, $record, $file, $rel );
			$job['stats']['files'] += $written;
			if ( $rel !== $file ) {
				// Every file of the attachment (original, sizes) now lives in the other folder.
				$from = dirname( $file );
				$to   = dirname( $rel );
				foreach ( self::file_names( $record, $file ) as $name ) {
					$job['map']['files'][ ( '.' === $from ? '' : $from . '/' ) . $name ] = ( '.' === $to ? '' : $to . '/' ) . $name;
				}
			}
		}
		$fields = self::post_fields( $job, $record );
		unset( $fields['post_content'] );
		$fields['post_content'] = (string) $record['content'];
		$fields['guid']         = trailingslashit( $uploads['baseurl'] ) . $rel;
		if ( $target ) {
			self::checkpoint_post( $job, $target );
			$fields['ID'] = $target;
			wp_update_post( wp_slash( $fields ) );
			$att = $target;
			++$job['stats']['updated'];
		} else {
			$att = wp_insert_attachment( wp_slash( $fields ), $rel ? $base . $rel : '', 0, true );
			if ( is_wp_error( $att ) ) {
				self::log( $job, 'Media not created: ' . $file . ': ' . $att->get_error_message() );
				return;
			}
			$job['created_posts'][] = (int) $att;
			++$job['stats']['created'];
		}
		$job['map']['posts'][ (string) (int) $record['id'] ] = (int) $att;
		// Meta as exported, the file path and metadata pointing at the copied files.
		self::write_meta( $job, (int) $att, $record, false );
		if ( '' !== $file ) {
			update_post_meta( $att, '_wp_attached_file', wp_slash( $rel ) );
			$meta = isset( $record['meta']['_wp_attachment_metadata'][0] ) ? $record['meta']['_wp_attachment_metadata'][0] : null;
			if ( is_array( $meta ) ) {
				$meta['file'] = $rel;
				wp_update_attachment_metadata( $att, $meta );
			}
		}
		self::stamp( $job, (int) $att, $record );
	}

	/**
	 * File names of an attachment: main file, original and generated sizes.
	 *
	 * @param array  $record Record.
	 * @param string $file   Main file (relative).
	 * @return string[]
	 */
	private static function file_names( array $record, $file ) {
		$names = array( basename( $file ) );
		$meta  = isset( $record['meta']['_wp_attachment_metadata'][0] ) ? $record['meta']['_wp_attachment_metadata'][0] : null;
		if ( is_array( $meta ) ) {
			if ( ! empty( $meta['original_image'] ) ) {
				$names[] = basename( (string) $meta['original_image'] );
			}
			foreach ( isset( $meta['sizes'] ) ? (array) $meta['sizes'] : array() as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$names[] = basename( (string) $size['file'] );
				}
			}
		}
		return array_values( array_unique( $names ) );
	}

	/**
	 * Copy an attachment's files from the archive to the uploads folder.
	 *
	 * @param array       $job    Job.
	 * @param \ZipArchive $zip    Archive.
	 * @param array       $record Record.
	 * @param string      $file   Path in the source uploads.
	 * @param string      $rel    Path here.
	 * @return int Files written.
	 */
	private static function copy_files( array $job, \ZipArchive $zip, array $record, $file, $rel ) {
		$uploads = wp_get_upload_dir();
		$base    = trailingslashit( $uploads['basedir'] );
		$from    = dirname( $file );
		$from    = '.' === $from ? '' : $from . '/';
		$to      = dirname( $rel );
		$to      = '.' === $to ? '' : $to . '/';
		$count   = 0;
		foreach ( self::file_names( $record, $file ) as $name ) {
			$entry = 'media/' . $from . $name;
			$dest  = $base . $to . $name;
			if ( false === $zip->locateName( $entry ) ) {
				continue;
			}
			if ( is_file( $dest ) && $from === $to ) {
				continue; // Same path, same original: already here.
			}
			wp_mkdir_p( dirname( $dest ) );
			$in  = $zip->getStream( $entry );
			$out = fopen( $dest, 'wb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
			if ( ! $in || ! $out ) {
				self::log( $job, 'File not written: ' . $to . $name );
				continue;
			}
			stream_copy_to_stream( $in, $out );
			fclose( $in ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
			// The content must match its extension (no disguised scripts).
			$check = wp_check_filetype_and_ext( $dest, $name );
			if ( ! $check['ext'] || ! $check['type'] ) {
				wp_delete_file( $dest );
				self::log( $job, 'File refused (content does not match its type): ' . $to . $name );
				continue;
			}
			++$count;
		}
		return $count;
	}

	/**
	 * Create or update a post (content is relinked in the next phase).
	 *
	 * @param array $job    Job (by reference).
	 * @param array $record Record.
	 * @param array $step   Plan.
	 */
	private static function import_post( array &$job, array $record, array $step ) {
		$target = (int) $step['target'];
		if ( 'skip' === $step['action'] || ( 'update' === $step['action'] && empty( $job['options']['update'] ) ) ) {
			$job['map']['posts'][ (string) (int) $record['id'] ] = $target;
			$job['skipped'][ (string) $record['uid'] ] = true;
			++$job['stats']['skipped'];
			return;
		}
		/**
		 * Before a post of the archive is written. Throwing stops the import
		 * (the roll-back point keeps everything written so far undoable).
		 *
		 * @param array  $record Exported record.
		 * @param string $job_id Import job.
		 */
		do_action( 'fxt_sync_import_post', $record, $job['id'] );
		$fields = self::post_fields( $job, $record );
		if ( $target ) {
			self::checkpoint_post( $job, $target );
			$fields['ID'] = $target;
			$result       = wp_update_post( wp_slash( $fields ), true );
			++$job['stats']['updated'];
		} else {
			$result = wp_insert_post( wp_slash( $fields ), true );
			if ( ! is_wp_error( $result ) ) {
				$job['created_posts'][] = (int) $result;
				++$job['stats']['created'];
			}
		}
		if ( is_wp_error( $result ) ) {
			self::log( $job, sprintf( 'Not imported: %s "%s": %s', $record['type'], $record['title'], $result->get_error_message() ) );
			return;
		}
		$post_id = (int) $result;
		$job['map']['posts'][ (string) (int) $record['id'] ] = $post_id;
		foreach ( (array) $record['terms'] as $taxonomy => $slugs ) {
			if ( taxonomy_exists( (string) $taxonomy ) ) {
				$ids = array();
				foreach ( (array) $slugs as $slug ) {
					$term = get_term_by( 'slug', (string) $slug, (string) $taxonomy );
					if ( $term ) {
						$ids[] = (string) $term->slug; // Slugs: WordPress then keeps the assignment order (term_order).
					}
				}
				wp_set_object_terms( $post_id, $ids, (string) $taxonomy );
				self::term_order( $post_id, (string) $taxonomy, $ids );
			}
		}
		self::write_meta( $job, $post_id, $record, true );
	}

	/**
	 * Assignment order of a sortable taxonomy (e.g. the main regulator first),
	 * written directly so it holds on every database.
	 *
	 * @param int      $post_id  Post ID.
	 * @param string   $taxonomy Taxonomy.
	 * @param string[] $slugs    Slugs in order.
	 */
	private static function term_order( $post_id, $taxonomy, array $slugs ) {
		global $wpdb;
		$object = get_taxonomy( $taxonomy );
		if ( ! $object || empty( $object->sort ) ) {
			return;
		}
		foreach ( array_values( $slugs ) as $i => $slug ) {
			$term = get_term_by( 'slug', $slug, $taxonomy );
			if ( $term ) {
				$wpdb->update( $wpdb->term_relationships, array( 'term_order' => $i + 1 ), array( 'object_id' => (int) $post_id, 'term_taxonomy_id' => (int) $term->term_taxonomy_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}
		wp_cache_delete( $post_id, $taxonomy . '_relationships' );
	}

	/**
	 * Replace a post's meta with the record's meta (raw; IDs and URLs are
	 * fixed in relink). Meta created here on staging and not in the export
	 * stays when $keep_local, except keys the record defines.
	 *
	 * @param array $job        Job.
	 * @param int   $post_id    Post ID.
	 * @param array $record     Record.
	 * @param bool  $keep_local Keep meta keys the record does not have.
	 */
	private static function write_meta( array $job, $post_id, array $record, $keep_local ) {
		$skip = array_merge( self::SKIP_META, array( '_wp_attached_file', '_wp_attachment_metadata' ) );
		if ( ! $keep_local ) {
			foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
				if ( ! in_array( $key, $skip, true ) && ! isset( $record['meta'][ $key ] ) ) {
					delete_post_meta( $post_id, $key );
				}
			}
		}
		foreach ( (array) $record['meta'] as $key => $values ) {
			if ( in_array( $key, $skip, true ) ) {
				continue;
			}
			delete_post_meta( $post_id, (string) $key );
			foreach ( (array) $values as $value ) {
				add_post_meta( $post_id, (string) $key, wp_slash( $value ) );
			}
		}
	}

	/**
	 * Fix IDs and URLs of an imported post, then stamp it.
	 *
	 * @param array $job    Job (by reference).
	 * @param array $record Record.
	 * @param array $step   Plan.
	 */
	private static function relink( array &$job, array $record, array $step ) {
		global $wpdb;
		$post_id = isset( $job['map']['posts'][ (string) (int) $record['id'] ] ) ? (int) $job['map']['posts'][ (string) (int) $record['id'] ] : 0;
		if ( ! $post_id || ! empty( $job['skipped'][ (string) $record['uid'] ] ) || 'skip' === $step['action'] || ( 'update' === $step['action'] && empty( $job['options']['update'] ) ) ) {
			return;
		}
		if ( 'attachment' === $record['type'] ) {
			$parent = (int) $record['parent'];
			$wpdb->update( $wpdb->posts, array( 'post_parent' => $parent ? self::map_post( $job, $parent ) : 0 ), array( 'ID' => $post_id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			clean_post_cache( $post_id );
			return;
		}
		$content = self::relink_content( $job, (string) $record['content'] );
		$excerpt = self::replace_urls( $job, (string) $record['excerpt'] );
		$parent  = (int) $record['parent'] ? self::map_post( $job, (int) $record['parent'] ) : 0;
		// Direct update: no revision, and the dates stay those of the source.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_content'      => $content,
				'post_excerpt'      => $excerpt,
				'post_parent'       => $parent,
				'post_modified'     => (string) $record['modified'],
				'post_modified_gmt' => (string) $record['modified_gmt'],
			),
			array( 'ID' => $post_id )
		);
		clean_post_cache( $post_id );

		// Meta: IDs by schema, known WordPress keys, URLs everywhere.
		$schema = self::schema_for( (string) $record['type'] );
		$map    = static function ( $kind, $id ) use ( &$job ) {
			return self::map_post( $job, (int) $id );
		};
		foreach ( (array) $record['meta'] as $key => $values ) {
			if ( in_array( $key, self::SKIP_META, true ) ) {
				continue;
			}
			$new = array();
			foreach ( (array) $values as $value ) {
				if ( isset( $schema[ $key ] ) ) {
					$value = self::walk_ids( $value, $schema[ $key ], $map );
				}
				if ( ! isset( $schema[ $key ] ) && in_array( $key, array( '_thumbnail_id', 'fxt_broker_id', '_menu_item_menu_item_parent' ), true ) && (int) $value ) {
					$value = (string) self::map_post( $job, (int) $value );
				}
				if ( '_menu_item_object_id' === $key && (int) $value ) {
					$kind  = isset( $record['meta']['_menu_item_type'][0] ) ? (string) $record['meta']['_menu_item_type'][0] : '';
					$value = 'taxonomy' === $kind ? (string) self::map_term( $job, (int) $value ) : ( 'post_type' === $kind ? (string) self::map_post( $job, (int) $value ) : $value );
				}
				$new[] = self::replace_urls( $job, $value );
			}
			if ( $new !== (array) $values ) {
				delete_post_meta( $post_id, (string) $key );
				foreach ( $new as $value ) {
					add_post_meta( $post_id, (string) $key, wp_slash( $value ) );
				}
			}
		}
		// Menu item membership (nav_menu terms) uses term IDs from the source.
		self::stamp( $job, $post_id, $record );
		// Author profile photos: once all media are known.
		if ( ! empty( $job['user_meta'] ) ) {
			foreach ( $job['user_meta'] as $user_id => $meta ) {
				foreach ( (array) $meta as $key => $value ) {
					if ( 'fxt_avatar_id' === $key && (int) $value ) {
						$value = self::map_post( $job, (int) $value );
					}
					update_user_meta( (int) $user_id, (string) $key, wp_slash( self::replace_urls( $job, $value ) ) );
				}
			}
			$job['user_meta'] = array();
		}
	}

	/**
	 * Remember what was imported (identifier, content hash, modified date).
	 *
	 * @param array $job     Job.
	 * @param int   $post_id Post ID.
	 * @param array $record  Record.
	 */
	private static function stamp( array $job, $post_id, array $record ) {
		update_post_meta( $post_id, self::UID, (string) $record['uid'] );
		update_post_meta( $post_id, self::HASH, (string) $record['hash'] );
		update_post_meta( $post_id, self::STAMP, (string) get_post_field( 'post_modified_gmt', $post_id ) );
	}

	/**
	 * Source post ID -> ID here (0 when unknown).
	 *
	 * @param array $job Job.
	 * @param int   $id  Source ID.
	 * @return int
	 */
	private static function map_post( array $job, $id ) {
		return isset( $job['map']['posts'][ (string) (int) $id ] ) ? (int) $job['map']['posts'][ (string) (int) $id ] : 0;
	}

	/**
	 * Source term ID -> ID here.
	 *
	 * @param array $job Job.
	 * @param int   $id  Source ID.
	 * @return int
	 */
	private static function map_term( array $job, $id ) {
		return isset( $job['map']['terms'][ (string) (int) $id ] ) ? (int) $job['map']['terms'][ (string) (int) $id ] : 0;
	}

	/**
	 * Content: block attributes with IDs, image classes, URLs.
	 *
	 * @param array  $job     Job.
	 * @param string $content Content.
	 * @return string
	 */
	private static function relink_content( array $job, $content ) {
		$content = preg_replace_callback(
			'/<!-- wp:([a-z0-9-]+\/)?([a-z0-9-]+) (\{.*?\}) (\/?)-->/s',
			static function ( $m ) use ( $job ) {
				$name  = ( $m[1] ? $m[1] : 'core/' ) . $m[2];
				$attrs = json_decode( $m[3], true );
				if ( ! is_array( $attrs ) ) {
					return $m[0];
				}
				$changed = false;
				foreach ( array_merge( self::block_media_keys( $name ), self::block_post_keys( $name ) ) as $key ) {
					if ( ! isset( $attrs[ $key ] ) ) {
						continue;
					}
					if ( is_array( $attrs[ $key ] ) ) {
						$attrs[ $key ] = array_values( array_filter( array_map( static function ( $id ) use ( $job ) {
							return self::map_post( $job, (int) $id );
						}, $attrs[ $key ] ) ) );
					} elseif ( is_numeric( $attrs[ $key ] ) && (int) $attrs[ $key ] > 0 ) {
						$new           = self::map_post( $job, (int) $attrs[ $key ] );
						$attrs[ $key ] = $new ? $new : $attrs[ $key ];
					}
					$changed = true;
				}
				$attrs = self::replace_urls( $job, $attrs );
				if ( ! $changed && $attrs === json_decode( $m[3], true ) ) {
					return $m[0];
				}
				$name_out = 'core/' === ( $m[1] ? $m[1] : 'core/' ) ? $m[2] : $m[1] . $m[2];
				return '<!-- wp:' . $name_out . ' ' . serialize_block_attributes( $attrs ) . ' ' . $m[4] . '-->';
			},
			$content
		);
		$content = preg_replace_callback(
			'/\bwp-image-(\d+)\b/',
			static function ( $m ) use ( $job ) {
				$new = self::map_post( $job, (int) $m[1] );
				return 'wp-image-' . ( $new ? $new : $m[1] );
			},
			$content
		);
		return self::replace_urls( $job, $content );
	}

	/**
	 * Source site URLs -> this site's URLs (also JSON-escaped), and renamed
	 * media paths. Other domains (affiliate links, sources) are untouched.
	 *
	 * @param array $job   Job.
	 * @param mixed $value String or array.
	 * @return mixed
	 */
	private static function replace_urls( array $job, $value ) {
		if ( is_array( $value ) ) {
			foreach ( $value as $k => $v ) {
				$value[ $k ] = self::replace_urls( $job, $v );
			}
			return $value;
		}
		if ( ! is_string( $value ) || '' === $value ) {
			return $value;
		}
		static $pairs = array();
		$files_map = isset( $job['map']['files'] ) ? (array) $job['map']['files'] : array();
		$cache_key = $job['id'] . ':' . count( $files_map );
		if ( ! isset( $pairs[ $cache_key ] ) ) {
			$uploads = wp_get_upload_dir();
			$list    = array();
			// Renamed media first (longest paths first).
			$src_up = untrailingslashit( (string) $job['manifest']['uploads'] );
			$files  = $files_map;
			uksort(
				$files,
				static function ( $a, $b ) {
					return strlen( $b ) - strlen( $a );
				}
			);
			foreach ( $files as $from => $to ) {
				$list[ $src_up . '/' . $from ] = $uploads['baseurl'] . '/' . $to;
			}
			$list[ $src_up ] = $uploads['baseurl'];
			foreach ( array( (string) $job['manifest']['siteurl'], (string) $job['manifest']['home'] ) as $src ) {
				$src = untrailingslashit( $src );
				$dst = $src === untrailingslashit( (string) $job['manifest']['siteurl'] ) ? untrailingslashit( site_url() ) : untrailingslashit( home_url() );
				$list[ $src ] = $dst;
				// The other scheme too (http <-> https).
				$alt = preg_match( '#^https://#', $src ) ? 'http://' . substr( $src, 8 ) : 'https://' . substr( $src, 7 );
				$list[ $alt ] = $dst;
			}
			$pairs[ $cache_key ] = $list;
		}
		foreach ( $pairs[ $cache_key ] as $from => $to ) {
			if ( false === strpos( $value, (string) wp_parse_url( $from, PHP_URL_HOST ) ) ) {
				continue;
			}
			// Only whole host names: "prod.com" never matches "prod.com.evil.net".
			$pattern = '#' . preg_quote( $from, '#' ) . '(?=[/"\'\s?\#<)\]\\\\,;]|$)#';
			$value   = preg_replace( $pattern, $to, $value );
			$escaped = str_replace( '/', '\/', $from );
			$value   = preg_replace( '#' . preg_quote( $escaped, '#' ) . '(?=\\\\/|["\'\s?\#<)\],;]|$)#', str_replace( '/', '\/', $to ), $value );
		}
		return $value;
	}

	/**
	 * Settings: FX Trading Today settings, menu locations, logo, front page.
	 *
	 * @param array $job     Job (by reference).
	 * @param array $options Exported options.
	 */
	private static function import_options( array &$job, array $options ) {
		if ( isset( $options['fxt_settings'] ) && is_array( $options['fxt_settings'] ) ) {
			$settings = self::replace_urls( $job, $options['fxt_settings'] );
			foreach ( Schema::settings() as $key => $field ) {
				if ( isset( $settings[ $key ] ) ) {
					$settings[ $key ] = self::walk_ids(
						$settings[ $key ],
						$field,
						static function ( $kind, $id ) use ( $job ) {
							return self::map_post( $job, (int) $id );
						}
					);
				}
			}
			update_option( Repository::SETTINGS, $settings );
		}
		if ( ! empty( $options['theme_mods']['nav_menu_locations'] ) && is_array( $options['theme_mods']['nav_menu_locations'] ) ) {
			$locations = array();
			foreach ( $options['theme_mods']['nav_menu_locations'] as $location => $term_id ) {
				$new = self::map_term( $job, (int) $term_id );
				if ( $new ) {
					$locations[ sanitize_key( $location ) ] = $new;
				}
			}
			set_theme_mod( 'nav_menu_locations', array_merge( (array) get_theme_mod( 'nav_menu_locations', array() ), $locations ) );
		}
		if ( ! empty( $options['theme_mods']['custom_logo'] ) ) {
			$logo = self::map_post( $job, (int) $options['theme_mods']['custom_logo'] );
			if ( $logo ) {
				set_theme_mod( 'custom_logo', $logo );
			}
		}
		if ( isset( $options['show_on_front'] ) && in_array( $options['show_on_front'], array( 'posts', 'page' ), true ) ) {
			update_option( 'show_on_front', $options['show_on_front'] );
			update_option( 'page_on_front', self::map_post( $job, (int) $options['page_on_front'] ) );
			update_option( 'page_for_posts', self::map_post( $job, (int) $options['page_for_posts'] ) );
		}
		if ( isset( $options['sticky_posts'] ) ) {
			update_option( 'sticky_posts', array_values( array_filter( array_map( static function ( $id ) use ( $job ) {
				return self::map_post( $job, (int) $id );
			}, (array) $options['sticky_posts'] ) ) ) );
		}
		// Menu items belong to their menu through nav_menu terms (set with the items).
		self::log( $job, 'Settings, menu locations, logo and front page updated.' );
	}

	/**
	 * Options an import may change (for roll back).
	 *
	 * @return array
	 */
	private static function snapshot_options() {
		$out = array();
		foreach ( array( Repository::SETTINGS, 'show_on_front', 'page_on_front', 'page_for_posts', 'sticky_posts', 'theme_mods_' . get_stylesheet() ) as $name ) {
			$out[ $name ] = get_option( $name, null );
		}
		return $out;
	}

	/* =====================================================================
	 * Roll back
	 * ================================================================== */

	/**
	 * Undo an import: delete what it created, restore what it changed.
	 *
	 * @param string $id Job ID.
	 * @return array
	 */
	private static function rollback( $id ) {
		global $wpdb;
		$job = self::load( $id );
		if ( ! $job || 'import' !== $job['kind'] || empty( $job['rollback'] ) ) {
			throw new \RuntimeException( __( 'This import cannot be rolled back.', 'fxt-core' ) );
		}
		$job['status'] = 'running';
		self::save( $job );
		self::log( $job, 'Roll back started.' );
		// Created posts and media.
		foreach ( array_reverse( (array) $job['created_posts'] ) as $post_id ) {
			if ( 'attachment' === get_post_type( $post_id ) ) {
				wp_delete_attachment( $post_id, true );
			} else {
				wp_delete_post( $post_id, true );
			}
		}
		// Changed posts: fields, meta and terms as they were.
		foreach ( (array) glob( self::dir( $job['id'] ) . 'checkpoint/post-*.json' ) as $file ) {
			$snap = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			if ( ! is_array( $snap ) || empty( $snap['post']['ID'] ) ) {
				continue;
			}
			$post_id = (int) $snap['post']['ID'];
			$fields  = $snap['post'];
			unset( $fields['ID'] );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery
			$wpdb->update( $wpdb->posts, $fields, array( 'ID' => $post_id ) );
			$wpdb->delete( $wpdb->postmeta, array( 'post_id' => $post_id ) );
			foreach ( (array) $snap['meta'] as $row ) {
				$wpdb->insert( $wpdb->postmeta, array( 'post_id' => $post_id, 'meta_key' => $row['meta_key'], 'meta_value' => $row['meta_value'] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery
			}
			// phpcs:enable
			foreach ( (array) $snap['terms'] as $taxonomy => $ids ) {
				if ( taxonomy_exists( $taxonomy ) ) {
					wp_set_object_terms( $post_id, array_map( 'intval', (array) $ids ), $taxonomy );
				}
			}
			clean_post_cache( $post_id );
		}
		foreach ( (array) glob( self::dir( $job['id'] ) . 'checkpoint/term-*.json' ) as $file ) {
			$snap    = json_decode( (string) file_get_contents( $file ), true ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
			$term_id = (int) preg_replace( '/\D/', '', basename( $file ) );
			$term    = get_term( $term_id );
			if ( $term && ! is_wp_error( $term ) && is_array( $snap ) ) {
				wp_update_term( $term_id, $term->taxonomy, array( 'name' => $snap['name'], 'description' => $snap['description'] ) );
			}
		}
		foreach ( array_reverse( (array) $job['created_terms'] ) as $item ) {
			wp_delete_term( (int) $item[0], (string) $item[1] );
		}
		foreach ( (array) $job['created_users'] as $user_id ) {
			require_once ABSPATH . 'wp-admin/includes/user.php';
			wp_delete_user( (int) $user_id );
		}
		$options = self::read_json( $job, 'checkpoint/options.json' );
		foreach ( (array) $options as $name => $value ) {
			if ( null === $value ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}
		Repository::flush();
		$job['status']   = 'rolled back';
		$job['rollback'] = false;
		$job['summary']  = ( isset( $job['summary'] ) ? $job['summary'] . '; ' : '' ) . 'rolled back';
		self::save( $job );
		self::log( $job, 'Roll back finished.' );
		return array( 'job' => $job['id'], 'done' => true );
	}
}
