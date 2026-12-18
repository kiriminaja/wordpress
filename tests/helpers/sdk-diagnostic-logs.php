<?php
/**
 * Keep domain-log assertions independent of the always-on SDK diagnostics.
 *
 * @param \PHPUnit\Framework\TestCase $test    Current test case.
 * @param array                       $logs    Complete captured log entries.
 * @param array                       $secrets Known private fixture values.
 * @return array Logs from every source except the SDK diagnostics source.
 */
function kiriof_test_domain_logs( \PHPUnit\Framework\TestCase $test, array $logs, array $secrets ): array {
	// Check the complete capture before filtering, so diagnostics cannot hide leaks.
	$encoded = json_encode( $logs, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR );
	foreach ( $secrets as $secret ) {
		$test->assertStringNotContainsString( $secret, $encoded, 'Captured logs must not contain private fixture values.' );
	}

	return array_values(
		array_filter(
			$logs,
			static function ( array $entry ): bool {
				return 'kiriminaja_sdk' !== ( $entry[2]['source'] ?? null );
			}
		)
	);
}
