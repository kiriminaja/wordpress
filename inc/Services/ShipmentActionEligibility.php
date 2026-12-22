<?php

namespace KiriminAjaOfficial\Services;

/** Shared list/detail visibility rules; action handlers still enforce permissions. */
class ShipmentActionEligibility {
	public static function canPrint( object $transaction ): bool {
		if ( 'express' !== TransactionDeliveryType::resolve( $transaction ) ) {
			return InstantLabelService::canPrint( $transaction );
		}
		return '' !== (string) ( $transaction->awb ?? '' ) && 'request_pickup' === (string) ( $transaction->status ?? '' );
	}

	public static function canTrack( object $transaction ): bool {
		return 'express' !== TransactionDeliveryType::resolve( $transaction )
			&& 'new' !== (string) ( $transaction->status ?? '' )
			&& in_array( strtolower( trim( (string) ( $transaction->service ?? '' ) ) ), array( 'gosend', 'grab_express' ), true )
			&& InstantTrackingPresentation::hasRoute( $transaction );
	}
}
