<?php

use KiriminAjaOfficial\Enums\DeliveryType;
use KiriminAjaOfficial\Enums\PaymentStatus;
use KiriminAjaOfficial\Enums\ShipmentStatus;
use KiriminAjaOfficial\Services\ExpressCancellationEligibility;
use KiriminAjaOfficial\Services\TransactionDeliveryType;
use PHPUnit\Framework\TestCase;

final class DomainEnumTest extends TestCase {
	public function test_shipment_cases_match_the_database_column(): void {
		$migration = file_get_contents( PLUGIN_DIR . '/inc/Migration/SetupMigration.php' );
		$column    = "enum('" . implode( "','", array_column( ShipmentStatus::cases(), 'value' ) ) . "')";
		$this->assertSame( 3, substr_count( $migration, $column ) );
	}

	public function test_payment_column_values_are_known(): void {
		$migration = file_get_contents( PLUGIN_DIR . '/inc/Migration/SetupMigration.php' );
		$this->assertSame( 1, preg_match( "/`status` enum\('(paid[^)]*)'\)/", $migration, $match ) );
		foreach ( explode( "','", $match[1] ) as $value ) {
			$this->assertNotNull( PaymentStatus::tryFrom( $value ), $value );
		}
	}

	public function test_untrusted_values_are_never_coerced(): void {
		foreach ( array( null, 0, 1, true, array(), '', 'cancelled', 'CANCELED', ' canceled', new stdClass() ) as $value ) {
			$this->assertNull( ShipmentStatus::fromValue( $value ) );
			$this->assertFalse( ShipmentStatus::isInstantLifecycle( $value ) );
		}
		foreach ( array( null, 1, '', 'canceled', 'PAID', array() ) as $value ) {
			$this->assertNull( PaymentStatus::fromValue( $value ) );
			$this->assertFalse( PaymentStatus::isInstant( $value ) );
		}
	}

	public function test_lifecycle_groups_match_the_rules_they_replaced(): void {
		$values = static fn( callable $filter ): array => array_values( array_column( array_filter( ShipmentStatus::cases(), $filter ), 'value' ) );
		$this->assertEqualsCanonicalizing( array( 'shipped', 'finished', 'returned', 'return', 'canceled' ), $values( static fn( $status ) => $status->isPastCancellation() ) );
		$this->assertEqualsCanonicalizing( array( 'finished', 'canceled', 'returned' ), $values( static fn( $status ) => $status->isInstantFinal() ) );
		$this->assertEqualsCanonicalizing( array( 'pending', 'request_pickup', 'shipped', 'finished', 'canceled', 'return', 'returned', 'rejected' ), $values( static fn( $status ) => ShipmentStatus::isInstantLifecycle( $status->value ) ) );
	}

	public function test_express_cancellation_keeps_every_previous_answer(): void {
		$blocked = array( 'new', 'pending', 'unconfirmed', 'shipped', 'finished', 'returned', 'return', 'canceled' );
		foreach ( array_merge( $blocked, array( 'request_pickup', 'rejected', '', 'unknown', null ) ) as $status ) {
			$row = (object) array( 'delivery_type' => 'express', 'awb' => 'AWB-1', 'status' => $status );
			$this->assertSame( ! in_array( (string) ( $status ?? 'new' ), $blocked, true ), ExpressCancellationEligibility::canCancel( $row ), var_export( $status, true ) );
		}
	}

	public function test_typed_and_string_delivery_types_agree(): void {
		foreach ( array( null, array(), array( 'delivery_type' => 'instant' ), array( 'delivery_type' => 'other' ), (object) array( 'service' => ' GoSend ' ), array( 'delivery_type' => 1 ) ) as $row ) {
			$this->assertSame( TransactionDeliveryType::of( $row )->value, TransactionDeliveryType::resolve( $row ) );
		}
		$this->assertSame( DeliveryType::Instant, TransactionDeliveryType::of( array( 'service' => 'borzo' ) ) );
		$this->assertSame( DeliveryType::Express, TransactionDeliveryType::of( null ) );
	}
}
