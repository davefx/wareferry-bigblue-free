<?php
/**
 * Emails the site administrator when the fulfiller rejects an order.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * A rejected order is never sent again on its own, so someone has to look at it: the order note
 * and the list column are easy to miss, so the administrator also gets an email.
 */
final class FailureNotice {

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
	 * Hooks the state changes.
	 */
	public function register(): void {
		add_action( 'wfbigblue_fulfilment_state_changed', array( $this, 'on_state_changed' ), 10, 3 );
	}

	/**
	 * Sends the email when an order moves to "failed".
	 *
	 * @param WC_Order $order Order.
	 * @param string   $from  Previous state.
	 * @param string   $to    New state.
	 */
	public function on_state_changed( $order, $from, $to ): void {
		if ( ! $order instanceof WC_Order || FulfilmentState::FAILED !== $to ) {
			return;
		}

		/**
		 * Filters who gets the email about an order the warehouse rejected.
		 *
		 * @since 0.1.2
		 *
		 * @param string   $recipient Email address; '' sends nothing. Default: the site's admin email.
		 * @param WC_Order $order     The rejected order.
		 * @return string The recipient.
		 */
		$recipient = (string) apply_filters( 'wfbigblue_failure_notice_recipient', (string) get_option( 'admin_email' ), $order );

		if ( '' === $recipient ) {
			return;
		}

		$error  = ( new OrderFulfilment( $order ) )->last_error();
		$reason = null !== $error ? $error['message'] : __( 'no reason given', 'wareferry-for-bigblue' );

		/* translators: 1: order number, 2: fulfiller name. */
		$subject = sprintf( __( 'Order #%1$s was not accepted by %2$s', 'wareferry-for-bigblue' ), $order->get_order_number(), $this->fulfiller->name() );

		$body = sprintf(
			/* translators: 1: order number, 2: fulfiller name, 3: reason, 4: link to the order. */
			__( "Order #%1\$s could not be sent to %2\$s, which answered: %3\$s\n\nThe order will not be sent again on its own. Fix the problem and press \"Send\" on the order:\n%4\$s", 'wareferry-for-bigblue' ),
			$order->get_order_number(),
			$this->fulfiller->name(),
			$reason,
			$order->get_edit_order_url()
		);

		wp_mail( $recipient, $subject, $body );
	}
}
