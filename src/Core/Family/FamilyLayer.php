<?php
/**
 * The Wareferry family layer: what several Wareferry plugins share in one store.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Family;

use WC_Order;
use WP_Post;
use Wareferry\Bigblue\Core\Order\FulfilmentState;
use Wareferry\Bigblue\Core\Order\ShipmentRecord;
use Wareferry\Bigblue\Core\Products\Assignment;
use Wareferry\Bigblue\Core\Products\FulfillerRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Every Wareferry plugin bundles a copy of this layer. Each copy announces itself, and only the
 * newest one runs, as Action Scheduler and the Freemius SDK do. So the store gets exactly one
 * fulfilment panel, one orders column, one set of conflict warnings and one migration
 * assistant, however many Wareferry plugins are active.
 *
 * Plugins talk to the layer only through unprefixed, versioned hooks:
 * - `wareferry_fulfillers` (filter): fulfiller id => name (FulfillerRegistry);
 * - `wareferry_order_panel_sections` (filter): each plugin's part of the order panel;
 * - `wareferry_open_shipments` (filter): fulfiller id => open shipments, for the assistant.
 */
final class FamilyLayer {

	/**
	 * Version of the layer's contract. Raise it on any change to the layer.
	 */
	public const CONTRACT = '1.0.0';

	public const PANEL_ID = 'wareferry-fulfilment';
	public const COLUMN   = 'wareferry_fulfilment';

	/**
	 * Registers this copy as a candidate and makes sure one copy runs after every plugin has
	 * announced itself (plugins_loaded, priority 30; plugins boot at 20).
	 */
	public static function announce(): void {
		$GLOBALS['wareferry_family']['candidates'][] = array(
			'version' => self::CONTRACT,
			'boot'    => array( self::class, 'boot' ),
		);

		if ( ! empty( $GLOBALS['wareferry_family']['hooked'] ) ) {
			return;
		}

		$GLOBALS['wareferry_family']['hooked'] = true;

		if ( did_action( 'plugins_loaded' ) && ! doing_action( 'plugins_loaded' ) ) {
			self::run_newest();
		} else {
			add_action( 'plugins_loaded', array( self::class, 'run_newest' ), 30 );
		}
	}

	/**
	 * Boots the newest announced copy, once per request.
	 */
	public static function run_newest(): void {
		if ( ! empty( $GLOBALS['wareferry_family']['booted'] ) ) {
			return;
		}

		$candidates = isset( $GLOBALS['wareferry_family']['candidates'] ) && is_array( $GLOBALS['wareferry_family']['candidates'] ) ? $GLOBALS['wareferry_family']['candidates'] : array();

		usort(
			$candidates,
			static function ( array $a, array $b ): int {
				return version_compare( (string) $b['version'], (string) $a['version'] );
			}
		);

		if ( array() === $candidates || ! is_callable( $candidates[0]['boot'] ) ) {
			return;
		}

		$GLOBALS['wareferry_family']['booted']  = true;
		$GLOBALS['wareferry_family']['version'] = (string) $candidates[0]['version'];

		call_user_func( $candidates[0]['boot'] );
	}

	/**
	 * Boots this copy.
	 */
	public static function boot(): void {
		$layer = new self();
		$layer->register();
	}

	/**
	 * Hooks the shared admin pieces.
	 */
	public function register(): void {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'add_meta_boxes', array( $this, 'add_panel' ) );
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_hpos_cell' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_legacy_cell' ), 10, 2 );
		add_filter( 'woocommerce_hidden_order_itemmeta', array( $this, 'hide_item_meta' ) );

		( new Conflicts() )->register();
		( new MigrationAssistant() )->register();
	}

	/**
	 * Keeps the fulfiller that routing stores on each order line out of the order screen.
	 *
	 * @param mixed $keys Hidden item meta keys.
	 * @return array<int, string>
	 */
	public function hide_item_meta( $keys ): array {
		$keys   = is_array( $keys ) ? $keys : array();
		$keys[] = Assignment::META_FULFILLER;

		return $keys;
	}

	/**
	 * The plugins' sections of the order panel, sorted by name.
	 *
	 * @return array<string, array{name: string, render: callable, relevant: callable|null}>
	 */
	public static function sections(): array {
		/**
		 * Filters the sections of the shared order panel: fulfiller id => name and renderer.
		 * The renderer receives the WC_Order.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, array{name: string, render: callable}> $sections Sections.
		 */
		$sections = apply_filters( 'wareferry_order_panel_sections', array() );
		$clean    = array();

		foreach ( is_array( $sections ) ? $sections : array() as $id => $section ) {
			if ( is_array( $section ) && isset( $section['render'] ) && is_callable( $section['render'] ) ) {
				$clean[ (string) $id ] = array(
					'name'     => (string) ( $section['name'] ?? $id ),
					'render'   => $section['render'],
					'relevant' => isset( $section['relevant'] ) && is_callable( $section['relevant'] ) ? $section['relevant'] : null,
				);
			}
		}

		uasort(
			$clean,
			static function ( array $a, array $b ): int {
				return strnatcasecmp( $a['name'], $b['name'] );
			}
		);

		return $clean;
	}

	/**
	 * Title for the panel and the column: the fulfiller's name with one plugin, else generic.
	 */
	public static function title(): string {
		$fulfillers = FulfillerRegistry::all();

		return 1 === count( $fulfillers ) ? (string) reset( $fulfillers ) : __( 'Fulfilment', 'wareferry-for-bigblue' );
	}

	/**
	 * Adds the one panel on the HPOS and legacy order screens.
	 */
	public function add_panel(): void {
		if ( array() === self::sections() ) {
			return;
		}

		$screens = array( 'shop_order' );

		if ( function_exists( 'wc_get_page_screen_id' ) ) {
			$screens[] = wc_get_page_screen_id( 'shop-order' );
		}

		foreach ( array_unique( $screens ) as $screen ) {
			add_meta_box( self::PANEL_ID, self::title(), array( $this, 'render_panel' ), $screen, 'side', 'high' );
		}
	}

	/**
	 * Renders every plugin's section; with more than one, each under its fulfiller's name.
	 *
	 * @param WP_Post|WC_Order|mixed $post_or_order Legacy post or HPOS order.
	 */
	public function render_panel( $post_or_order ): void {
		$order = $post_or_order instanceof WC_Order ? $post_or_order : wc_get_order( $post_or_order instanceof WP_Post ? $post_or_order->ID : 0 );

		if ( ! $order instanceof WC_Order ) {
			return;
		}

		$sections = self::sections();
		$headings = count( $sections ) > 1;

		// With several warehouses, only those this order concerns. A section that cannot say
		// (an older copy of the family layer's contract) is always shown.
		if ( $headings ) {
			$sections = array_filter(
				$sections,
				static function ( array $section ) use ( $order ): bool {
					return null === $section['relevant'] || (bool) call_user_func( $section['relevant'], $order );
				}
			);

			if ( array() === $sections ) {
				echo '<p class="description">' . esc_html__( 'No product in this order is assigned to a warehouse.', 'wareferry-for-bigblue' ) . '</p>';
				return;
			}
		}

		foreach ( $sections as $id => $section ) {
			echo '<div class="wareferry-section" data-fulfiller="' . esc_attr( $id ) . '">';
			if ( $headings ) {
				echo '<h4 style="margin:1em 0 .5em;">' . esc_html( $section['name'] ) . '</h4>';
			}
			call_user_func( $section['render'], $order );
			echo '</div>';
		}
	}

	/**
	 * Adds the one column after the order status.
	 *
	 * @param array<string, string>|mixed $columns Columns.
	 * @return array<string, string>
	 */
	public function add_column( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$result  = array();

		foreach ( $columns as $key => $label ) {
			$result[ $key ] = $label;
			if ( 'order_status' === $key ) {
				$result[ self::COLUMN ] = self::title();
			}
		}

		if ( ! isset( $result[ self::COLUMN ] ) ) {
			$result[ self::COLUMN ] = self::title();
		}

		return $result;
	}

	/**
	 * HPOS cell.
	 *
	 * @param string|mixed   $column Column key.
	 * @param WC_Order|mixed $order  Order.
	 */
	public function render_hpos_cell( $column, $order ): void {
		if ( self::COLUMN === $column && $order instanceof WC_Order ) {
			echo self::cell( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in cell().
		}
	}

	/**
	 * Legacy cell.
	 *
	 * @param string|mixed $column  Column key.
	 * @param int|mixed    $post_id Order id.
	 */
	public function render_legacy_cell( $column, $post_id ): void {
		if ( self::COLUMN !== $column ) {
			return;
		}

		$order = wc_get_order( (int) $post_id );

		if ( $order instanceof WC_Order ) {
			echo self::cell( $order ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in cell().
		}
	}

	/**
	 * One line per shipment, from the shared record: "Fulfiller: state" (just the state when
	 * a single fulfiller is active), or a dash.
	 *
	 * @param WC_Order $order Order.
	 * @return string Escaped HTML.
	 */
	public static function cell( WC_Order $order ): string {
		$entries = ShipmentRecord::all( $order );

		if ( array() === $entries ) {
			return '<span aria-hidden="true">–</span>';
		}

		$named = count( $entries ) > 1 || count( FulfillerRegistry::all() ) > 1;
		$lines = array();

		foreach ( $entries as $id => $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}

			$state   = FulfilmentState::label( (string) ( $entry['status'] ?? FulfilmentState::NONE ) );
			$name    = (string) ( $entry['fulfiller_name'] ?? $id );
			$lines[] = esc_html( $named ? $name . ': ' . $state : $state );
		}

		return implode( '<br>', $lines );
	}
}
