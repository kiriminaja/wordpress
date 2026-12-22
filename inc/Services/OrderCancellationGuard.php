<?php
namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Marks WooCommerce cancellations that KiriminAja itself initiated.
 *
 * The cancellation listener is registered on a controller instance, so services
 * cannot detach it by class name. They run the status change inside this guard
 * instead, and the listener skips cancellations that are already synced.
 *
 * The guard covers one order only. Another extension may cancel a different order
 * from the same status hook, and that shipment must still be cancelled.
 */
final class OrderCancellationGuard {
	/** @var array<int, int> Active guard depth by WooCommerce order ID. */
	private static array $orders = array();

	/**
	 * Run a WooCommerce status change without cancelling the shipment again.
	 *
	 * @template TResult
	 * @param int                 $order_id      WooCommerce order being synced.
	 * @param callable(): TResult $status_change Status change to run.
	 * @return TResult
	 */
	public static function run( int $order_id, callable $status_change ): mixed {
		self::$orders[ $order_id ] = ( self::$orders[ $order_id ] ?? 0 ) + 1;
		try {
			return $status_change();
		} finally {
			if ( 0 === --self::$orders[ $order_id ] ) {
				unset( self::$orders[ $order_id ] );
			}
		}
	}

	/** Whether KiriminAja is currently syncing the cancellation of this order. */
	public static function isActive( int $order_id ): bool {
		return isset( self::$orders[ $order_id ] );
	}
}
