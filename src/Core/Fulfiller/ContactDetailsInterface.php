<?php
/**
 * Optional capability: which recipient contact details a fulfiller receives.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfiller;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the suggested privacy-policy text say exactly what is sent. Each value is 'always',
 * 'optional' (only when the store turns it on in the settings) or 'never'. A fulfiller without
 * this interface is described as receiving both the phone number and the email address.
 */
interface ContactDetailsInterface {

	/**
	 * How the recipient's phone number and email address are sent.
	 *
	 * @return array{phone: string, email: string}
	 */
	public function contact_details(): array;
}
