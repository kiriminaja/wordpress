<?php

namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Enums\DeliveryType;
use KiriminAjaOfficial\Enums\ShipmentStatus;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Shared shipment cancellation rules for Express UI and requests. */
final class ExpressCancellationEligibility {
	/**
	 * An AWB alone is not payment or pickup confirmation.
	 *
	 * @param object $transaction Persisted transaction row.
	 * @return bool
	 */
	public static function canCancel( object $transaction ): bool {
		$value  = (string) ( $transaction->status ?? 'new' );
		$status = ShipmentStatus::tryFrom( $value );
		// "unconfirmed" is a legacy value outside the column definition.
		$blocked = 'unconfirmed' === $value
			|| in_array( $status, array( ShipmentStatus::New, ShipmentStatus::Pending ), true )
			|| true === $status?->isPastCancellation();

		return DeliveryType::Express === TransactionDeliveryType::of( $transaction )
			&& '' !== (string) ( $transaction->awb ?? '' )
			&& ! $blocked;
	}
}
