<?php
/**
 * Bigblue tracking status codes.
 *
 * @package Wareferry\Bigblue
 */

namespace Wareferry\Bigblue\Fulfiller;

use Wareferry\Bigblue\Core\Fulfilment\Dto\TrackingEvent;
use Wareferry\Bigblue\Core\Fulfilment\TrackingStatusMap;

defined( 'ABSPATH' ) || exit;

/**
 * The tracking status codes Bigblue documents (`events[].status_code`, docs/BIGBLUE-API-SPEC.md
 * section 6). Two choices are ours: AVAILABLE_FOR_PICKUP counts as out for delivery (the core
 * has no "at a pickup point" status) and RETURNING as an exception (the parcel is not delivered
 * and not back yet). NOT_TRACKED, an empty code and anything new stay `unknown`, and can be
 * mapped with the tracking status filter.
 */
final class TrackingCodes {

	/**
	 * Notification codes that flag a delivery problem.
	 */
	public const PROBLEM_NOTIFICATIONS = array( 'EXCEPTION', 'FAILED_ATTEMPT' );

	/**
	 * Code => status.
	 */
	private const KNOWN = array(
		'LABEL_CREATED'        => TrackingEvent::STATUS_CREATED,
		'PENDING'              => TrackingEvent::STATUS_CREATED,
		'IN_TRANSIT'           => TrackingEvent::STATUS_IN_TRANSIT,
		'OUT_FOR_DELIVERY'     => TrackingEvent::STATUS_OUT_FOR_DELIVERY,
		'AVAILABLE_FOR_PICKUP' => TrackingEvent::STATUS_OUT_FOR_DELIVERY,
		'DELIVERED'            => TrackingEvent::STATUS_DELIVERED,
		'RETURNING'            => TrackingEvent::STATUS_EXCEPTION,
		'RETURNED'             => TrackingEvent::STATUS_RETURNED,
		'LOST'                 => TrackingEvent::STATUS_EXCEPTION,
	);

	/**
	 * The map.
	 */
	public static function map(): TrackingStatusMap {
		return new TrackingStatusMap( self::KNOWN );
	}
}
