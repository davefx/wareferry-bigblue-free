<?php
/**
 * Maps fulfiller trace event codes to the plugin's tracking statuses.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Core\Fulfilment;

use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;

defined( 'ABSPATH' ) || exit;

/**
 * Turns a fulfiller's event codes into TrackingEvent::STATUS_* values.
 *
 * Each fulfiller passes the codes it knows. Anything else is `unknown`, keeps its raw code on
 * the event, and can be mapped by the site with the `wfbigblue_tracking_status_map` filter.
 */
final class TrackingStatusMap {

	/**
	 * Codes the fulfiller knows, code => status.
	 *
	 * @var array<string, string>
	 */
	private array $known;

	/**
	 * Constructor.
	 *
	 * @param array<string, string> $known Code => TrackingEvent::STATUS_* value.
	 */
	public function __construct( array $known ) {
		$this->known = $known;
	}

	/**
	 * Normalised status for an event code.
	 *
	 * @param string $code Fulfiller event code.
	 */
	public function status_for( string $code ): string {
		/**
		 * Filters the map from fulfiller trace event codes to TrackingEvent::STATUS_* values.
		 *
		 * @since 0.1.0
		 *
		 * @param array<string, string> $map Event code => status.
		 * @return array<string, string> The map.
		 */
		$map    = apply_filters( 'wfbigblue_tracking_status_map', $this->known );
		$status = is_array( $map ) && isset( $map[ $code ] ) ? (string) $map[ $code ] : TrackingEvent::STATUS_UNKNOWN;

		return in_array( $status, TrackingEvent::STATUSES, true ) ? $status : TrackingEvent::STATUS_UNKNOWN;
	}
}
