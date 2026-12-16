<?php
/**
 * Schema-driven field engine: admin rendering, sanitization, REST schema and masking.
 *
 * @package FXT\Core
 */

namespace FXT\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Field engine. Stateless; every method takes a field definition from Schema.
 */
final class Fields {

	/** @var int Current repeater nesting level while rendering. */
	private static $depth = 0;

	/* ---------------------------------------------------------------------
	 * Options
	 * ------------------------------------------------------------------ */

	/**
	 * Resolve select options. The string "markets" maps to the market taxonomy.
	 *
	 * @param array $field Field definition.
	 * @return array value => label
	 */
	public static function options( array $field ) {
		if ( isset( $field['options'] ) && 'markets' === $field['options'] ) {
			$options = array();
			foreach ( Repository::markets() as $market ) {
				$options[ $market['code'] ] = $market['name'];
			}
			return $options;
		}
		return isset( $field['options'] ) ? (array) $field['options'] : array();
	}

	/* ---------------------------------------------------------------------
	 * Sanitization
	 * ------------------------------------------------------------------ */

	/**
	 * Sanitize a raw (unslashed) value according to its field definition.
	 *
	 * @param array $field Field definition.
	 * @param mixed $raw   Raw value from the request.
	 * @return mixed Clean value, or null when empty.
	 */
	public static function sanitize( array $field, $raw ) {
		switch ( $field['type'] ) {
			case 'text':
				$value = is_scalar( $raw ) ? sanitize_text_field( (string) $raw ) : '';
				if ( '' !== $value && ! empty( $field['mask'] ) ) {
					$value = self::mask( $value, $field['mask'] );
				}
				return '' === $value ? null : $value;

			case 'textarea':
				$value = is_scalar( $raw ) ? sanitize_textarea_field( str_replace( array( "\r\n", "\r" ), "\n", (string) $raw ) ) : '';
				if ( ! empty( $field['single_line'] ) ) {
					// One line of plain text (e.g. a meta description).
					$value = trim( preg_replace( '/\s+/u', ' ', $value ) );
				}
				return '' === $value ? null : $value;

			case 'richtext':
				$value = is_scalar( $raw ) ? self::clean_rich( (string) $raw, ! empty( $field['basic'] ) ) : '';
				return '' === trim( wp_strip_all_tags( $value ) ) ? null : $value;

			case 'html':
				$value = is_scalar( $raw ) ? self::clean_inline( (string) $raw ) : '';
				return '' === $value ? null : $value;

			case 'url':
				$value = is_scalar( $raw ) ? esc_url_raw( trim( (string) $raw ) ) : '';
				return '' === $value ? null : $value;

			case 'number':
				if ( ! is_scalar( $raw ) || '' === trim( (string) $raw ) || ! is_numeric( $raw ) ) {
					return null;
				}
				$value = (float) $raw;
				if ( isset( $field['min'] ) ) {
					$value = max( (float) $field['min'], $value );
				}
				if ( isset( $field['max'] ) ) {
					$value = min( (float) $field['max'], $value );
				}
				return ( isset( $field['step'] ) && 1.0 === (float) $field['step'] ) ? (int) round( $value ) : round( $value, isset( $field['precision'] ) ? (int) $field['precision'] : 2 );

			case 'date':
				$value = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				return preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : null;

			case 'datetime':
				if ( is_array( $raw ) ) {
					// 1.5.1: separate date and time inputs (time_optional fields).
					$date  = isset( $raw['date'] ) && is_scalar( $raw['date'] ) ? trim( (string) $raw['date'] ) : '';
					$time  = isset( $raw['time'] ) && is_scalar( $raw['time'] ) ? substr( trim( (string) $raw['time'] ), 0, 5 ) : '';
					$value = '' === $time ? $date : $date . 'T' . $time;
				} else {
					$value = is_scalar( $raw ) ? str_replace( ' ', 'T', trim( (string) $raw ) ) : '';
				}
				if ( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value ) ) {
					return $value;
				}
				// Date without a time: kept when the field allows it (shown as the date only).
				return ! empty( $field['time_optional'] ) && preg_match( '/^\d{4}-\d{2}-\d{2}$/', $value ) ? $value : null;

			case 'select':
				$options = self::options( $field );
				$value   = is_scalar( $raw ) ? (string) $raw : '';
				if ( array_key_exists( $value, $options ) ) {
					return '' === $value ? null : $value;
				}
				return isset( $field['default'] ) ? $field['default'] : null;

			case 'checkbox':
				return ! empty( $raw );

			case 'list':
				if ( is_array( $raw ) ) {
					$items = $raw;
				} else {
					$pattern = empty( $field['lines'] ) ? '/[,\r\n]+/' : '/[\r\n]+/';
					$items   = preg_split( $pattern, (string) $raw );
				}
				$items = array_values( array_filter( array_map( 'sanitize_text_field', array_map( 'trim', (array) $items ) ), 'strlen' ) );
				return $items ? $items : null;

			case 'post':
				$id   = absint( $raw );
				$type = isset( $field['post_type'] ) ? $field['post_type'] : 'post';
				return ( $id && get_post_type( $id ) === $type ) ? $id : null;

			case 'media':
				$id = absint( $raw );
				return ( $id && 'attachment' === get_post_type( $id ) ) ? $id : null;

			case 'gallery':
				$ids = array();
				foreach ( is_array( $raw ) ? $raw : preg_split( '/[\s,]+/', (string) $raw ) as $id ) {
					$id = absint( $id );
					if ( $id && 'attachment' === get_post_type( $id ) && ! in_array( $id, $ids, true ) ) {
						$ids[] = $id;
					}
				}
				return $ids ? $ids : null;

			case 'group':
				return self::sanitize_group( $field['fields'], is_array( $raw ) ? $raw : array() );

			case 'repeater':
				$rows = array();
				foreach ( is_array( $raw ) ? $raw : array() as $row ) {
					$clean = self::sanitize_group( $field['fields'], is_array( $row ) ? $row : array() );
					if ( null !== $clean ) {
						$rows[] = $clean;
					}
				}
				return $rows ? $rows : null;

			case 'account_fields':
				return Accounts::sanitize_fields( $raw );

			case 'account_rows':
				return Accounts::sanitize_rows( $raw );

			case 'account_display':
				return Accounts::sanitize_display( $raw );

			case 'country_checklist':
				$valid = array();
				foreach ( Repository::markets() as $market ) {
					$valid[ $market['code'] ] = true;
				}
				$codes = array();
				foreach ( is_array( $raw ) ? $raw : preg_split( '/[\s,]+/', (string) $raw ) as $code ) {
					$code = strtoupper( sanitize_key( (string) $code ) );
					if ( isset( $valid[ $code ] ) ) {
						$codes[ $code ] = $code;
					}
				}
				return $codes ? array_values( $codes ) : null;

			case 'sources':
				$map = array();
				$raw = is_array( $raw ) ? $raw : array();
				foreach ( array_keys( $field['rows'] ) as $row_key ) {
					if ( isset( $raw[ $row_key ] ) && is_array( $raw[ $row_key ] ) ) {
						$clean = self::sanitize_group( $field['fields'], $raw[ $row_key ] );
						if ( null !== $clean ) {
							$map[ $row_key ] = $clean;
						}
					}
				}
				return $map ? $map : null;

			case 'market_map':
				$map = array();
				$raw = is_array( $raw ) ? $raw : array();
				foreach ( Repository::markets() as $market ) {
					$code = $market['code'];
					if ( isset( $raw[ $code ] ) && is_array( $raw[ $code ] ) ) {
						$clean = self::sanitize_group( $field['fields'], $raw[ $code ] );
						if ( null !== $clean ) {
							$map[ $code ] = $clean;
						}
					}
				}
				return $map ? $map : null;
		}
		return null;
	}

	/**
	 * Inline HTML allowed in short editor texts: links, emphasis, line breaks
	 * and source labels.
	 *
	 * @return array wp_kses() allowed tags.
	 */
	public static function clean_inline( $html ) {
		// Drop script/style blocks with their contents, then keep the allowed inline tags.
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', (string) $html );
		return trim( wp_kses( $html, self::inline_html() ) );
	}

	/**
	 * Rich text (classic WordPress editor): paragraphs, line breaks, links,
	 * bold, italic, underline, lists, quotes, code and source labels.
	 *
	 * @param string $html  HTML.
	 * @param bool   $basic Paragraphs, links, bold and italic only.
	 * @return string
	 */
	public static function clean_rich( $html, $basic = false ) {
		$html = preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', (string) $html );
		if ( $basic ) {
			// Basic formatting only (e.g. a footnote): paragraphs, line breaks, links, bold, italic.
			$html = wp_kses( $html, array_merge( self::inline_html(), array( 'p' => array() ) ) );
			return trim( preg_replace( '#<p>(\s|&nbsp;)*</p>#i', '', $html ) );
		}
		$tags = array_merge(
			self::inline_html(),
			array(
				'p'          => array(),
				'u'          => array(),
				's'          => array(),
				'ul'         => array(),
				'ol'         => array(),
				'li'         => array(),
				'blockquote' => array(),
			)
		);
		return trim( wp_kses( $html, $tags ) );
	}

	/**
	 * Allowed inline HTML for short editable texts.
	 *
	 * @return array wp_kses() allowed tags.
	 */
	public static function inline_html() {
		$label = array( 'class' => true, 'data-kind' => true );
		return array(
			'a'      => array_merge( $label, array( 'href' => true, 'target' => true, 'rel' => true, 'title' => true ) ),
			'span'   => $label,
			'strong' => array(),
			'b'      => array(),
			'em'     => array(),
			'i'      => array(),
			'br'     => array(),
			'code'   => array(),
		);
	}

	/**
	 * Sanitize a set of sub-fields. Returns null when every value is empty.
	 *
	 * @param array $fields Sub-field definitions.
	 * @param array $raw    Raw values.
	 * @return array|null
	 */
	public static function sanitize_group( array $fields, array $raw ) {
		$clean     = array();
		$has_value = false;
		foreach ( $fields as $key => $field ) {
			$value         = self::sanitize( $field, isset( $raw[ $key ] ) ? $raw[ $key ] : null );
			$clean[ $key ] = $value;
			if ( null !== $value && false !== $value ) {
				$has_value = true;
			}
		}
		return $has_value ? $clean : null;
	}

	/**
	 * Mask sensitive identifiers. Already-masked values are left as they are.
	 *
	 *   digits: "MT5 12344821" -> "MT5 ****4821"  (tokens of 5+ characters keep the last 4)
	 *   name:   "Tran Nguyen"  -> "T*** N***"
	 *
	 * @param string $value Value to mask.
	 * @param string $mode  'digits' or 'name'.
	 * @return string
	 */
	public static function mask( $value, $mode ) {
		$tokens = preg_split( '/(\s+|-)/', $value, -1, PREG_SPLIT_DELIM_CAPTURE );
		foreach ( $tokens as $i => $token ) {
			if ( '' === trim( $token ) || '-' === $token || false !== strpos( $token, '*' ) ) {
				continue;
			}
			if ( 'name' === $mode ) {
				$tokens[ $i ] = mb_substr( $token, 0, 1 ) . '***';
			} elseif ( mb_strlen( $token ) >= 5 ) {
				$tokens[ $i ] = '****' . mb_substr( $token, -4 );
			}
		}
		return implode( '', $tokens );
	}

	/* ---------------------------------------------------------------------
	 * REST schema
	 * ------------------------------------------------------------------ */

	/**
	 * JSON schema for a field, used by register_*_meta( show_in_rest ).
	 *
	 * @param array $field Field definition.
	 * @return array
	 */
	public static function rest_schema( array $field ) {
		switch ( $field['type'] ) {
			case 'number':
				return array( 'type' => array( 'number', 'null' ) );
			case 'checkbox':
				return array( 'type' => 'boolean' );
			case 'post':
			case 'media':
				return array( 'type' => array( 'integer', 'null' ) );
			case 'list':
			case 'country_checklist':
				return array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'string' ) );
			case 'gallery':
				return array( 'type' => array( 'array', 'null' ), 'items' => array( 'type' => 'integer' ) );
			case 'group':
				return array( 'type' => array( 'object', 'null' ), 'properties' => self::rest_properties( $field['fields'] ) );
			case 'repeater':
				return array(
					'type'  => array( 'array', 'null' ),
					'items' => array( 'type' => 'object', 'properties' => self::rest_properties( $field['fields'] ) ),
				);
			case 'account_fields':
				return array(
					'type'  => array( 'array', 'null' ),
					'items' => array( 'type' => 'object', 'additionalProperties' => true ),
				);
			case 'account_rows':
				return array(
					'type'  => array( 'array', 'null' ),
					'items' => array( 'type' => 'object', 'additionalProperties' => true ),
				);
			case 'account_display':
				return array( 'type' => array( 'object', 'null' ), 'additionalProperties' => true );
			case 'sources':
				$rows = array();
				foreach ( array_keys( $field['rows'] ) as $row_key ) {
					$rows[ $row_key ] = array( 'type' => 'object', 'properties' => self::rest_properties( $field['fields'] ) );
				}
				return array( 'type' => array( 'object', 'null' ), 'properties' => $rows );
			case 'market_map':
				return array(
					'type'                 => array( 'object', 'null' ),
					'additionalProperties' => array( 'type' => 'object', 'properties' => self::rest_properties( $field['fields'] ) ),
				);
			default:
				return array( 'type' => array( 'string', 'null' ) );
		}
	}

	/**
	 * Schema properties for a set of sub-fields.
	 *
	 * @param array $fields Sub-fields.
	 * @return array
	 */
	private static function rest_properties( array $fields ) {
		$props = array();
		foreach ( $fields as $key => $field ) {
			$props[ $key ] = self::rest_schema( $field );
		}
		return $props;
	}

	/**
	 * The meta "type" WordPress expects for a field.
	 *
	 * @param array $field Field definition.
	 * @return string
	 */
	public static function meta_type( array $field ) {
		$map = array(
			'number'     => 'number',
			'checkbox'   => 'boolean',
			'post'       => 'integer',
			'media'      => 'integer',
			'list'       => 'array',
			'country_checklist' => 'array',
			'gallery'    => 'array',
			'repeater'   => 'array',
			'group'      => 'object',
			'market_map' => 'object',
			'sources'    => 'object',
			'account_fields'  => 'array',
			'account_rows'    => 'array',
			'account_display' => 'object',
		);
		return isset( $map[ $field['type'] ] ) ? $map[ $field['type'] ] : 'string';
	}

	/* ---------------------------------------------------------------------
	 * Admin rendering
	 * ------------------------------------------------------------------ */

	/**
	 * Render a labelled field row.
	 *
	 * @param array  $field Field definition.
	 * @param string $name  Input name (e.g. fxt_meta[fxt_score]).
	 * @param mixed  $value Current value.
	 * @param string $id    Unique DOM id.
	 */
	public static function render( array $field, $name, $value, $id ) {
		$type = $field['type'];
		if ( ! empty( $field['hide_empty'] ) && ( null === $value || '' === $value || array() === array_filter( (array) $value ) ) ) {
			return; // Nothing to show (e.g. no unassigned images left).
		}
		echo '<div class="fxt-field fxt-field--' . esc_attr( $type ) . '">';

		if ( in_array( $type, array( 'group', 'repeater', 'market_map', 'sources', 'country_checklist', 'gallery', 'richtext' ), true ) ) {
			echo '<p class="fxt-field__label">' . esc_html( $field['label'] ) . '</p>';
		} elseif ( 'checkbox' !== $type ) {
			echo '<label class="fxt-field__label" for="' . esc_attr( $id ) . '">' . esc_html( $field['label'] ) . '</label>';
		}

		self::render_control( $field, $name, $value, $id );

		if ( ! empty( $field['help'] ) ) {
			echo '<p class="description">' . esc_html( $field['help'] ) . '</p>';
		}
		echo '</div>';
	}

	/**
	 * Render the input itself.
	 *
	 * @param array  $field Field definition.
	 * @param string $name  Input name.
	 * @param mixed  $value Current value.
	 * @param string $id    DOM id.
	 */
	private static function render_control( array $field, $name, $value, $id ) {
		switch ( $field['type'] ) {
			case 'textarea':
			case 'html':
				$counter = isset( $field['counter'] ) && is_array( $field['counter'] ) ? $field['counter'] : null;
				printf(
					'<textarea class="widefat" rows="3" id="%s" name="%s"%s>%s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					$counter ? ' data-fxt-counter="' . esc_attr( (int) $counter[0] . ',' . (int) $counter[1] ) . '" aria-describedby="' . esc_attr( $id . '-count' ) . '"' : '',
					esc_textarea( (string) $value )
				);
				if ( $counter ) {
					$length = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value ) : strlen( (string) $value );
					/* translators: 1: number of characters, 2: lower bound, 3: upper bound */
					printf( '<p class="fxt-counter" id="%s" aria-live="polite">%s</p>', esc_attr( $id . '-count' ), esc_html( sprintf( __( '%1$d characters. Recommended: %2$d to %3$d.', 'fxt-core' ), $length, (int) $counter[0], (int) $counter[1] ) ) );
				}
				break;

			case 'richtext':
				// Classic WordPress editor (Visual / Text tabs); saved through the meta box form.
				wp_editor(
					(string) $value,
					preg_replace( '/[^a-z0-9_]/', '_', strtolower( $id ) ),
					array(
						'textarea_name' => $name,
						'textarea_rows' => isset( $field['rows'] ) ? (int) $field['rows'] : 8,
						'media_buttons' => false,
						'teeny'         => false,
						'tinymce'       => array(
							'toolbar1'      => ! empty( $field['basic'] ) ? 'bold,italic,link,unlink,removeformat,undo,redo' : 'bold,italic,underline,strikethrough,bullist,numlist,blockquote,link,unlink,removeformat,undo,redo',
							'toolbar2'      => '',
							'block_formats' => 'Paragraph=p',
							// Plain WordPress editor look, not the theme's block editor styles.
							'content_css'   => includes_url( 'css/dashicons.min.css' ) . ',' . includes_url( 'js/tinymce/skins/wordpress/wp-content.css' ),
						),
						'quicktags'     => array( 'buttons' => ! empty( $field['basic'] ) ? 'strong,em,link,close' : 'strong,em,link,ul,ol,li,block,code,close' ),
					)
				);
				break;

			case 'number':
				printf(
					'<input type="number" class="small-text" id="%s" name="%s" value="%s"%s%s step="%s">',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( null === $value ? '' : (string) $value ),
					isset( $field['min'] ) ? ' min="' . esc_attr( $field['min'] ) . '"' : '',
					isset( $field['max'] ) ? ' max="' . esc_attr( $field['max'] ) . '"' : '',
					esc_attr( isset( $field['step'] ) ? $field['step'] : 'any' )
				);
				break;

			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%s" name="%s" value="1"%s> %s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false ),
					esc_html( $field['label'] )
				);
				break;

			case 'select':
				printf( '<select id="%s" name="%s">', esc_attr( $id ), esc_attr( $name ) );
				foreach ( self::options( $field ) as $option => $label ) {
					printf( '<option value="%s"%s>%s</option>', esc_attr( $option ), selected( (string) $value, (string) $option, false ), esc_html( $label ) );
				}
				echo '</select>';
				break;

			case 'list':
				$items = is_array( $value ) ? $value : array();
				if ( ! empty( $field['lines'] ) ) {
					printf( '<textarea class="widefat" rows="3" id="%s" name="%s">%s</textarea>', esc_attr( $id ), esc_attr( $name ), esc_textarea( implode( "\n", $items ) ) );
				} else {
					printf( '<input type="text" class="widefat" id="%s" name="%s" value="%s">', esc_attr( $id ), esc_attr( $name ), esc_attr( implode( ', ', $items ) ) );
				}
				break;

			case 'post':
				$posts = get_posts(
					array(
						'post_type'      => $field['post_type'],
						'posts_per_page' => 200,
						'orderby'        => 'title',
						'order'          => 'ASC',
						'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
					)
				);
				printf( '<select id="%s" name="%s"><option value="">%s</option>', esc_attr( $id ), esc_attr( $name ), esc_html__( 'Select', 'fxt-core' ) );
				foreach ( $posts as $post ) {
					printf( '<option value="%d"%s>%s</option>', (int) $post->ID, selected( (int) $value, (int) $post->ID, false ), esc_html( get_the_title( $post ) ) );
				}
				echo '</select>';
				break;

			case 'media':
				$src = $value ? wp_get_attachment_image_url( (int) $value, 'thumbnail' ) : '';
				printf(
					'<div class="fxt-media" data-fxt-media><img src="%s" alt="" class="fxt-media__preview"%s><input type="hidden" id="%s" name="%s" value="%s"><button type="button" class="button" data-fxt-media-select>%s</button> <button type="button" class="button-link" data-fxt-media-clear>%s</button></div>',
					esc_url( $src ? $src : '' ),
					$src ? '' : ' hidden',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ? (string) (int) $value : '' ),
					esc_html__( 'Choose image', 'fxt-core' ),
					esc_html__( 'Remove', 'fxt-core' )
				);
				break;

			case 'gallery':
				$ids = array_filter( array_map( 'absint', is_array( $value ) ? $value : array() ) );
				printf( '<div class="fxt-gallery%s" data-fxt-gallery data-name="%s">', ! empty( $field['assign'] ) ? ' fxt-gallery--unassigned' : '', esc_attr( $name . '[]' ) );
				// Empty marker: removing every image saves an empty gallery.
				printf( '<input type="hidden" name="%s" value="">', esc_attr( $name . '[]' ) );
				echo '<ul class="fxt-gallery__items" data-fxt-gallery-items>';
				foreach ( $ids as $att ) {
					$src = wp_get_attachment_image_url( $att, 'thumbnail' );
					if ( ! $src ) {
						continue;
					}
					echo self::gallery_item( (int) $att, $src, $name . '[]', ! empty( $field['assign'] ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in gallery_item().
				}
				echo '</ul>';
				printf( '<button type="button" class="button" id="%s" data-fxt-gallery-add>%s</button>', esc_attr( $id ), esc_html__( 'Add images', 'fxt-core' ) );
				echo '</div>';
				break;

			case 'group':
				echo '<div class="fxt-group">';
				foreach ( $field['fields'] as $key => $sub ) {
					self::render( $sub, $name . '[' . $key . ']', isset( $value[ $key ] ) ? $value[ $key ] : null, $id . '-' . $key );
				}
				echo '</div>';
				break;

			case 'repeater':
				self::render_repeater( $field, $name, is_array( $value ) ? $value : array(), $id );
				break;

			case 'market_map':
				self::render_market_map( $field, $name, is_array( $value ) ? $value : array(), $id );
				break;

			case 'sources':
				self::render_sources( $field, $name, is_array( $value ) ? $value : array(), $id );
				break;

			case 'country_checklist':
				self::render_country_checklist( $name, is_array( $value ) ? $value : array(), $id );
				break;

			case 'url':
			case 'date':
			case 'datetime':
				if ( ! empty( $field['time_optional'] ) ) {
					// 1.5.1: date and time in two inputs; the time may stay empty.
					$parts = explode( 'T', (string) $value, 2 );
					printf(
						'<span class="fxt-datetime"><input type="date" id="%1$s" name="%2$s[date]" value="%3$s" aria-label="%4$s"> <input type="time" name="%2$s[time]" value="%5$s" aria-label="%6$s"></span>',
						esc_attr( $id ),
						esc_attr( $name ),
						esc_attr( preg_match( '/^\d{4}-\d{2}-\d{2}$/', $parts[0] ) ? $parts[0] : '' ),
						esc_attr__( 'Date', 'fxt-core' ),
						esc_attr( isset( $parts[1] ) ? substr( $parts[1], 0, 5 ) : '' ),
						esc_attr__( 'Time (optional)', 'fxt-core' )
					);
					break;
				}
				// Fall through: one datetime-local input.
			case 'text':
			default:
				$input = array(
					'url'      => 'url',
					'date'     => 'date',
					'datetime' => 'datetime-local',
				);
				$counter = isset( $field['counter'] ) && is_array( $field['counter'] ) ? $field['counter'] : null;
				printf(
					'<input type="%s" class="widefat" id="%s" name="%s" value="%s"%s>',
					esc_attr( isset( $input[ $field['type'] ] ) ? $input[ $field['type'] ] : 'text' ),
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					$counter ? ' data-fxt-counter="' . esc_attr( (int) $counter[0] . ',' . (int) $counter[1] ) . '" aria-describedby="' . esc_attr( $id . '-count' ) . '"' : ''
				);
				if ( $counter ) {
					$length = function_exists( 'mb_strlen' ) ? mb_strlen( (string) $value ) : strlen( (string) $value );
					/* translators: 1: number of characters, 2: lower bound, 3: upper bound */
					printf( '<p class="fxt-counter" id="%s" aria-live="polite">%s</p>', esc_attr( $id . '-count' ), esc_html( sprintf( __( '%1$d characters. Recommended: %2$d to %3$d.', 'fxt-core' ), $length, (int) $counter[0], (int) $counter[1] ) ) );
				}
		}
	}

	/**
	 * Every country (A to Z) as a checkbox, with a search box, a live count
	 * and select all / clear; admin.js handles the filtering.
	 *
	 * @param string $name  Input name.
	 * @param array  $value Selected ISO codes.
	 * @param string $id    DOM id.
	 */
	private static function render_country_checklist( $name, array $value, $id ) {
		$selected = array_flip( array_map( 'strtoupper', $value ) );
		echo '<div class="fxt-checklist" data-fxt-checklist>';
		echo '<p class="fxt-checklist__tools">';
		printf( '<label class="screen-reader-text" for="%1$s-search">%2$s</label><input type="search" id="%1$s-search" class="regular-text" placeholder="%2$s" data-fxt-checklist-search autocomplete="off">', esc_attr( $id ), esc_attr__( 'Search countries', 'fxt-core' ) );
		printf( ' <button type="button" class="button" data-fxt-checklist-all>%s</button>', esc_html__( 'Select all shown', 'fxt-core' ) );
		printf( ' <button type="button" class="button" data-fxt-checklist-none>%s</button>', esc_html__( 'Clear shown', 'fxt-core' ) );
		printf( ' <label><input type="checkbox" data-fxt-checklist-only> %s</label>', esc_html__( 'Show selected only', 'fxt-core' ) );
		/* translators: %s: number of selected countries */
		printf(
			' <span class="fxt-checklist__count" data-fxt-checklist-count data-one="%s" data-many="%s" aria-live="polite">%s</span>',
			/* translators: %s: number of selected countries (singular) */
			esc_attr__( '%s country selected', 'fxt-core' ),
			/* translators: %s: number of selected countries (plural) */
			esc_attr__( '%s countries selected', 'fxt-core' ),
			/* translators: %s: number of selected countries */
			esc_html( sprintf( _n( '%s country selected', '%s countries selected', count( $selected ), 'fxt-core' ), number_format_i18n( count( $selected ) ) ) )
		);
		echo '</p>';
		// An empty marker so an empty selection is still submitted (and saved as empty).
		printf( '<input type="hidden" name="%s[]" value="">', esc_attr( $name ) );
		echo '<ul class="fxt-checklist__list">';
		foreach ( Repository::markets() as $market ) {
			printf(
				'<li data-name="%4$s"><label><input type="checkbox" name="%1$s[]" value="%2$s"%3$s> %5$s <span class="fxt-checklist__code">%2$s</span></label></li>',
				esc_attr( $name ),
				esc_attr( $market['code'] ),
				isset( $selected[ $market['code'] ] ) ? ' checked' : '',
				esc_attr( strtolower( remove_accents( $market['name'] ) . ' ' . $market['code'] ) ),
				esc_html( $market['name'] )
			);
		}
		echo '</ul></div>';
	}

	/**
	 * Source classification table: one row per fact, columns = sub-fields.
	 *
	 * @param array  $field Field definition (rows + fields).
	 * @param string $name  Input name.
	 * @param array  $value Saved map row key => values.
	 * @param string $id    DOM id.
	 */
	private static function render_sources( array $field, $name, array $value, $id ) {
		echo '<table class="widefat striped fxt-sources"><thead><tr><th scope="col">' . esc_html__( 'Fact', 'fxt-core' ) . '</th>';
		foreach ( $field['fields'] as $sub ) {
			echo '<th scope="col">' . esc_html( $sub['label'] ) . '</th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $field['rows'] as $row_key => $row_label ) {
			$row = isset( $value[ $row_key ] ) && is_array( $value[ $row_key ] ) ? $value[ $row_key ] : array();
			echo '<tr><th scope="row">' . esc_html( $row_label ) . '</th>';
			foreach ( $field['fields'] as $key => $sub ) {
				$sub_id = $id . '-' . $row_key . '-' . $key;
				echo '<td><label class="screen-reader-text" for="' . esc_attr( $sub_id ) . '">' . esc_html( $row_label . ': ' . $sub['label'] ) . '</label>';
				self::render_control( $sub, $name . '[' . $row_key . '][' . $key . ']', isset( $row[ $key ] ) ? $row[ $key ] : null, $sub_id );
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * Per-country conditions: only countries with data are listed (the full
	 * country list has ~250 entries); "Add country" appends a row.
	 *
	 * @param array  $field Field definition.
	 * @param string $name  Input name.
	 * @param array  $value Saved map code => row.
	 * @param string $id    DOM id.
	 */
	private static function render_market_map( array $field, $name, array $value, $id ) {
		$markets = Repository::markets();
		if ( ! $markets ) {
			echo '<p class="description">' . esc_html__( 'Add countries under Broker Reviews > Countries first.', 'fxt-core' ) . '</p>';
			return;
		}
		echo '<div class="fxt-market-map" data-fxt-market-map>';
		echo '<div data-fxt-market-rows>';
		foreach ( $markets as $market ) {
			if ( isset( $value[ $market['code'] ] ) ) {
				self::render_market_row( $field, $name, $market['code'], $market['name'], $value[ $market['code'] ], $id );
			}
		}
		echo '</div><template data-fxt-market-template>';
		self::render_market_row( $field, $name, '__CODE__', '__NAME__', array(), $id, true );
		echo '</template>';
		echo '<p class="fxt-market-add"><label class="screen-reader-text" for="' . esc_attr( $id ) . '-add">' . esc_html__( 'Country to add', 'fxt-core' ) . '</label>';
		echo '<select id="' . esc_attr( $id ) . '-add" data-fxt-market-select><option value="">' . esc_html__( 'Choose a country…', 'fxt-core' ) . '</option>';
		foreach ( $markets as $market ) {
			printf(
				'<option value="%1$s" data-name="%2$s"%3$s>%2$s (%1$s)</option>',
				esc_attr( $market['code'] ),
				esc_attr( $market['name'] ),
				isset( $value[ $market['code'] ] ) ? ' disabled' : ''
			);
		}
		echo '</select> <button type="button" class="button" data-fxt-market-add>' . esc_html__( 'Add country', 'fxt-core' ) . '</button></p>';
		echo '</div>';
	}

	/**
	 * One country row of the market map.
	 *
	 * @param array  $field    Field definition.
	 * @param string $name     Input name.
	 * @param string $code     ISO code (or placeholder).
	 * @param string $country  Country name (or placeholder).
	 * @param array  $row      Saved values.
	 * @param string $id       DOM id.
	 * @param bool   $open     Render expanded.
	 */
	private static function render_market_row( array $field, $name, $code, $country, array $row, $id, $open = false ) {
		// Summary = deposit test status (availability lives in "Accepting residents").
		$avail = isset( $row['deposit'] ) ? (string) $row['deposit'] : '';
		$label = Schema::test_status();
		/* translators: %s: test status */
		$label = array_map( static function ( $l ) { return sprintf( __( 'Deposit tests: %s', 'fxt-core' ), $l ); }, $label );
		printf(
			'<details class="fxt-market" data-fxt-market="%1$s"%5$s><summary><strong>%1$s</strong> %2$s <span class="fxt-market__state">%3$s</span></summary><div class="fxt-group">',
			esc_attr( $code ),
			esc_html( $country ),
			esc_html( isset( $label[ $avail ] ) ? $label[ $avail ] : '' ),
			'',
			$open ? ' open' : ''
		);
		foreach ( $field['fields'] as $key => $sub ) {
			self::render( $sub, $name . '[' . $code . '][' . $key . ']', isset( $row[ $key ] ) ? $row[ $key ] : null, $id . '-' . strtolower( $code ) . '-' . $key );
		}
		printf( '</div><p class="fxt-market__actions"><button type="button" class="button-link button-link-delete" data-fxt-market-remove>%s</button></p></details>', esc_html__( 'Remove this country', 'fxt-core' ) );
	}

	/**
	 * One image of a gallery field: thumbnail, hidden ID, replace, move, remove.
	 *
	 * @param int    $att  Attachment ID.
	 * @param string $src  Thumbnail URL.
	 * @param string $name Input name (with []).
	 * @return string HTML.
	 */
	public static function gallery_item( $att, $src, $name, $assign = false ) {
		// "Assign to" (1.4.8): admin.js fills the list with the instruments of the same session.
		$select = $assign ? '<label class="fxt-gallery__assign"><span class="screen-reader-text">' . esc_html__( 'Assign this image to an instrument', 'fxt-core' ) . '</span><select data-fxt-gallery-assign><option value="">' . esc_html__( 'Assign to…', 'fxt-core' ) . '</option></select></label>' : '';
		return sprintf(
			'<li class="fxt-gallery__item" data-id="%1$d"><img src="%2$s" alt=""><input type="hidden" name="%3$s" value="%1$d">%8$s<span class="fxt-gallery__tools"><button type="button" class="button-link" data-fxt-gallery-prev aria-label="%5$s">&larr;</button><button type="button" class="button-link" data-fxt-gallery-next aria-label="%6$s">&rarr;</button><button type="button" class="button-link" data-fxt-gallery-replace>%7$s</button><button type="button" class="button-link button-link-delete" data-fxt-gallery-remove>%4$s</button></span></li>',
			(int) $att,
			esc_url( $src ),
			esc_attr( $name ),
			esc_html__( 'Remove', 'fxt-core' ),
			esc_attr__( 'Move earlier', 'fxt-core' ),
			esc_attr__( 'Move later', 'fxt-core' ),
			esc_html__( 'Replace', 'fxt-core' ),
			$select
		);
	}

	/**
	 * Repeater: existing rows + a <template> row; admin.js adds/removes/reorders.
	 *
	 * @param array  $field Field definition.
	 * @param string $name  Input name.
	 * @param array  $rows  Existing rows.
	 * @param string $id    DOM id.
	 */
	private static function render_repeater( array $field, $name, array $rows, $id ) {
		// Nested repeaters (1.4.5) need their own index placeholder per level, so
		// adding an inner row never reuses the outer row's placeholder.
		$placeholder = 0 === self::$depth ? '__INDEX__' : '__INDEX' . self::$depth . '__';
		++self::$depth;
		printf( '<div class="fxt-repeater fxt-repeater--depth-%d" data-fxt-repeater>', (int) self::$depth );
		echo '<div class="fxt-repeater__rows" data-fxt-rows>';
		foreach ( array_values( $rows ) as $index => $row ) {
			self::render_repeater_row( $field, $name, is_array( $row ) ? $row : array(), $id, (string) $index );
		}
		printf( '</div><template data-fxt-template data-fxt-placeholder="%s">', esc_attr( $placeholder ) );
		self::render_repeater_row( $field, $name, array(), $id, $placeholder );
		echo '</template>';
		printf( '<button type="button" class="button" data-fxt-add>%s</button>', esc_html( isset( $field['add_label'] ) ? $field['add_label'] : __( 'Add row', 'fxt-core' ) ) );
		echo '</div>';
		--self::$depth;
	}

	/**
	 * One repeater row.
	 *
	 * @param array  $field Field definition.
	 * @param string $name  Input name.
	 * @param array  $row   Row values.
	 * @param string $id    DOM id.
	 * @param string $index Row index or placeholder.
	 */
	private static function render_repeater_row( array $field, $name, array $row, $id, $index ) {
		echo '<div class="fxt-repeater__row" data-fxt-row>';
		if ( ! empty( $field['item'] ) ) {
			echo '<p class="fxt-repeater__item">' . esc_html( $field['item'] ) . '</p>';
		}
		echo '<div class="fxt-group">';
		foreach ( $field['fields'] as $key => $sub ) {
			self::render( $sub, $name . '[' . $index . '][' . $key . ']', isset( $row[ $key ] ) ? $row[ $key ] : null, $id . '-' . $index . '-' . $key );
		}
		echo '</div><div class="fxt-repeater__actions">';
		printf( '<button type="button" class="button-link" data-fxt-up>%s</button>', esc_html__( 'Move up', 'fxt-core' ) );
		printf( '<button type="button" class="button-link" data-fxt-down>%s</button>', esc_html__( 'Move down', 'fxt-core' ) );
		printf( '<button type="button" class="button-link button-link-delete" data-fxt-remove>%s</button>', esc_html__( 'Remove', 'fxt-core' ) );
		echo '</div></div>';
	}
}
