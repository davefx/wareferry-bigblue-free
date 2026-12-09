<?php
/**
 * Tracking in customer emails and My Account.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Frontend;

use WC_Order;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;
use Wareferry\Bigblue\Core\Order\ShipmentRecord;

defined( 'ABSPATH' ) || exit;

/**
 * Shows this fulfiller's tracking numbers to the customer, from the family-wide shipment
 * record. Each Wareferry plugin shows its own shipment, so a store with two fulfillers lists
 * both without duplicates.
 *
 * Templates live in templates/order/ and can be overridden by the theme in
 * yourtheme/wareferry-for-bigblue/order/.
 */
final class TrackingDisplay {

	/**
	 * The fulfiller.
	 *
	 * @var FulfillerInterface
	 */
	private FulfillerInterface $fulfiller;

	/**
	 * Constructor.
	 *
	 * @param FulfillerInterface $fulfiller The fulfiller.
	 */
	public function __construct( FulfillerInterface $fulfiller ) {
		$this->fulfiller = $fulfiller;
	}

	/**
	 * Hooks emails and My Account.
	 */
	public function register(): void {
		add_action( 'woocommerce_email_order_meta', array( $this, 'email' ), 20, 3 );
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'account' ) );
	}

	/**
	 * Tracking numbers of this fulfiller's shipment.
	 *
	 * @param WC_Order $order Order.
	 * @return array<int, array{number: string, carrier: string, url: string}>
	 */
	public function tracking( WC_Order $order ): array {
		$entry = ShipmentRecord::get( $order, $this->fulfiller->id() );
		$list  = array();

		foreach ( (array) ( $entry['tracking'] ?? array() ) as $tracking ) {
			if ( is_array( $tracking ) && '' !== (string) ( $tracking['number'] ?? '' ) ) {
				$list[] = array(
					'number'  => (string) $tracking['number'],
					'carrier' => (string) ( $tracking['carrier'] ?? '' ),
					'url'     => (string) ( $tracking['url'] ?? '' ),
				);
			}
		}

		return $list;
	}

	/**
	 * Customer emails.
	 *
	 * @param WC_Order $order         Order.
	 * @param bool     $sent_to_admin Whether the email goes to the admin.
	 * @param bool     $plain_text    Plain-text email.
	 */
	public function email( $order, $sent_to_admin = false, $plain_text = false ): void {
		if ( ! $order instanceof WC_Order || $sent_to_admin ) {
			return;
		}

		$this->render( $order, $plain_text ? 'order/wareferry-tracking-plain.php' : 'order/wareferry-tracking.php' );
	}

	/**
	 * My Account → View order (also the thank-you page).
	 *
	 * @param WC_Order $order Order.
	 */
	public function account( $order ): void {
		if ( $order instanceof WC_Order ) {
			$this->render( $order, 'order/wareferry-tracking.php' );
		}
	}

	/**
	 * Renders a template when there is tracking to show.
	 *
	 * @param WC_Order $order    Order.
	 * @param string   $template Template path.
	 */
	private function render( WC_Order $order, string $template ): void {
		$tracking = $this->tracking( $order );

		if ( array() === $tracking ) {
			return;
		}

		wc_get_template(
			$template,
			array(
				'order'          => $order,
				'tracking'       => $tracking,
				'fulfiller_name' => $this->fulfiller->name(),
			),
			'wareferry-for-bigblue/',
			WFBIGBLUE_PLUGIN_DIR . 'templates/'
		);
	}
}
