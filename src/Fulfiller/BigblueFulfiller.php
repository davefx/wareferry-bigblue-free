<?php
/**
 * Bigblue fulfiller adapter.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Fulfiller;

use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;
use Wareferry\Bigblue\Core\Http\LoggingHttpClient;
use Wareferry\Bigblue\Core\Http\WpHttpClient;
use Wareferry\Bigblue\Core\Support\Logger;
use Wareferry\Bigblue\Fulfiller\Api\BigblueTransport;
use Wareferry\Bigblue\Fulfiller\Auth\Credentials;

defined( 'ABSPATH' ) || exit;

/**
 * Plugs Bigblue into the shared core.
 */
final class BigblueFulfiller implements FulfillerInterface {

	/**
	 * Option holding the store key of order ids (order_id_key()).
	 */
	public const ORDER_ID_KEY_OPTION = 'wfbigblue_order_id_key';

	/**
	 * Fulfiller id.
	 */
	public function id(): string {
		return 'bigblue';
	}

	/**
	 * Fulfiller brand name.
	 */
	public function name(): string {
		return 'Bigblue';
	}

	/**
	 * Plugin name.
	 */
	public function plugin_name(): string {
		return 'Wareferry for Bigblue';
	}

	/**
	 * Bigblue documents no limit for external_id, so the core's own limit applies.
	 */
	public function reference_max_length(): int {
		return BigblueClient::MAX_REFERENCE_LENGTH;
	}

	/**
	 * API key, tenant code and the optional contact details.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public function settings_fields(): array {
		return array(
			'bigblue_title' => array(
				'title'       => __( 'Bigblue account', 'wareferry-for-bigblue' ),
				'type'        => 'title',
				'description' => __( 'In the Bigblue app, go to Apps → Integrations, click "Use our API" and create an integration for this store. Its settings decide the primary warehouse and whether orders go to the warehouse automatically. Bigblue has no test environment: every request acts on your real account, so try it first with automatic fulfilment turned off.', 'wareferry-for-bigblue' ),
			),
			'api_key'       => array(
				'title'       => __( 'API key', 'wareferry-for-bigblue' ),
				'type'        => 'password',
				'description' => __( 'Bigblue shows it only once, when you create the integration. Revoke it in Bigblue if you stop using the plugin.', 'wareferry-for-bigblue' ),
			),
			'tenant_code'   => array(
				'title'       => __( 'Tenant code (optional)', 'wareferry-for-bigblue' ),
				'type'        => 'text',
				'description' => __( 'The four characters your Bigblue product IDs start with. Leave it empty: the plugin reads it from your catalogue. You only need it while your catalogue is empty.', 'wareferry-for-bigblue' ),
			),
			'send_email'    => array(
				'title'       => __( 'Customer email', 'wareferry-for-bigblue' ),
				'type'        => 'checkbox',
				'label'       => __( 'Send it to Bigblue with each order', 'wareferry-for-bigblue' ),
				'default'     => 'no',
				'description' => __( 'Bigblue does not need it to ship. It uses it for shipping notifications.', 'wareferry-for-bigblue' ),
			),
			'send_phone'    => array(
				'title'       => __( 'Customer phone', 'wareferry-for-bigblue' ),
				'type'        => 'checkbox',
				'label'       => __( 'Send it to Bigblue with each order', 'wareferry-for-bigblue' ),
				'default'     => 'no',
				'description' => __( 'Bigblue does not need it to ship. Turn it on if your carriers ask for it: some use it for delivery updates.', 'wareferry-for-bigblue' ),
			),
		);
	}

	/**
	 * Secret keys.
	 *
	 * @return string[]
	 */
	public function secret_fields(): array {
		return array( 'api_key' );
	}

	/**
	 * Builds the real client from the stored settings. Order ids are derived from a store key and
	 * the reference, so two stores on one Bigblue account never share an order id (see
	 * order_id_key()); customer notifications use the site language.
	 *
	 * @param array<string, string> $settings Stored settings and secrets.
	 * @param Logger                $logger   Logger for API traffic.
	 */
	public function create_client( array $settings, Logger $logger ): FulfilmentClientInterface {
		$http = new LoggingHttpClient( new WpHttpClient( 'wareferry-for-bigblue/' . WFBIGBLUE_VERSION ), $logger );

		return new BigblueClient(
			new BigblueTransport( new Credentials( $settings['api_key'] ?? '', $settings['tenant_code'] ?? '' ), $http ),
			self::order_id_key(),
			substr( (string) get_locale(), 0, 2 ),
			'yes' === ( $settings['send_email'] ?? 'no' ),
			'yes' === ( $settings['send_phone'] ?? 'no' )
		);
	}

	/**
	 * The store key mixed into Bigblue order ids, stored the first time it is needed.
	 *
	 * Bigblue finds an order only by its id, and the plugin derives that id instead of storing
	 * it per order. The key used to be the home URL itself, so moving the site to another domain
	 * changed every id and the plugin lost track of the orders sent before. The key is now kept
	 * in its own option. Its first value is the home URL (without scheme) at that moment, which
	 * is exactly the old key, so orders already sent keep their ids. Later URL changes do not
	 * change it. It is not removed on uninstall, like the order meta, so a reinstall still finds
	 * the orders.
	 */
	public static function order_id_key(): string {
		$stored = get_option( self::ORDER_ID_KEY_OPTION, '' );

		if ( is_string( $stored ) && '' !== $stored ) {
			return $stored;
		}

		$key = (string) preg_replace( '#^https?://#i', '', untrailingslashit( home_url() ) );
		add_option( self::ORDER_ID_KEY_OPTION, $key );

		return $key;
	}

	/**
	 * Words that identify Bigblue's own connector in a REST key description.
	 *
	 * @return string[]
	 */
	public function pull_connector_hints(): array {
		return array( 'bigblue' );
	}

	/**
	 * Where order data goes, for the privacy policy text.
	 */
	public function privacy_destination(): string {
		return __( 'Bigblue\'s API servers (api.bigblue.co)', 'wareferry-for-bigblue' );
	}
}
