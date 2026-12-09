<?php
/**
 * Admin notices.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Admin;

defined( 'ABSPATH' ) || exit;

/**
 * Queues messages during the request and prints them as admin notices.
 */
final class Notices {

	/**
	 * Queued notices.
	 *
	 * @var array<int, array{type: string, message: string}>
	 */
	private array $notices = array();

	/**
	 * Hooks the renderer.
	 */
	public function register(): void {
		add_action( 'admin_notices', array( $this, 'render' ) );
	}

	/**
	 * Queues a notice.
	 *
	 * @param string $message Plain-text message (it is escaped on output).
	 * @param string $type    One of error, warning, success, info.
	 */
	public function add( string $message, string $type = 'error' ): void {
		if ( ! in_array( $type, array( 'error', 'warning', 'success', 'info' ), true ) ) {
			$type = 'info';
		}

		$this->notices[] = array(
			'type'    => $type,
			'message' => $message,
		);
	}

	/**
	 * Queued notices.
	 *
	 * @return array<int, array{type: string, message: string}>
	 */
	public function all(): array {
		return $this->notices;
	}

	/**
	 * Prints the queued notices to users who can act on them.
	 */
	public function render(): void {
		if ( ! current_user_can( 'activate_plugins' ) && ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		foreach ( $this->notices as $notice ) {
			printf(
				'<div class="notice notice-%1$s"><p>%2$s</p></div>',
				esc_attr( $notice['type'] ),
				esc_html( $notice['message'] )
			);
		}
	}
}
