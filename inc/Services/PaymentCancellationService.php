<?php
/**
 * Reconcile unpaid pickup payments against complete local shipment membership.
 *
 * @package KiriminAjaOfficial
 */

namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Repositories\PaymentRepository;
use KiriminAjaOfficial\Enums\PaymentStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class PaymentCancellationService {
	/**
	 * Reconcile and check a payment before a payable action.
	 *
	 * @param string                 $pickup_number Pickup identity.
	 * @param PaymentRepository|null $repository    Payment storage.
	 * @return bool Whether the payment is cancelled.
	 * @throws \RuntimeException When reconciliation cannot be verified.
	 */
	public static function is_cancelled( string $pickup_number, ?PaymentRepository $repository = null ): bool {
		$repository = $repository ?? new PaymentRepository();
		if ( ! $repository->reconcileCancelledPayments( $pickup_number ) ) {
			throw new \RuntimeException( 'Unable to verify payment cancellation status.' );
		}
		$payment = $repository->getPaymentByPaymentId( $pickup_number );
		if ( false === $payment ) {
			throw new \RuntimeException( 'Unable to verify payment cancellation status.' );
		}
		return $payment && PaymentStatus::Cancelled->value === ( $payment->status ?? '' );
	}
}
