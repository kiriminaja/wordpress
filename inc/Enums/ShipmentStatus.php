<?php

namespace KiriminAjaOfficial\Enums;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Local shipment lifecycle, in the order of the kiriminaja_transactions.status column.
 *
 * WooCommerce spells its own order status "cancelled"; shipments use "canceled".
 */
enum ShipmentStatus: string {
	case New           = 'new';
	case RequestPickup = 'request_pickup';
	case Pending       = 'pending';
	case Finished      = 'finished';
	case Shipped       = 'shipped';
	case Return        = 'return';
	case Returned      = 'returned';
	case Rejected      = 'rejected';
	case Canceled      = 'canceled';

	/** Read an untrusted value without coercion. */
	public static function fromValue( mixed $value ): ?self {
		return is_string( $value ) ? self::tryFrom( $value ) : null;
	}

	/** Instant shipments are claimed as pending and never stay new. */
	public static function isInstantLifecycle( mixed $value ): bool {
		$status = self::fromValue( $value );
		return null !== $status && self::New !== $status;
	}

	/** Whether the carrier already has, returned or cancelled the shipment. */
	public function isPastCancellation(): bool {
		return match ( $this ) {
			self::Shipped, self::Finished, self::Return, self::Returned, self::Canceled => true,
			self::New, self::RequestPickup, self::Pending, self::Rejected => false,
		};
	}

	/** Whether later Instant events may no longer move the shipment. */
	public function isInstantFinal(): bool {
		return match ( $this ) {
			self::Finished, self::Canceled, self::Returned => true,
			default => false,
		};
	}

	/** Transaction column recording when an Instant shipment reached this status. */
	public function instantTimestampColumn(): ?string {
		return match ( $this ) {
			self::RequestPickup => 'request_pickup_at',
			self::Shipped       => 'shipped_at',
			self::Finished      => 'finished_at',
			self::Canceled      => 'canceled_at',
			self::Returned      => 'return_finished_at',
			self::Return        => 'returned_at',
			default             => null,
		};
	}

	/** Shared package badge tone. */
	public function badgeTone(): string {
		return match ( $this ) {
			self::New, self::RequestPickup   => 'info',
			self::Pending                    => 'caution',
			self::Finished                   => 'success',
			self::Shipped                    => 'teal',
			self::Return, self::Returned     => 'warning',
			self::Rejected, self::Canceled   => 'critical',
		};
	}

	/** Shared package badge dashicon. */
	public function badgeIcon(): string {
		return match ( $this ) {
			self::New                    => 'dashicons-plus',
			self::RequestPickup          => 'dashicons-car',
			self::Pending                => 'dashicons-clock',
			self::Finished               => 'dashicons-yes-alt',
			self::Shipped                => 'dashicons-airplane',
			self::Return, self::Returned => 'dashicons-undo',
			self::Rejected               => 'dashicons-dismiss',
			self::Canceled               => 'dashicons-no',
		};
	}
}
