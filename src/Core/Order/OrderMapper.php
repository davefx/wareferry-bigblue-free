<?php
/**
 * Turns a WooCommerce order into an outbound order for one fulfiller.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use DateTimeImmutable;
use InvalidArgumentException;
use WC_Order;
use WC_Order_Item_Product;
use WC_Product;
use Wareferry\Bigblue\Core\Fulfilment\Dto\Address;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OrderLine;
use Wareferry\Bigblue\Core\Fulfilment\Dto\OutboundOrderRequest;
use Wareferry\Bigblue\Core\Products\Assignment;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.

/**
 * Builds the request from the order, sending only what the warehouse needs (the family's
 * privacy principle): the recipient, the lines for this fulfiller and their declared value.
 */
final class OrderMapper {

	/**
	 * Lines of the order that this fulfiller ships: item id => [product, quantity].
	 *
	 * Skips virtual products, products assigned to another fulfiller (or none), and quantities
	 * already refunded.
	 *
	 * @param WC_Order $order        Order.
	 * @param string   $fulfiller_id Fulfiller id.
	 * @return array<int, array{product: WC_Product, quantity: int, item: WC_Order_Item_Product}>
	 */
	public static function lines_for( WC_Order $order, string $fulfiller_id ): array {
		$lines = array();

		foreach ( $order->get_items() as $item_id => $item ) {
			if ( ! $item instanceof WC_Order_Item_Product ) {
				continue;
			}

			$product = $item->get_product();

			if ( ! $product instanceof WC_Product || $product->is_virtual() ) {
				continue;
			}

			/**
			 * Filters whether an order line goes to this plugin's fulfiller.
			 *
			 * @since 0.1.0
			 *
			 * @param bool                  $fulfillable Whether the line is assigned to this fulfiller.
			 * @param WC_Order_Item_Product $item        Order line.
			 * @param WC_Order              $order       Order.
			 * @return bool Whether this fulfiller ships the line.
			 */
			$fulfillable = (bool) apply_filters( 'wfbigblue_is_fulfillable_item', Assignment::fulfiller_of_item( $item, $product ) === $fulfiller_id, $item, $order );

			if ( ! $fulfillable ) {
				continue;
			}

			$quantity = (int) $item->get_quantity() + (int) $order->get_qty_refunded_for_item( (int) $item_id );

			if ( $quantity > 0 ) {
				$lines[ (int) $item_id ] = array(
					'product'  => $product,
					'quantity' => $quantity,
					'item'     => $item,
				);
			}
		}

		return $lines;
	}

	/**
	 * Builds the outbound order.
	 *
	 * The `lines` map (WooCommerce item id => quantity) describes the WooCommerce lines the
	 * shipment covers, for the shipment record; it is not the list of lines sent. When the
	 * `wfbigblue_order_lines` filter changes the lines, only the WooCommerce lines whose SKU is still
	 * sent are kept in it, up to the quantity still sent for that SKU: lines that were merged
	 * into a new SKU, split into components or added are not mapped back to WooCommerce items.
	 *
	 * @param WC_Order $order          Order.
	 * @param string   $fulfiller_id   Fulfiller id.
	 * @param string   $reference      Reference to send.
	 * @param string   $warehouse_code Warehouse code for this order.
	 * @param string   $service_code   Service code for this order.
	 * @return array{request: OutboundOrderRequest, lines: array<int, int>}
	 * Throws OrderSkipped (not an error) when the order lines filter removed every line.
	 *
	 * @throws OrderNotSendable When something local is missing, or a filter returned something unusable.
	 */
	public static function build( WC_Order $order, string $fulfiller_id, string $reference, string $warehouse_code, string $service_code ): array {
		if ( '' === $warehouse_code || '' === $service_code ) {
			throw new OrderNotSendable( __( 'Choose a warehouse and a delivery service in the plugin settings first.', 'wareferry-for-bigblue' ) );
		}

		$lines = self::lines_for( $order, $fulfiller_id );

		if ( array() === $lines ) {
			throw new OrderNotSendable( __( 'No product in this order is assigned to this warehouse (see "Fulfilled by" on each product).', 'wareferry-for-bigblue' ) );
		}

		$order_lines = array();
		$sent        = array();
		$skus        = array();
		$missing     = array();

		foreach ( $lines as $item_id => $line ) {
			$sku = Assignment::sku_for( $line['product'], $fulfiller_id );

			/**
			 * Filters the SKU sent to the fulfiller for one order line, e.g. to send a warehouse
			 * code that differs from the store's SKU. An empty string counts as a missing SKU and
			 * the order is not sent; anything but a string keeps the SKU unchanged.
			 *
			 * @since 0.1.1
			 *
			 * @param string                $sku          SKU for this fulfiller (its own SKU field, else the product SKU).
			 * @param WC_Order_Item_Product $item         The WooCommerce order line.
			 * @param WC_Product            $product      Product or variation of the line.
			 * @param WC_Order              $order        Order.
			 * @param string                $fulfiller_id Fulfiller id.
			 * @return string The SKU to send.
			 */
			$filtered = apply_filters( 'wfbigblue_order_line_sku', $sku, $line['item'], $line['product'], $order, $fulfiller_id );
			$sku      = is_string( $filtered ) ? trim( $filtered ) : $sku;

			if ( '' === $sku ) {
				$missing[] = $line['product']->get_name();
				continue;
			}

			$subtotal         = (float) $line['item']->get_subtotal();
			$unit_price       = $line['quantity'] > 0 ? round( $subtotal / max( 1, (int) $line['item']->get_quantity() ), 2 ) : null;
			$order_lines[]    = new OrderLine( $sku, $line['quantity'], $unit_price, OrderLine::UNIT_PIECE, $line['product']->get_name() );
			$sent[ $item_id ] = $line['quantity'];
			$skus[ $item_id ] = $sku;
		}

		if ( array() !== $missing ) {
			throw new OrderNotSendable(
				sprintf(
					/* translators: %s: product names. */
					__( 'These products have no SKU, so the warehouse cannot identify them: %s.', 'wareferry-for-bigblue' ),
					implode( ', ', $missing )
				)
			);
		}

		$filtered = self::filter_lines( $order_lines, $order, $fulfiller_id );

		if ( $filtered !== $order_lines ) {
			$sent        = self::traceable( $sent, $skus, $filtered );
			$order_lines = $filtered;
		}

		$created = $order->get_date_created();

		return array(
			'request' => new OutboundOrderRequest(
				$reference,
				$warehouse_code,
				$service_code,
				self::recipient( $order ),
				$order_lines,
				$created ? new DateTimeImmutable( '@' . $created->getTimestamp() ) : new DateTimeImmutable(),
				$order->get_currency(),
				(string) get_bloginfo( 'name' ),
				(string) $order->get_customer_note()
			),
			'lines'   => $sent,
		);
	}

	/**
	 * Applies the order lines filter and checks what it returns.
	 *
	 * @param OrderLine[] $order_lines  Lines built from the order.
	 * @param WC_Order    $order        Order.
	 * @param string      $fulfiller_id Fulfiller id.
	 * @return OrderLine[]
	 * @throws OrderNotSendable On anything but a list of valid order lines.
	 * @throws OrderSkipped     On an empty list.
	 */
	private static function filter_lines( array $order_lines, WC_Order $order, string $fulfiller_id ): array {
		try {
			/**
			 * Filters the complete list of lines sent to the fulfiller for an order, after every
			 * line was built and before the request. Add, remove, merge or split lines, or change
			 * their SKU, quantity, price or name: return the new list of OrderLine objects
			 * (`new OrderLine( $sku, $quantity, $unit_price, OrderLine::UNIT_PIECE, $name )`).
			 *
			 * - Merge two lines: return one OrderLine with the summed quantity instead of both.
			 * - Remove a line: return the list without it (e.g. with array_filter()).
			 * - Split a bundle: replace its line with one line per component.
			 *
			 * An empty list means "do not send this order": it is not an error, the order stays
			 * unsent, gets a note and `wfbigblue_send_skipped` fires. Anything but a list of
			 * OrderLine objects is refused and the order is not sent. Whatever lines this filter
			 * adds are sent to the fulfiller.
			 *
			 * @since 0.1.1
			 *
			 * @param OrderLine[] $lines        Lines built from the order (OrderLine from Core\Fulfilment\Dto).
			 * @param WC_Order    $order        Order.
			 * @param string      $fulfiller_id Fulfiller id.
			 * @return OrderLine[] The lines to send; an empty list skips the order.
			 */
			$filtered = apply_filters( 'wfbigblue_order_lines', $order_lines, $order, $fulfiller_id );
		} catch ( InvalidArgumentException $e ) {
			throw new OrderNotSendable( self::bad_lines_message( $e->getMessage() ) );
		}

		if ( ! is_array( $filtered ) ) {
			throw new OrderNotSendable( self::bad_lines_message( __( 'it did not return a list of order lines.', 'wareferry-for-bigblue' ) ) );
		}

		if ( array() === $filtered ) {
			throw new OrderSkipped( __( 'Not sent to the warehouse: a customisation removed every line.', 'wareferry-for-bigblue' ) );
		}

		foreach ( $filtered as $line ) {
			if ( ! $line instanceof OrderLine ) {
				throw new OrderNotSendable( self::bad_lines_message( __( 'the list contains something that is not an order line.', 'wareferry-for-bigblue' ) ) );
			}

			if ( '' === trim( $line->get_sku() ) || $line->get_quantity() < 1 ) {
				throw new OrderNotSendable( self::bad_lines_message( __( 'every line needs a SKU and a quantity of at least 1.', 'wareferry-for-bigblue' ) ) );
			}
		}

		return array_values( $filtered );
	}

	/**
	 * The message for an unusable order lines filter result.
	 *
	 * @param string $problem What is wrong.
	 */
	private static function bad_lines_message( string $problem ): string {
		/* translators: 1: hook name, 2: what is wrong. */
		return sprintf( __( 'A customisation of the order lines (%1$s) cannot be used: %2$s', 'wareferry-for-bigblue' ), 'wfbigblue_order_lines', $problem );
	}

	/**
	 * The WooCommerce lines still traceable after the order lines filter: those whose SKU is
	 * still sent, each up to the quantity still sent for that SKU.
	 *
	 * @param array<int, int>    $sent     Item id => quantity, before the filter.
	 * @param array<int, string> $skus     Item id => SKU, before the filter.
	 * @param OrderLine[]        $filtered Lines after the filter.
	 * @return array<int, int>
	 */
	private static function traceable( array $sent, array $skus, array $filtered ): array {
		$left = array();
		foreach ( $filtered as $line ) {
			$left[ $line->get_sku() ] = ( $left[ $line->get_sku() ] ?? 0 ) + $line->get_quantity();
		}

		$kept = array();
		foreach ( $sent as $item_id => $quantity ) {
			$sku   = $skus[ $item_id ];
			$units = min( $quantity, $left[ $sku ] ?? 0 );

			if ( $units > 0 ) {
				$kept[ $item_id ] = $units;
				$left[ $sku ]    -= $units;
			}
		}

		return $kept;
	}

	/**
	 * The recipient: the shipping address, or the billing one when there is none.
	 *
	 * @param WC_Order $order Order.
	 * @throws OrderNotSendable When there is no usable address.
	 */
	public static function recipient( WC_Order $order ): Address {
		$type = $order->has_shipping_address() ? 'shipping' : 'billing';
		$get  = static function ( string $field ) use ( $order, $type ): string {
			$method = 'get_' . $type . '_' . $field;

			return is_callable( array( $order, $method ) ) ? (string) $order->$method() : '';
		};

		$phone = 'shipping' === $type && '' !== $order->get_shipping_phone() ? $order->get_shipping_phone() : $order->get_billing_phone();

		$address = new Address(
			array(
				'name'      => trim( $get( 'first_name' ) . ' ' . $get( 'last_name' ) ),
				'company'   => $get( 'company' ),
				'phone'     => (string) $phone,
				'email'     => (string) $order->get_billing_email(),
				'address_1' => $get( 'address_1' ),
				'address_2' => $get( 'address_2' ),
				'city'      => $get( 'city' ),
				'state'     => $get( 'state' ),
				'postcode'  => $get( 'postcode' ),
				'country'   => $get( 'country' ),
			)
		);

		/**
		 * Filters the recipient sent to the fulfiller, e.g. to normalise an address format. Must
		 * return an Address (Core\Fulfilment\Dto); anything else keeps the original. The street
		 * and country are checked again afterwards. Whatever this filter adds is sent to the
		 * fulfiller: send only what delivery needs.
		 *
		 * @since 0.1.1
		 *
		 * @param Address  $address Recipient built from the shipping (or billing) address.
		 * @param WC_Order $order   Order.
		 * @return Address The recipient to send.
		 */
		$filtered = apply_filters( 'wfbigblue_recipient', $address, $order );
		$address  = $filtered instanceof Address ? $filtered : $address;

		if ( '' === $address->get_address_1() || '' === $address->get_country() ) {
			throw new OrderNotSendable( __( 'The order has no delivery address.', 'wareferry-for-bigblue' ) );
		}

		return $address;
	}
}
