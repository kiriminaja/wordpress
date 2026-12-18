<?php

use PHPUnit\Framework\TestCase;

final class SdkDiagnosticsRuntimeTest extends TestCase {
	private function scenario( string $mode ): array {
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/sdk-diagnostics-runtime.php', $mode ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertJson( implode( "\n", $output ), implode( "\n", $output ) );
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

	private function scalar_nodes( mixed $value ): int {
		if ( ! is_array( $value ) ) {
			return 1;
		}
		return array_sum( array_map( array( $this, 'scalar_nodes' ), $value ) );
	}

	public function test_normalization_charges_depth_truncations_to_the_shared_item_budget(): void {
		$normalized = $this->scenario( 'depth-budget' );
		$this->assertStringContainsString( '[truncated]', json_encode( $normalized ) );
		$this->assertLessThanOrEqual( 5000, $this->scalar_nodes( $normalized ) );
		$leaf = $normalized;
		for ( $depth = 0; $depth < 16; ++$depth ) {
			$this->assertArrayHasKey( 'data', $leaf );
			$leaf = $leaf['data'];
		}
		$this->assertNotEmpty( $leaf );
		$this->assertSame( array( '[truncated]' ), array_values( array_unique( $leaf ) ) );
	}

	public function test_decoded_json_arrays_share_one_redaction_budget(): void {
		$logs = $this->scenario( 'decoded-budget' );
		$this->assertCount( 1, $logs );
		$response = $logs[0][2]['response'];
		$this->assertIsArray( $response[0] );
		$this->assertSame( '[redacted number]', $response[0][0] );
		$this->assertStringContainsString( '[truncated]', json_encode( $response ) );
		$this->assertLessThanOrEqual( 5000, $this->scalar_nodes( $response ) );
	}

	public function test_numeric_object_and_map_keys_are_anonymized_but_list_indices_survive(): void {
		$logs = $this->scenario( 'numeric-keys' );
		$this->assertCount( 1, $logs );
		$response = $logs[0][2]['response'];
		foreach ( array( 'data', 'results', 'message' ) as $field ) {
			$this->assertSame( array( 'field_0' => true, 'field_1' => false ), $response[ $field ] );
		}
		$this->assertSame( array( 'field_0' => true ), $response['nested'] );
		$this->assertSame( array( 'field_0' => true ), $response['text'] );
		$this->assertSame( array( true, false ), $response['items'] );
		$this->assertStringNotContainsString( '123456789', json_encode( $logs ) );
		$this->assertStringNotContainsString( '987654321', json_encode( $logs ) );
	}

	public function test_transport_failure_is_logged_at_error_level_even_with_successful_response_status(): void {
		$logs = $this->scenario( 'transport-failure' );
		$this->assertCount( 1, $logs );
		$this->assertSame( 'error', $logs[0][0] );
		$this->assertFalse( $logs[0][2]['transport_ok'] );
		$this->assertSame( 'transport_exception', $logs[0][2]['error_code'] );
		$this->assertTrue( $logs[0][2]['response']['status'] );
	}
}
