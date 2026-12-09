<?php
/**
 * Fulfilment panel on the order edit screen.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Admin;

use WC_Order;
use WP_Post;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;
use Wareferry\Bigblue\Core\Fulfilment\CancelsOrdersInterface;
use Wareferry\Bigblue\Core\Order\FulfilmentService;
use Wareferry\Bigblue\Core\Order\FulfilmentState;
use Wareferry\Bigblue\Core\Order\OrderFulfilment;
use Wareferry\Bigblue\Core\Order\OrderMapper;
use Wareferry\Bigblue\Core\Order\OrderQuery;
use Wareferry\Bigblue\Core\Order\ShipmentRecord;

defined( 'ABSPATH' ) || exit;

/**
 * Shows the fulfilment state, numbers, tracking and last error, with Send / Refresh / Cancel.
 *
 * Works with HPOS (screen id from wc_get_page_screen_id) and the legacy editor. Actions post to
 * admin-post.php with a nonce and the edit_shop_orders capability, then redirect back with the
 * outcome in a short-lived transient.
 */
final class OrderMetaBox {

	public const ACTION = 'wfbigblue_order_action';

	/**
	 * The fulfiller.
	 *
	 * @var FulfillerInterface
	 */
	private FulfillerInterface $fulfiller;

	/**
	 * Builds the service.
	 *
	 * @var callable(): FulfilmentService
	 */
	private $service;

	/**
	 * Tells whether the client can cancel.
	 *
	 * @var callable(): bool
	 */
	private $can_cancel;

	/**
	 * Constructor.
	 *
	 * @param FulfillerInterface            $fulfiller  The fulfiller.
	 * @param callable(): FulfilmentService $service    Builds the service.
	 * @param callable(): bool              $can_cancel Whether the client supports cancelling.
	 */
	public function __construct( FulfillerInterface $fulfiller, callable $service, callable $can_cancel ) {
		$this->fulfiller  = $fulfiller;
		$this->service    = $service;
		$this->can_cancel = $can_cancel;
	}

	/**
	 * Hooks the box, the action handler and the outcome notice.
	 */
	public function register(): void {
		add_filter( 'wareferry_order_panel_sections', array( $this, 'add_section' ) );
		add_filter( 'wareferry_open_shipments', array( $this, 'add_open_shipments' ) );
		add_filter( 'wareferry_unpicked_orders', array( $this, 'add_unpicked_orders' ), 10, 2 );
		add_filter( 'wareferry_cancel_shipment', array( $this, 'cancel_shipment' ), 10, 3 );
		add_filter( 'wareferry_send_shipment', array( $this, 'send_shipment' ), 10, 3 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'outcome_notice' ) );
	}

	/**
	 * Adds this fulfiller's section to the family's single order panel.
	 *
	 * @param array<string, array<string, mixed>>|mixed $sections Sections.
	 * @return array<string, array<string, mixed>>
	 */
	public function add_section( $sections ): array {
		$sections = is_array( $sections ) ? $sections : array();

		$sections[ $this->fulfiller->id() ] = array(
			'name'     => $this->fulfiller->name(),
			'render'   => array( $this, 'render' ),
			'relevant' => array( $this, 'is_relevant' ),
		);

		return $sections;
	}

	/**
	 * Whether the order concerns this fulfiller: it has products assigned here, or it was
	 * already sent here (whatever happened since).
	 *
	 * @param WC_Order $order Order.
	 */
	public function is_relevant( WC_Order $order ): bool {
		return FulfilmentState::NONE !== ( new OrderFulfilment( $order ) )->state()
			|| array() !== OrderMapper::lines_for( $order, $this->fulfiller->id() );
	}

	/**
	 * Family question: orders sent to this fulfiller and not picked yet (they can still be
	 * cancelled and re-sent elsewhere).
	 *
	 * @param int[]|mixed  $ids          Order ids so far.
	 * @param string|mixed $fulfiller_id Fulfiller asked about.
	 * @return int[]|mixed
	 */
	public function add_unpicked_orders( $ids, $fulfiller_id ) {
		if ( $this->fulfiller->id() !== $fulfiller_id ) {
			return $ids;
		}

		return array_map(
			static function ( WC_Order $order ): int {
				return $order->get_id();
			},
			OrderQuery::in_states( array( FulfilmentState::SUBMITTED, FulfilmentState::ACCEPTED ), 200 )
		);
	}

	/**
	 * Family request: cancel this fulfiller's shipment of an order.
	 *
	 * @param array{ok: bool, message: string}|null|mixed $result       Result so far.
	 * @param WC_Order|mixed                              $order        Order.
	 * @param string|mixed                                $fulfiller_id Fulfiller asked.
	 * @return array{ok: bool, message: string}|null|mixed
	 */
	public function cancel_shipment( $result, $order, $fulfiller_id ) {
		if ( $this->fulfiller->id() !== $fulfiller_id || ! $order instanceof WC_Order ) {
			return $result;
		}

		$message = ( $this->service )()->cancel( $order );

		return array(
			'ok'      => FulfilmentState::CANCELLED === ( new OrderFulfilment( $order ) )->state(),
			'message' => $message,
		);
	}

	/**
	 * Family request: send this fulfiller's lines of an order.
	 *
	 * @param array{ok: bool, message: string}|null|mixed $result       Result so far.
	 * @param WC_Order|mixed                              $order        Order.
	 * @param string|mixed                                $fulfiller_id Fulfiller asked.
	 * @return array{ok: bool, message: string}|null|mixed
	 */
	public function send_shipment( $result, $order, $fulfiller_id ) {
		if ( $this->fulfiller->id() !== $fulfiller_id || ! $order instanceof WC_Order ) {
			return $result;
		}

		$message = ( $this->service )()->send( $order );

		return array(
			'ok'      => in_array( ( new OrderFulfilment( $order ) )->state(), array( FulfilmentState::SUBMITTED, FulfilmentState::ACCEPTED ), true ),
			'message' => $message,
		);
	}

	/**
	 * Reports this fulfiller's open shipments to the migration assistant.
	 *
	 * @param array<string, int>|mixed $counts Counts.
	 * @return array<string, int>
	 */
	public function add_open_shipments( $counts ): array {
		$counts = is_array( $counts ) ? $counts : array();

		$counts[ $this->fulfiller->id() ] = count(
			OrderQuery::in_states(
				array( FulfilmentState::SENDING, FulfilmentState::SUBMITTED, FulfilmentState::ACCEPTED, FulfilmentState::SHIPPED, FulfilmentState::EXCEPTION ),
				1000
			)
		);

		return $counts;
	}

	/**
	 * Renders this fulfiller's section of the order panel.
	 *
	 * @param WP_Post|WC_Order $post_or_order Legacy post or HPOS order.
	 */
	public function render( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof WP_Post ? $post_or_order->ID : 0 );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$data   = new OrderFulfilment( $order );
		$state  = $data->state();
		$entry  = ShipmentRecord::get( $order, $this->fulfiller->id() );
		$lines  = OrderMapper::lines_for( $order, $this->fulfiller->id() );
		$error  = $data->last_error();
		$events = $data->events();

		echo '<p><strong>' . esc_html__( 'Status:', 'wareferry-for-bigblue' ) . '</strong> ' . esc_html( FulfilmentState::label( $state ) ) . '</p>';

		if ( '' !== $data->reference() ) {
			echo '<p>' . esc_html__( 'Reference:', 'wareferry-for-bigblue' ) . ' <code>' . esc_html( $data->reference() ) . '</code></p>';
		}

		if ( '' !== $data->fulfiller_order_number() ) {
			echo '<p>' . esc_html__( 'Warehouse order:', 'wareferry-for-bigblue' ) . ' <code>' . esc_html( $data->fulfiller_order_number() ) . '</code></p>';
		}

		foreach ( (array) ( $entry['tracking'] ?? array() ) as $tracking ) {
			if ( ! is_array( $tracking ) || '' === (string) ( $tracking['number'] ?? '' ) ) {
				continue;
			}

			$number = (string) $tracking['number'];
			$url    = (string) ( $tracking['url'] ?? '' );

			echo '<p>' . esc_html__( 'Tracking:', 'wareferry-for-bigblue' ) . ' ';
			echo '' !== $url ? '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $number ) . '</a>' : '<code>' . esc_html( $number ) . '</code>';
			echo '</p>';
		}

		if ( null !== $error ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $error['message'] ) . '</p>';
			if ( '' !== $error['provider_code'] || '' !== $error['request_id'] ) {
				echo '<p><small>' . esc_html( trim( $error['provider_code'] . ' ' . $error['request_id'] ) ) . '</small></p>';
			}
			echo '</div>';
		}

		if ( array() === $lines && FulfilmentState::NONE === $state ) {
			echo '<p class="description">' . esc_html__( 'No product in this order is assigned to this warehouse.', 'wareferry-for-bigblue' ) . '</p>';
		}

		if ( array() !== $events ) {
			echo '<details><summary>' . esc_html__( 'Tracking history', 'wareferry-for-bigblue' ) . '</summary><ul>';
			foreach ( array_reverse( $events ) as $event ) {
				echo '<li><small>' . esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( (string) $event['at'] ) ) ) . '</small><br />' . esc_html( (string) $event['description'] ) . ( '' !== (string) $event['location'] ? ' · ' . esc_html( (string) $event['location'] ) : '' ) . '</li>';
			}
			echo '</ul></details>';
		}

		/**
		 * Fires inside this plugin's section of the order panel, after the shipment details, so
		 * other code can print more details about the order (escape what you print). Pro adds
		 * the cost estimate and the shipped batches here.
		 *
		 * @since 0.1.0
		 *
		 * @param WC_Order $order The order shown.
		 */
		do_action( 'wfbigblue_order_panel_details', $order );

		echo '<p>';
		if ( array() !== $lines && FulfilmentState::can_send( $state ) ) {
			$this->button( $order, 'send', FulfilmentState::NONE === $state ? __( 'Send to warehouse', 'wareferry-for-bigblue' ) : __( 'Send again', 'wareferry-for-bigblue' ), true );
		}
		if ( FulfilmentState::is_open( $state ) ) {
			$this->button( $order, 'refresh', __( 'Refresh status', 'wareferry-for-bigblue' ), false );
		}
		if ( ( $this->can_cancel )() && in_array( $state, array( FulfilmentState::SENDING, FulfilmentState::SUBMITTED, FulfilmentState::ACCEPTED ), true ) ) {
			$this->button( $order, 'cancel', __( 'Cancel at warehouse', 'wareferry-for-bigblue' ), false );
		}
		echo '</p>';
	}

	/**
	 * Prints one action button (a link to admin-post.php with a nonce).
	 *
	 * @param WC_Order $order   Order.
	 * @param string   $command send|refresh|cancel.
	 * @param string   $label   Label.
	 * @param bool     $primary Whether it is the primary button.
	 */
	private function button( WC_Order $order, string $command, string $label, bool $primary ): void {
		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'   => self::ACTION,
					'command'  => $command,
					'order_id' => $order->get_id(),
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $order->get_id()
		);

		printf( '<a href="%1$s" class="button%2$s" style="margin:0 4px 4px 0;">%3$s</a>', esc_url( $url ), $primary ? ' button-primary' : '', esc_html( $label ) );
	}

	/**
	 * Handles a button.
	 */
	public function handle(): void {
		$order_id = isset( $_GET['order_id'] ) ? absint( wp_unslash( $_GET['order_id'] ) ) : 0;
		$command  = isset( $_GET['command'] ) ? sanitize_key( wp_unslash( $_GET['command'] ) ) : '';

		check_admin_referer( self::ACTION . '_' . $order_id );

		if ( ! current_user_can( 'edit_shop_orders' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wareferry-for-bigblue' ), 403 );
		}

		$order = wc_get_order( $order_id );

		if ( ! $order instanceof WC_Order ) {
			wp_die( esc_html__( 'Order not found.', 'wareferry-for-bigblue' ), 404 );
		}

		$service = ( $this->service )();

		switch ( $command ) {
			case 'send':
				$message = $service->send( $order );
				break;
			case 'refresh':
				$message = $service->refresh( $order );
				break;
			case 'cancel':
				$message = $service->cancel( $order );
				break;
			default:
				$message = __( 'Unknown action.', 'wareferry-for-bigblue' );
		}

		set_transient( 'wfbigblue_outcome_' . get_current_user_id(), $message, 60 );

		wp_safe_redirect( $order->get_edit_order_url() );
		exit;
	}

	/**
	 * Shows the outcome of the last action once.
	 */
	public function outcome_notice(): void {
		$key     = 'wfbigblue_outcome_' . get_current_user_id();
		$message = get_transient( $key );

		if ( ! is_string( $message ) || '' === $message ) {
			return;
		}

		delete_transient( $key );

		printf( '<div class="notice notice-info is-dismissible"><p><strong>%1$s:</strong> %2$s</p></div>', esc_html( $this->fulfiller->name() ), esc_html( $message ) );
	}

	/**
	 * Whether a client supports cancelling (helper for the constructor's callable).
	 *
	 * @param object $client Client.
	 */
	public static function client_can_cancel( $client ): bool {
		return $client instanceof CancelsOrdersInterface;
	}
}
