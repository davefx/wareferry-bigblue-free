<?php
/**
 * "Fulfilled by" fields on the product and variation edit screens.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Products;

use WC_Product;
use WP_Post;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the family-wide "Fulfilled by" selector and this fulfiller's optional SKU override.
 *
 * With several Wareferry plugins active, each hooks this class. The shared selector is rendered
 * and saved once (`wareferry_product_selector_rendered`), while each plugin adds only its own
 * SKU field.
 */
final class ProductFields {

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
	 * Hooks the fields.
	 */
	public function register(): void {
		add_action( 'woocommerce_product_options_shipping', array( $this, 'render_product' ) );
		add_action( 'woocommerce_admin_process_product_object', array( $this, 'save_product' ) );
		add_action( 'woocommerce_product_after_variable_attributes', array( $this, 'render_variation' ), 10, 3 );
		add_action( 'woocommerce_save_product_variation', array( $this, 'save_variation' ), 10, 2 );
		add_action( 'woocommerce_product_bulk_edit_end', array( $this, 'render_bulk' ) );
		add_action( 'woocommerce_product_bulk_edit_save', array( $this, 'save_bulk' ) );
	}

	/**
	 * Request field of the bulk-edit selector (shared by the family).
	 */
	public const BULK_FIELD = '_wareferry_fulfiller_bulk';

	/**
	 * Bulk-edit value that clears the assignment ('' means "no change").
	 */
	public const BULK_NONE = '__none';

	/**
	 * "Fulfilled by" in WooCommerce's product bulk edit, rendered once per request however many
	 * Wareferry plugins are active. It is how products move to another fulfiller in bulk.
	 */
	public function render_bulk(): void {
		if ( did_action( 'wareferry_bulk_selector_rendered' ) ) {
			return;
		}

		/**
		 * Marks the shared bulk-edit selector as rendered in this request (Wareferry family).
		 *
		 * @since 0.1.0
		 */
		do_action( 'wareferry_bulk_selector_rendered' );

		$options = array(
			''              => __( '— No change —', 'wareferry-for-bigblue' ),
			self::BULK_NONE => __( 'Not sent to a warehouse', 'wareferry-for-bigblue' ),
		) + FulfillerRegistry::all();

		echo '<label><span class="title">' . esc_html__( 'Fulfilled by', 'wareferry-for-bigblue' ) . '</span><span class="input-text-wrap"><select class="wareferry-fulfiller" name="' . esc_attr( self::BULK_FIELD ) . '">';
		foreach ( $options as $value => $label ) {
			echo '<option value="' . esc_attr( (string) $value ) . '">' . esc_html( $label ) . '</option>';
		}
		echo '</select></span></label>';
	}

	/**
	 * Applies the bulk-edit selector to one product. WordPress verified the bulk-posts nonce
	 * before WooCommerce fires this hook, after its own save, so the product is saved again
	 * here. With several Wareferry plugins active, only the first one applies it.
	 *
	 * @param WC_Product|mixed $product Product.
	 */
	public function save_bulk( $product ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Verified by WordPress (bulk-posts) before WooCommerce's bulk edit.
		$value = isset( $_REQUEST[ self::BULK_FIELD ] ) ? sanitize_key( wp_unslash( $_REQUEST[ self::BULK_FIELD ] ) ) : '';

		if ( ! $product instanceof WC_Product || '' === $value || ! empty( $GLOBALS['wareferry_bulk_saved'][ $product->get_id() ] ) ) {
			return;
		}

		$GLOBALS['wareferry_bulk_saved'][ $product->get_id() ] = true;

		Assignment::assign( $product, self::BULK_NONE === $value ? '' : $value );
		$product->save();
	}

	/**
	 * Selector options: none, every active fulfiller, and an unknown stored value kept as is.
	 *
	 * @param string $current     Stored value.
	 * @param string $empty_label Label of the empty option.
	 * @return array<string, string>
	 */
	public static function options( string $current, string $empty_label ): array {
		$options = array( '' => $empty_label ) + FulfillerRegistry::all();

		if ( '' !== $current && ! isset( $options[ $current ] ) ) {
			/* translators: %s: fulfiller id. */
			$options[ $current ] = sprintf( __( '%s (plugin not active)', 'wareferry-for-bigblue' ), $current );
		}

		return $options;
	}

	/**
	 * Fields on the product's Shipping tab.
	 */
	public function render_product(): void {
		global $product_object;

		if ( ! $product_object instanceof WC_Product ) {
			return;
		}

		echo '<div class="options_group">';

		if ( ! did_action( 'wareferry_product_selector_rendered' ) ) {
			$current = (string) $product_object->get_meta( Assignment::META_FULFILLER );

			woocommerce_wp_select(
				array(
					'id'          => Assignment::META_FULFILLER,
					'label'       => __( 'Fulfilled by', 'wareferry-for-bigblue' ),
					'options'     => self::options( $current, __( 'Not sent to a warehouse', 'wareferry-for-bigblue' ) ),
					'value'       => $current,
					'desc_tip'    => true,
					'description' => __( 'The warehouse that stores and ships this product. Orders send each product to its warehouse only.', 'wareferry-for-bigblue' ),
				)
			);

			/**
			 * Marks the shared "Fulfilled by" selector as rendered in this request (Wareferry family).
			 *
			 * @since 0.1.0
			 */
			do_action( 'wareferry_product_selector_rendered' );
		}

		woocommerce_wp_text_input(
			array(
				'id'          => Assignment::META_SKU . $this->fulfiller->id(),
				/* translators: %s: fulfiller name. */
				'label'       => sprintf( __( 'SKU at %s', 'wareferry-for-bigblue' ), $this->fulfiller->name() ),
				'value'       => (string) $product_object->get_meta( Assignment::META_SKU . $this->fulfiller->id() ),
				'placeholder' => (string) $product_object->get_sku(),
				'desc_tip'    => true,
				'description' => __( 'Only if this warehouse knows the product by a code other than its SKU.', 'wareferry-for-bigblue' ),
			)
		);

		echo '</div>';
	}

	/**
	 * Saves the product fields. WooCommerce has verified the product nonce before this hook.
	 *
	 * @param WC_Product $product Product being saved.
	 */
	public function save_product( $product ): void {
		if ( ! $product instanceof WC_Product ) {
			return;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce (woocommerce_meta_nonce) before woocommerce_admin_process_product_object.
		if ( isset( $_POST[ Assignment::META_FULFILLER ] ) ) {
			Assignment::assign( $product, sanitize_key( wp_unslash( $_POST[ Assignment::META_FULFILLER ] ) ) );
		}

		$sku_key = Assignment::META_SKU . $this->fulfiller->id();
		if ( isset( $_POST[ $sku_key ] ) ) {
			self::set_sku( $product, $sku_key, sanitize_text_field( wp_unslash( $_POST[ $sku_key ] ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
	}

	/**
	 * Fields inside each variation.
	 *
	 * @param int     $loop           Variation index.
	 * @param mixed   $variation_data Unused.
	 * @param WP_Post $variation      Variation post.
	 */
	public function render_variation( $loop, $variation_data, $variation ): void {
		$product = $variation instanceof WP_Post ? wc_get_product( $variation->ID ) : null;

		if ( ! $product instanceof WC_Product ) {
			return;
		}

		// Shared across Wareferry plugins: the selector of each variation is rendered once.
		if ( empty( $GLOBALS['wareferry_variation_selectors'][ (int) $loop ] ) ) {
			$GLOBALS['wareferry_variation_selectors'][ (int) $loop ] = true;

			$current = (string) $product->get_meta( Assignment::META_FULFILLER );

			woocommerce_wp_select(
				array(
					'id'            => Assignment::META_FULFILLER . '_' . (int) $loop,
					'name'          => Assignment::META_FULFILLER . '[' . (int) $loop . ']',
					'label'         => __( 'Fulfilled by', 'wareferry-for-bigblue' ),
					'options'       => self::options( $current, __( 'Same as parent', 'wareferry-for-bigblue' ) ),
					'value'         => $current,
					'wrapper_class' => 'form-row form-row-first',
				)
			);
		}

		$sku_key = Assignment::META_SKU . $this->fulfiller->id();

		woocommerce_wp_text_input(
			array(
				'id'            => $sku_key . '_' . (int) $loop,
				'name'          => $sku_key . '[' . (int) $loop . ']',
				/* translators: %s: fulfiller name. */
				'label'         => sprintf( __( 'SKU at %s', 'wareferry-for-bigblue' ), $this->fulfiller->name() ),
				'value'         => (string) $product->get_meta( $sku_key ),
				'wrapper_class' => 'form-row form-row-last',
			)
		);
	}

	/**
	 * Saves one variation's fields. WooCommerce verified the variations nonce before this hook.
	 *
	 * @param int $variation_id Variation id.
	 * @param int $index        Variation index in the form.
	 */
	public function save_variation( $variation_id, $index ): void {
		$variation = wc_get_product( (int) $variation_id );

		if ( ! $variation instanceof WC_Product ) {
			return;
		}

		$index   = (int) $index;
		$sku_key = Assignment::META_SKU . $this->fulfiller->id();

		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified by WooCommerce (save-variations nonce) before woocommerce_save_product_variation.
		if ( isset( $_POST[ Assignment::META_FULFILLER ][ $index ] ) ) {
			Assignment::assign( $variation, sanitize_key( wp_unslash( $_POST[ Assignment::META_FULFILLER ][ $index ] ) ) );
		}

		if ( isset( $_POST[ $sku_key ][ $index ] ) ) {
			self::set_sku( $variation, $sku_key, sanitize_text_field( wp_unslash( $_POST[ $sku_key ][ $index ] ) ) );
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$variation->save();
	}

	/**
	 * Stores or clears a SKU override.
	 *
	 * @param WC_Product $product Product.
	 * @param string     $key     Meta key.
	 * @param string     $value   Value.
	 */
	private static function set_sku( WC_Product $product, string $key, string $value ): void {
		if ( '' === trim( $value ) ) {
			$product->delete_meta_data( $key );
		} else {
			$product->update_meta_data( $key, trim( $value ) );
		}
	}
}
