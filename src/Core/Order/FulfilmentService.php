<?php
/**
 * Sends, checks and cancels orders at the fulfiller.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use WC_Order;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;
use Wareferry\Bigblue\Core\Fulfilment\ApiException;
use Wareferry\Bigblue\Core\Fulfilment\CancelsOrdersInterface;
use Wareferry\Bigblue\Core\Fulfilment\Dto\ApiError;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OrderStatus;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Settings\SettingsStore;

defined( 'ABSPATH' ) || exit;

/**
 * The one place where an order meets the fulfiller.
 *
 * - send(): writes the reference and the `sending` state *before* calling, so a lost response
 *   can be reconciled. Never retries blindly: a timeout leaves the order in `sending`, and the
 *   scheduled check asks the fulfiller what happened.
 * - refresh(): asks for the order status and, once accepted, the tracking history.
 * - cancel(): when the client supports it.
 *
 * Every outcome is recorded on the order: its own meta, the family-wide shipment record and an
 * order note. Methods save the order and return a short, translated message for the admin.
 */
final class FulfilmentService {

	/**
	 * Client factory (built lazily: building it may read settings or fail).
	 *
	 * @var callable(): FulfilmentClientInterface
	 */
	private $client_factory;

	/**
	 * The fulfiller.
	 *
	 * @var FulfillerInterface
	 */
	private FulfillerInterface $fulfiller;

	/**
	 * Settings.
	 *
	 * @var SettingsStore
	 */
	private SettingsStore $settings;

	/**
	 * Schedules follow-up checks.
	 *
	 * @var Scheduler
	 */
	private Scheduler $scheduler;

	/**
	 * Constructor.
	 *
	 * @param callable(): FulfilmentClientInterface $client_factory Builds the client.
	 * @param FulfillerInterface                    $fulfiller      The fulfiller.
	 * @param SettingsStore                         $settings       Settings.
	 * @param Scheduler                             $scheduler      Scheduler.
	 */
	public function __construct( callable $client_factory, FulfillerInterface $fulfiller, SettingsStore $settings, Scheduler $scheduler ) {
		$this->client_factory = $client_factory;
		$this->fulfiller      = $fulfiller;
		$this->settings       = $settings;
		$this->scheduler      = $scheduler;
	}

	/**
	 * Sends the order's lines for this fulfiller.
	 *
	 * @param WC_Order $order Order.
	 */
	public function send( WC_Order $order ): string {
		/**
		 * Fires before an order is sent, so the family's routing rules (Pro) can route lines
		 * that were not routed when the order was created (e.g. orders made in the admin).
		 *
		 * @since 0.1.0
		 *
		 * @param WC_Order $order The order.
		 */
		do_action( 'wareferry_before_send', $order );

		$data = new OrderFulfilment( $order );

		if ( ! FulfilmentState::can_send( $data->state() ) ) {
			return __( 'This order has already been sent.', 'wareferry-for-bigblue' );
		}

		$hold = $this->hold_reason( $order );

		if ( '' !== $hold ) {
			$data->set_error( $hold );
			/* translators: %s: the order reference, or the message from the warehouse or the store. */
			$order->add_order_note( $this->note( __( 'Not sent: %s', 'wareferry-for-bigblue' ), $hold ) );
			$order->save();
			$this->skipped( $order, $hold );

			return $hold;
		}

		/**
		 * Filters the reference sent to the fulfiller for an order (max 50 characters).
		 *
		 * @since 0.1.0
		 *
		 * @param string   $reference Order number, after the reference prefix in the settings.
		 * @param WC_Order $order     Order.
		 * @return string The reference.
		 */
		$base      = (string) apply_filters( 'wfbigblue_order_reference', ReferencePrefix::apply( $this->settings->get( ReferencePrefix::SETTING, '' ), (string) $order->get_order_number() ), $order );
		$warehouse = SendTargets::warehouse( $order, $this->settings, $this->fulfiller->id() );
		$service   = SendTargets::service( $order, $this->settings, $this->fulfiller->id() );

		$reference = $data->upcoming_reference( $base, $this->fulfiller->reference_max_length() );

		try {
			$built = OrderMapper::build( $order, $this->fulfiller->id(), $reference, $warehouse, $service );
		} catch ( OrderSkipped $e ) {
			$data->clear_error();
			$order->add_order_note( $e->getMessage() );
			$order->save();
			$this->skipped( $order, $e->getMessage() );

			return $e->getMessage();
		} catch ( OrderNotSendable $e ) {
			$data->set_error( $e->getMessage() );
			/* translators: %s: the order reference, or the message from the warehouse or the store. */
			$order->add_order_note( $this->note( __( 'Not sent: %s', 'wareferry-for-bigblue' ), $e->getMessage() ) );
			$order->save();

			return $e->getMessage();
		}

		// Only an order that is really going out consumes an attempt.
		$data->next_reference( $base, $this->fulfiller->reference_max_length() );

		/**
		 * Filters the outbound order before it is sent.
		 *
		 * @since 0.1.0
		 *
		 * @param OutboundOrderRequest $request Request.
		 * @param WC_Order             $order   Order.
		 * @return OutboundOrderRequest The request; anything else sends the original.
		 */
		$request = apply_filters( 'wfbigblue_outbound_request', $built['request'], $order );
		$request = $request instanceof OutboundOrderRequest ? $request : $built['request'];

		$data->set_warehouse( $request->get_warehouse_code() );

		// Persist intent before the call, so a lost response can be reconciled later.
		$data->set_lines( $built['lines'] );
		$data->clear_error();
		$data->transition( FulfilmentState::SENDING );
		$this->record( $order, array( 'status' => FulfilmentState::SENDING ), $data );
		$order->save();

		try {
			$this->client()->create_outbound_order( $request );
		} catch ( ApiException $e ) {
			return $this->handle_send_error( $order, $data, $e->get_error() );
		} catch ( \Throwable $e ) {
			// Not an answer from the warehouse: the order may or may not have arrived, as with a
			// lost response. Stay in "sending" and let the scheduled checks settle it.
			return $this->handle_send_error( $order, $data, new ApiError( ApiError::CODE_TRANSPORT, $e->getMessage() ) );
		}

		/* translators: %s: the order reference, or the message from the warehouse or the store. */
		$data->transition( FulfilmentState::SUBMITTED, $this->note( __( 'Sent to the warehouse (reference %s).', 'wareferry-for-bigblue' ), $reference ) );
		$this->record( $order, array( 'status' => FulfilmentState::SUBMITTED ), $data );
		$order->save();

		$this->scheduler->schedule_checks( $order->get_id() );

		return __( 'Sent to the warehouse. Acceptance is checked automatically in the next minutes.', 'wareferry-for-bigblue' );
	}

	/**
	 * Asks the fulfiller for the order status and, once accepted, its tracking.
	 *
	 * @param WC_Order $order Order.
	 */
	public function refresh( WC_Order $order ): string {
		$data = new OrderFulfilment( $order );

		if ( ! FulfilmentState::is_open( $data->state() ) || '' === $data->reference() ) {
			return __( 'There is nothing to check for this order.', 'wareferry-for-bigblue' );
		}

		try {
			$status = $this->client()->get_order_status( $data->reference() );
		} catch ( ApiException $e ) {
			$error = $e->get_error();

			if ( ApiError::CODE_NOT_FOUND === $error->get_code() && FulfilmentState::SENDING === $data->state() && $this->within_grace( $data ) ) {
				// Some fulfillers list a new order a while after accepting it: "not found" this soon
				// is not proof that it never arrived, and a resend could duplicate it.
				$data->set_error( $error );
				$order->save();
				$this->scheduler->schedule_checks( $order->get_id() );

				return __( 'The warehouse does not show the order yet. It will be checked again before anything is sent again.', 'wareferry-for-bigblue' );
			}

			if ( ApiError::CODE_NOT_FOUND === $error->get_code() && FulfilmentState::SENDING === $data->state() ) {
				$data->set_error( $error );
				$data->transition( FulfilmentState::FAILED, __( 'The warehouse never received the order. You can send it again.', 'wareferry-for-bigblue' ) );
				$this->record( $order, array( 'status' => FulfilmentState::FAILED ), $data );
				$order->save();

				return __( 'The warehouse never received the order.', 'wareferry-for-bigblue' );
			}

			$data->set_error( $error );
			$order->save();

			/* translators: %s: the order reference, or the message from the warehouse or the store. */
			return $this->note( __( 'Could not check the order: %s', 'wareferry-for-bigblue' ), $error->get_message() );
		}

		$this->apply_status( $order, $data, $status );

		if ( in_array( $data->state(), array( FulfilmentState::ACCEPTED, FulfilmentState::SHIPPED ), true ) ) {
			$this->apply_tracking( $order, $data );
		}

		$data->mark_synced();
		$order->save();

		return FulfilmentState::label( $data->state() );
	}

	/**
	 * Cancels the order at the fulfiller.
	 *
	 * @param WC_Order $order Order.
	 */
	public function cancel( WC_Order $order ): string {
		$data   = new OrderFulfilment( $order );
		$client = $this->client();

		if ( ! $client instanceof CancelsOrdersInterface ) {
			return __( 'This warehouse does not allow cancelling orders through its API.', 'wareferry-for-bigblue' );
		}

		if ( ! FulfilmentState::can_move( $data->state(), FulfilmentState::CANCELLED ) || FulfilmentState::CANCELLED === $data->state() ) {
			return __( 'This order cannot be cancelled at the warehouse in its current state.', 'wareferry-for-bigblue' );
		}

		try {
			$client->cancel_outbound_order( $data->reference() );
		} catch ( ApiException $e ) {
			$data->set_error( $e->get_error() );
			/* translators: %s: the order reference, or the message from the warehouse or the store. */
			$order->add_order_note( $this->note( __( 'The warehouse did not cancel the order: %s', 'wareferry-for-bigblue' ), $e->get_error()->get_message() ) );
			$order->save();

			return $e->get_error()->get_message();
		}

		$data->clear_error();
		$data->transition( FulfilmentState::CANCELLED, __( 'Cancelled at the warehouse.', 'wareferry-for-bigblue' ) );
		$this->record( $order, array( 'status' => FulfilmentState::CANCELLED ), $data );
		$order->save();
		$this->scheduler->unschedule_checks( $order->get_id() );

		return __( 'Cancelled at the warehouse.', 'wareferry-for-bigblue' );
	}

	/**
	 * Why a site customisation holds an order back, or '' to send it.
	 *
	 * @param WC_Order $order Order.
	 */
	private function hold_reason( WC_Order $order ): string {
		/**
		 * Filters whether an order may be sent to the fulfiller now, manually or automatically.
		 * Return true to send it, or a reason (non-empty string) to hold it: the order is not sent,
		 * gets the note "Not sent: <reason>", shows the reason as its last error and can be sent
		 * later. false, or anything else, holds it with a generic reason.
		 *
		 * @since 0.1.1
		 *
		 * @param true|string $can_send     True to send.
		 * @param WC_Order    $order        Order.
		 * @param string      $fulfiller_id Fulfiller id.
		 * @return true|string True to send, or the reason to hold the order.
		 */
		$can_send = apply_filters( 'wfbigblue_can_send_order', true, $order, $this->fulfiller->id() );

		if ( true === $can_send ) {
			return '';
		}

		if ( is_string( $can_send ) && '' !== trim( $can_send ) ) {
			return trim( $can_send );
		}

		return __( 'Held back by a customisation on this site.', 'wareferry-for-bigblue' );
	}

	/**
	 * Tells other code that an order was not sent on purpose.
	 *
	 * @param WC_Order $order  Order.
	 * @param string   $reason Why.
	 */
	private function skipped( WC_Order $order, string $reason ): void {
		/**
		 * Fires when an order is deliberately not sent: held by `wfbigblue_can_send_order`, or every
		 * line removed by `wfbigblue_order_lines`. The order stays unsent and can be sent later.
		 *
		 * @since 0.1.1
		 *
		 * @param WC_Order $order        Order (saved).
		 * @param string   $fulfiller_id Fulfiller id.
		 * @param string   $reason       Translated reason, as in the order note.
		 */
		do_action( 'wfbigblue_send_skipped', $order, $this->fulfiller->id(), $reason );
	}

	/**
	 * Whether a "not found" for an order in "sending" is still too early to be conclusive.
	 *
	 * @param OrderFulfilment $data Fulfilment data.
	 */
	private function within_grace( OrderFulfilment $data ): bool {
		/**
		 * Filters how long (seconds) after sending an order a "not found" from the fulfiller is not
		 * taken as proof that the order never arrived. Default 20 minutes, which covers the checks
		 * at 1, 5 and 15 minutes; the next check (60 minutes) decides.
		 *
		 * @since 0.1.0
		 *
		 * @param int $seconds Grace period.
		 * @return int Seconds.
		 */
		$grace = (int) apply_filters( 'wfbigblue_not_found_grace', 20 * MINUTE_IN_SECONDS );
		$since = $data->sending_at();

		return $since > 0 && ( time() - $since ) < $grace;
	}

	/**
	 * Decides what a failed send means.
	 *
	 * @param WC_Order        $order Order.
	 * @param OrderFulfilment $data  Fulfilment data.
	 * @param ApiError        $error Error.
	 */
	private function handle_send_error( WC_Order $order, OrderFulfilment $data, ApiError $error ): string {
		$data->set_error( $error );

		// No answer: the order may or may not have arrived. Stay in "sending" and let the check decide.
		if ( $error->is_retryable() ) {
			/* translators: %s: the order reference, or the message from the warehouse or the store. */
			$order->add_order_note( $this->note( __( 'No clear answer from the warehouse (%s). The order status will be checked automatically before anything is sent again.', 'wareferry-for-bigblue' ), $error->get_message() ) );
			$order->save();
			$this->scheduler->schedule_checks( $order->get_id() );

			return __( 'No clear answer from the warehouse. The order will be checked automatically.', 'wareferry-for-bigblue' );
		}

		// A rejection may be a duplicate of an order that did arrive: ask before declaring failure.
		if ( ApiError::CODE_VALIDATION === $error->get_code() && false !== stripos( $error->get_message(), 'duplicate' ) ) {
			$order->save();

			return $this->refresh( $order );
		}

		/* translators: %s: the order reference, or the message from the warehouse or the store. */
		$data->transition( FulfilmentState::FAILED, $this->note( __( 'The warehouse rejected the order: %s', 'wareferry-for-bigblue' ), $error->get_message() ) );
		$this->record( $order, array( 'status' => FulfilmentState::FAILED ), $data );
		$order->save();

		/* translators: %s: the order reference, or the message from the warehouse or the store. */
		return $this->note( __( 'Rejected: %s', 'wareferry-for-bigblue' ), $error->get_message() );
	}

	/**
	 * Applies an order status.
	 *
	 * @param WC_Order        $order  Order.
	 * @param OrderFulfilment $data   Fulfilment data.
	 * @param OrderStatus     $status Status.
	 */
	private function apply_status( WC_Order $order, OrderFulfilment $data, OrderStatus $status ): void {
		$data->set_fulfiller_order_number( $status->get_fulfiller_order_number() );

		switch ( $status->get_state() ) {
			case OrderStatus::STATE_PROCESSING:
				$data->transition( FulfilmentState::SUBMITTED );
				break;
			case OrderStatus::STATE_ACCEPTED:
				$data->clear_error();
				if ( FulfilmentState::SHIPPED !== $data->state() ) {
					/* translators: %s: the order reference, or the message from the warehouse or the store. */
					$data->transition( FulfilmentState::ACCEPTED, $this->note( __( 'Accepted by the warehouse (warehouse order %s).', 'wareferry-for-bigblue' ), $status->get_fulfiller_order_number() ) );
				}
				break;
			case OrderStatus::STATE_FAILED:
				$data->set_error( $status->get_reason() );
				/* translators: %s: the order reference, or the message from the warehouse or the store. */
				$data->transition( FulfilmentState::FAILED, $this->note( __( 'The warehouse rejected the order: %s', 'wareferry-for-bigblue' ), $status->get_reason() ) );
				break;
			case OrderStatus::STATE_EXCEPTION:
				$data->set_error( $status->get_reason() );
				/* translators: %s: the order reference, or the message from the warehouse or the store. */
				$data->transition( FulfilmentState::EXCEPTION, $this->note( __( 'The warehouse reports a problem: %s', 'wareferry-for-bigblue' ), $status->get_reason() ) );
				break;
		}

		$tracking = array();
		foreach ( $status->get_tracking_numbers() as $number ) {
			$tracking[] = array(
				'number'  => $number,
				'carrier' => '',
				'url'     => $this->tracking_url( $number ),
			);
		}

		$fields = array(
			'status'                 => $data->state(),
			'fulfiller_order_number' => $data->fulfiller_order_number(),
		);

		if ( array() !== $tracking ) {
			$fields['tracking'] = $tracking;
		}

		$this->record( $order, $fields, $data );
	}

	/**
	 * Fetches and applies the tracking history.
	 *
	 * @param WC_Order        $order Order.
	 * @param OrderFulfilment $data  Fulfilment data.
	 */
	private function apply_tracking( WC_Order $order, OrderFulfilment $data ): void {
		try {
			$events = $this->client()->get_tracking( $data->reference() );
		} catch ( ApiException $e ) {
			return;
		}

		if ( array() === $events ) {
			return;
		}

		$data->set_events( $events );

		$statuses = array_map(
			static function ( TrackingEvent $event ): string {
				return $event->get_status();
			},
			$events
		);

		if ( in_array( TrackingEvent::STATUS_DELIVERED, $statuses, true ) ) {
			if ( FulfilmentState::SHIPPED !== $data->state() ) {
				$data->transition( FulfilmentState::SHIPPED );
			}
			$data->transition( FulfilmentState::DELIVERED, __( 'Delivered.', 'wareferry-for-bigblue' ) );
		} elseif ( array() !== array_intersect( $statuses, array( TrackingEvent::STATUS_PICKED_UP, TrackingEvent::STATUS_IN_TRANSIT, TrackingEvent::STATUS_CUSTOMS, TrackingEvent::STATUS_OUT_FOR_DELIVERY ) ) ) {
			$data->transition( FulfilmentState::SHIPPED, __( 'Shipped by the warehouse.', 'wareferry-for-bigblue' ) );
		}

		$numbers = array();
		foreach ( $events as $event ) {
			if ( '' !== $event->get_tracking_number() ) {
				$numbers[ $event->get_tracking_number() ] = array(
					'number'  => $event->get_tracking_number(),
					'carrier' => '',
					'url'     => $this->tracking_url( $event->get_tracking_number() ),
				);
			}
		}

		$fields = array( 'status' => $data->state() );
		if ( array() !== $numbers ) {
			$fields['tracking'] = array_values( $numbers );
		}

		$this->record( $order, $fields, $data );
	}

	/**
	 * Writes this fulfiller's entry in the family-wide shipment record.
	 *
	 * @param WC_Order             $order  Order.
	 * @param array<string, mixed> $fields Fields.
	 * @param OrderFulfilment      $data   Fulfilment data.
	 */
	private function record( WC_Order $order, array $fields, OrderFulfilment $data ): void {
		ShipmentRecord::put(
			$order,
			$this->fulfiller->id(),
			array_merge(
				array(
					'fulfiller_name' => $this->fulfiller->name(),
					'reference'      => $data->reference(),
					'lines'          => $data->lines(),
				),
				$fields
			)
		);

		if ( isset( $fields['tracking'] ) && is_array( $fields['tracking'] ) ) {
			/**
			 * Fires when an order gets tracking numbers from this plugin's fulfiller.
			 *
			 * @since 0.1.0
			 *
			 * @param WC_Order                                                $order    Order (not yet saved).
			 * @param array<int, array{number: string, carrier: string, url: string}> $tracking Tracking numbers.
			 */
			do_action( 'wfbigblue_tracking_updated', $order, $fields['tracking'] );
		}
	}

	/**
	 * Public tracking URL for a number, if the site provides a pattern.
	 *
	 * @param string $number Tracking number.
	 */
	private function tracking_url( string $number ): string {
		/**
		 * Filters the public tracking URL of a tracking number ('' shows the number without a link).
		 *
		 * @since 0.1.0
		 *
		 * @param string $url    URL.
		 * @param string $number Tracking number.
		 * @return string The URL, or ''.
		 */
		$url = (string) apply_filters( 'wfbigblue_tracking_url', '', $number );

		return esc_url_raw( $url );
	}

	/**
	 * The client.
	 */
	private function client(): FulfilmentClientInterface {
		return ( $this->client_factory )();
	}

	/**
	 * A translated pattern with one value.
	 *
	 * @param string $pattern Pattern with %s.
	 * @param string $value   Value.
	 */
	private function note( string $pattern, string $value ): string {
		return sprintf( $pattern, $value );
	}
}
