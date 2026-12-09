<?php
/**
 * "More plugins": the author's other plugins, at the bottom of the plugin's own settings.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Family;

defined( 'ABSPATH' ) || exit;

/**
 * A discreet link at the end of the plugin's settings page. Clicking it lists the author's
 * other plugins (DFX Plugin Showcase) on the same page, with a link to hide them again. No
 * section, menu, banner or notice of its own, and nothing is downloaded until an administrator
 * opens it.
 */
final class MorePlugins {

	/**
	 * Query argument that opens the list.
	 */
	public const QUERY_ARG = 'more-plugins';

	/**
	 * Catalog id of the Wareferry family, never listed here.
	 */
	public const CATALOG_ID = 'wareferry';

	/**
	 * Whether the current request asks for the list. A display switch, not an action, so no
	 * nonce is involved.
	 */
	public static function is_open(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only display switch.
		return isset( $_GET[ self::QUERY_ARG ] ) && '1' === $_GET[ self::QUERY_ARG ];
	}

	/**
	 * Prints the link, or the list with a link to hide it.
	 *
	 * @param bool   $open Whether the list is open.
	 * @param string $url  The settings page URL.
	 */
	public static function render( bool $open, string $url ): void {
		$label = function_exists( 'dfx_plugin_showcase_label' ) ? dfx_plugin_showcase_label() : 'More plugins';

		echo '<div class="wareferry-more-plugins" style="margin-top:2em;border-top:1px solid #dcdcde;padding-top:1em;">';

		if ( ! $open || ! function_exists( 'dfx_plugin_showcase_render' ) ) {
			echo '<p><a href="' . esc_url( add_query_arg( self::QUERY_ARG, '1', $url ) ) . '#wareferry-more-plugins">' . esc_html( $label ) . ' &rsaquo;</a></p></div>';
			return;
		}

		echo '<h2 id="wareferry-more-plugins">' . esc_html( $label ) . '</h2>';
		echo '<p><a href="' . esc_url( remove_query_arg( self::QUERY_ARG, $url ) ) . '">' . esc_html__( 'Hide', 'wareferry-for-bigblue' ) . '</a></p>';
		// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- Not a WP_Query: the showcase's own argument (catalog ids not to list).
		dfx_plugin_showcase_render( array( 'exclude' => self::CATALOG_ID ) );
		echo '</div>';
	}
}
