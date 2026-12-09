<?php
/**
 * Family layer: assistant to move products from one fulfiller to another.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Family;

use WC_Product;
use WP_Query;
use Wareferry\Bigblue\Core\Products\Assignment;
use Wareferry\Bigblue\Core\Products\FulfillerRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Tools → "Wareferry: switch fulfiller". Picks products by current fulfiller and category,
 * previews them with a SKU check for the new fulfiller, and reassigns them. It also lists the
 * open shipments of each fulfiller, so the merchant knows when the old plugin can go.
 *
 * Orders already sent stay with the fulfiller that received them: the assistant only changes
 * where new orders go.
 */
final class MigrationAssistant {

	public const PAGE   = 'wareferry-migration';
	public const ACTION = 'wareferry_migrate';

	/**
	 * Selector value for "any fulfiller" ('' ) and for "no fulfiller".
	 */
	public const NONE = '__none';

	/**
	 * Most products reassigned in one go.
	 */
	public const MAX_PRODUCTS = 2000;

	/**
	 * Products listed in the preview.
	 */
	private const PREVIEW_ROWS = 50;

	/**
	 * Hooks the page and the action.
	 */
	public function register(): void {
		add_action( 'admin_menu', array( $this, 'menu' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
	}

	/**
	 * Adds the page under Tools.
	 */
	public function menu(): void {
		add_management_page(
			__( 'Wareferry: switch fulfiller', 'wareferry-for-bigblue' ),
			__( 'Wareferry: switch fulfiller', 'wareferry-for-bigblue' ),
			'manage_woocommerce',
			self::PAGE,
			array( $this, 'render' )
		);
	}

	/**
	 * Ids of the products and variations a selection covers.
	 *
	 * - From a fulfiller: products and variations assigned to it.
	 * - From none: products (not variations, which inherit) without a fulfiller.
	 * - From any: every product.
	 * A category limits products directly and variations through their parent.
	 *
	 * @param string $from     Fulfiller id, NONE, or '' for any.
	 * @param int    $category Product category term id, or 0.
	 * @return int[]
	 */
	public static function select( string $from, int $category ): array {
		$args = array(
			'post_type'              => self::NONE === $from || '' === $from ? 'product' : array( 'product', 'product_variation' ),
			'post_status'            => array( 'publish', 'private', 'draft', 'pending', 'future' ),
			'posts_per_page'         => self::MAX_PRODUCTS,
			'fields'                 => 'ids',
			'no_found_rows'          => true,
			'update_post_term_cache' => false,
			'orderby'                => 'ID',
			'order'                  => 'ASC',
		);

		if ( self::NONE === $from ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin tool.
				'relation' => 'OR',
				array(
					'key'     => Assignment::META_FULFILLER,
					'compare' => 'NOT EXISTS',
				),
				array(
					'key'   => Assignment::META_FULFILLER,
					'value' => '',
				),
			);
		} elseif ( '' !== $from ) {
			$args['meta_query'] = array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin tool.
				array(
					'key'   => Assignment::META_FULFILLER,
					'value' => $from,
				),
			);
		}

		$ids = array_map( 'intval', ( new WP_Query( $args ) )->posts );

		if ( $category <= 0 ) {
			return $ids;
		}

		$in_category = array_map(
			'intval',
			( new WP_Query(
				array(
					'post_type'      => 'product',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'no_found_rows'  => true,
					'tax_query'      => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Admin tool.
						array(
							'taxonomy' => 'product_cat',
							'terms'    => $category,
						),
					),
				)
			) )->posts
		);

		return array_values(
			array_filter(
				$ids,
				static function ( int $id ) use ( $in_category ): bool {
					$parent = (int) wp_get_post_parent_id( $id );

					return in_array( $id, $in_category, true ) || ( $parent > 0 && in_array( $parent, $in_category, true ) );
				}
			)
		);
	}

	/**
	 * Preview rows: product, SKU the new fulfiller would receive, and whether it is missing.
	 *
	 * @param int[]  $ids Product ids.
	 * @param string $to  Target fulfiller id, or NONE.
	 * @return array<int, array{id: int, name: string, sku: string, missing_sku: bool}>
	 */
	public static function preview( array $ids, string $to ): array {
		$rows = array();

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			$sku    = self::NONE === $to ? '' : Assignment::sku_for( $product, $to );
			$rows[] = array(
				'id'          => $id,
				'name'        => $product->get_formatted_name(),
				'sku'         => $sku,
				'missing_sku' => self::NONE !== $to && '' === $sku && ! $product->is_type( 'variable' ),
			);
		}

		return $rows;
	}

	/**
	 * Reassigns products.
	 *
	 * @param int[]  $ids Product ids.
	 * @param string $to  Target fulfiller id, or NONE to clear.
	 * @return int Products changed.
	 */
	public static function apply( array $ids, string $to ): int {
		$changed = 0;

		foreach ( array_slice( $ids, 0, self::MAX_PRODUCTS ) as $id ) {
			$product = wc_get_product( $id );

			if ( ! $product instanceof WC_Product ) {
				continue;
			}

			Assignment::assign( $product, self::NONE === $to ? '' : $to );
			$product->save();
			++$changed;
		}

		return $changed;
	}

	/**
	 * Open shipments per fulfiller, as each active plugin reports them.
	 *
	 * @return array<string, int>
	 */
	public static function open_shipments(): array {
		/**
		 * Filters the open shipments (sent, not yet delivered or cancelled) per fulfiller id.
		 * Each Wareferry plugin adds its own.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, int> $counts Fulfiller id => open shipments.
		 */
		$counts = apply_filters( 'wareferry_open_shipments', array() );

		return is_array( $counts ) ? array_map( 'intval', $counts ) : array();
	}

	/**
	 * Request value.
	 *
	 * @param string $key Key.
	 */
	private static function arg( string $key ): string {
		// phpcs:ignore WordPress.Security.NonceVerification -- Read-only form values; the action checks its nonce.
		return isset( $_REQUEST[ $key ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $key ] ) ) : '';
	}

	/**
	 * The page.
	 */
	public function render(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$active   = FulfillerRegistry::all();
		$orphaned = array_diff_key( Conflicts::assigned(), $active );
		$from     = self::arg( 'from' );
		$to       = self::arg( 'to' );
		$category = absint( self::arg( 'category' ) );

		echo '<div class="wrap"><h1>' . esc_html__( 'Wareferry: switch fulfiller', 'wareferry-for-bigblue' ) . '</h1>';
		echo '<p>' . esc_html__( 'Choose which products move and where. Orders already sent stay with the fulfiller that received them; only new orders go to the new one.', 'wareferry-for-bigblue' ) . '</p>';

		$notice = get_transient( 'wareferry_migration_notice_' . get_current_user_id() );
		if ( is_string( $notice ) && '' !== $notice ) {
			delete_transient( 'wareferry_migration_notice_' . get_current_user_id() );
			echo '<div class="notice notice-success"><p>' . esc_html( $notice ) . '</p></div>';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
		if ( isset( $_GET['moved'] ) ) {
			/* translators: %d: number of products. */
			echo '<div class="notice notice-success"><p>' . esc_html( sprintf( _n( '%d product reassigned.', '%d products reassigned.', absint( $_GET['moved'] ), 'wareferry-for-bigblue' ), absint( $_GET['moved'] ) ) ) . '</p></div>'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only result notice.
		}

		$from_options = array(
			''         => __( 'Any fulfiller', 'wareferry-for-bigblue' ),
			self::NONE => __( 'Not sent to a warehouse', 'wareferry-for-bigblue' ),
		) + $active;
		foreach ( array_keys( $orphaned ) as $id ) {
			/* translators: %s: fulfiller id. */
			$from_options[ $id ] = sprintf( __( '%s (plugin not active)', 'wareferry-for-bigblue' ), $id );
		}

		$to_options = array( self::NONE => __( 'Not sent to a warehouse', 'wareferry-for-bigblue' ) ) + $active;

		echo '<form method="get"><input type="hidden" name="page" value="' . esc_attr( self::PAGE ) . '"><table class="form-table"><tbody>';
		echo '<tr><th>' . esc_html__( 'Products now fulfilled by', 'wareferry-for-bigblue' ) . '</th><td>' . self::select_html( 'from', $from_options, $from ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in select_html().
		echo '<tr><th>' . esc_html__( 'In category', 'wareferry-for-bigblue' ) . '</th><td>';
		wp_dropdown_categories(
			array(
				'taxonomy'        => 'product_cat',
				'name'            => 'category',
				'selected'        => $category,
				'show_option_all' => __( 'Any category', 'wareferry-for-bigblue' ),
				'hide_empty'      => false,
				'hierarchical'    => true,
			)
		);
		echo '</td></tr>';
		echo '<tr><th>' . esc_html__( 'Move them to', 'wareferry-for-bigblue' ) . '</th><td>' . self::select_html( 'to', $to_options, '' !== $to ? $to : self::NONE ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in select_html().
		echo '</tbody></table>';
		submit_button( __( 'Preview', 'wareferry-for-bigblue' ), 'secondary', 'preview', false );
		echo '</form>';

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only preview.
		if ( isset( $_GET['preview'] ) && '' !== $to ) {
			$this->render_preview( $from, $to, $category, $from_options, $to_options );
		}

		$this->render_open_shipments( $active );

		/**
		 * Lets Pro add sections to the assistant (scheduled switches, re-sending unpicked
		 * orders).
		 *
		 * @since 0.1.0
		 *
		 * @param string $from Current "from" selection.
		 * @param string $to   Current "to" selection.
		 */
		do_action( 'wareferry_migration_page_end', $from, $to );

		echo '</div>';
	}

	/**
	 * Preview and confirmation.
	 *
	 * @param string                $from         From.
	 * @param string                $to           To.
	 * @param int                   $category     Category.
	 * @param array<string, string> $from_options From labels.
	 * @param array<string, string> $to_options   To labels.
	 */
	private function render_preview( string $from, string $to, int $category, array $from_options, array $to_options ): void {
		$ids     = self::select( $from, $category );
		$rows    = self::preview( array_slice( $ids, 0, self::PREVIEW_ROWS ), $to );
		$missing = count(
			array_filter(
				self::preview( $ids, $to ),
				static function ( array $row ): bool {
					return $row['missing_sku'];
				}
			)
		);

		echo '<h2>' . esc_html__( 'Preview', 'wareferry-for-bigblue' ) . '</h2>';

		if ( array() === $ids ) {
			echo '<p>' . esc_html__( 'No product matches.', 'wareferry-for-bigblue' ) . '</p>';
			return;
		}

		echo '<p>' . esc_html(
			sprintf(
				/* translators: 1: number of products, 2: current fulfiller, 3: new fulfiller. */
				_n( '%1$d product from "%2$s" to "%3$s".', '%1$d products from "%2$s" to "%3$s".', count( $ids ), 'wareferry-for-bigblue' ),
				count( $ids ),
				$from_options[ $from ] ?? $from,
				$to_options[ $to ] ?? $to
			)
		) . '</p>';

		if ( $missing > 0 ) {
			/* translators: %d: number of products. */
			echo '<div class="notice notice-warning inline"><p>' . esc_html( sprintf( _n( '%d product has no SKU, so the new fulfiller could not receive it. Add a SKU, or a SKU override for that fulfiller, before sending orders.', '%d products have no SKU, so the new fulfiller could not receive them. Add a SKU, or a SKU override for that fulfiller, before sending orders.', $missing, 'wareferry-for-bigblue' ), $missing ) ) . '</p></div>';
		}

		echo '<table class="widefat striped" style="max-width:60em"><thead><tr><th>' . esc_html__( 'Product', 'wareferry-for-bigblue' ) . '</th><th>' . esc_html__( 'SKU sent', 'wareferry-for-bigblue' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $row ) {
			echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( (int) ( wp_get_post_parent_id( $row['id'] ) ? wp_get_post_parent_id( $row['id'] ) : $row['id'] ) ) ) . '">' . esc_html( $row['name'] ) . '</a></td>';
			echo '<td>' . ( $row['missing_sku'] ? '<strong>' . esc_html__( 'Missing', 'wareferry-for-bigblue' ) . '</strong>' : esc_html( '' !== $row['sku'] ? $row['sku'] : '—' ) ) . '</td></tr>';
		}
		echo '</tbody></table>';

		if ( count( $ids ) > self::PREVIEW_ROWS ) {
			/* translators: %d: number of products not listed. */
			echo '<p class="description">' . esc_html( sprintf( __( 'And %d more.', 'wareferry-for-bigblue' ), count( $ids ) - self::PREVIEW_ROWS ) ) . '</p>';
		}

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '">';
		echo '<input type="hidden" name="from" value="' . esc_attr( $from ) . '"><input type="hidden" name="to" value="' . esc_attr( $to ) . '"><input type="hidden" name="category" value="' . esc_attr( (string) $category ) . '">';

		/**
		 * Lets Pro add fields to the confirmation (e.g. a date to schedule the switch).
		 *
		 * @since 0.1.0
		 */
		do_action( 'wareferry_migration_confirm_fields' );
		/* translators: %d: number of products. */
		submit_button( sprintf( _n( 'Reassign %d product', 'Reassign %d products', min( count( $ids ), self::MAX_PRODUCTS ), 'wareferry-for-bigblue' ), min( count( $ids ), self::MAX_PRODUCTS ) ), 'primary', 'submit', false );
		echo '</form>';
	}

	/**
	 * Open shipments per fulfiller.
	 *
	 * @param array<string, string> $active Active fulfillers.
	 */
	private function render_open_shipments( array $active ): void {
		$counts = self::open_shipments();

		echo '<h2>' . esc_html__( 'Open shipments', 'wareferry-for-bigblue' ) . '</h2>';
		echo '<p>' . esc_html__( 'A fulfiller\'s plugin can be retired once it has no open shipments: tracking of those orders keeps syncing only while it is active.', 'wareferry-for-bigblue' ) . '</p>';
		echo '<table class="widefat striped" style="max-width:30em"><tbody>';
		foreach ( $active as $id => $name ) {
			echo '<tr><td>' . esc_html( $name ) . '</td><td>' . esc_html( (string) ( $counts[ $id ] ?? 0 ) ) . '</td></tr>';
		}
		echo '</tbody></table>';
	}

	/**
	 * A select.
	 *
	 * @param string                $name     Field name.
	 * @param array<string, string> $options  Value => label.
	 * @param string                $selected Selected value.
	 * @return string Escaped HTML.
	 */
	private static function select_html( string $name, array $options, string $selected ): string {
		$html = '<select name="' . esc_attr( $name ) . '">';
		foreach ( $options as $value => $label ) {
			$html .= '<option value="' . esc_attr( (string) $value ) . '"' . selected( $selected, (string) $value, false ) . '>' . esc_html( $label ) . '</option>';
		}

		return $html . '</select>';
	}

	/**
	 * Applies a confirmed reassignment.
	 */
	public function handle(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'wareferry-for-bigblue' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$to = self::arg( 'to' );

		if ( self::NONE !== $to && ! isset( FulfillerRegistry::all()[ $to ] ) ) {
			wp_die( esc_html__( 'Choose an active fulfiller.', 'wareferry-for-bigblue' ), '', array( 'response' => 400 ) );
		}

		/**
		 * Lets Pro take over a confirmed switch (e.g. schedule it for a date). Return a
		 * non-empty result notice to stop the immediate reassignment.
		 *
		 * @since 0.1.0
		 *
		 * @param string $notice   Result notice; '' to reassign now.
		 * @param string $from     From.
		 * @param string $to       To.
		 * @param int    $category Category.
		 */
		$notice = (string) apply_filters( 'wareferry_migration_intercept', '', self::arg( 'from' ), $to, absint( self::arg( 'category' ) ) );

		if ( '' !== $notice ) {
			set_transient( 'wareferry_migration_notice_' . get_current_user_id(), $notice, MINUTE_IN_SECONDS );
			wp_safe_redirect( add_query_arg( array( 'page' => self::PAGE ), admin_url( 'tools.php' ) ) );
			exit;
		}

		$moved = self::apply( self::select( self::arg( 'from' ), absint( self::arg( 'category' ) ) ), $to );

		wp_safe_redirect(
			add_query_arg(
				array(
					'page'  => self::PAGE,
					'moved' => $moved,
				),
				admin_url( 'tools.php' )
			)
		);
		exit;
	}
}
