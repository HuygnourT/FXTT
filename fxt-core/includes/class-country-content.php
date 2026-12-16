<?php
/**
 * Country content block (1.5.2 update).
 *
 * fxt/country-content holds four fxt/country-case blocks: no country
 * selected, broker does not accept residents (restricted), broker accepts
 * residents, and an optional case for brokers whose accepted countries are
 * not set yet. Only the case for the visitor's country is visible.
 *
 * No wrapper element is printed, so the theme's content styles (headings,
 * spacing) apply to the inner blocks as if they were written directly in
 * the page. Each top-level inner block is marked with data-fxt-case and the
 * other cases get the hidden attribute; country.js switches them when the
 * visitor picks another country, on every page type and also when a page
 * cache served the page for another country.
 *
 * {nation} in the text becomes the selected country's name (the block's
 * fallback text, "your country" by default, while no country is selected).
 *
 * @package FXT\Core
 */

namespace FXT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Country content rendering.
 */
class Country_Content {

	const CASES = array( 'none', 'restricted', 'accepting', 'unknown' );

	/** @var array<int,array> Brokers on this page: id => { c: configured, a: accepted codes }. */
	private static $brokers = array();

	/** @var array<string,string> Status cache "broker|code" => case. */
	private static $status = array();

	/**
	 * Hooks.
	 */
	public static function init() {
		add_filter( 'render_block_data', array( __CLASS__, 'mark' ), 10, 3 );
		add_filter( 'render_block', array( __CLASS__, 'render_child' ), 10, 2 );
		add_action( 'wp_footer', array( __CLASS__, 'footer_data' ), 1 );
	}

	/**
	 * Case of the visitor's country for a broker.
	 *
	 * @param int    $broker_id Broker Review ID (0 = none).
	 * @param string $code      ISO code or ''.
	 * @return string none|restricted|accepting|unknown
	 */
	public static function status( $broker_id, $code ) {
		$key = (int) $broker_id . '|' . $code;
		if ( isset( self::$status[ $key ] ) ) {
			return self::$status[ $key ];
		}
		$broker = $broker_id ? Repository::broker( $broker_id ) : null;
		if ( $broker ) {
			self::$brokers[ (int) $broker_id ] = array(
				'c' => ! empty( $broker['accepting']['configured'] ),
				'a' => array_values( array_map( 'strtoupper', (array) $broker['accepting']['countries'] ) ),
			);
		}
		if ( '' === (string) $code ) {
			$case = 'none';
		} elseif ( ! $broker ) {
			$case = 'unknown';
		} else {
			$eligibility = Repository::eligibility( $broker, $code );
			$case        = in_array( $eligibility, array( 'restricted', 'accepting' ), true ) ? $eligibility : 'unknown';
		}
		self::$status[ $key ] = $case;
		return $case;
	}

	/**
	 * Tag the top-level blocks of a case with their case, broker and
	 * fallback (read again in render_block).
	 *
	 * @param array          $parsed Parsed block.
	 * @param array          $source Source block.
	 * @param \WP_Block|null $parent Parent block.
	 * @return array
	 */
	public static function mark( $parsed, $source, $parent = null ) {
		if ( ! $parent instanceof \WP_Block || 'fxt/country-case' !== $parent->name ) {
			return $parsed;
		}
		$case = isset( $parent->attributes['case'] ) && in_array( $parent->attributes['case'], self::CASES, true ) ? $parent->attributes['case'] : 'none';
		$args = array( 'brokerId' => isset( $parent->context['fxt/brokerId'] ) ? (int) $parent->context['fxt/brokerId'] : 0 );
		$ctx  = $parent->context;
		$parsed['fxtCountryCase'] = array(
			'case'     => $case,
			'broker'   => self::broker_id( $args, $ctx ),
			'fallback' => isset( $ctx['fxt/nationFallback'] ) && '' !== trim( (string) $ctx['fxt/nationFallback'] ) ? (string) $ctx['fxt/nationFallback'] : __( 'your country', 'fxt-core' ),
		);
		return $parsed;
	}

	/**
	 * Broker of the block: chosen in the block, else the page's broker
	 * (Broker Review, or the broker of a Broker Post).
	 *
	 * @param array $attributes brokerId.
	 * @param array $context    Block context.
	 * @return int 0 when there is none.
	 */
	private static function broker_id( array $attributes, array $context ) {
		if ( ! empty( $attributes['brokerId'] ) ) {
			$id = (int) $attributes['brokerId'];
		} else {
			$post_id = isset( $context['postId'] ) ? (int) $context['postId'] : (int) get_the_ID();
			if ( ! $post_id ) {
				// Block editor preview requests pass the post being edited.
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview context.
				$post_id = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
			}
			$type = get_post_type( $post_id );
			$id   = Content_Types::BROKER_POST === $type ? (int) get_post_meta( $post_id, 'fxt_broker_id', true ) : ( Content_Types::BROKER === $type ? $post_id : 0 );
		}
		return Content_Types::BROKER === get_post_type( $id ) ? $id : 0;
	}

	/**
	 * Mark one top-level block of a case and fill {nation}.
	 *
	 * @param string $html   Rendered block.
	 * @param array  $parsed Parsed block (with fxtCountryCase).
	 * @return string
	 */
	public static function render_child( $html, $parsed ) {
		if ( empty( $parsed['fxtCountryCase'] ) || '' === trim( (string) $html ) ) {
			return $html;
		}
		// An empty paragraph (left by the editor template) shows nothing.
		if ( 'core/paragraph' === ( isset( $parsed['blockName'] ) ? $parsed['blockName'] : '' ) && '' === trim( html_entity_decode( wp_strip_all_tags( $html ) ), " \t\n\r\0\x0B\xC2\xA0" ) && false === stripos( $html, '<img' ) ) {
			return '';
		}
		$info   = $parsed['fxtCountryCase'];
		$code   = Repository::current_market();
		$active = self::status( $info['broker'], $code ) === $info['case'];
		$market = '' !== $code ? Repository::market( $code ) : null;
		$name   = $market ? $market['name'] : $info['fallback'];
		$html   = self::fill_nation( $html, $name, $info['fallback'] );

		// Blocks whose output is not one element (classic, HTML, shortcode, text) get a plain div.
		$name_block = isset( $parsed['blockName'] ) ? (string) $parsed['blockName'] : '';
		if ( '<' !== substr( ltrim( $html ), 0, 1 ) || in_array( $name_block, array( '', 'core/freeform', 'core/html', 'core/shortcode' ), true ) ) {
			$html = '<div>' . $html . '</div>';
		}
		$tags = new \WP_HTML_Tag_Processor( $html );
		if ( ! $tags->next_tag() ) {
			return $active ? $html : '';
		}
		$tags->set_attribute( 'data-fxt-case', $info['case'] );
		$tags->set_attribute( 'data-fxt-broker', (string) (int) $info['broker'] );
		if ( $active ) {
			$tags->remove_attribute( 'hidden' );
		} else {
			$tags->set_attribute( 'hidden', true );
		}
		return $tags->get_updated_html();
	}

	/**
	 * Replace {nation}: a span in text (country.js updates it), plain text
	 * inside attributes (alt, title, link text attributes).
	 *
	 * @param string $html     Rendered HTML.
	 * @param string $name     Country name or fallback.
	 * @param string $fallback Fallback text.
	 * @return string
	 */
	public static function fill_nation( $html, $name, $fallback ) {
		if ( false === strpos( $html, '{nation}' ) ) {
			return $html;
		}
		$span  = '<span class="fxt-nation" data-fxt-nation data-fallback="' . esc_attr( $fallback ) . '">' . esc_html( $name ) . '</span>';
		$parts = preg_split( '/(<[^>]*>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE );
		$skip  = false;
		foreach ( $parts as $i => $part ) {
			if ( '' === $part ) {
				continue;
			}
			if ( '<' === $part[0] ) {
				if ( preg_match( '#^<(script|style|textarea|title)\b#i', $part ) ) {
					$skip = true;
				} elseif ( preg_match( '#^</(script|style|textarea|title)\b#i', $part ) ) {
					$skip = false;
				}
				$parts[ $i ] = str_replace( '{nation}', esc_attr( $name ), $part );
			} elseif ( ! $skip ) {
				$parts[ $i ] = str_replace( '{nation}', $span, $part );
			}
		}
		return implode( '', $parts );
	}

	/**
	 * Accepted countries of the brokers used on this page, for country.js.
	 */
	public static function footer_data() {
		if ( ! self::$brokers || ! wp_script_is( 'fxt-core-country', 'enqueued' ) ) {
			return;
		}
		wp_add_inline_script( 'fxt-core-country', 'window.fxtCoreCases = ' . wp_json_encode( (object) self::$brokers ) . ';', 'before' );
	}
}
