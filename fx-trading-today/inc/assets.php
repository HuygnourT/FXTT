<?php
/**
 * Styles, scripts, font preloads and the icon sprite.
 *
 * @package FX_Trading_Today
 */

defined( 'ABSPATH' ) || exit;

/**
 * Stylesheets in cascade order. Fonts are declared in theme.json (fontFace),
 * so WordPress prints the @font-face rules for the front end and the editor.
 *
 * @param bool $relative Return paths relative to the theme (editor styles).
 * @return string[]
 */
function fxt_tt_stylesheets( $relative = false ) {
	$files = array( 'tokens', 'base', 'components', 'layout', 'sections', 'pages', 'blocks' );
	return array_map(
		static function ( $file ) use ( $relative ) {
			return ( $relative ? '' : FXT_TT_URI . '/' ) . 'assets/css/' . $file . '.css';
		},
		$files
	);
}

/**
 * Front-end assets.
 */
function fxt_tt_enqueue() {
	$previous = array( 'global-styles' );
	foreach ( fxt_tt_stylesheets() as $url ) {
		$handle = 'fxt-tt-' . basename( $url, '.css' );
		wp_enqueue_style( $handle, $url, $previous, fxt_tt_asset_version( $url ) );
		$previous = array( $handle );
	}

	$args = array(
		'in_footer' => true,
		'strategy'  => 'defer',
	);
	wp_enqueue_script( 'fxt-tt-navigation', FXT_TT_URI . '/assets/js/navigation.js', array(), fxt_tt_asset_version( '/assets/js/navigation.js' ), $args );

	if ( fxt_tt_has_toc() ) {
		wp_enqueue_script( 'fxt-tt-toc', FXT_TT_URI . '/assets/js/toc.js', array(), fxt_tt_asset_version( '/assets/js/toc.js' ), $args );
	}
}
add_action( 'wp_enqueue_scripts', 'fxt_tt_enqueue' );

/**
 * Pages that render a table of contents.
 *
 * @return bool
 */
function fxt_tt_has_toc() {
	return is_singular( array( 'fxt_broker', 'post' ) ) || is_page_template( 'templates/page-document.php' );
}

/**
 * Preload the two faces used above the fold.
 */
function fxt_tt_preload_fonts() {
	foreach ( array( 'ibm-plex-sans-latin-400-normal', 'newsreader-latin-500-normal' ) as $font ) {
		printf(
			'<link rel="preload" href="%s" as="font" type="font/woff2" crossorigin>' . "\n",
			esc_url( FXT_TT_URI . '/assets/fonts/' . $font . '.woff2' )
		);
	}
}
add_action( 'wp_head', 'fxt_tt_preload_fonts', 1 );

/**
 * Theme colour for mobile browser chrome.
 */
function fxt_tt_meta_theme_color() {
	echo '<meta name="theme-color" content="#f5f3ee">' . "\n";
}
add_action( 'wp_head', 'fxt_tt_meta_theme_color', 2 );

/**
 * Inline SVG sprite (referenced by <use href="#i-name">).
 */
function fxt_tt_sprite() {
	$file = FXT_TT_DIR . '/assets/icons.svg';
	if ( is_readable( $file ) ) {
		echo file_get_contents( $file ); // phpcs:ignore WordPress.Security.EscapeOutput, WordPress.WP.AlternativeFunctions -- static theme asset.
	}
}
add_action( 'wp_body_open', 'fxt_tt_sprite', 1 );

/**
 * Block editor: the editor iframe needs the sprite too (dynamic block previews).
 */
function fxt_tt_editor_assets() {
	$file = FXT_TT_DIR . '/assets/icons.svg';
	if ( ! is_readable( $file ) ) {
		return;
	}
	$sprite = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions -- static theme asset.
	wp_register_script( 'fxt-tt-editor', '', array(), FXT_TT_VERSION, true );
	wp_enqueue_script( 'fxt-tt-editor' );
	wp_add_inline_script(
		'fxt-tt-editor',
		'(function(s){function add(doc){if(doc&&!doc.getElementById("fxt-sprite")){var d=doc.createElement("div");d.id="fxt-sprite";d.hidden=true;d.innerHTML=s;doc.body.appendChild(d);}}add(document);new MutationObserver(function(){var f=document.querySelector("iframe[name=editor-canvas]");if(f&&f.contentDocument&&f.contentDocument.body){add(f.contentDocument);}}).observe(document.body,{childList:true,subtree:true});})(' . wp_json_encode( $sprite ) . ');'
	);
}
add_action( 'enqueue_block_editor_assets', 'fxt_tt_editor_assets' );

/**
 * Block editor: the "Numbered list" style always saves an ordered list.
 */
function fxt_tt_editor_lists() {
	wp_enqueue_script( 'fxt-tt-editor-lists', FXT_TT_URI . '/assets/js/editor-lists.js', array( 'wp-data', 'wp-blocks', 'wp-block-editor' ), fxt_tt_asset_version( '/assets/js/editor-lists.js' ), true );
	// 1.4.6: "Heading ID" panel for H2 headings.
	wp_enqueue_script( 'fxt-tt-editor-headings', FXT_TT_URI . '/assets/js/editor-headings.js', array( 'wp-hooks', 'wp-compose', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n' ), fxt_tt_asset_version( '/assets/js/editor-headings.js' ), true );
}
add_action( 'enqueue_block_editor_assets', 'fxt_tt_editor_lists' );

/**
 * Version string for a theme asset: theme version plus the file's
 * modification time, so a changed file is loaded even when the theme
 * version stays the same.
 *
 * @param string $path Theme URL or path inside the theme (/assets/...).
 * @return string
 */
function fxt_tt_asset_version( $path ) {
	$relative = 0 === strpos( $path, FXT_TT_URI ) ? substr( $path, strlen( FXT_TT_URI ) ) : $path;
	$file     = get_template_directory() . '/' . ltrim( $relative, '/' );
	$time     = file_exists( $file ) ? (int) filemtime( $file ) : 0;
	return $time ? FXT_TT_VERSION . '.' . $time : FXT_TT_VERSION;
}
