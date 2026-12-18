<?php

use PHPUnit\Framework\TestCase;

final class SdkDiagnosticsRuntimeTest extends TestCase {
	private function scenario( string $mode ): array {
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/sdk-diagnostics-runtime.php' ) . ' ' . escapeshellarg( $mode ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_response_preserves_payment_schema_and_types_without_secrets(): void {
		$logs = $this->scenario( 'enabled' );
		$this->assertCount( 3, $logs );
		$context = $logs[0][2];
		$this->assertSame( 200, $context['http_status'] );
		$this->assertTrue( $context['transport_ok'] );
		$this->assertSame( 'SUCCESS', $context['response']['name'] );
		$this->assertSame( '[redacted]', $context['response']['data']['payment_id'] );
		$this->assertSame( 9, $context['response']['data']['status'] );
		$this->assertSame( '[redacted]', $context['response']['data']['amount'] );
		$this->assertNull( $context['response']['data']['qr_url'] );
		$this->assertSame( 'unpaid', $context['response']['data']['nested']['payment_status'] );
		foreach ( array( 'private-qr', 'fixture-private-token', '123456', 'Private Buyer', 'private@example.test', '998877', 'private-json-phone', 'Private JSON Buyer', 'private-dynamic-key', 'Private dynamic value', 'private-path-id', 'private-query' ) as $secret ) {
			$this->assertStringNotContainsString( $secret, json_encode( $logs ) );
		}
		$this->assertSame( 'api/mitra/v2/get_payment', $context['endpoint'] );
		$this->assertSame( '[redacted]', $context['response']['data']['nested']['data']['email'] );
		$this->assertSame( '[redacted]', $context['response']['data']['nested']['data']['message']['data']['phone'] );
		$this->assertTrue( $logs[2][2]['response']['status'] );
		$this->assertStringContainsString( '[truncated]', json_encode( $logs[2] ) );
		$this->assertSame( 'payment', $logs[1][2]['operation'] );
		$this->assertSame( RuntimeException::class, $logs[1][2]['exception'] );
	}

	public function test_debug_is_always_enabled_and_logger_failure_is_isolated(): void {
		$logs = $this->scenario( 'disabled' );
		$this->assertCount( 3, $logs );
		$this->assertArrayHasKey( 'message', $logs[1][2] );
		$this->assertSame( array(), $this->scenario( 'logger-failure' ) );
	}
}
