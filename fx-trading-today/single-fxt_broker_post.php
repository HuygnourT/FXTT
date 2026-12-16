<?php
/**
 * Broker Post (1.5.2): an article about one broker at /{broker-slug}/{post-slug}/.
 *
 * Breadcrumb: Home > {Broker} (its review) > {Breadcrumb topic}. Same layout
 * as articles: hero, byline, featured image, table of contents, content,
 * link to the broker's review, author box.
 *
 * @package FX_Trading_Today
 */

defined( 'ABSPATH' ) || exit;

get_header();
while ( have_posts() ) :
	the_post();
	$fxt_broker = null;
	$fxt_bpost  = class_exists( '\FXT\Core\Broker_Posts' ) ? \FXT\Core\Broker_Posts::broker_of( get_the_ID() ) : null;
	if ( $fxt_bpost && 'publish' === $fxt_bpost->post_status && function_exists( 'fxt_core_broker' ) ) {
		$fxt_broker = fxt_core_broker( $fxt_bpost->ID );
	}
	$fxt_topic  = class_exists( '\FXT\Core\Broker_Posts' ) ? \FXT\Core\Broker_Posts::topic( get_the_ID() ) : get_the_title();
	$fxt_crumbs = array();
	if ( $fxt_broker ) {
		$fxt_crumbs[] = array( $fxt_broker['name'], $fxt_broker['url'] );
	}
	$fxt_crumbs[] = array( $fxt_topic, '' );
	$fxt_body     = fxt_tt_content_parts();
	?>
	<article <?php post_class( 'broker-post' ); ?>>
		<header class="page-hero">
			<div class="container page-hero__inner">
				<?php fxt_tt_the_breadcrumb( $fxt_crumbs ); ?>
				<?php if ( $fxt_broker ) : ?>
					<p class="u-label u-label--accent"><a href="<?php echo esc_url( $fxt_broker['url'] ); ?>"><?php echo esc_html( $fxt_broker['name'] ); ?></a></p>
				<?php endif; ?>
				<?php $fxt_tag = fxt_tt_has_h1( $fxt_body['hero'] . $fxt_body['body'] ) ? 'p' : 'h1'; ?>
				<<?php echo esc_attr( $fxt_tag ); ?> class="page-hero__title"><?php echo esc_html( fxt_tt_page_h1() ); ?></<?php echo esc_attr( $fxt_tag ); ?>>
				<?php fxt_tt_the_byline( array( 'date' => get_the_modified_date( 'Y-m-d' ) ) ); ?>
				<?php if ( has_excerpt() ) : ?>
					<p class="page-hero__lead"><?php echo esc_html( get_the_excerpt() ); ?></p>
				<?php endif; ?>
				<?php echo $fxt_body['hero']; // phpcs:ignore WordPress.Security.EscapeOutput -- rendered blocks. ?>
			</div>
		</header>
		<?php if ( has_post_thumbnail() ) : ?>
			<figure class="container entry-media"><?php the_post_thumbnail( 'large' ); ?></figure>
		<?php endif; ?>
		<div class="container doc-layout">
			<nav class="toc" aria-label="<?php esc_attr_e( 'On this page', 'fx-trading-today' ); ?>" data-toc hidden>
				<p class="u-label toc__title"><?php esc_html_e( 'On this page', 'fx-trading-today' ); ?></p>
			</nav>
			<div class="doc-content entry-content prose">
				<?php echo $fxt_body['body']; // phpcs:ignore WordPress.Security.EscapeOutput -- filtered post content. ?>
				<?php wp_link_pages(); ?>
				<?php if ( $fxt_broker ) : ?>
					<ul class="link-cards">
						<li>
							<a class="link-card" href="<?php echo esc_url( $fxt_broker['url'] ); ?>">
								<span class="u-label"><?php esc_html_e( 'Full review', 'fx-trading-today' ); ?></span>
								<span class="link-card__text">
									<?php
									/* translators: %s: broker name */
									echo esc_html( sprintf( __( '%s review', 'fx-trading-today' ), $fxt_broker['name'] ) );
									?>
								</span>
								<?php echo fxt_tt_icon( 'arrow-right', 'icon--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
							</a>
						</li>
					</ul>
				<?php endif; ?>
				<?php fxt_tt_the_author_box( (int) get_the_author_meta( 'ID' ) ); ?>
			</div>
		</div>
	</article>
	<?php
endwhile;
get_footer();
