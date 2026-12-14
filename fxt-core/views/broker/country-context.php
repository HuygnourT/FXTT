<?php
/**
 * Review hero: country context for the visitor's country.
 *
 * Every text comes from Settings > FX Trading Today > Review page, a
 * country's own message (Broker Reviews > Countries) or the broker's country
 * row (Broker data: conditions by country), in reverse order of priority.
 * Refreshed in place by country.js when the visitor changes country.
 *
 * 1.4.9: visitors start with no country selected. The box then asks them to
 * choose one (editable heading, message and button); once a country is
 * chosen it shows the status (Accepting residents / Not accepting residents
 * / Unknown) and the message for that country.
 *
 * @var array $args { broker: array, code: string }
 * @package FXT\Core
 */

use FXT\Core\Repository;

defined( 'ABSPATH' ) || exit;

$broker  = $args['broker'];
$code    = $args['code'];
$context = Repository::country_context( $broker, $code );
$vars    = fxt_core_context_vars( $broker, $code );
$none    = 'none' === $context['status'];
?>
<div class="country-context country-context--<?php echo esc_attr( $context['status'] ); ?>" data-eligibility="<?php echo esc_attr( $context['status'] ); ?>">
	<div class="country-context__head">
		<span class="u-label u-label--accent">
			<?php echo fxt_core_icon( 'map-pin', 'icon--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
			<?php echo fxt_core_fill( $context['heading'], $vars ); // phpcs:ignore WordPress.Security.EscapeOutput -- escaped in fxt_core_fill(). ?>
		</span>
		<?php if ( ! $none ) : ?>
			<button class="link-button" type="button" data-open-country aria-haspopup="dialog"><?php echo esc_html( $context['change'] ); ?></button>
		<?php endif; ?>
	</div>
	<?php if ( ! $none && '' !== trim( (string) $context['status_label'] ) ) : ?>
		<p class="country-context__status">
			<?php $fxt_badge = array( 'accepting' => 'avail-yes', 'restricted' => 'avail-restricted' ); ?>
			<span class="badge badge--<?php echo esc_attr( isset( $fxt_badge[ $context['status'] ] ) ? $fxt_badge[ $context['status'] ] : 'avail-pending' ); ?>"><?php echo esc_html( $context['status_label'] ); ?></span>
		</p>
	<?php endif; ?>
	<?php if ( '' !== trim( (string) $context['description'] ) ) : ?>
		<p class="country-context__description"><?php echo fxt_core_fill( $context['description'], $vars ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
	<?php endif; ?>
	<p><?php echo fxt_core_fill( $context['message'], $vars ); // phpcs:ignore WordPress.Security.EscapeOutput ?></p>
	<?php if ( $none ) : ?>
		<p class="country-context__action">
			<button class="btn btn--secondary btn--sm" type="button" data-open-country aria-haspopup="dialog">
				<?php echo fxt_core_icon( 'globe', 'icon--sm' ); // phpcs:ignore WordPress.Security.EscapeOutput ?>
				<?php echo esc_html( $context['change'] ); ?>
			</button>
		</p>
	<?php endif; ?>
</div>
