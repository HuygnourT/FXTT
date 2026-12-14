<?php
/**
 * Front page. With a static front page the content is a stack of full-width
 * sections built from patterns; otherwise fall back to the posts list.
 *
 * @package FX_Trading_Today
 */

defined( 'ABSPATH' ) || exit;

if ( 'page' !== get_option( 'show_on_front' ) ) {
	require get_home_template();
	return;
}

get_header();
while ( have_posts() ) :
	the_post();
	/** This filter is documented in wp-includes/post-template.php */
	$fxt_content = str_replace( ']]>', ']]&gt;', apply_filters( 'the_content', get_the_content() ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core filter.
	// 1.5.1: the page's "H1" field replaces the text of the hero heading.
	$fxt_h1 = function_exists( 'fxt_core_page_custom_h1' ) ? fxt_core_page_custom_h1() : '';
	if ( '' !== $fxt_h1 && fxt_tt_has_h1( $fxt_content ) ) {
		$fxt_content = preg_replace( '/(<h1\b[^>]*>).*?(<\/h1>)/is', '${1}' . str_replace( array( '\\', '$' ), array( '\\\\', '\\$' ), esc_html( $fxt_h1 ) ) . '${2}', $fxt_content, 1 );
	}
	// Fallback heading only when the rendered content has no H1 of its own
	// (the home hero pattern provides one). Checked on the rendered content,
	// so headings inside patterns count: one H1 per page.
	if ( ! fxt_tt_has_h1( $fxt_content ) ) :
		?>
		<h1 class="u-visually-hidden"><?php echo esc_html( '' !== $fxt_h1 ? $fxt_h1 : get_bloginfo( 'name' ) ); ?></h1>
		<?php
	endif;
	?>
	<div class="entry-content entry-content--landing has-global-padding is-layout-constrained">
		<?php echo $fxt_content; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered post content. ?>
	</div>
	<?php
endwhile;
get_footer();
