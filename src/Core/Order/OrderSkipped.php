<?php
/**
 * An order a customisation decided not to send.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Order;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Not an error: a site customisation (the order lines filter returning an empty list) decided
 * that nothing of the order goes to the warehouse. The order stays unsent, without an error,
 * and can be sent later. The message is translated and meant for the shop manager.
 */
final class OrderSkipped extends RuntimeException {
}
