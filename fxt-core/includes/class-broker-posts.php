<?php
/**
 * Broker Posts (1.5.2): articles about one broker at /{broker-slug}/{post-slug}/.
 *
 * - The broker slug is the slug of the linked Broker Review (field "Broker").
 *   The post slug is the post's own slug (sidebar Summary > URL), independent
 *   from the title, the H1 and the SEO title.
 * - Addresses are resolved after WordPress parsed the request: an existing
 *   page, post or any other content at the same address always wins, and the
 *   first segment never takes a base used by a content type or a taxonomy
 *   (broker-reviews, test-evidence, category, tag, author, ...). Slugs are
 *   unique per broker, and a slug that would collide with a page path gets a
 *   number.
 * - When a published post's address changes (slug, broker or the broker's
 *   slug), the old address answers with a 301 redirect to the new one.
 * - Drafts and previews use the plain ?post_type=...&p=ID address.
 *
 * @package FXT\Core
 */

namespace FXT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Broker Posts routing and admin.
 */
class Broker_Posts {

	const PATH      = '_fxt_path';
	const OLD_PATHS = '_fxt_old_paths';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'post_type_link', array( __CLASS__, 'permalink' ), 10, 2 );
		add_filter( 'get_sample_permalink', array( __CLASS__, 'sample_permalink' ), 10, 5 );
		add_filter( 'wp_unique_post_slug', array( __CLASS__, 'unique_slug' ), 10, 6 );
		add_action( 'parse_request', array( __CLASS__, 'route' ), 20 );
		add_filter( 'redirect_canonical', array( __CLASS__, 'no_guess' ), 20 );
		add_action( 'wp_after_insert_post', array( __CLASS__, 'after_save' ), 20, 2 );
		add_action( 'updated_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'added_post_meta', array( __CLASS__, 'meta_changed' ), 10, 3 );
		add_action( 'post_updated', array( __CLASS__, 'broker_renamed' ), 10, 3 );
		add_filter( 'fxt_sitemap_exclude', array( __CLASS__, 'sitemap_exclude' ), 10, 2 );
		add_filter( 'manage_' . Content_Types::BROKER_POST . '_posts_columns', array( __CLASS__, 'columns' ) );
		add_action( 'manage_' . Content_Types::BROKER_POST . '_posts_custom_column', array( __CLASS__, 'column' ), 10, 2 );
		add_action( 'restrict_manage_posts', array( __CLASS__, 'filter_select' ) );
		add_action( 'pre_get_posts', array( __CLASS__, 'filter_query' ) );
	}

	/* ---------------------------------------------------------------------
	 * Addresses
	 * ------------------------------------------------------------------ */

	/**
	 * Linked Broker Review of a Broker Post (published or not).
	 *
	 * @param int|\WP_Post $post Broker Post.
	 * @return \WP_Post|null
	 */
	public static function broker_of( $post ) {
		$post   = get_post( $post );
		$broker = $post ? get_post( (int) get_post_meta( $post->ID, 'fxt_broker_id', true ) ) : null;
		return $broker && Content_Types::BROKER === $broker->post_type ? $broker : null;
	}

	/**
	 * First URL segments WordPress or a content type already uses.
	 *
	 * @return string[]
	 */
	public static function reserved() {
		$out = array( 'wp-admin', 'wp-content', 'wp-includes', 'wp-json', 'feed', 'page', 'comments', 'search', 'author', 'embed', 'trackback', 'type' );
		foreach ( get_post_types( array(), 'objects' ) as $type ) {
			if ( is_array( $type->rewrite ) && ! empty( $type->rewrite['slug'] ) ) {
				$out[] = strtok( trim( $type->rewrite['slug'], '/' ), '/' );
			}
		}
		foreach ( get_taxonomies( array(), 'objects' ) as $taxonomy ) {
			if ( is_array( $taxonomy->rewrite ) && ! empty( $taxonomy->rewrite['slug'] ) ) {
				$out[] = strtok( trim( $taxonomy->rewrite['slug'], '/' ), '/' );
			}
		}
		foreach ( array( 'category_base', 'tag_base' ) as $option ) {
			$base = trim( (string) get_option( $option ), '/' );
			if ( '' !== $base ) {
				$out[] = strtok( $base, '/' );
			}
		}
		return array_values( array_unique( array_filter( $out ) ) );
	}

	/**
	 * Address path of a Broker Post ("exness/account-types"), '' when it has
	 * no broker, no slug or the broker slug is reserved.
	 *
	 * @param int|\WP_Post $post      Broker Post.
	 * @param string|null  $post_name Slug to use instead of the saved one.
	 * @return string
	 */
	public static function path( $post, $post_name = null ) {
		$post   = get_post( $post );
		$broker = $post ? self::broker_of( $post ) : null;
		$slug   = null === $post_name ? ( $post ? $post->post_name : '' ) : $post_name;
		if ( ! $broker || '' === (string) $broker->post_name || '' === (string) $slug || in_array( $broker->post_name, self::reserved(), true ) ) {
			return '';
		}
		return $broker->post_name . '/' . $slug;
	}

	/**
	 * Pretty addresses only for published posts with pretty permalinks.
	 *
	 * @param string   $link Link.
	 * @param \WP_Post $post Post.
	 * @return string
	 */
	public static function permalink( $link, $post ) {
		if ( Content_Types::BROKER_POST !== $post->post_type || ! get_option( 'permalink_structure' ) ) {
			return $link;
		}
		if ( ! in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
			return add_query_arg( array( 'post_type' => Content_Types::BROKER_POST, 'p' => $post->ID ), home_url( '/' ) );
		}
		$path = self::path( $post );
		return '' === $path ? $link : user_trailingslashit( home_url( '/' . $path ) );
	}

	/**
	 * Editor: slug editing (Summary > URL) shows /{broker-slug}/%postname%/.
	 *
	 * @param array  $permalink [ template, slug ].
	 * @param int    $post_id   Post ID.
	 * @param string $title     Title.
	 * @param string $name      Name.
	 * @param \WP_Post $post    Post.
	 * @return array
	 */
	public static function sample_permalink( $permalink, $post_id, $title, $name, $post ) {
		if ( ! $post || Content_Types::BROKER_POST !== $post->post_type || ! get_option( 'permalink_structure' ) ) {
			return $permalink;
		}
		$broker = self::broker_of( $post );
		if ( ! $broker || '' === (string) $broker->post_name ) {
			return $permalink;
		}
		$slug = $name ? $name : ( $post->post_name ? $post->post_name : sanitize_title( $title ? $title : $post->post_title ) );
		return array( user_trailingslashit( home_url( '/' . $broker->post_name . '/%postname%' ) ), $slug );
	}

	/**
	 * Slugs are unique per broker (the same topic slug may exist under two
	 * brokers) and never take the path of an existing page.
	 *
	 * @param string $slug          Proposed unique slug.
	 * @param int    $post_id       Post ID.
	 * @param string $post_status   Status.
	 * @param string $post_type     Type.
	 * @param int    $post_parent   Parent.
	 * @param string $original_slug Requested slug.
	 * @return string
	 */
	public static function unique_slug( $slug, $post_id, $post_status, $post_type, $post_parent, $original_slug ) {
		if ( Content_Types::BROKER_POST !== $post_type || '' === (string) $original_slug ) {
			return $slug;
		}
		$broker = self::broker_of( $post_id );
		if ( ! $broker ) {
			// No broker yet (it is saved right after the post): keep the slug;
			// uniqueness under the broker is checked when the broker is saved.
			return $original_slug;
		}
		$candidate = $original_slug;
		$suffix    = 2;
		while ( self::slug_taken( $candidate, (int) $post_id, $broker ) ) {
			$candidate = _truncate_post_slug( $original_slug, 200 - ( strlen( (string) $suffix ) + 1 ) ) . '-' . $suffix;
			++$suffix;
		}
		return $candidate;
	}

	/**
	 * Whether /{broker}/{slug}/ is used by another Broker Post of the broker or a page.
	 *
	 * @param string   $slug    Slug.
	 * @param int      $post_id This post.
	 * @param \WP_Post $broker  Broker.
	 * @return bool
	 */
	private static function slug_taken( $slug, $post_id, $broker ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$other = $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'fxt_broker_id' WHERE p.post_type = %s AND p.post_name = %s AND p.ID <> %d AND m.meta_value = %s AND p.post_status NOT IN ('trash','auto-draft') LIMIT 1", Content_Types::BROKER_POST, $slug, $post_id, (string) $broker->ID ) );
		if ( $other ) {
			return true;
		}
		$page = get_page_by_path( $broker->post_name . '/' . $slug );
		return $page && 'trash' !== $page->post_status;
	}

	/**
	 * Find the published Broker Post at a path.
	 *
	 * @param string $path "broker/slug".
	 * @return int 0 when none.
	 */
	public static function find( $path ) {
		global $wpdb;
		$parts = explode( '/', trim( (string) $path, '/' ) );
		if ( 2 !== count( $parts ) || '' === $parts[0] || '' === $parts[1] ) {
			return 0;
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery
		$broker = (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND post_name = %s AND post_status = 'publish' LIMIT 1", Content_Types::BROKER, sanitize_title( $parts[0] ) ) );
		if ( ! $broker ) {
			return 0;
		}
		$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT p.ID FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = 'fxt_broker_id' WHERE p.post_type = %s AND p.post_name = %s AND p.post_status = 'publish' AND m.meta_value = %s LIMIT 1", Content_Types::BROKER_POST, sanitize_title( $parts[1] ), (string) $broker ) );
		// phpcs:enable
		return $id;
	}

	/**
	 * Serve /{broker-slug}/{post-slug}/ when nothing else owns the address.
	 *
	 * @param \WP $wp Request.
	 */
	public static function route( $wp ) {
		if ( ! get_option( 'permalink_structure' ) || is_admin() ) {
			return;
		}
		$path  = trim( (string) $wp->request, '/' );
		$parts = explode( '/', $path );
		if ( 2 !== count( $parts ) || in_array( $parts[0], self::reserved(), true ) ) {
			return;
		}
		// Pages (also child pages) keep their address.
		if ( get_page_by_path( $path ) ) {
			return;
		}
		$id = self::find( $path );
		if ( $id ) {
			$wp->query_vars = array(
				'post_type' => Content_Types::BROKER_POST,
				'p'         => $id,
			);
			$wp->matched_rule = 'fxt_broker_post';
			return;
		}
		// An address this post had before: 301 to the current one.
		$old = self::find_old( $path );
		if ( $old ) {
			wp_safe_redirect( get_permalink( $old ), 301, 'FX Trading Today' );
			exit;
		}
	}

	/**
	 * No "guessed" 301 from a 404 to a Broker Post: the same topic slug can
	 * exist under several brokers. Real former addresses redirect in route().
	 *
	 * @param string|false $url Redirect target.
	 * @return string|false
	 */
	public static function no_guess( $url ) {
		if ( ! $url || ! is_404() ) {
			return $url;
		}
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		$home = trim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( '' !== $home && 0 === strpos( $path, $home . '/' ) ) {
			$path = substr( $path, strlen( $home ) + 1 );
		}
		return self::find( $path ) ? false : $url;
	}

	/**
	 * Published Broker Post that used a path before.
	 *
	 * @param string $path Path.
	 * @return int
	 */
	public static function find_old( $path ) {
		global $wpdb;
		$needle = '"' . $path . '"';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT m.post_id FROM {$wpdb->postmeta} m JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND m.meta_value LIKE %s AND p.post_type = %s AND p.post_status = 'publish' ORDER BY p.post_modified_gmt DESC", self::OLD_PATHS, '%' . $wpdb->esc_like( $needle ) . '%', Content_Types::BROKER_POST ) );
		foreach ( $ids as $id ) {
			if ( in_array( $path, (array) get_post_meta( (int) $id, self::OLD_PATHS, true ), true ) && self::path( (int) $id ) !== $path ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/* ---------------------------------------------------------------------
	 * Address changes (301)
	 * ------------------------------------------------------------------ */

	/**
	 * Record the current address of a published post; keep the previous one
	 * for the redirect when it changed.
	 *
	 * @param int $post_id Broker Post.
	 */
	public static function sync_path( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || Content_Types::BROKER_POST !== $post->post_type ) {
			return;
		}
		if ( 'publish' !== $post->post_status ) {
			return;
		}
		$now    = self::path( $post );
		$stored = (string) get_post_meta( $post->ID, self::PATH, true );
		if ( $now === $stored ) {
			return;
		}
		if ( '' !== $stored ) {
			$old = (array) get_post_meta( $post->ID, self::OLD_PATHS, true );
			$old = array_values( array_diff( array_filter( $old, 'is_string' ), array( $now ) ) );
			if ( ! in_array( $stored, $old, true ) ) {
				$old[] = $stored;
			}
			update_post_meta( $post->ID, self::OLD_PATHS, array_slice( $old, -20 ) );
		}
		update_post_meta( $post->ID, self::PATH, $now );
	}

	/**
	 * After a save (REST and classic, meta included).
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post.
	 */
	public static function after_save( $post_id, $post ) {
		if ( Content_Types::BROKER_POST === $post->post_type ) {
			self::sync_path( $post_id );
		}
	}

	/**
	 * Broker changed by the meta box (saved after the post itself).
	 *
	 * @param int    $meta_id  Meta ID.
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Key.
	 */
	public static function meta_changed( $meta_id, $post_id, $meta_key ) {
		if ( 'fxt_broker_id' === $meta_key && Content_Types::BROKER_POST === get_post_type( $post_id ) ) {
			self::ensure_unique( $post_id );
			self::sync_path( $post_id );
		}
	}

	/**
	 * Give the post a free slug under its broker when another post or a page
	 * already uses /{broker}/{slug}/.
	 *
	 * @param int $post_id Broker Post.
	 */
	public static function ensure_unique( $post_id ) {
		$post   = get_post( $post_id );
		$broker = $post ? self::broker_of( $post ) : null;
		if ( ! $broker || '' === (string) $post->post_name || ! self::slug_taken( $post->post_name, (int) $post->ID, $broker ) ) {
			return;
		}
		$slug = self::unique_slug( $post->post_name, $post->ID, $post->post_status, $post->post_type, 0, $post->post_name );
		wp_update_post( array( 'ID' => $post->ID, 'post_name' => $slug ) );
	}

	/**
	 * A Broker Review's slug changed: its Broker Posts move with it.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $after   After.
	 * @param \WP_Post $before  Before.
	 */
	public static function broker_renamed( $post_id, $after, $before ) {
		if ( Content_Types::BROKER !== $after->post_type || $after->post_name === $before->post_name ) {
			return;
		}
		foreach ( self::posts_of( $post_id ) as $id ) {
			self::sync_path( $id );
		}
	}

	/**
	 * Broker Posts linked to a broker.
	 *
	 * @param int    $broker_id Broker.
	 * @param string $status    Status ('any' for all).
	 * @return int[]
	 */
	public static function posts_of( $broker_id, $status = 'any' ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => Content_Types::BROKER_POST,
					'post_status'    => $status,
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'meta_key'       => 'fxt_broker_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
					'meta_value'     => (string) (int) $broker_id, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
					'orderby'        => 'menu_order title',
					'order'          => 'ASC',
				)
			)
		);
	}

	/* ---------------------------------------------------------------------
	 * Views and sitemap
	 * ------------------------------------------------------------------ */

	/**
	 * Breadcrumb topic: the field, else the title.
	 *
	 * @param int|\WP_Post $post Post.
	 * @return string
	 */
	public static function topic( $post ) {
		$post  = get_post( $post );
		$topic = $post ? trim( wp_strip_all_tags( (string) get_post_meta( $post->ID, 'fxt_breadcrumb', true ) ) ) : '';
		return '' !== $topic ? $topic : ( $post ? get_the_title( $post ) : '' );
	}

	/**
	 * Sitemap: only posts with a working address (broker linked and published).
	 *
	 * @param int[]  $ids  Excluded IDs.
	 * @param string $type Post type.
	 * @return int[]
	 */
	public static function sitemap_exclude( $ids, $type ) {
		if ( Content_Types::BROKER_POST !== $type ) {
			return $ids;
		}
		foreach ( get_posts( array( 'post_type' => $type, 'post_status' => 'publish', 'fields' => 'ids', 'posts_per_page' => -1 ) ) as $id ) {
			$broker = self::broker_of( $id );
			if ( ! $broker || 'publish' !== $broker->post_status || '' === self::path( $id ) ) {
				$ids[] = (int) $id;
			}
		}
		return $ids;
	}

	/* ---------------------------------------------------------------------
	 * Admin list
	 * ------------------------------------------------------------------ */

	/**
	 * List columns: Broker and address.
	 *
	 * @param array $columns Columns.
	 * @return array
	 */
	public static function columns( $columns ) {
		$out = array();
		foreach ( $columns as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['fxt_broker'] = __( 'Broker', 'fxt-core' );
				$out['fxt_url']    = __( 'Address', 'fxt-core' );
			}
		}
		return $out;
	}

	/**
	 * Column content.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post.
	 */
	public static function column( $column, $post_id ) {
		if ( 'fxt_broker' === $column ) {
			$broker = self::broker_of( $post_id );
			echo $broker ? esc_html( get_the_title( $broker ) ) : '<span aria-hidden="true">-</span><span class="screen-reader-text">' . esc_html__( 'No broker', 'fxt-core' ) . '</span>';
		} elseif ( 'fxt_url' === $column ) {
			$path = self::path( $post_id );
			echo '' === $path ? esc_html__( 'Choose a broker', 'fxt-core' ) : '<code>/' . esc_html( $path ) . '/</code>';
		}
	}

	/**
	 * Filter the list by broker.
	 *
	 * @param string $post_type List type.
	 */
	public static function filter_select( $post_type ) {
		if ( Content_Types::BROKER_POST !== $post_type ) {
			return;
		}
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		$current = isset( $_GET['fxt_broker'] ) ? absint( $_GET['fxt_broker'] ) : 0;
		echo '<label class="screen-reader-text" for="fxt-broker-filter">' . esc_html__( 'Filter by broker', 'fxt-core' ) . '</label><select name="fxt_broker" id="fxt-broker-filter"><option value="">' . esc_html__( 'All brokers', 'fxt-core' ) . '</option>';
		foreach ( get_posts( array( 'post_type' => Content_Types::BROKER, 'post_status' => 'any', 'posts_per_page' => -1, 'orderby' => 'title', 'order' => 'ASC' ) ) as $broker ) {
			printf( '<option value="%d"%s>%s</option>', (int) $broker->ID, selected( $current, $broker->ID, false ), esc_html( get_the_title( $broker ) ) );
		}
		echo '</select>';
	}

	/**
	 * Apply the broker filter.
	 *
	 * @param \WP_Query $query Query.
	 */
	public static function filter_query( $query ) {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- list filter.
		if ( ! is_admin() || ! $query->is_main_query() || Content_Types::BROKER_POST !== $query->get( 'post_type' ) || empty( $_GET['fxt_broker'] ) ) {
			return;
		}
		$query->set( 'meta_key', 'fxt_broker_id' ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$query->set( 'meta_value', (string) absint( $_GET['fxt_broker'] ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value, WordPress.Security.NonceVerification.Recommended
	}
}
