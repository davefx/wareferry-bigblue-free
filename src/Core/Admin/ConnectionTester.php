<?php
/**
 * "Test connection" AJAX endpoint.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Admin;

use Throwable;
use Wareferry\Bigblue\Core\Fulfilment\ApiException;
use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Fulfilment\Mock\MockFulfilmentClient;

defined( 'ABSPATH' ) || exit;

/**
 * Runs test_connection() against the saved settings and reports the outcome as JSON.
 */
final class ConnectionTester {

	public const ACTION = 'wfbigblue_test_connection';

	/**
	 * Builds the client to test.
	 *
	 * @var callable(): FulfilmentClientInterface
	 */
	private $client_factory;

	/**
	 * Constructor.
	 *
	 * @param callable(): FulfilmentClientInterface $client_factory Builds the client from saved settings.
	 */
	public function __construct( callable $client_factory ) {
		$this->client_factory = $client_factory;
	}

	/**
	 * Hooks the AJAX handler and the settings screen script.
	 */
	public function register(): void {
		add_action( 'wp_ajax_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueues the button script on the plugin's settings section only.
	 */
	public function enqueue(): void {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		if ( 'wc-settings' !== $page || SettingsIntegration::ID !== $section ) {
			return;
		}

		wp_enqueue_script( 'wfbigblue-admin-settings', WFBIGBLUE_PLUGIN_URL . 'assets/js/admin-settings.js', array(), WFBIGBLUE_VERSION, true );
		wp_localize_script(
			'wfbigblue-admin-settings',
			'wfbigblueSettings',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'action'  => self::ACTION,
				'nonce'   => wp_create_nonce( self::ACTION ),
				'testing' => __( 'Testing…', 'wareferry-for-bigblue' ),
				'failed'  => __( 'The test could not run.', 'wareferry-for-bigblue' ),
			)
		);
	}

	/**
	 * AJAX handler.
	 */
	public function handle(): void {
		check_ajax_referer( self::ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'wareferry-for-bigblue' ) ), 403 );
		}

		wp_send_json( self::result( $this->client_factory ) );
	}

	/**
	 * Runs the test and returns the JSON payload (separate from handle() so it can be tested).
	 *
	 * @param callable(): FulfilmentClientInterface $client_factory Builds the client.
	 * @return array{success: bool, data: array{message: string}}
	 */
	public static function result( callable $client_factory ): array {
		try {
			$client = $client_factory();
			$client->test_connection();

			if ( $client instanceof MockFulfilmentClient ) {
				return array(
					'success' => true,
					'data'    => array(
						'message' => sprintf(
							/* translators: %s: PHP code to add to wp-config.php. */
							__( 'Connected to the simulated warehouse: no request left this site, so your credentials were not checked. To test them, add %s to wp-config.php.', 'wareferry-for-bigblue' ),
							"define( 'WFBIGBLUE_MOCK_API', false );"
						),
					),
				);
			}

			return array(
				'success' => true,
				'data'    => array( 'message' => __( 'Connected. The credentials and account were accepted.', 'wareferry-for-bigblue' ) ),
			);
		} catch ( ApiException $e ) {
			$error = $e->get_error();

			return array(
				'success' => false,
				'data'    => array(
					'message' => sprintf(
						/* translators: 1: error message from the fulfiller, 2: error code. */
						__( 'Connection failed: %1$s (%2$s)', 'wareferry-for-bigblue' ),
						$error->get_message(),
						'' !== $error->get_carrier_code() ? $error->get_carrier_code() : $error->get_code()
					),
				),
			);
		} catch ( Throwable $e ) {
			return array(
				'success' => false,
				'data'    => array( 'message' => __( 'Connection failed: the settings are incomplete or invalid.', 'wareferry-for-bigblue' ) ),
			);
		}
	}
}
