<?php
/**
 * Public template API. Themes call these functions; they never touch meta keys directly.
 * Every function returns escaped HTML (or plain data) and is safe to echo.
 *
 * @package FXT\Core
 */

defined( 'ABSPATH' ) || exit;

use FXT\Core\Repository;
use FXT\Core\Schema;

/* -------------------------------------------------------------------------
 * Views
 * ---------------------------------------------------------------------- */

/**
 * Render a view. A theme can override any view by adding fxt-core/{view}.php.
 *
 * @param string $view View name, e.g. "broker/regulation".
 * @param array  $args Variables available to the view as $args.
 */
function fxt_core_view( $view, array $args = array() ) {
	$view  = trim( preg_replace( '#[^a-z0-9/_-]#', '', strtolower( $view ) ), '/' );
	$theme = locate_template( 'fxt-core/' . $view . '.php' );
	$file  = $theme ? $theme : FXT_CORE_DIR . 'views/' . $view . '.php';
	if ( is_readable( $file ) ) {
		( static function () use ( $file, $args ) {
			include $file;
		} )();
	}
}

/**
 * Render a view to a string.
 *
 * @param string $view View name.
 * @param array  $args View variables.
 * @return string
 */
function fxt_core_get_view( $view, array $args = array() ) {
	ob_start();
	fxt_core_view( $view, $args );
	return (string) ob_get_clean();
}

/* -------------------------------------------------------------------------
 * Data access shortcuts
 * ---------------------------------------------------------------------- */

/**
 * Normalized broker for a post (defaults to the current post).
 *
 * @param int|WP_Post|null $post Post.
 * @return array|null
 */
function fxt_core_broker( $post = null ) {
	return Repository::broker( $post ? $post : get_post() );
}

/**
 * The broker of the review being rendered (page, block preview or REST
 * refresh), or null outside a broker review.
 *
 * @return array|null
 */
function fxt_core_review_broker() {
	$post = get_post();
	if ( ! $post || FXT\Core\Content_Types::BROKER !== $post->post_type ) {
		// Block editor preview requests pass the post being edited.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only preview context.
		$id   = isset( $_GET['post_id'] ) ? absint( $_GET['post_id'] ) : 0;
		$post = $id ? get_post( $id ) : null;
		if ( ! $post || FXT\Core\Content_Types::BROKER !== $post->post_type ) {
			return null;
		}
	}
	return Repository::broker( $post );
}

/**
 * Author profile.
 *
 * @param int $user_id User ID.
 * @return array|null
 */
function fxt_core_author( $user_id ) {
	return Repository::author( $user_id );
}

/**
 * The visitor's market (ISO code).
 *
 * @return string
 */
function fxt_core_current_market() {
	return Repository::current_market();
}

/**
 * Market record by code.
 *
 * @param string $code ISO code.
 * @return array|null
 */
function fxt_core_market( $code ) {
	return Repository::market( $code );
}

/**
 * Setting value.
 *
 * @param string $key Setting key.
 * @return mixed
 */
function fxt_core_setting( $key ) {
	return Repository::setting( $key );
}

/**
 * URL of a key page (directory, compare, evidence, methodology).
 *
 * @param string $key Page key.
 * @return string
 */
function fxt_core_page_url( $key ) {
	return Repository::page_url( $key );
}

/**
 * Label of the affiliate button: the admin label with {broker} replaced by
 * the Broker name, or "Visit {Broker name}".
 *
 * @param array $broker Normalized broker.
 * @return string
 */
function fxt_core_cta_label( array $broker ) {
	$label = trim( (string) $broker['cta_label'] );
	if ( '' === $label ) {
		/* translators: %s: broker name */
		return sprintf( __( 'Visit %s', 'fxt-core' ), $broker['name'] );
	}
	return str_replace( '{broker}', $broker['name'], $label );
}

/**
 * Comparison URL for a set of brokers.
 *
 * @param string[] $slugs Broker slugs.
 * @param bool     $all   Compare every broker.
 * @return string
 */
function fxt_core_compare_url( array $slugs, $all = false ) {
	$base = fxt_core_page_url( 'compare' );
	if ( ! $base ) {
		return '';
	}
	$args = array();
	if ( $slugs ) {
		$args['brokers'] = implode( ',', array_map( 'sanitize_title', $slugs ) );
	}
	if ( $all ) {
		$args['all'] = 1;
	}
	return add_query_arg( $args, $base );
}

/* -------------------------------------------------------------------------
 * Formatting
 * ---------------------------------------------------------------------- */

/**
 * "2026-09-12" -> "12 Sep 2026" (format filterable). Returns plain text: escape on output.
 *
 * @param string $ymd Date.
 * @return string
 */
function fxt_core_date( $ymd ) {
	if ( ! $ymd ) {
		return __( 'TBD', 'fxt-core' );
	}
	$timestamp = strtotime( $ymd . ' 12:00:00' );
	return $timestamp ? date_i18n( apply_filters( 'fxt_core_date_format', 'd M Y' ), $timestamp ) : (string) $ymd;
}

/**
 * "2026-09-12T09:14" -> "12 Sep 2026, 09:14".
 *
 * @param string $iso Date time.
 * @return string
 */
function fxt_core_datetime( $iso ) {
	if ( ! $iso ) {
		return __( 'TBD', 'fxt-core' );
	}
	// 1.5.1: a date saved without a time shows the date only.
	if ( ! preg_match( '/T\d{2}:\d{2}/', (string) $iso ) ) {
		return fxt_core_date( substr( $iso, 0, 10 ) );
	}
	return fxt_core_date( substr( $iso, 0, 10 ) ) . ', ' . substr( $iso, 11, 5 );
}

/**
 * Minimum deposit label.
 *
 * @param array $broker Normalized broker.
 * @return string
 */
function fxt_core_min_deposit( array $broker ) {
	return null === $broker['min_deposit'] ? __( 'TBD', 'fxt-core' ) : '$' . number_format_i18n( $broker['min_deposit'] );
}

/**
 * Score label ("4.5" or "Score pending").
 *
 * @param array $broker Normalized broker.
 * @return string
 */
function fxt_core_score_label( array $broker ) {
	return fxt_core_score_is_pending( $broker ) ? fxt_core_score_pending_text() : number_format_i18n( $broker['score'], 1 );
}

/**
 * Score status. A broker's score is "pending" until every score category has
 * a value (or an override is set); the stored data is not changed by this.
 *
 * @param array $broker Normalized broker.
 * @return bool
 */
function fxt_core_score_is_pending( array $broker ) {
	return null === $broker['score'];
}

/**
 * "4 methods tested": distinct deposit/withdrawal methods with completed,
 * published tests (see Repository::test_stats() for the methodology).
 *
 * @param array $broker Normalized broker.
 * @return string
 */
function fxt_core_methods_tested_text( array $broker ) {
	$count = Repository::methods_tested( $broker );
	/* translators: %d: number of payment methods */
	return sprintf( _n( '%d method tested', '%d methods tested', $count, 'fxt-core' ), $count );
}

/**
 * Fill an admin-edited text with placeholders. The text is escaped first,
 * so editors cannot inject markup; placeholder values are HTML prepared by
 * the caller (already escaped). Unknown {braces} stay as typed.
 *
 * @param string $text Plain text from settings or meta.
 * @param array  $html Placeholder name => safe HTML.
 * @return string HTML.
 */
function fxt_core_fill( $text, array $html ) {
	$map = array();
	foreach ( $html as $name => $value ) {
		$map[ '{' . $name . '}' ] = $value;
	}
	return strtr( esc_html( wp_strip_all_tags( (string) $text ) ), $map );
}

/**
 * Placeholder values for country context texts and verdicts.
 *
 * @param array  $broker Normalized broker.
 * @param string $code   ISO code.
 * @return array name => safe HTML.
 */
function fxt_core_context_vars( array $broker, $code ) {
	$market = Repository::market( $code );
	$entity = Repository::entity( $broker, $code );
	return array(
		'broker'       => esc_html( $broker['name'] ),
		'country'      => esc_html( $market ? $market['name'] : $code ),
		'entity'       => '<strong>' . fxt_core_text( $entity['name'] ) . '</strong>',
		'regulator'    => '<strong>' . fxt_core_text( $entity['regulator'] ) . '</strong>' . ( '' !== (string) $entity['regulator'] ? ' ' . fxt_core_source_tag( Repository::entity_source( $broker, $code ) ) : '' ),
		'jurisdiction' => esc_html( $entity['jurisdiction'] ? $entity['jurisdiction'] : __( 'TBD', 'fxt-core' ) ),
	);
}

/**
 * "Source: Tested" line above a data table.
 *
 * @param array $state Result of Repository::source() and friends.
 * @return string HTML.
 */
function fxt_core_source_line( array $state ) {
	$inner = fxt_core_source_inner( $state );
	return '' === $inner ? '' : '<p class="data-source">' . $inner . '</p>';
}

/**
 * Display options of source labels: Settings > Source labels, overridden by
 * the block being rendered (Broker data block > Source label display).
 *
 * @param array|null $override Set (array) or clear (false) the block override; null reads.
 * @return array { show: bool, prefix: string, note: string, name: string }
 */
function fxt_core_source_display( $override = null ) {
	static $block = array();
	if ( false === $override ) {
		$block = array();
	} elseif ( is_array( $override ) ) {
		$block = $override;
	}
	$out = array_merge( Repository::source_display(), array( 'name' => '' ) );
	if ( isset( $block['visibility'] ) && in_array( $block['visibility'], array( 'show', 'hide' ), true ) ) {
		$out['show'] = 'show' === $block['visibility'];
	}
	foreach ( array( 'prefix', 'note', 'name' ) as $key ) {
		if ( isset( $block[ $key ] ) && '' !== trim( (string) $block[ $key ] ) ) {
			$out[ $key ] = trim( wp_strip_all_tags( (string) $block[ $key ] ) );
		}
	}
	return $out;
}

/**
 * Section-wide source with the block's custom name (if any) as its text.
 *
 * @param array $state See Repository::resolve_source().
 * @return array
 */
function fxt_core_source_named( array $state ) {
	$name = fxt_core_source_display()['name'];
	if ( '' !== $name ) {
		$state['label'] = $name;
	}
	return $state;
}

/**
 * "Source: [label] note" (text before, label, note after) or '' when source
 * labels are hidden. A custom name changes the label text only; the kind,
 * its class and the link stay.
 *
 * @param array $state See Repository::resolve_source().
 * @return string HTML.
 */
function fxt_core_source_inner( array $state ) {
	$display = fxt_core_source_display();
	if ( ! $display['show'] ) {
		return '';
	}
	$state = fxt_core_source_named( $state );
	return ( '' !== $display['prefix'] ? esc_html( $display['prefix'] ) . ' ' : '' )
		. fxt_core_source_tag( $state )
		. ( '' !== $display['note'] ? ' <span class="data-source__note">' . esc_html( $display['note'] ) . '</span>' : '' );
}

/**
 * Where the source label of a data table goes (block "Broker data" >
 * Source label position): above, below, rows (in every row) or after
 * (a full-width row after row N).
 *
 * @param array  $args    View args (source_position, source_after).
 * @param string $default Section default.
 * @return array { position: string, after: int }
 */
function fxt_core_source_position( array $args, $default = 'above' ) {
	$position = isset( $args['source_position'] ) ? (string) $args['source_position'] : '';
	$position = in_array( $position, array( 'above', 'below', 'rows', 'after' ), true ) ? $position : $default;
	return array(
		'position' => $position,
		'after'    => isset( $args['source_after'] ) ? max( 0, (int) $args['source_after'] ) : 1,
	);
}

/**
 * Full-width table row holding a source label (between two data rows).
 *
 * @param array $state   See Repository::resolve_source().
 * @param int   $colspan Number of columns.
 * @return string HTML.
 */
function fxt_core_source_row( array $state, $colspan ) {
	$inner = fxt_core_source_inner( $state );
	return '' === $inner ? '' : '<tr class="data-table__source-row"><td colspan="' . (int) $colspan . '"><span class="data-source">' . $inner . '</span></td></tr>';
}

/**
 * Content under the author line of a post, page, review or evidence record:
 * the page's own content, the default from Settings, or nothing.
 *
 * @param int|WP_Post|null $post Post.
 * @return string HTML (limited inline HTML, already filtered).
 */
function fxt_core_byline_note( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || ! in_array( $post->post_type, Schema::byline_types(), true ) ) {
		return '';
	}
	$mode = (string) get_post_meta( $post->ID, 'fxt_byline_note_mode', true );
	if ( 'hide' === $mode ) {
		return '';
	}
	if ( 'custom' === $mode ) {
		$text = (string) get_post_meta( $post->ID, 'fxt_byline_note', true );
	} else {
		$defaults = Repository::setting( 'byline_note' );
		$switch   = array(
			FXT\Core\Content_Types::BROKER   => 'reviews',
			FXT\Core\Content_Types::EVIDENCE => 'evidence',
			'post'                            => 'posts',
			'page'                            => 'pages',
			FXT\Core\Content_Types::BROKER_POST => 'posts',
		);
		$key  = $switch[ $post->post_type ];
		$text = ! empty( $defaults[ $key ] ) && isset( $defaults['text'] ) ? (string) $defaults['text'] : '';
	}
	$text = FXT\Core\Fields::clean_inline( $text );
	if ( '' === $text ) {
		return '';
	}
	return '<div class="byline-note">' . wpautop( fxt_core_label_markup( $text ) ) . '</div>';
}

/**
 * Turn editor source labels into their final markup: a label without a link
 * becomes a <span>; external links opened in a new tab get rel="noopener".
 * Shared by post content (render_block) and short admin texts.
 *
 * @param string $html HTML.
 * @return string
 */
function fxt_core_label_markup( $html ) {
	if ( false === strpos( $html, 'fxt-source-label' ) ) {
		return $html;
	}
	return preg_replace_callback(
		'#<a\b([^>]*\bclass="[^"]*\bfxt-source-label\b[^"]*"[^>]*)>(.*?)</a>#is',
		static function ( $m ) {
			$attrs = $m[1];
			$kind  = preg_match( '/\bdata-kind="([a-z]+)"/', $attrs, $k ) ? $k[1] : 'stated';
			$kinds = Schema::label_kinds() + array( 'custom' => '' ); // 1.4.8: custom source type.
			$kind  = isset( $kinds[ $kind ] ) ? $kind : 'stated';
			$class = 'source-tag source-tag--' . ( 'unverified' === $kind ? 'none' : $kind ) . ' fxt-source-label';
			$href  = preg_match( '/\bhref="([^"]*)"/', $attrs, $h ) ? html_entity_decode( $h[1] ) : '';
			if ( '' === trim( $href ) ) {
				return '<span class="' . esc_attr( $class ) . '" data-kind="' . esc_attr( $kind ) . '">' . $m[2] . '</span>';
			}
			$blank = (bool) preg_match( '/\btarget="_blank"/', $attrs );
			return '<a class="' . esc_attr( $class ) . '" data-kind="' . esc_attr( $kind ) . '" href="' . esc_url( $href ) . '"' . ( $blank ? ' target="_blank" rel="noopener noreferrer"' : '' ) . '>' . $m[2] . '</a>';
		},
		$html
	);
}

/**
 * Result heading of the Broker Reviews page, e.g. "6 forex brokers reviewed".
 * Uses the singular text for exactly one broker.
 *
 * @param int $count Number of brokers matching the active filters.
 * @return string Plain text.
 */
function fxt_core_directory_heading( $count ) {
	return Repository::ui_text( 1 === (int) $count ? 'results_heading_one' : 'results_heading', array( 'count' => number_format_i18n( (int) $count ) ) );
}

/**
 * Text shown instead of a number while the score is pending.
 *
 * @return string
 */
function fxt_core_score_pending_text() {
	return __( 'Score pending', 'fxt-core' );
}

/**
 * Compact source label for one fact: Tested, Verified at source,
 * Broker-stated, or a neutral state when it is not classified (or marked
 * Tested without published evidence). A reference URL turns the label into
 * a link; the check date is added for screen readers and as a tooltip.
 *
 * @param array $state Result of Repository::source() and friends.
 * @return string HTML.
 */
function fxt_core_source_tag( array $state ) {
	if ( ! fxt_core_source_display()['show'] ) {
		return '';
	}
	$source = '' === $state['source'] ? 'none' : $state['source'];
	$date   = $state['checked'] ? fxt_core_date( $state['checked'] ) : '';
	/* translators: %s: date */
	$title  = $date ? sprintf( __( 'Checked %s', 'fxt-core' ), $date ) : '';
	$inner  = esc_html( $state['label'] ) . ( $title ? '<span class="u-visually-hidden">, ' . esc_html( $title ) . '</span>' : '' );
	$attrs  = ' class="source-tag source-tag--' . esc_attr( $source ) . '"' . ( $title ? ' title="' . esc_attr( $title ) . '"' : '' );
	if ( in_array( $source, array( 'verified', 'tested' ), true ) && preg_match( '#^https?://#i', $state['ref'] ) ) {
		return '<a' . $attrs . ' href="' . esc_url( $state['ref'] ) . '" rel="nofollow noopener" target="_blank">' . $inner . '<span class="u-visually-hidden"> ' . esc_html__( '(opens the source in a new tab)', 'fxt-core' ) . '</span></a>';
	}
	return '<span' . $attrs . '>' . $inner . '</span>';
}

/**
 * Platform names of a broker, in the order of Broker Reviews > Platforms.
 *
 * @param array $broker  Normalized broker.
 * @param bool  $compact Only platforms marked "Show in compact lists".
 * @return string[]
 */
function fxt_core_platform_names( array $broker, $compact = false ) {
	$names = array();
	foreach ( Repository::terms( FXT\Core\Content_Types::PLATFORM ) as $term ) {
		if ( isset( $broker['platforms'][ $term['slug'] ] ) && ( ! $compact || $term['compact'] ) ) {
			$names[] = $term['name'];
		}
	}
	return $names;
}

/**
 * Estimated reading time in minutes (data blocks count as ~120 words each).
 *
 * @param WP_Post|int|null $post Post.
 * @return int
 */
function fxt_core_reading_time( $post = null ) {
	$post  = get_post( $post );
	$words = $post ? str_word_count( wp_strip_all_tags( strip_shortcodes( $post->post_content ) ) ) : 0;
	$words += $post ? 120 * substr_count( $post->post_content, '<!-- wp:fxt/' ) : 0;
	return max( 1, (int) round( $words / 220 ) );
}

/* -------------------------------------------------------------------------
 * Markup atoms (all escaped)
 * ---------------------------------------------------------------------- */

/**
 * SVG icon from the sprite.
 *
 * @param string $name  Icon id without "i-".
 * @param string $class Extra classes.
 * @return string
 */
function fxt_core_icon( $name, $class = '' ) {
	return sprintf(
		'<svg class="icon %s" aria-hidden="true" focusable="false"><use href="#i-%s"></use></svg>',
		esc_attr( $class ),
		esc_attr( sanitize_key( $name ) )
	);
}

/**
 * "Sample data" tag; empty when sample labels are turned off in settings.
 *
 * @param string $text Label text.
 * @param bool   $dark On dark background.
 * @return string
 */
function fxt_core_sample( $text = '', $dark = false ) {
	if ( ! Repository::setting( 'sample_labels' ) ) {
		return '';
	}
	return sprintf(
		'<span class="tag-sample%s">%s</span>',
		$dark ? ' tag-sample--on-dark' : '',
		esc_html( $text ? $text : __( 'Sample data', 'fxt-core' ) )
	);
}

/**
 * Status / availability / test badge.
 *
 * @param string $kind  status|availability|test.
 * @param string $value Raw value.
 * @param string $extra Visually hidden suffix (e.g. " in Vietnam").
 * @return string
 */
function fxt_core_badge( $kind, $value, $extra = '' ) {
	switch ( $kind ) {
		case 'status':
			$labels  = Schema::review_status();
			$classes = array( 'published' => 'published', 'updating' => 'progress', 'pending' => 'pending' );
			$class   = isset( $classes[ $value ] ) ? $classes[ $value ] : 'pending';
			break;
		case 'availability':
			if ( 'none' === $value ) {
				return ''; // No country selected (1.4.9).
			}
			$labels = Schema::availability();
			$value  = isset( $labels[ $value ] ) ? $value : 'pending';
			$class  = 'avail-' . $value;
			break;
		default:
			$labels = Schema::test_status();
			$value  = isset( $labels[ $value ] ) ? $value : '';
			$class  = 'test-' . ( $value ? $value : 'none' );
	}
	$label = isset( $labels[ $value ] ) ? $labels[ $value ] : reset( $labels );
	return sprintf(
		'<span class="badge badge--%s">%s%s</span>',
		esc_attr( $class ),
		esc_html( $label ),
		$extra ? '<span class="u-visually-hidden">' . esc_html( $extra ) . '</span>' : ''
	);
}

/**
 * Score element.
 *
 * @param array $broker Normalized broker.
 * @return string
 */
function fxt_core_score( array $broker ) {
	if ( fxt_core_score_is_pending( $broker ) ) {
		return '<span class="score score--pending">' . esc_html( fxt_core_score_pending_text() ) . '</span>';
	}
	return sprintf( '<span class="score">%s<span class="score__scale">/5</span></span>', esc_html( number_format_i18n( $broker['score'], 1 ) ) );
}

/**
 * Logo (featured image) or monogram.
 *
 * @param array  $broker Normalized broker.
 * @param string $size   '' or 'sm'.
 * @return string
 */
function fxt_core_logo( array $broker, $size = '' ) {
	if ( $broker['logo_id'] ) {
		return wp_get_attachment_image(
			$broker['logo_id'],
			'thumbnail',
			false,
			array(
				'class' => 'broker-logo' . ( 'sm' === $size ? ' broker-logo--sm' : '' ),
				'alt'   => '',
			)
		);
	}
	return sprintf( '<span class="monogram%s" aria-hidden="true">%s</span>', 'sm' === $size ? ' monogram--sm' : '', esc_html( $broker['monogram'] ) );
}

/**
 * Regulator chips, flagged as unverified.
 *
 * @param string[] $names Regulator names.
 * @param int      $limit Show at most this many (0 = all).
 * @return string
 */
function fxt_core_regulators( array $names, $limit = 0 ) {
	if ( ! $names ) {
		return '<span class="muted">' . esc_html__( 'Research pending', 'fxt-core' ) . '</span>';
	}
	$shown = $limit ? array_slice( $names, 0, $limit ) : $names;
	$html  = '<ul class="chip-list" aria-label="' . esc_attr__( 'Regulators', 'fxt-core' ) . '">';
	foreach ( $shown as $name ) {
		$html .= '<li class="chip">' . esc_html( $name ) . '</li>';
	}
	if ( count( $names ) > count( $shown ) ) {
		$html .= '<li class="chip chip--more">+' . esc_html( (string) ( count( $names ) - count( $shown ) ) ) . '</li>';
	}
	return $html . '</ul>';
}

/**
 * Yes / no mark.
 *
 * @param bool $value Value.
 * @return string
 */
function fxt_core_yesno( $value ) {
	return $value
		? '<span class="yesno yesno--yes">' . fxt_core_icon( 'check', 'icon--sm' ) . '<span class="u-visually-hidden">' . esc_html__( 'Yes', 'fxt-core' ) . '</span></span>'
		: '<span class="yesno yesno--no">' . fxt_core_icon( 'minus', 'icon--sm' ) . '<span class="u-visually-hidden">' . esc_html__( 'No', 'fxt-core' ) . '</span></span>';
}

/**
 * Value with an "unverified" marker when the source entity is not verified.
 *
 * @param string $value    Value.
 * @param bool   $verified Verified on an official register.
 * @return string
 */
function fxt_core_unverified( $value, $verified ) {
	if ( '' === (string) $value ) {
		return '<span class="muted">' . esc_html__( 'Research pending', 'fxt-core' ) . '</span>';
	}
	return esc_html( $value ) . ( $verified ? '' : ' <span class="unverified">' . esc_html__( 'unverified', 'fxt-core' ) . '</span>' );
}

/**
 * Text or a muted "TBD".
 *
 * @param string $value Value.
 * @return string
 */
function fxt_core_text( $value ) {
	return '' === (string) $value ? '<span class="muted">' . esc_html__( 'TBD', 'fxt-core' ) . '</span>' : esc_html( $value );
}

/**
 * General summary of a broker review (box "Review: general summary"), shown
 * under the author line. '' when empty. Independent of the meta description.
 *
 * @param int|WP_Post|null $post Post.
 * @return string HTML (filtered with wp_kses()).
 */
function fxt_core_general_summary( $post = null ) {
	$post = get_post( $post );
	if ( ! $post || FXT\Core\Content_Types::BROKER !== $post->post_type ) {
		return '';
	}
	$html = FXT\Core\Fields::clean_rich( (string) get_post_meta( $post->ID, 'fxt_general_summary', true ) );
	if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
		return '';
	}
	return '<div class="review-summary">' . fxt_core_label_markup( wpautop( $html ) ) . '</div>';
}

/**
 * Footnote under the Trading cost calculator of a broker (1.4.7), or ''.
 *
 * @param int $post_id Broker post ID.
 * @return string HTML (filtered with wp_kses()).
 */
function fxt_core_cost_footnote( $post_id ) {
	$html = FXT\Core\Fields::clean_rich( (string) get_post_meta( (int) $post_id, 'fxt_cost_footnote', true ), true );
	if ( '' === trim( wp_strip_all_tags( $html ) ) ) {
		return '';
	}
	return fxt_core_label_markup( wpautop( $html ) );
}

/**
 * Labels of a Source label block (1.4.8), normalized. Blocks saved before
 * 1.4.8 keep one label in kind / text / url / newTab.
 *
 * @param array $attributes Block attributes.
 * @return array[] Each: kind, name, url, newTab, before, after, hidden.
 */
function fxt_core_source_block_labels( array $attributes ) {
	$kinds  = array_merge( array_keys( Schema::label_kinds() ), array( 'custom' ) );
	$labels = isset( $attributes['labels'] ) && is_array( $attributes['labels'] ) ? $attributes['labels'] : array();
	if ( ! $labels ) {
		$labels = array(
			array(
				'kind'   => isset( $attributes['kind'] ) ? $attributes['kind'] : 'tested',
				'name'   => isset( $attributes['text'] ) ? $attributes['text'] : '',
				'url'    => isset( $attributes['url'] ) ? $attributes['url'] : '',
				'newTab' => ! empty( $attributes['newTab'] ),
			),
		);
	}
	$out = array();
	foreach ( $labels as $label ) {
		if ( ! is_array( $label ) ) {
			continue;
		}
		$get   = static function ( $key ) use ( $label ) {
			return isset( $label[ $key ] ) && is_scalar( $label[ $key ] ) ? trim( wp_strip_all_tags( (string) $label[ $key ] ) ) : '';
		};
		$kind  = in_array( $get( 'kind' ), $kinds, true ) ? $get( 'kind' ) : 'tested';
		$out[] = array(
			'kind'   => $kind,
			'name'   => $get( 'name' ),
			'url'    => $get( 'url' ),
			'newTab' => ! empty( $label['newTab'] ),
			'before' => $get( 'before' ),
			'after'  => $get( 'after' ),
			'hidden' => ! empty( $label['hidden'] ),
		);
	}
	return $out;
}

/**
 * One label of a Source label block: a <span>, or an <a> when it has a link.
 * The class and data-kind come from the source type, never from the name.
 *
 * @param array $label See fxt_core_source_block_labels().
 * @return string HTML.
 */
function fxt_core_source_block_tag( array $label ) {
	$kind = $label['kind'];
	if ( '' !== $label['name'] ) {
		$text = $label['name'];
	} elseif ( 'custom' === $kind ) {
		$text = __( 'Source', 'fxt-core' );
	} else {
		$text = Repository::source_name( $kind );
	}
	$class = 'source-tag source-tag--' . ( 'unverified' === $kind ? 'none' : $kind ) . ' fxt-source-label';
	$url   = '' !== $label['url'] ? esc_url( $label['url'], array( 'http', 'https', 'mailto' ) ) : '';
	if ( '' === $url ) {
		return sprintf( '<span class="%1$s" data-kind="%2$s">%3$s</span>', esc_attr( $class ), esc_attr( $kind ), esc_html( $text ) );
	}
	return sprintf(
		'<a class="%1$s" data-kind="%2$s" href="%3$s"%4$s>%5$s%6$s</a>',
		esc_attr( $class ),
		esc_attr( $kind ),
		$url,
		$label['newTab'] ? ' target="_blank" rel="noopener noreferrer"' : '',
		esc_html( $text ),
		$label['newTab'] ? '<span class="u-visually-hidden"> ' . esc_html__( '(opens in a new tab)', 'fxt-core' ) . '</span>' : ''
	);
}

/**
 * Visible H1 of a page (1.5.1): its "H1" field, else its title.
 *
 * @param int|WP_Post|null $post Page.
 * @return string Plain text.
 */
function fxt_core_page_h1( $post = null ) {
	return FXT\Core\Seo::h1( $post );
}

/**
 * Custom H1 of a page, '' when not set (1.5.1).
 *
 * @param int|WP_Post|null $post Page.
 * @return string
 */
function fxt_core_page_custom_h1( $post = null ) {
	return FXT\Core\Seo::custom_h1( $post );
}

/**
 * Broker a block shows (1.5.2): its own "brokerId" setting, else the current
 * Broker Review, else the broker of the current Broker Post.
 *
 * @param array          $attributes Block attributes.
 * @param WP_Block|null  $block      Block (context postId).
 * @return int Broker post ID (0 when none).
 */
function fxt_core_block_broker_id( array $attributes, $block = null ) {
	if ( ! empty( $attributes['brokerId'] ) ) {
		return (int) $attributes['brokerId'];
	}
	$post_id = ( $block instanceof WP_Block && isset( $block->context['postId'] ) ) ? (int) $block->context['postId'] : (int) get_the_ID();
	if ( FXT\Core\Content_Types::BROKER_POST === get_post_type( $post_id ) ) {
		return (int) get_post_meta( $post_id, 'fxt_broker_id', true );
	}
	return $post_id;
}

/**
 * Version string for a plugin asset: plugin version plus the file's
 * modification time, so browsers, page caches and CDNs load a changed file
 * even when the plugin version stays the same.
 *
 * @param string $relative Path inside the plugin, e.g. assets/js/country.js.
 * @return string
 */
function fxt_core_asset_version( $relative ) {
	$file = FXT_CORE_DIR . ltrim( $relative, '/' );
	$time = file_exists( $file ) ? (int) filemtime( $file ) : 0;
	return $time ? FXT_CORE_VERSION . '.' . $time : FXT_CORE_VERSION;
}
