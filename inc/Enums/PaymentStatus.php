<?php

namespace KiriminAjaOfficial\Enums;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Payment states of Express pickups and Instant bookings. */
enum PaymentStatus: string {
	case Unpaid    = 'unpaid';
	case Paid      = 'paid';
	case Pending   = 'pending';
	case Refunded  = 'refunded';
	case Cancelled = 'cancelled';

	/** Read an untrusted value without coercion. */
	public static function fromValue( mixed $value ): ?self {
		return is_string( $value ) ? self::tryFrom( $value ) : null;
	}

	/** Instant bookings are refunded, never cancelled. */
	public static function isInstant( mixed $value ): bool {
		$status = self::fromValue( $value );
		return null !== $status && self::Cancelled !== $status;
	}
}
