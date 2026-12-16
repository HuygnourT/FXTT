<?php
/**
 * Meta description of broker reviews (1.4.6); H1, SEO title and meta
 * description of Pages (1.5.1).
 *
 * Pages (homepage, About and every other page, also the page that holds the
 * latest posts): "H1" replaces the visible heading (default: the page title),
 * "SEO title" replaces the <title> (default: "{H1} - site name"), "Meta
 * description" is printed as the description tag.
 *
 * The description is written per review (box "Review: meta description")
 * and is independent of the visible content: nothing is generated from the
 * General summary, the excerpt or the body. When an SEO plugin manages meta
 * descriptions, its own tag is kept and this plugin prints none; the saved
 * text is offered to the SEO plugin only when it has no description for
 * that page.
 *
 * @package FXT\Core
 */

namespace FXT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Meta description output.
 */
class Seo {

	const META = 'fxt_meta_description';

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'print_tag' ), 1 );
		add_filter( 'pre_get_document_title', array( __CLASS__, 'document_title' ), 20 );
		// Fallbacks for SEO plugins: used only when the plugin has no description of its own.
		add_filter( 'wpseo_metadesc', array( __CLASS__, 'fallback' ), 20 );                // Yoast SEO.
		add_filter( 'rank_math/frontend/description', array( __CLASS__, 'fallback' ), 20 ); // Rank Math.
		add_filter( 'aioseo_description', array( __CLASS__, 'fallback' ), 20 );             // All in One SEO.
		add_filter( 'seopress_titles_desc', array( __CLASS__, 'fallback' ), 20 );           // SEOPress.
	}

	/**
	 * Saved description of a broker review, as one line of plain text.
	 *
	 * @param int|\WP_Post|null $post Post (default: current).
	 * @return string
	 */
	public static function description( $post = null ) {
		$post = get_post( $post );
		if ( ! $post || ! in_array( $post->post_type, array( Content_Types::BROKER, Content_Types::BROKER_POST, 'page' ), true ) ) {
			return '';
		}
		$text = wp_strip_all_tags( (string) get_post_meta( $post->ID, self::META, true ) );
		return trim( preg_replace( '/\s+/u', ' ', html_entity_decode( $text, ENT_QUOTES, 'UTF-8' ) ) );
	}

	/**
	 * Whether an SEO plugin manages meta descriptions on this site.
	 *
	 * @return bool
	 */
	public static function seo_plugin_active() {
		$active = defined( 'WPSEO_VERSION' )            // Yoast SEO.
			|| defined( 'RANK_MATH_VERSION' )            // Rank Math.
			|| defined( 'AIOSEO_VERSION' )               // All in One SEO.
			|| defined( 'SEOPRESS_VERSION' )             // SEOPress.
			|| defined( 'THE_SEO_FRAMEWORK_VERSION' )    // The SEO Framework.
			|| defined( 'SLIM_SEO_VER' )                 // Slim SEO.
			|| defined( 'SQ_VERSION' );                  // Squirrly SEO.
		/**
		 * Filters whether another plugin outputs the meta description, in which
		 * case FX Trading Today Core prints none.
		 *
		 * @param bool $active Detected.
		 */
		return (bool) apply_filters( 'fxt_core_seo_plugin_active', $active );
	}

	/**
	 * Print <meta name="description"> on a broker review with a saved
	 * description, unless an SEO plugin handles it.
	 */
	public static function print_tag() {
		$id = self::current_id();
		if ( ! $id || self::seo_plugin_active() ) {
			return;
		}
		$text = self::description( $id );
		if ( '' === $text ) {
			return;
		}
		echo '<meta name="description" content="' . esc_attr( $text ) . '">' . "\n";
	}

	/**
	 * SEO plugin filter: keep the plugin's description; offer ours when empty.
	 *
	 * @param mixed $description Description from the SEO plugin.
	 * @return mixed
	 */
	public static function fallback( $description ) {
		$id = self::current_id();
		if ( ( is_string( $description ) && '' !== trim( $description ) ) || ! $id ) {
			return $description;
		}
		$text = self::description( $id );
		return '' !== $text ? $text : $description;
	}

	/**
	 * Post whose SEO fields apply to the current request: a broker review, a
	 * page, the static homepage or the page holding the latest posts.
	 *
	 * @return int 0 when none.
	 */
	public static function current_id() {
		if ( is_singular( array( Content_Types::BROKER, Content_Types::BROKER_POST ) ) || is_page() ) {
			return (int) get_queried_object_id();
		}
		if ( is_home() && ! is_paged() && 'page' === get_option( 'show_on_front' ) ) {
			return (int) get_option( 'page_for_posts' );
		}
		return 0;
	}

	/**
	 * Content types with the H1 and SEO title fields: pages (1.5.1) and
	 * Broker Posts (1.5.2).
	 *
	 * @param \WP_Post|null $post Post.
	 * @return bool
	 */
	public static function has_seo_fields( $post ) {
		return $post instanceof \WP_Post && in_array( $post->post_type, array( 'page', Content_Types::BROKER_POST ), true );
	}

	/**
	 * Visible H1 of a page: its "H1" field, else its title.
	 *
	 * @param int|\WP_Post|null $post Page.
	 * @return string Plain text.
	 */
	public static function h1( $post = null ) {
		$post = get_post( $post );
		if ( ! $post ) {
			return '';
		}
		$custom = self::has_seo_fields( $post ) ? trim( wp_strip_all_tags( (string) get_post_meta( $post->ID, 'fxt_h1', true ) ) ) : '';
		return '' !== $custom ? $custom : get_the_title( $post );
	}

	/**
	 * Custom H1 of a page ('' when not set).
	 *
	 * @param int|\WP_Post|null $post Page.
	 * @return string
	 */
	public static function custom_h1( $post = null ) {
		$post = get_post( $post );
		return $post && self::has_seo_fields( $post ) ? trim( wp_strip_all_tags( (string) get_post_meta( $post->ID, 'fxt_h1', true ) ) ) : '';
	}

	/**
	 * SEO title of a page: its "SEO title" field, else "{H1} - site name".
	 *
	 * @param int|\WP_Post|null $post Page.
	 * @return string Plain text.
	 */
	public static function title( $post = null ) {
		$post = get_post( $post );
		if ( ! $post || ! self::has_seo_fields( $post ) ) {
			return '';
		}
		$custom = trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( (string) get_post_meta( $post->ID, 'fxt_seo_title', true ) ) ) );
		if ( '' !== $custom ) {
			return $custom;
		}
		$h1 = html_entity_decode( self::h1( $post ), ENT_QUOTES, 'UTF-8' );
		return '' !== $h1 ? $h1 . ' - ' . html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' ) : '';
	}

	/**
	 * <title> of pages (not while an SEO plugin manages titles).
	 *
	 * @param string $title Title from earlier filters ('' = default).
	 * @return string
	 */
	public static function document_title( $title ) {
		if ( '' !== (string) $title || self::seo_plugin_active() ) {
			return $title;
		}
		$id = self::current_id();
		if ( ! $id || ! self::has_seo_fields( get_post( $id ) ) ) {
			return $title;
		}
		$text = self::title( $id );
		// wp_get_document_title() does not escape a pre-filtered title.
		return '' !== $text ? esc_html( $text ) : $title;
	}
}
