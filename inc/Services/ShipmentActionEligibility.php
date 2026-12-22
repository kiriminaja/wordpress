<?php

namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Enums\DeliveryType;
use KiriminAjaOfficial\Enums\ShipmentStatus;

/** Shared list/detail visibility rules; action handlers still enforce permissions. */
class ShipmentActionEligibility {
	public static function canPrint( object $transaction ): bool {
		if ( DeliveryType::Express !== TransactionDeliveryType::of( $transaction ) ) {
			return InstantLabelService::canPrint( $transaction );
		}
		return '' !== (string) ( $transaction->awb ?? '' ) && ShipmentStatus::RequestPickup->value === (string) ( $transaction->status ?? '' );
	}

	public static function canTrack( object $transaction ): bool {
		return DeliveryType::Express !== TransactionDeliveryType::of( $transaction )
			&& 'new' !== (string) ( $transaction->status ?? '' )
			&& in_array( strtolower( trim( (string) ( $transaction->service ?? '' ) ) ), array( 'gosend', 'grab_express' ), true )
			&& InstantTrackingPresentation::hasRoute( $transaction );
	}
}
