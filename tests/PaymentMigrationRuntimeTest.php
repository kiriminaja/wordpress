<?php

use PHPUnit\Framework\TestCase;

final class PaymentMigrationRuntimeTest extends TestCase {
	private function run_scenario( string $scenario ): array {
		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/payment-migration-runtime.php' ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$result = json_decode( implode( "\n", $output ), true );
		$this->assertIsArray( $result, implode( "\n", $output ) );
		return $result;
	}

	public function test_legacy_enum_is_upgraded_before_cancellation_reconciliation(): void {
		$result = $this->run_scenario( 'legacy' );
		$this->assertSame( array( 1, 1, 1 ), $result['alter_counts'] );
		$this->assertSame( array( true, true, true ), $result['reconciled'] );
		$this->assertSame( array( 'cancelled', 'cancelled', 'cancelled' ), $result['payment_history'] );
		$this->assertSame( "enum('paid','unpaid','cancelled')", $result['status']['Type'] );
		$this->assertSame( 'YES', $result['status']['Null'] );
		$this->assertNull( $result['status']['Default'] );
		$this->assertSame( array( 'inspect', 'alter', 'reconcile' ), array_slice( $result['events'], 0, 3 ) );
		$this->assertSame( array(), $result['option_calls'] );
	}

	public function test_current_enum_is_inspected_on_each_request_without_altering(): void {
		$result = $this->run_scenario( 'current' );
		$this->assertSame( array( 0, 0, 0 ), $result['alter_counts'] );
		$this->assertCount( 3, $result['metadata_queries'] );
		$this->assertSame( array( true, true, true ), $result['reconciled'] );
		$this->assertSame( array(), $result['option_calls'] );
	}

	public function test_failed_alter_is_retried_without_a_completion_option(): void {
		$result = $this->run_scenario( 'alter_failure' );
		$this->assertSame( array( 1, 2, 2 ), $result['alter_counts'] );
		$this->assertSame( array( false, true, true ), $result['reconciled'] );
		$this->assertSame( array( 'unpaid', 'cancelled', 'cancelled' ), $result['payment_history'] );
		$this->assertSame( array(), $result['option_calls'] );
	}

	public function test_failed_metadata_read_retries_without_a_blind_alter(): void {
		$result = $this->run_scenario( 'read_failure' );
		$this->assertSame( array( 0, 1, 1 ), $result['alter_counts'] );
		$this->assertSame( array( false, true, true ), $result['reconciled'] );
		$this->assertSame( array( 'inspect', 'reconcile' ), array_slice( $result['events'], 0, 2 ) );
		$this->assertSame( array(), $result['option_calls'] );
	}

	public function test_missing_status_metadata_is_retryable_without_a_blind_alter(): void {
		$result = $this->run_scenario( 'missing_status' );
		$this->assertSame( array( 0, 1, 1 ), $result['alter_counts'] );
		$this->assertSame( array( false, true, true ), $result['reconciled'] );
		$this->assertSame( array( 'inspect', 'reconcile' ), array_slice( $result['events'], 0, 2 ) );
		$this->assertSame( array(), $result['option_calls'] );
	}

	public function test_fresh_install_creates_cancellation_enum_without_followup_alter(): void {
		$result = $this->run_scenario( 'fresh' );
		$this->assertCount( 1, $result['schemas'] );
		$this->assertStringContainsString( "`status` enum('paid','unpaid','cancelled') DEFAULT NULL", $result['schemas'][0] );
		$this->assertSame( array( 0, 0, 0 ), $result['alter_counts'] );
		$this->assertSame( array( true, true, true ), $result['reconciled'] );
		$this->assertSame( array(), $result['option_calls'] );
	}

	public function test_custom_prefix_and_sanitized_suffix_target_the_payments_table(): void {
		$result = $this->run_scenario( 'suffix' );
		$this->assertSame( array( 1, 1, 1 ), $result['alter_counts'] );
		$this->assertStringContainsString( 'ALTER TABLE `traffic_kiriminaja_payments_archive`', $result['queries'][0] );
		$this->assertStringContainsString( "SHOW COLUMNS FROM `traffic_kiriminaja_payments_archive` LIKE 'status'", $result['metadata_queries'][0] );
	}
}
