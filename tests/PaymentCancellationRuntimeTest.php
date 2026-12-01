<?php

use KiriminAjaOfficial\Repositories\PaymentRepository;
use KiriminAjaOfficial\Services\PaymentCancellationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', PLUGIN_DIR . '/' );
}

require_once PLUGIN_DIR . '/inc/Repositories/PaymentRepository.php';
require_once PLUGIN_DIR . '/inc/Services/PaymentCancellationService.php';

final class PaymentCancellationRuntimeTest extends TestCase {
    #[Test]
    public function payment_read_error_prevents_remote_payment_requests(): void {
        $input = json_encode( array( 'paymentReadError' => true, 'remotePayment' => array(), 'method' => 'qris', 'localStatus' => 'unpaid', 'hasAwb' => false ) );
        $output = shell_exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/payment-refresh-runtime.php' ) . ' ' . escapeshellarg( $input ) );
        $result = json_decode( $output, true, 512, JSON_THROW_ON_ERROR );
        $this->assertSame( 'Unable to verify payment cancellation status.', $result['response']['error'] );
        $this->assertSame( array(), $result['apiRequests'] );
        $this->assertSame( array(), $result['paymentWrites'] );
    }

	#[Test]
	public function payable_guard_fails_closed_when_payment_read_fails(): void {
		$repository = new PaymentCancellationRepositoryFake();
		$repository->payment = false;
		$this->expectException( RuntimeException::class );
		$this->expectExceptionMessage( 'Unable to verify payment cancellation status.' );
		PaymentCancellationService::is_cancelled( 'PICKUP-1', $repository );
	}

	#[Test]
	public function reconciliation_prepares_complete_membership_guards_and_optional_scope(): void {
		global $wpdb;
		$previous = $wpdb ?? null;
		$wpdb = new PaymentCancellationWpdbFake();
		try {
			$repository = new PaymentRepository();
			foreach ( array( '', "PICKUP-' OR 1=1 --" ) as $scope ) {
				$this->assertTrue( $repository->reconcileCancelledPayments( $scope ) );
				$this->assertSame( array( 'custom_kiriminaja_payments', 'custom_kiriminaja_transactions', $scope, $scope ), $wpdb->arguments );
				$sql = preg_replace( '/\s+/', ' ', $wpdb->sql );
				$this->assertStringContainsString( 'UPDATE %i AS p INNER JOIN ( SELECT pickup_number FROM %i', $sql );
				$this->assertStringContainsString( "WHERE pickup_number IS NOT NULL AND pickup_number != '' GROUP BY pickup_number", $sql );
				$this->assertStringContainsString( "HAVING COUNT(*) > 0 AND SUM(CASE WHEN LOWER(COALESCE(status, '')) IN ('canceled', 'cancelled') THEN 0 ELSE 1 END) = 0", $sql );
				$this->assertStringContainsString( 'ON cancelled_pickups.pickup_number = p.pickup_number', $sql );
				$this->assertStringContainsString( "SET p.status = 'cancelled' WHERE p.status IN ('unpaid', '') AND ( %s = '' OR p.pickup_number = %s )", $sql );
				$this->assertStringNotContainsString( 'order_id', $sql );
				$this->assertStringNotContainsString( 'LIMIT', $sql );
				$this->assertSame( 'prepared-reconciliation', $wpdb->executed );
			}
		} finally {
			$wpdb = $previous;
		}
	}

	#[Test]
	public function invalid_legacy_enum_status_is_recovered_after_schema_upgrade(): void {
		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/payment-migration-runtime.php' ) . ' invalid_status 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$result = json_decode( implode( "\n", $output ), true );
		$this->assertIsArray( $result, implode( "\n", $output ) );
		$this->assertSame( array( true, true, true ), $result['reconciled'] );
		$this->assertSame( array( 'cancelled', 'cancelled', 'cancelled' ), $result['payment_history'] );
		$this->assertSame( array( 1, 1, 1 ), $result['alter_counts'] );
	}

	#[Test]
	#[DataProvider( 'databaseResultProvider' )]
	public function reconciliation_requires_a_successful_query_without_database_errors( $result, string $error, bool $expected ): void {
		global $wpdb;
		$previous = $wpdb ?? null;
		$wpdb = new PaymentCancellationWpdbFake();
		$wpdb->result = $result;
		$wpdb->last_error = $error;
		try {
			$this->assertSame( $expected, ( new PaymentRepository() )->reconcileCancelledPayments( 'PICKUP-1' ) );
		} finally {
			$wpdb = $previous;
		}
	}

	public static function databaseResultProvider(): array {
		return array(
			'changed rows' => array( 2, '', true ),
			'idempotent or ineligible pickup' => array( 0, '', true ),
			'query failure' => array( false, '', false ),
			'error despite zero rows' => array( 0, 'Database unavailable', false ),
			'error despite affected rows' => array( 1, 'Database unavailable', false ),
		);
	}

	#[Test]
	#[DataProvider( 'paymentStatusProvider' )]
	public function payable_guard_reads_payment_only_after_scoped_reconciliation( $payment, bool $expected ): void {
		$repository = new PaymentCancellationRepositoryFake();
		$repository->payment = $payment;
		$this->assertSame( $expected, PaymentCancellationService::is_cancelled( 'PICKUP-1', $repository ) );
		$this->assertSame( array( array( 'reconcile', 'PICKUP-1' ), array( 'read', 'PICKUP-1' ) ), $repository->calls );
	}

	public static function paymentStatusProvider(): array {
		return array(
			'cancelled' => array( (object) array( 'status' => 'cancelled' ), true ),
			'unpaid' => array( (object) array( 'status' => 'unpaid' ), false ),
			'paid is not refunded' => array( (object) array( 'status' => 'paid' ), false ),
			'missing payment' => array( null, false ),
			'missing status' => array( (object) array(), false ),
		);
	}

	#[Test]
	public function payable_guard_fails_closed_without_reading_unverified_payment(): void {
		$repository = new PaymentCancellationRepositoryFake();
		$repository->verified = false;
		try {
			PaymentCancellationService::is_cancelled( 'PICKUP-1', $repository );
			$this->fail( 'Unverified cancellation must not allow payable actions.' );
		} catch ( RuntimeException $exception ) {
			$this->assertSame( 'Unable to verify payment cancellation status.', $exception->getMessage() );
			$this->assertSame( array( array( 'reconcile', 'PICKUP-1' ) ), $repository->calls );
		}
	}
}

final class PaymentCancellationWpdbFake {
	public string $prefix = 'custom_';
	public string $last_error = '';
	public string $sql = '';
	public array $arguments = array();
	public string $executed = '';
	public $result = 0;

	public function prepare( $sql, ...$arguments ) {
		$this->sql = $sql;
		$this->arguments = $arguments;
		return 'prepared-reconciliation';
	}

	public function query( $sql ) {
		$this->executed = $sql;
		return $this->result;
	}
}

final class PaymentCancellationRepositoryFake extends PaymentRepository {
	public array $calls = array();
	public bool $verified = true;
	public $payment = false;

	public function __construct() {}

	public function reconcileCancelledPayments( string $pickup_number = '' ): bool {
		$this->calls[] = array( 'reconcile', $pickup_number );
		return $this->verified;
	}

	public function getPaymentByPaymentId( $pickup_number ) {
		$this->calls[] = array( 'read', $pickup_number );
		return $this->payment;
	}
}
