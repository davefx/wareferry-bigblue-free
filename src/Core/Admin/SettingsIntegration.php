<?php

/**
 * Settings screen under WooCommerce → Settings → Integration.
 *
 * @package Wareferry\Bigblue
 */
namespace Wareferry\Bigblue\Core\Admin;

use Exception;
use Throwable;
use WC_Integration;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;
use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Fulfilment\ListsServicesInterface;
use Wareferry\Bigblue\Core\Fulfilment\ListsWarehousesInterface;
use Wareferry\Bigblue\Core\Family\MorePlugins;
use Wareferry\Bigblue\Core\Order\ReferencePrefix;
use Wareferry\Bigblue\Core\Plugin;
use Wareferry\Bigblue\Core\Settings\SettingsStore;
defined( 'ABSPATH' ) || exit;
/**
 * The plugin's settings, built with the WooCommerce settings API.
 *
 * WooCommerce instantiates integrations by class name, so this reads the fulfiller and the
 * settings store from the running plugin. Settings are stored in Options::SETTINGS (the
 * integration's own option name, because plugin_id is empty and id is the plugin prefix) and
 * secrets in Options::SECRETS, through SettingsStore.
 */
class SettingsIntegration extends WC_Integration {
    public const ID = 'wfbigblue';

    /**
     * Warehouse/service lists are cached this long.
     */
    private const LIST_CACHE_TTL = 12 * HOUR_IN_SECONDS;

    /**
     * The fulfiller.
     *
     * @var FulfillerInterface
     */
    private FulfillerInterface $fulfiller;

    /**
     * Settings store.
     *
     * @var SettingsStore
     */
    private SettingsStore $store;

    /**
     * Constructor (called by WooCommerce).
     */
    public function __construct() {
        $plugin = Plugin::instance();
        $this->fulfiller = $plugin->fulfiller();
        $this->store = $plugin->container()->get( 'settings' );
        $this->plugin_id = '';
        $this->id = self::ID;
        $this->method_title = $this->fulfiller->name();
        $this->method_description = sprintf( 
            /* translators: %s: fulfiller name. */
            __( 'Send orders to your %s warehouse and follow them until delivery. Your fulfiller never gets access to your store: only the orders and fields it needs are sent.', 'wareferry-for-bigblue' ),
            $this->fulfiller->name()
         );
        $this->init_form_fields();
        $this->init_settings();
        add_action( 'woocommerce_update_options_integration_' . $this->id, array($this, 'save') );
    }

    /**
     * Fulfiller fields, then the core's own.
     */
    public function init_form_fields() : void {
        // Secrets are not autoloaded: read them only where the form can be shown.
        $secrets = ( is_admin() ? $this->store->secrets() : array() );
        $fields = $this->fulfiller->settings_fields();
        foreach ( $this->fulfiller->secret_fields() as $key ) {
            if ( isset( $fields[$key] ) && '' !== ($secrets[$key] ?? '') ) {
                $fields[$key]['placeholder'] = __( 'Saved. Leave empty to keep it.', 'wareferry-for-bigblue' );
            }
            if ( isset( $fields[$key] ) ) {
                $fields[$key]['custom_attributes'] = array(
                    'autocomplete' => 'new-password',
                );
            }
        }
        if ( Plugin::use_mock_api() ) {
            $fields = array(
                'simulation_notice' => array(
                    'title'       => __( 'Simulated warehouse', 'wareferry-for-bigblue' ),
                    'type'        => 'title',
                    'description' => sprintf( 
                        /* translators: %s: PHP code to add to wp-config.php. */
                        __( 'This is a local or development site, so orders, lists and the connection test use a simulated warehouse and nothing is sent. To use the real API, add %s to wp-config.php.', 'wareferry-for-bigblue' ),
                        "<code>define( 'WFBIGBLUE_MOCK_API', false );</code>"
                     ),
                ),
            ) + $fields;
        }
        $client = ( $this->is_settings_screen() ? $this->client_for_lists() : null );
        $fields['fulfilment_title'] = array(
            'title' => __( 'Fulfilment', 'wareferry-for-bigblue' ),
            'type'  => 'title',
        );
        $fields['warehouse_code'] = $this->list_field( __( 'Warehouse', 'wareferry-for-bigblue' ), ( $client instanceof ListsWarehousesInterface ? $this->cached_list( 'warehouses', array($this, 'fetch_warehouses'), $client ) : null ) );
        $fields['service_code'] = $this->list_field( __( 'Delivery service', 'wareferry-for-bigblue' ), ( $client instanceof ListsServicesInterface ? $this->cached_list( 'services', array($this, 'fetch_services'), $client ) : null ), __( 'Enter the code. Save valid credentials and a warehouse to choose from a list.', 'wareferry-for-bigblue' ) );
        $fields[ReferencePrefix::SETTING] = array(
            'title'             => __( 'Order reference prefix', 'wareferry-for-bigblue' ),
            'type'              => 'text',
            'default'           => '',
            'desc_tip'          => false,
            'description'       => sprintf( 
                /* translators: %d: maximum number of characters. */
                __( 'Optional. Goes before the order number in the reference sent to the warehouse (for example SHOP1-1234). Use it when several stores share one warehouse account, or after reinstalling the store: warehouses can reject a reference they have seen before, even from a cancelled order. Letters, digits, hyphens and underscores, up to %d characters. Orders already sent keep their reference.', 'wareferry-for-bigblue' ),
                ReferencePrefix::MAX_LENGTH
             ),
            'custom_attributes' => array(
                'maxlength' => (string) ReferencePrefix::MAX_LENGTH,
            ),
        );
        if ( function_exists( 'wfbigblue_fs' ) ) {
            $fields = $this->add_premium_fields( $fields );
        }
        $fields['debug'] = array(
            'title'       => __( 'Debug log', 'wareferry-for-bigblue' ),
            'type'        => 'checkbox',
            'label'       => __( 'Log every API request and response (personal data and secrets are masked)', 'wareferry-for-bigblue' ),
            'default'     => 'no',
            'description' => __( 'Logs are in WooCommerce → Status → Logs.', 'wareferry-for-bigblue' ),
        );
        $fields['test_connection'] = array(
            'title' => __( 'Connection', 'wareferry-for-bigblue' ),
            'type'  => 'wfbigblue_test_button',
        );
        $this->form_fields = $fields;
    }

    /**
     * Action callback for WooCommerce's save hook.
     */
    public function save() : void {
        $this->process_admin_options();
    }

    /**
     * Pro settings. The block is removed from the free build by Freemius.
     *
     * @param array<string, array<string, mixed>> $fields Fields so far.
     * @return array<string, array<string, mixed>>
     */
    private function add_premium_fields( array $fields ) : array {
        return $fields;
    }

    /**
     * Keeps only the characters every fulfiller accepts in a reference.
     *
     * @param string $key   Field key.
     * @param mixed  $value Posted value.
     */
    public function validate_reference_prefix_field( $key, $value ) : string {
        return ReferencePrefix::sanitize( ( is_scalar( $value ) ? (string) $value : '' ) );
    }

    /**
     * Saves settings and secrets apart. Secrets submitted empty keep their stored value.
     *
     * @return bool
     */
    public function process_admin_options() {
        $this->init_settings();
        $post = $this->get_post_data();
        $values = array();
        foreach ( $this->get_form_fields() as $key => $field ) {
            if ( in_array( $this->get_field_type( $field ), array('title', 'wfbigblue_test_button'), true ) ) {
                continue;
            }
            try {
                $values[$key] = $this->get_field_value( $key, $field, $post );
            } catch ( Exception $e ) {
                $this->add_error( $e->getMessage() );
            }
        }
        $this->settings = $this->store->save( $values, $this->fulfiller->secret_fields() );
        // The client and the logger were built with the old settings.
        Plugin::instance()->register_client();
        Plugin::instance()->container()->set( 'logger', static function () {
            return new \Wareferry\Bigblue\Core\Support\Logger('yes' === ( new SettingsStore() )->get( 'debug', 'no' ));
        } );
        // The lists depend on the credentials: fetch them again with the new ones.
        delete_transient( $this->cache_key( 'warehouses' ) );
        delete_transient( $this->cache_key( 'services' ) );
        $this->init_form_fields();
        return true;
    }

    /**
     * Renders the "Test connection" button.
     *
     * @param string               $key  Field key.
     * @param array<string, mixed> $data Field definition.
     */
    public function generate_wfbigblue_test_button_html( $key, $data ) : string {
        ob_start();
        ?>
		<tr valign="top">
			<th scope="row" class="titledesc"><?php 
        echo esc_html( (string) ($data['title'] ?? '') );
        ?></th>
			<td class="forminp">
				<button type="button" class="button" id="wfbigblue-test-connection"><?php 
        esc_html_e( 'Test connection', 'wareferry-for-bigblue' );
        ?></button>
				<span id="wfbigblue-test-connection-result" role="status" aria-live="polite" style="margin-left:8px;"></span>
				<p class="description"><?php 
        esc_html_e( 'Uses the saved settings: save your changes first.', 'wareferry-for-bigblue' );
        ?></p>
			</td>
		</tr>
		<?php 
        return (string) ob_get_clean();
    }

    /**
     * A select when the list is known, a text field otherwise.
     *
     * @param string                     $title    Field title.
     * @param array<string, string>|null $options  Code => label, or null when unavailable.
     * @param string                     $fallback Description of the text field, if not the default.
     * @return array<string, mixed>
     */
    private function list_field( string $title, ?array $options, string $fallback = '' ) : array {
        if ( is_array( $options ) && array() !== $options ) {
            return array(
                'title'   => $title,
                'type'    => 'select',
                'options' => array(
                    '' => __( '— Select —', 'wareferry-for-bigblue' ),
                ) + $options,
            );
        }
        return array(
            'title'       => $title,
            'type'        => 'text',
            'description' => ( '' !== $fallback ? $fallback : __( 'Enter the code. Save valid credentials to choose from a list.', 'wareferry-for-bigblue' ) ),
        );
    }

    /**
     * Whether the current request renders or saves this settings section.
     */
    private function is_settings_screen() : bool {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
        return is_admin() && isset( $_GET['page'], $_GET['section'] ) && 'wc-settings' === sanitize_key( wp_unslash( $_GET['page'] ) ) && self::ID === sanitize_key( wp_unslash( $_GET['section'] ) );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
    }

    /**
     * A client built from the saved settings, or null when it cannot be built.
     */
    private function client_for_lists() : ?FulfilmentClientInterface {
        try {
            $client = Plugin::instance()->container()->get( 'api.client' );
            return ( $client instanceof FulfilmentClientInterface ? $client : null );
        } catch ( Throwable $e ) {
            return null;
        }
    }

    /**
     * A list fetched through the client, cached in a transient. Failures are not cached.
     *
     * @param string                    $name    Cache name.
     * @param callable                  $fetch   Fetches the list from the client.
     * @param FulfilmentClientInterface $client  Client.
     * @return array<string, string>|null
     */
    private function cached_list( string $name, callable $fetch, FulfilmentClientInterface $client ) : ?array {
        $cached = get_transient( $this->cache_key( $name ) );
        if ( is_array( $cached ) ) {
            return $cached;
        }
        try {
            $list = $fetch( $client );
        } catch ( Throwable $e ) {
            return null;
        }
        set_transient( $this->cache_key( $name ), $list, self::LIST_CACHE_TTL );
        return $list;
    }

    /**
     * Warehouses as code => label.
     *
     * @param ListsWarehousesInterface $client Client.
     * @return array<string, string>
     */
    public function fetch_warehouses( ListsWarehousesInterface $client ) : array {
        $list = array();
        foreach ( $client->list_warehouses() as $warehouse ) {
            $details = array_filter( array($warehouse->get_code(), $warehouse->get_country()), static function ( string $part ) : bool {
                return '' !== $part;
            } );
            $list[$warehouse->get_code()] = sprintf( '%s (%s)', $warehouse->get_name(), implode( ', ', $details ) );
        }
        return $list;
    }

    /**
     * Services as code => label.
     *
     * @param ListsServicesInterface $client Client.
     * @return array<string, string>
     */
    public function fetch_services( ListsServicesInterface $client ) : array {
        $list = array();
        foreach ( $client->list_services() as $code => $name ) {
            $list[$code] = sprintf( '%s (%s)', $name, $code );
        }
        return $list;
    }

    /**
     * Transient key for a cached list.
     *
     * @param string $name List name.
     */
    private function cache_key( string $name ) : string {
        // Simulated and real lists are cached apart, so switching never shows the wrong one.
        return 'wfbigblue_list_' . $name . (( Plugin::use_mock_api() ? '_mock' : '' ));
    }

    /**
     * The settings, then the "More plugins" link.
     *
     * @return void
     */
    public function admin_options() {
        parent::admin_options();
        MorePlugins::render( MorePlugins::is_open(), admin_url( 'admin.php?page=wc-settings&tab=integration&section=' . $this->id ) );
    }

}
