<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Failures on a live store must be findable in the log without exposing private data. */
final class VisibleFailuresRuntimeTest extends TestCase {
	private function scenario( string $mode, array $input = array() ): array {
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/visible-failures-runtime.php', $mode, json_encode( $input, JSON_THROW_ON_ERROR ) ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public static function database_errors(): iterable {
		yield 'missing table' => array( "Table 'shop.wp_kiriminaja_payments' doesn't exist", "Table 'shop.wp_kiriminaja_payments' doesn't exist" );
		yield 'missing column' => array( "Unknown column 'canceled_at' in 'field list'", "Unknown column 'canceled_at' in 'field list'" );
		yield 'no values' => array( 'MySQL server has gone away', 'MySQL server has gone away' );
		yield 'duplicate value' => array( "Duplicate entry 'O'Brien-08123456789' for key 'order_id'", 'Duplicate entry [redacted]' );
		yield 'query excerpt' => array( "You have an error near 'Private Buyer' at line 1", 'You have an error near [redacted]' );
	}

	#[DataProvider( 'database_errors' )]
	public function test_database_error_is_logged_once_without_values_and_stays_detectable( string $error, string $logged ): void {
		$result = $this->scenario( 'database', array( 'error' => $error ) );
		$this->assertCount( 1, $result['logs'] );
		$this->assertSame( 'error', $result['logs'][0][0] );
		$this->assertSame( 'PaymentRepository::getPaymentById', $result['logs'][0][2]['operation'] );
		$this->assertSame( $logged, $result['logs'][0][2]['db_error'] );
		$this->assertSame( $error, $result['last_error'], 'Callers read last_error after logging.' );
	}

	public function test_exception_log_has_its_origin_but_not_its_message(): void {
		$result = $this->scenario( 'exception' );
		$this->assertCount( 1, $result['logs'] );
		$this->assertSame( 'error', $result['logs'][0][0] );
		$this->assertSame( 'RuntimeException', $result['logs'][0][2]['exception'] );
		$this->assertSame( 'visible-failures-runtime.php', $result['logs'][0][2]['file'] );
		$this->assertSame( 7, $result['logs'][0][2]['order_id'] );
		$this->assertStringNotContainsString( 'Private Buyer', json_encode( $result['logs'] ) );
	}

	public static function sdk_responses(): iterable {
		yield 'SDK success' => array( array( 'status' => true, 'message' => 'ok' ), 'info', true, null );
		yield 'SDK rejection' => array( array( 'status' => false, 'message' => 'Private rejection' ), 'warning', true, null );
		yield 'SDK HTTP failure' => array( array( 'status' => false, 'message' => 'HTTP request failed with status code 411' ), 'error', false, 411 );
		yield 'SDK encoded HTTP failure' => array( array( 'status' => false, 'message' => '"HTTP request failed with status code 500"' ), 'error', false, 500 );
		yield 'SDK network failure' => array( array( 'status' => false, 'message' => 'HTTP request failed' ), 'error', false, null );
		yield 'API success' => array( array( 'body' => array( 'status' => true ) ), 'info', true, null );
		yield 'API rejection' => array( array( 'body' => array( 'status' => false, 'text' => 'Private rejection' ) ), 'warning', true, null );
		yield 'tracking not found' => array( array( 'body' => array( 'status' => false, 'code' => 2, 'result' => null ) ), 'info', true, null );
		yield 'transport failure' => array( array( 'body' => array(), 'transport' => false ), 'error', false, null );
	}

	#[DataProvider( 'sdk_responses' )]
	public function test_sdk_log_level_reflects_the_outcome( array $input, string $level, bool $transport, ?int $http_status ): void {
		$result = $this->scenario( 'sdk', $input );
		$this->assertCount( 1, $result['logs'] );
		$this->assertSame( $level, $result['logs'][0][0] );
		$this->assertSame( $transport, $result['logs'][0][2]['transport_ok'] );
		$this->assertSame( $http_status, $result['logs'][0][2]['http_status'] );
		$this->assertStringNotContainsString( 'Private rejection', json_encode( $result['logs'] ) );
	}

	public function test_rejected_carrier_cancellation_is_logged_and_noted_on_the_order(): void {
		$result = $this->scenario( 'cancel', array( 'response' => array( 'status' => false, 'data' => 'Private upstream text' ) ) );
		$this->assertCount( 1, $result['notes'] );
		$this->assertStringContainsString( 'AWB-1', $result['notes'][0] );
		$this->assertStringNotContainsString( 'Private upstream text', $result['notes'][0] );
		$logs = array_values( array_filter( $result['logs'], static fn( array $entry ): bool => 'WooCommerce order was cancelled but its KiriminAja shipment was not.' === $entry[1] ) );
		$this->assertCount( 1, $logs );
		$this->assertSame( 10, $logs[0][2]['wc_order_id'] );
		$this->assertStringNotContainsString( 'Private upstream text', json_encode( $logs ) );
	}

	public function test_accepted_carrier_cancellation_adds_no_warning(): void {
		$result = $this->scenario( 'cancel', array( 'response' => array( 'status' => true ) ) );
		$this->assertSame( array(), $result['notes'] );
		$this->assertSame( array(), $result['logs'] );
	}

	public function test_classic_checkout_logs_an_order_without_a_shipment(): void {
		$result = $this->scenario( 'checkout' );
		$this->assertSame( 400, $result['status'] );
		$messages = array_column( $result['logs'], 1 );
		$this->assertContains( 'Checkout order was created without a KiriminAja shipment.', $messages );
	}
}
