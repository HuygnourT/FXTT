<?php
/**
 * Evidence header: meta strip (account type, research status, tester).
 * Country and test period stay in the record (backend) but are not shown;
 * 1.4.9: the links to the broker's other test countries are not shown
 * either. The page shows "Last updated" from the post's modification date.
 *
 * @var array $args { evidence: array }
 * @package FXT\Core
 */

use FXT\Core\Repository;

defined( 'ABSPATH' ) || exit;

$evidence = $args['evidence'];
$author   = Repository::author( $evidence['author_id'] );
$statuses = array( 'completed' => __( 'Completed', 'fxt-core' ), 'in-progress' => __( 'In progress', 'fxt-core' ) );
?>
<dl class="meta-strip">
	<div><dt><?php esc_html_e( 'Account type', 'fxt-core' ); ?></dt><dd><?php echo fxt_core_text( $evidence['account'] ); // phpcs:ignore WordPress.Security.EscapeOutput ?></dd></div>
	<div><dt><?php esc_html_e( 'Research status', 'fxt-core' ); ?></dt><dd><?php echo esc_html( isset( $statuses[ $evidence['status'] ] ) ? $statuses[ $evidence['status'] ] : $evidence['status'] ); ?></dd></div>
	<?php if ( $author ) : ?>
		<div><dt><?php esc_html_e( 'Tested by', 'fxt-core' ); ?></dt><dd><a href="<?php echo esc_url( $author['url'] ); ?>" rel="author"><?php echo esc_html( $author['name'] ); ?></a></dd></div>
	<?php endif; ?>
</dl>
