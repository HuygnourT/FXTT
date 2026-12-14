<?php
/**
 * XML sitemap (1.5.0): /sitemap_index.xml and its child sitemaps.
 *
 *   /sitemap_index.xml           index of the child sitemaps
 *   /{type}-sitemap.xml          published URLs of one content type
 *   /{type}-sitemap{N}.xml       next pages when a type has more URLs than the limit
 *
 * Types: every public content type (posts, pages, Broker Reviews, Test
 * Evidence, other public custom post types), not media. Each URL is the
 * canonical permalink with its last modification date. Drafts, private,
 * scheduled, password-protected and noindex content are left out ("Hide from
 * search engines" in the editor, or the noindex setting of Yoast SEO, Rank
 * Math or SEOPress). Built on request from the database, so a post appears,
 * changes or disappears as soon as it is published, updated or deleted.
 *
 * Only one sitemap per site: while this one is on, the WordPress sitemap is
 * turned off and /wp-sitemap.xml and /sitemap.xml redirect here. When an SEO
 * plugin provides its own sitemap, this one stays off. Settings > FX Trading
 * Today > General: "XML sitemap at /sitemap_index.xml".
 *
 * @package FXT\Core
 */

namespace FXT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Sitemap.
 */
class Sitemap {

	const VAR_NAME = 'fxt_sitemap';
	const VAR_PAGE = 'fxt_sitemap_page';
	const NOINDEX  = 'fxt_noindex';
	const MAX_URLS = 1000;
	const REWRITE  = 'fxt_core_rewrite';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ), 20 );
		add_action( 'init', array( __CLASS__, 'maybe_flush' ), 99 );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_canonical_redirect' ) );
		add_filter( 'robots_txt', array( __CLASS__, 'robots_txt' ), 20, 2 );
		add_filter( 'wp_sitemaps_enabled', array( __CLASS__, 'core_sitemaps' ) );
		add_filter( 'wp_robots', array( __CLASS__, 'robots_meta' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	/* ---------------------------------------------------------------------
	 * State
	 * ------------------------------------------------------------------ */

	/**
	 * Name of an active SEO plugin that provides its own XML sitemap, or ''.
	 *
	 * @return string
	 */
	public static function seo_plugin_sitemap() {
		$found = '';
		if ( defined( 'WPSEO_VERSION' ) ) {
			$on = class_exists( '\WPSEO_Options' ) ? (bool) \WPSEO_Options::get( 'enable_xml_sitemap', true ) : true;
			$found = $on ? 'Yoast SEO' : '';
		} elseif ( defined( 'RANK_MATH_VERSION' ) ) {
			$on    = class_exists( '\RankMath\Helper' ) && method_exists( '\RankMath\Helper', 'is_module_active' ) ? (bool) \RankMath\Helper::is_module_active( 'sitemap' ) : true;
			$found = $on ? 'Rank Math' : '';
		} elseif ( defined( 'AIOSEO_VERSION' ) ) {
			$found = 'All in One SEO';
		} elseif ( defined( 'SEOPRESS_VERSION' ) ) {
			$options = get_option( 'seopress_xml_sitemap_option_name' );
			$found   = is_array( $options ) && ! empty( $options['seopress_xml_sitemap_general_enable'] ) ? 'SEOPress' : '';
		} elseif ( defined( 'THE_SEO_FRAMEWORK_VERSION' ) ) {
			$found = 'The SEO Framework';
		} elseif ( defined( 'SQ_VERSION' ) ) {
			$found = 'Squirrly SEO';
		}
		/**
		 * Name of the plugin providing the sitemap ('' = none).
		 *
		 * @param string $found Detected plugin.
		 */
		return (string) apply_filters( 'fxt_sitemap_provider', $found );
	}

	/**
	 * Whether this sitemap is served.
	 *
	 * @return bool
	 */
	public static function active() {
		$on = (bool) Repository::setting( 'sitemap_enabled' ) && '' === self::seo_plugin_sitemap();
		/**
		 * Turn the FX Trading Today sitemap on or off.
		 *
		 * @param bool $on Active.
		 */
		return (bool) apply_filters( 'fxt_sitemap_enabled', $on );
	}

	/**
	 * Pretty permalinks in use (otherwise query-string addresses).
	 *
	 * @return bool
	 */
	private static function pretty() {
		global $wp_rewrite;
		return $wp_rewrite && $wp_rewrite->using_permalinks();
	}

	/**
	 * Address of the index or of a child sitemap.
	 *
	 * @param string $name 'index' or a type key.
	 * @param int    $page Page (1 = first).
	 * @return string
	 */
	public static function url( $name = 'index', $page = 1 ) {
		if ( ! self::pretty() ) {
			$args = array( self::VAR_NAME => $name );
			if ( $page > 1 ) {
				$args[ self::VAR_PAGE ] = (int) $page;
			}
			return add_query_arg( $args, home_url( '/' ) );
		}
		if ( 'index' === $name ) {
			return home_url( '/sitemap_index.xml' );
		}
		return home_url( '/' . $name . '-sitemap' . ( $page > 1 ? (int) $page : '' ) . '.xml' );
	}

	/* ---------------------------------------------------------------------
	 * Routing
	 * ------------------------------------------------------------------ */

	/**
	 * Noindex meta, and the rewrite rules while this sitemap is on (never
	 * while an SEO plugin serves the same addresses).
	 */
	public static function register() {
		self::register_meta();
		if ( ! self::active() ) {
			return;
		}
		add_rewrite_rule( '^sitemap_index\.xml$', 'index.php?' . self::VAR_NAME . '=index', 'top' );
		add_rewrite_rule( '^([a-z0-9-]+)-sitemap([0-9]*)\.xml$', 'index.php?' . self::VAR_NAME . '=$matches[1]&' . self::VAR_PAGE . '=$matches[2]', 'top' );
		add_rewrite_rule( '^wp-sitemap\.xml$', 'index.php?' . self::VAR_NAME . '=redirect', 'top' );
		add_rewrite_rule( '^sitemap\.xml$', 'index.php?' . self::VAR_NAME . '=redirect', 'top' );
	}

	/**
	 * Refresh rewrite rules once after an update or when the sitemap is
	 * switched on or off (plugin files replaced by upload do not run the
	 * activation hook).
	 */
	public static function maybe_flush() {
		$key = FXT_CORE_VERSION . '|' . ( self::active() ? 1 : 0 ) . '|' . (string) get_option( 'permalink_structure' );
		if ( get_option( self::REWRITE ) !== $key ) {
			flush_rewrite_rules( false );
			update_option( self::REWRITE, $key, true );
		}
	}

	/**
	 * Query vars.
	 *
	 * @param string[] $vars Vars.
	 * @return string[]
	 */
	public static function query_vars( $vars ) {
		$vars[] = self::VAR_NAME;
		$vars[] = self::VAR_PAGE;
		return $vars;
	}

	/**
	 * No trailing slash redirect on sitemap addresses.
	 *
	 * @param string|false $url Redirect.
	 * @return string|false
	 */
	public static function no_canonical_redirect( $url ) {
		return get_query_var( self::VAR_NAME ) ? false : $url;
	}

	/**
	 * Only one sitemap: the WordPress one is off while this one is on.
	 *
	 * @param bool $enabled Core sitemaps.
	 * @return bool
	 */
	public static function core_sitemaps( $enabled ) {
		return self::active() ? false : $enabled;
	}

	/**
	 * Sitemap line in the virtual robots.txt (public sites only; a physical
	 * robots.txt file is served by the web server instead).
	 *
	 * @param string $output Robots text.
	 * @param bool   $public Site visible to search engines.
	 * @return string
	 */
	public static function robots_txt( $output, $public ) {
		if ( ! $public || ! self::active() ) {
			return $output;
		}
		$line = 'Sitemap: ' . self::url();
		if ( false === strpos( $output, $line ) ) {
			$output = rtrim( $output ) . "\n\n" . $line . "\n";
		}
		return $output;
	}

	/* ---------------------------------------------------------------------
	 * Noindex
	 * ------------------------------------------------------------------ */

	/**
	 * Public content types listed in the sitemap.
	 *
	 * @return string[]
	 */
	public static function post_types() {
		$types = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $type ) {
			if ( 'attachment' !== $type && is_post_type_viewable( $type ) ) {
				$types[] = $type;
			}
		}
		/**
		 * Content types in the sitemap.
		 *
		 * @param string[] $types Post types.
		 */
		return array_values( (array) apply_filters( 'fxt_sitemap_post_types', $types ) );
	}

	/**
	 * Register the "Hide from search engines" meta for the editor.
	 */
	public static function register_meta() {
		foreach ( self::post_types() as $type ) {
			register_post_meta(
				$type,
				self::NOINDEX,
				array(
					'type'          => 'boolean',
					'single'        => true,
					'default'       => false,
					'show_in_rest'  => true,
					'auth_callback' => static function ( $allowed, $key, $post_id ) {
						return current_user_can( 'edit_post', $post_id );
					},
				)
			);
		}
	}

	/**
	 * Whether a post is marked noindex (here or by an SEO plugin).
	 *
	 * @param int $post_id Post ID.
	 * @return bool
	 */
	public static function is_noindex( $post_id ) {
		if ( get_post_meta( $post_id, self::NOINDEX, true ) ) {
			return true;
		}
		if ( '1' === (string) get_post_meta( $post_id, '_yoast_wpseo_meta-robots-noindex', true ) ) {
			return true;
		}
		$rank = get_post_meta( $post_id, 'rank_math_robots', true );
		if ( is_array( $rank ) && in_array( 'noindex', $rank, true ) ) {
			return true;
		}
		return 'yes' === (string) get_post_meta( $post_id, '_seopress_robots_index', true );
	}

	/**
	 * IDs of noindex posts (this setting and SEO plugin settings).
	 *
	 * @return array<int,bool>
	 */
	private static function noindex_ids() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT post_id FROM {$wpdb->postmeta} WHERE ( meta_key = %s AND meta_value IN ('1','true') ) OR ( meta_key = '_yoast_wpseo_meta-robots-noindex' AND meta_value = '1' ) OR ( meta_key = 'rank_math_robots' AND meta_value LIKE %s ) OR ( meta_key = '_seopress_robots_index' AND meta_value = 'yes' )",
				self::NOINDEX,
				'%' . $wpdb->esc_like( '"noindex"' ) . '%'
			)
		);
		return array_fill_keys( array_map( 'intval', $ids ), true );
	}

	/**
	 * Robots meta tag for posts hidden from search engines (when no SEO
	 * plugin handles robots).
	 *
	 * @param array $robots Directives.
	 * @return array
	 */
	public static function robots_meta( $robots ) {
		if ( is_singular() && get_post_meta( get_queried_object_id(), self::NOINDEX, true ) ) {
			$robots['noindex'] = true;
			$robots['follow']  = true;
			unset( $robots['max-image-preview'] );
		}
		return $robots;
	}

	/**
	 * Editor: "Hide from search engines" in the Summary panel.
	 */
	public static function editor_assets() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || ! in_array( $screen->post_type, self::post_types(), true ) ) {
			return;
		}
		wp_enqueue_script( 'fxt-core-noindex', FXT_CORE_URL . 'assets/js/noindex.js', array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-editor', 'wp-i18n' ), FXT_CORE_VERSION, true );
		wp_localize_script(
			'fxt-core-noindex',
			'fxtNoindex',
			array(
				'meta'    => self::NOINDEX,
				'sitemap' => self::active(),
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Content
	 * ------------------------------------------------------------------ */

	/**
	 * URLs per child sitemap.
	 *
	 * @return int
	 */
	private static function max_urls() {
		/**
		 * URLs per child sitemap (1 to 50000).
		 *
		 * @param int $max Limit.
		 */
		return max( 1, min( 50000, (int) apply_filters( 'fxt_sitemap_max_urls', self::MAX_URLS ) ) );
	}

	/**
	 * Key of a post type in addresses: its URL base when it has one
	 * (Broker Reviews -> broker-reviews), otherwise its name (post, page).
	 *
	 * @param string $type Post type.
	 * @return string
	 */
	private static function key( $type ) {
		$object = get_post_type_object( $type );
		$slug   = $object && is_array( $object->rewrite ) && ! empty( $object->rewrite['slug'] ) ? (string) $object->rewrite['slug'] : '';
		$slug   = sanitize_title( basename( str_replace( '%', '', $slug ) ) );
		$key    = '' !== $slug && ! in_array( $slug, array( 'post', 'page', 'index' ), true ) ? $slug : str_replace( '_', '-', strtolower( $type ) );
		return preg_replace( '/-sitemap$/', '', $key );
	}

	/**
	 * Post type of an address key.
	 *
	 * @param string $key Key.
	 * @return string '' when unknown.
	 */
	private static function type_of( $key ) {
		foreach ( self::post_types() as $type ) {
			if ( self::key( $type ) === $key ) {
				return $type;
			}
		}
		return '';
	}

	/**
	 * Indexable posts of one type: ID => modified (GMT), oldest ID first.
	 *
	 * @param string $type Post type.
	 * @return array<int,string>
	 */
	private static function rows( $type ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$rows    = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_modified_gmt, post_date_gmt FROM {$wpdb->posts} WHERE post_type = %s AND post_status = 'publish' AND post_password = '' ORDER BY ID ASC", $type ) );
		$skip    = self::noindex_ids();
		$out     = array();
		$exclude = array();
		/**
		 * Post IDs left out of the sitemap.
		 *
		 * @param int[]  $exclude IDs.
		 * @param string $type    Post type.
		 */
		$exclude = array_fill_keys( array_map( 'intval', (array) apply_filters( 'fxt_sitemap_exclude', $exclude, $type ) ), true );
		foreach ( $rows as $row ) {
			$id = (int) $row->ID;
			if ( isset( $skip[ $id ] ) || isset( $exclude[ $id ] ) ) {
				continue;
			}
			$date       = '0000-00-00 00:00:00' !== $row->post_modified_gmt ? $row->post_modified_gmt : $row->post_date_gmt;
			$out[ $id ] = (string) $date;
		}
		return $out;
	}

	/**
	 * W3C date of a GMT database date.
	 *
	 * @param string $gmt Date.
	 * @return string
	 */
	private static function w3c( $gmt ) {
		$time = strtotime( $gmt . ' UTC' );
		return $time ? gmdate( 'Y-m-d\TH:i:s+00:00', $time ) : '';
	}

	/**
	 * Text for XML (valid UTF-8, escaped).
	 *
	 * @param string $text Text.
	 * @return string
	 */
	private static function xml( $text ) {
		return htmlspecialchars( wp_check_invalid_utf8( (string) $text, true ), ENT_XML1 | ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Child sitemaps: list of { url, lastmod }.
	 *
	 * @return array[]
	 */
	public static function index_entries() {
		$out = array();
		$max = self::max_urls();
		foreach ( self::post_types() as $type ) {
			$rows = self::rows( $type );
			if ( ! $rows ) {
				continue;
			}
			$pages = array_chunk( $rows, $max, true );
			foreach ( $pages as $i => $chunk ) {
				$out[] = array(
					'url'     => self::url( self::key( $type ), $i + 1 ),
					'lastmod' => self::w3c( max( $chunk ) ),
				);
			}
		}
		return $out;
	}

	/**
	 * URLs of one child sitemap, or null when it does not exist.
	 *
	 * @param string $type Post type.
	 * @param int    $page Page.
	 * @return array[]|null
	 */
	public static function entries( $type, $page ) {
		$rows  = self::rows( $type );
		$pages = array_chunk( $rows, self::max_urls(), true );
		if ( ! isset( $pages[ $page - 1 ] ) ) {
			return null;
		}
		$ids = array_keys( $pages[ $page - 1 ] );
		_prime_post_caches( $ids, false, false );
		$front = 'page' === get_option( 'show_on_front' ) ? (int) get_option( 'page_on_front' ) : 0;
		$out   = array();
		if ( 'page' === $type && 1 === $page && ! $front ) {
			// Latest posts on the home page: the home address itself.
			$latest = self::rows( 'post' );
			$out[]  = array(
				'url'     => home_url( '/' ),
				'lastmod' => $latest ? self::w3c( max( $latest ) ) : '',
			);
		}
		foreach ( $pages[ $page - 1 ] as $id => $modified ) {
			$url = get_permalink( $id );
			if ( ! $url ) {
				continue;
			}
			$out[] = array(
				'url'     => $url,
				'lastmod' => self::w3c( $modified ),
			);
		}
		return $out;
	}

	/* ---------------------------------------------------------------------
	 * Output
	 * ------------------------------------------------------------------ */

	/**
	 * Answer sitemap addresses.
	 */
	public static function serve() {
		$name = (string) get_query_var( self::VAR_NAME );
		if ( '' === $name ) {
			return;
		}
		$name = sanitize_key( $name );
		if ( ! self::active() ) {
			return; // Query-string address while off: normal page handling.
		}
		if ( 'redirect' === $name ) {
			wp_safe_redirect( self::url(), 301 );
			exit;
		}
		if ( 'index' === $name ) {
			$entries = self::index_entries();
			self::send( 'sitemapindex', 'sitemap', $entries );
		}
		$type = self::type_of( $name );
		$page = max( 1, (int) get_query_var( self::VAR_PAGE ) );
		// "/post-sitemap1.xml" is not an address of its own: page 1 has no number.
		$raw = (string) get_query_var( self::VAR_PAGE );
		if ( '' === $type || '1' === $raw || ( '' !== $raw && ! ctype_digit( $raw ) ) ) {
			self::not_found();
			return;
		}
		$entries = self::entries( $type, $page );
		if ( null === $entries ) {
			self::not_found();
			return;
		}
		self::send( 'urlset', 'url', $entries );
	}

	/**
	 * 404 page (theme template).
	 */
	private static function not_found() {
		global $wp_query;
		$wp_query->set_404();
		status_header( 404 );
		nocache_headers();
	}

	/**
	 * Print a sitemap document and stop.
	 *
	 * @param string  $root    sitemapindex|urlset.
	 * @param string  $item    sitemap|url.
	 * @param array[] $entries { url, lastmod }.
	 */
	private static function send( $root, $item, array $entries ) {
		status_header( 200 );
		header( 'Content-Type: application/xml; charset=UTF-8' );
		// The sitemap itself is not a search result; the URLs in it are followed.
		header( 'X-Robots-Tag: noindex, follow', true );
		$xml  = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
		$xml .= '<' . $root . ' xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
		foreach ( $entries as $entry ) {
			$xml .= "\t<" . $item . '>' . "\n\t\t<loc>" . self::xml( $entry['url'] ) . '</loc>' . "\n";
			if ( ! empty( $entry['lastmod'] ) ) {
				$xml .= "\t\t<lastmod>" . self::xml( $entry['lastmod'] ) . '</lastmod>' . "\n";
			}
			$xml .= "\t</" . $item . '>' . "\n";
		}
		$xml .= '</' . $root . '>' . "\n";
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped above.
		exit;
	}
}
