<?php
/**
 * Suggested privacy policy text.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Privacy;

use Wareferry\Bigblue\Core\Fulfiller\ContactDetailsInterface;

use Wareferry\Bigblue\Core\Fulfiller\FulfillerInterface;

defined( 'ABSPATH' ) || exit;

/**
 * Adds the plugin's section to Settings → Privacy → Policy guide.
 */
final class PrivacyPolicy {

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
	 * Hooks the content.
	 */
	public function register(): void {
		add_action( 'admin_init', array( $this, 'add_content' ) );
	}

	/**
	 * Registers the policy text.
	 */
	public function add_content(): void {
		if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
			wp_add_privacy_policy_content( $this->fulfiller->plugin_name(), wp_kses_post( wpautop( $this->text() ) ) );
		}
	}

	/**
	 * The suggested text.
	 */
	public function text(): string {
		$name = $this->fulfiller->name();

		if ( $this->fulfiller instanceof ContactDetailsInterface ) {
			return $this->declared_text( $this->fulfiller->contact_details() );
		}

		return sprintf(
			/* translators: 1: fulfiller name, 2: where the data goes. */
			__( 'Orders fulfilled by %1$s are sent to %2$s so they can be picked, packed and delivered. For each of those orders we send the recipient\'s name, delivery address, phone number and email address, and the products and quantities to ship. We do not send other orders, other customers or your order history, and %1$s has no access to our store. Nothing is sent while you browse the store or check out.', 'wareferry-for-bigblue' ),
			$name,
			$this->fulfiller->privacy_destination()
		);
	}

	/**
	 * The text for a fulfiller that declares which contact details it receives.
	 *
	 * @param array{phone: string, email: string} $details Use of each contact detail.
	 */
	private function declared_text( array $details ): string {
		$name  = $this->fulfiller->name();
		$parts = array(
			sprintf(
				/* translators: 1: fulfiller name, 2: where the data goes. */
				__( 'Orders fulfilled by %1$s are sent to %2$s so they can be picked, packed and delivered. For each of those orders we send the recipient\'s name and delivery address, and the products and quantities to ship.', 'wareferry-for-bigblue' ),
				$name,
				$this->fulfiller->privacy_destination()
			),
		);

		$phone = $details['phone'] ?? 'always';
		$email = $details['email'] ?? 'always';

		if ( 'always' === $phone ) {
			$parts[] = __( 'We also send the recipient\'s phone number, which the carrier needs for the delivery.', 'wareferry-for-bigblue' );
		} elseif ( 'optional' === $phone ) {
			$parts[] = __( 'If the store has enabled it, we also send the recipient\'s phone number, for the carrier.', 'wareferry-for-bigblue' );
		}

		if ( 'always' === $email ) {
			$parts[] = __( 'We also send the recipient\'s email address.', 'wareferry-for-bigblue' );
		} elseif ( 'optional' === $email ) {
			$parts[] = __( 'If the store has enabled it, we also send the recipient\'s email address, for delivery updates.', 'wareferry-for-bigblue' );
		}

		$parts[] = sprintf(
			/* translators: %s: fulfiller name. */
			__( 'We do not send other orders, other customers or your order history, and %s has no access to our store. Nothing is sent while you browse the store or check out.', 'wareferry-for-bigblue' ),
			$name
		);

		return implode( ' ', $parts );
	}
}
