<?php
/**
 * Tracking numbers of an order's shipment (HTML emails, My Account).
 *
 * Override in yourtheme/wareferry-for-bigblue/order/wareferry-tracking.php.
 *
 * @package Wareferry\Bigblue
 *
 * @var WC_Order                                                        $order
 * @var array<int, array{number: string, carrier: string, url: string}> $tracking
 * @var string                                                          $fulfiller_name
 */

defined( 'ABSPATH' ) || exit;
?>
<section class="wareferry-tracking" style="margin-bottom: 24px;">
	<h2><?php esc_html_e( 'Shipment tracking', 'wareferry-for-bigblue' ); ?></h2>
	<ul>
		<?php foreach ( $tracking as $wfbigblue_item ) : ?>
			<li>
				<?php if ( '' !== $wfbigblue_item['url'] ) : ?>
					<a href="<?php echo esc_url( $wfbigblue_item['url'] ); ?>"><?php echo esc_html( $wfbigblue_item['number'] ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $wfbigblue_item['number'] ); ?>
				<?php endif; ?>
				<?php if ( '' !== $wfbigblue_item['carrier'] ) : ?>
					(<?php echo esc_html( $wfbigblue_item['carrier'] ); ?>)
				<?php endif; ?>
			</li>
		<?php endforeach; ?>
	</ul>
</section>
