<?php
/**
 * Activation and deactivation.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core;

use Wareferry\Bigblue\Core\Support\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Activation and deactivation routines.
 *
 * Both run outside the normal boot (WooCommerce may not be loaded yet), so they must not
 * depend on any service from the container.
 */
final class Lifecycle {

	/**
	 * Runs on plugin activation.
	 */
	public static function activate(): void {
		$previous = get_option( Options::VERSION );

		update_option( Options::VERSION, WFBIGBLUE_VERSION, true );

		// Settings and secrets are created by the settings screen; secrets must never autoload.
		add_option( Options::SECRETS, array(), '', false );

		/**
		 * Fires after the plugin is activated.
		 *
		 * @since 0.1.0
		 *
		 * @param string|false $previous Version installed before this activation, or false on a fresh install.
		 */
		do_action( 'wfbigblue_activated', $previous );
	}

	/**
	 * Runs on plugin deactivation. Data is kept; uninstall() removes it.
	 */
	public static function deactivate(): void {
		Order\Scheduler::unschedule_all();

		/**
		 * Fires when the plugin is deactivated, so add-ons can unschedule their jobs.
		 *
		 * @since 0.1.0
		 */
		do_action( 'wfbigblue_deactivated' );
	}

	/**
	 * Runs when the plugin is deleted, through Freemius' `after_uninstall` hook.
	 *
	 * Removes the plugin's options. Order and product meta (fulfiller order numbers, tracking) are kept on
	 * purpose: they are part of the store's order history.
	 */
	public static function uninstall(): void {
		foreach ( Options::all() as $option ) {
			delete_option( $option );
		}

		/**
		 * Fires after the plugin has removed its own data on uninstall.
		 *
		 * @since 0.1.0
		 */
		do_action( 'wfbigblue_uninstalled' );
	}
}
