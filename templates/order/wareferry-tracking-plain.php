<?php
/**
 * Tracking numbers of an order's shipment (plain-text emails).
 *
 * Override in yourtheme/wareferry-for-bigblue/order/wareferry-tracking-plain.php.
 *
 * @package Wareferry\Bigblue
 *
 * @var WC_Order                                                        $order
 * @var array<int, array{number: string, carrier: string, url: string}> $tracking
 * @var string                                                          $fulfiller_name
 */

defined( 'ABSPATH' ) || exit;

echo "\n" . esc_html( wc_strtoupper( __( 'Shipment tracking', 'wareferry-for-bigblue' ) ) ) . "\n\n";

foreach ( $tracking as $wfbigblue_item ) {
	echo esc_html( $wfbigblue_item['number'] );
	if ( '' !== $wfbigblue_item['carrier'] ) {
		echo ' (' . esc_html( $wfbigblue_item['carrier'] ) . ')';
	}
	if ( '' !== $wfbigblue_item['url'] ) {
		echo ': ' . esc_url( $wfbigblue_item['url'] );
	}
	echo "\n";
}

echo "\n";
