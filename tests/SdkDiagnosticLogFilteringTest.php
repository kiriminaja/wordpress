<?php

use PHPUnit\Framework\AssertionFailedError;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/helpers/sdk-diagnostic-logs.php';

/** Protect legacy log assertions without hiding diagnostics privacy regressions. */
final class SdkDiagnosticLogFilteringTest extends TestCase {
	public function test_only_exact_sdk_source_is_filtered_and_domain_logs_keep_their_order(): void {
		$domain_logs = array(
			array( 'warning', 'Domain failure.', array( 'source' => 'kiriminaja_api' ) ),
			array( 'info', 'Unclassified entry.' ),
			array( 'error', 'Other source.', array( 'source' => 'kiriminaja_sdk_other' ) ),
		);
		$logs = $domain_logs;
		array_splice( $logs, 1, 0, array( array( 'info', 'SDK response.', array( 'source' => 'kiriminaja_sdk' ) ) ) );

		$this->assertSame( $domain_logs, kiriof_test_domain_logs( $this, $logs, array( 'fixture-secret' ) ) );
	}

	public function test_private_values_are_rejected_before_sdk_entries_are_filtered(): void {
		$this->expectException( AssertionFailedError::class );

		kiriof_test_domain_logs(
			$this,
			array( array( 'info', 'SDK response.', array( 'source' => 'kiriminaja_sdk', 'response' => 'fixture-secret' ) ) ),
			array( 'fixture-secret' )
		);
	}
}
