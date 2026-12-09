<?php

/**
 * Plugin bootstrap.
 *
 * @package Wareferry\Bigblue
 */
namespace Wareferry\Bigblue\Core;

use LogicException;
use Wareferry\Bigblue\Core\Admin\ConnectionTester;
use Wareferry\Bigblue\Core\Admin\Notices;
use Wareferry\Bigblue\Core\Admin\OrderMetaBox;
use Wareferry\Bigblue\Core\Admin\SystemStatus;
use Wareferry\Bigblue\Core\Frontend\TrackingDisplay;
use Wareferry\Bigblue\Core\Order\BackgroundCheck;
use Wareferry\Bigblue\Core\Order\CancelOnClose;
use Wareferry\Bigblue\Core\Order\FailureNotice;
use Wareferry\Bigblue\Core\Order\FulfilmentService;
use Wareferry\Bigblue\Core\Order\Scheduler;
use Wareferry\Bigblue\Core\Order\TrackingCompat;
use Wareferry\Bigblue\Core\Family\FamilyLayer;
use Wareferry\Bigblue\Core\Products\FulfillerRegistry;
use Wareferry\Bigblue\Core\Products\ProductFields;
use Wareferry\Bigblue\Core\Products\ProductsListColumn;
use Wareferry\Bigblue\Core\Admin\PullConnectorDetector;
use Wareferry\Bigblue\Core\Admin\SettingsIntegration;
use Wareferry\Bigblue\Core\Privacy\PrivacyPolicy;
use Wareferry\Bigblue\Core\Settings\SettingsStore;
use Wareferry\Bigblue\Core\Support\Logger;
use Wareferry\Bigblue\Core\Compat\Dependencies;
use Wareferry\Bigblue\Core\Fulfilment\FulfilmentClientInterface;
use Wareferry\Bigblue\Core\Fulfilment\Mock\MockFulfilmentClient;
use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;
defined( 'ABSPATH' ) || exit;
// phpcs:disable WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception messages are plain text; every place that shows one escapes it there.
/**
 * Wires the plugin together on `plugins_loaded`.
 *
 * Fulfiller-agnostic: it receives the fulfiller adapter from the main plugin file and never
 * names a fulfiller itself. Holds the service container; code that needs the plugin's
 * services hooks `wfbigblue_loaded`, which passes this object.
 */
final class Plugin {
    /**
     * Shared instance.
     *
     * @var Plugin|null
     */
    private static ?Plugin $instance = null;

    /**
     * The fulfiller this plugin is built for.
     *
     * @var FulfillerInterface
     */
    private FulfillerInterface $fulfiller;

    /**
     * Service container.
     *
     * @var Container
     */
    private Container $container;

    /**
     * Whether boot() already ran.
     *
     * @var bool
     */
    private bool $booted = false;

    /**
     * Constructor.
     *
     * @param FulfillerInterface $fulfiller  The fulfiller adapter.
     * @param Container|null     $container Container to use (tests pass their own).
     */
    public function __construct( FulfillerInterface $fulfiller, ?Container $container = null ) {
        $this->fulfiller = $fulfiller;
        $this->container = $container ?? new Container();
    }

    /**
     * Shared instance. The first call, from the main plugin file, passes the fulfiller.
     *
     * @param FulfillerInterface|null $fulfiller The fulfiller adapter (first call only).
     * @throws LogicException When called before the main file created the instance.
     */
    public static function instance( ?FulfillerInterface $fulfiller = null ) : Plugin {
        if ( null === self::$instance ) {
            if ( null === $fulfiller ) {
                throw new LogicException('The plugin instance is created by the main plugin file, with its fulfiller.');
            }
            self::$instance = new self($fulfiller);
        }
        return self::$instance;
    }

    /**
     * The fulfiller adapter.
     */
    public function fulfiller() : FulfillerInterface {
        return $this->fulfiller;
    }

    /**
     * Service container.
     */
    public function container() : Container {
        return $this->container;
    }

    /**
     * Whether the plugin is fully running (dependencies met and services registered).
     */
    public function is_booted() : bool {
        return $this->booted;
    }

    /**
     * Boots the plugin. Hooked on `plugins_loaded`; safe to call more than once.
     */
    public function boot() : void {
        if ( $this->booted ) {
            return;
        }
        add_action( 'init', array($this, 'load_textdomain') );
        $this->register_core_services();
        /**
         * Dependency checker.
         *
         * @var Dependencies $dependencies
         */
        $dependencies = $this->container->get( 'dependencies' );
        if ( !$dependencies->are_met() ) {
            /**
             * Notice queue.
             *
             * @var Notices $notices
             */
            $notices = $this->container->get( 'notices' );
            $notices->register();
            // The messages are translated, so they can only be built from `init` on.
            add_action( 'init', static function () use($dependencies, $notices) : void {
                foreach ( $dependencies->problems() as $problem ) {
                    $notices->add( $problem, 'error' );
                }
            } );
            return;
        }
        $this->register_services();
        $this->booted = true;
        /**
         * Fires once the plugin is running.
         *
         * @since 0.1.0
         *
         * @param Plugin $plugin The plugin, with its service container.
         */
        do_action( 'wfbigblue_loaded', $this );
    }

    /**
     * Loads the translations bundled with the premium build (WordPress.org language packs load
     * on their own for the free build).
     */
    public function load_textdomain() : void {
        if ( !function_exists( 'wfbigblue_fs' ) ) {
            return;
        }
    }

    /**
     * Services needed even when the plugin cannot run. Services already registered (by
     * tests, or by code that ran earlier) are left alone.
     */
    private function register_core_services() : void {
        $fulfiller = $this->fulfiller;
        $this->container->set( 'fulfiller', static function () use($fulfiller) : FulfillerInterface {
            return $fulfiller;
        } );
        if ( !$this->container->has( 'dependencies' ) ) {
            $this->container->set( 'dependencies', static function () use($fulfiller) : Dependencies {
                return new Dependencies($fulfiller->plugin_name(), WFBIGBLUE_MIN_PHP, WFBIGBLUE_MIN_WC);
            } );
        }
        if ( !$this->container->has( 'notices' ) ) {
            $this->container->set( 'notices', static function () : Notices {
                return new Notices();
            } );
        }
    }

    /**
     * Services for a working plugin, and the hooks that only make sense once it runs.
     */
    private function register_services() : void {
        $fulfiller = $this->fulfiller;
        $this->container->set( 'settings', static function () : SettingsStore {
            return new SettingsStore();
        } );
        $this->container->set( 'logger', static function ( Container $c ) : Logger {
            return new Logger('yes' === $c->get( 'settings' )->get( 'debug', 'no' ));
        } );
        $this->register_client();
        $this->container->set( 'scheduler', static function () : Scheduler {
            return new Scheduler();
        } );
        $this->container->set( 'fulfilment', static function ( Container $c ) use($fulfiller) : FulfilmentService {
            return new FulfilmentService(
                static function () use($c) : FulfilmentClientInterface {
                    return $c->get( 'api.client' );
                },
                $fulfiller,
                $c->get( 'settings' ),
                $c->get( 'scheduler' )
            );
        } );
        $container = $this->container;
        $service = static function () use($container) : FulfilmentService {
            return $container->get( 'fulfilment' );
        };
        // Family layer: announce this fulfiller, and this copy of the layer (the newest runs).
        FulfillerRegistry::announce( $fulfiller->id(), $fulfiller->name() );
        FamilyLayer::announce();
        ( new BackgroundCheck($service, $container->get( 'scheduler' )) )->register();
        ( new CancelOnClose($service) )->register();
        ( new FailureNotice($fulfiller) )->register();
        if ( function_exists( 'wfbigblue_fs' ) ) {
            $this->register_premium( $service );
        }
        ( new TrackingDisplay($fulfiller) )->register();
        ( new TrackingCompat($fulfiller) )->register();
        // WooCommerce builds its integrations list on every request; the screen itself is admin-only.
        add_filter( 'woocommerce_integrations', array($this, 'add_integration') );
        if ( is_admin() ) {
            add_action( 'admin_notices', array($this, 'pull_connector_notice') );
            ( new ConnectionTester(static function () use($container) : FulfilmentClientInterface {
                return $container->get( 'api.client' );
            }) )->register();
            ( new PrivacyPolicy($fulfiller) )->register();
            ( new ProductFields($fulfiller) )->register();
            ( new ProductsListColumn() )->register();
            ( new SystemStatus($fulfiller, $container->get( 'settings' )) )->register();
            ( new OrderMetaBox($fulfiller, $service, static function () use($container) : bool {
                return OrderMetaBox::client_can_cancel( $container->get( 'api.client' ) );
            }) )->register();
        }
    }

    /**
     * Pro features. The whole block is removed from the free build by Freemius.
     *
     * @param callable(): FulfilmentService $service Builds the fulfilment service.
     */
    private function register_premium( callable $service ) : void {
    }

    /**
     * (Re)registers the fulfilment client, so the next request for it uses the current settings.
     */
    public function register_client() : void {
        $fulfiller = $this->fulfiller;
        $this->container->set( 'api.client', static function ( Container $c ) use($fulfiller) : FulfilmentClientInterface {
            $client = ( self::use_mock_api() ? new MockFulfilmentClient() : $fulfiller->create_client( $c->get( 'settings' )->all(), $c->get( 'logger' ) ) );
            /**
             * Filters the fulfilment client, e.g. to wrap it with caching or replace it in tests.
             *
             * @since 0.1.0
             *
             * @param FulfilmentClientInterface $client    Client.
             * @param FulfillerInterface        $fulfiller Fulfiller it was built for.
             * @return FulfilmentClientInterface The client; anything else keeps the original.
             */
            $filtered = apply_filters( 'wfbigblue_api_client', $client, $fulfiller );
            return ( $filtered instanceof FulfilmentClientInterface ? $filtered : $client );
        } );
    }

    /**
     * Adds the settings screen to WooCommerce → Settings → Integration.
     *
     * @param array<int|string, string> $integrations Integration class names.
     * @return array<int|string, string>
     */
    public function add_integration( $integrations ) : array {
        $integrations = ( is_array( $integrations ) ? $integrations : array() );
        $integrations[] = SettingsIntegration::class;
        return $integrations;
    }

    /**
     * On the plugin's settings screen, warns when the fulfiller's own pull connector seems active.
     */
    public function pull_connector_notice() : void {
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only routing check.
        $section = ( isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '' );
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        if ( SettingsIntegration::ID !== $section || !current_user_can( 'manage_woocommerce' ) ) {
            return;
        }
        $matches = PullConnectorDetector::matches( PullConnectorDetector::key_descriptions(), $this->fulfiller->pull_connector_hints() );
        if ( array() === $matches ) {
            return;
        }
        printf( '<div class="notice notice-warning"><p>%s</p><p>%s</p></div>', esc_html( sprintf( 
            /* translators: 1: fulfiller name, 2: REST API key descriptions. */
            __( 'This store has WooCommerce REST API keys that look like %1$s\'s own connector: %2$s.', 'wareferry-for-bigblue' ),
            $this->fulfiller->name(),
            implode( ', ', $matches )
         ) ), esc_html__( 'If that connector is still pulling orders, it and this plugin will both send the same orders. Use only one. With this plugin your fulfiller does not need those keys: you can revoke them in WooCommerce → Settings → Advanced → REST API.', 'wareferry-for-bigblue' ) );
    }

    /**
     * Whether to use the simulated API instead of the real one.
     *
     * On by default on local and development sites, or with `WFBIGBLUE_MOCK_API` set to true in
     * wp-config.php. Never on by default in production.
     */
    public static function use_mock_api() : bool {
        if ( defined( 'WFBIGBLUE_MOCK_API' ) ) {
            $use_mock = (bool) constant( 'WFBIGBLUE_MOCK_API' );
        } else {
            $use_mock = in_array( wp_get_environment_type(), array('local', 'development'), true );
        }
        /**
         * Filters whether the simulated API is used.
         *
         * @since 0.1.0
         *
         * @param bool $use_mock Whether to use the mock client.
         * @return bool Whether to use the mock client.
         */
        return (bool) apply_filters( 'wfbigblue_use_mock_api', $use_mock );
    }

}
