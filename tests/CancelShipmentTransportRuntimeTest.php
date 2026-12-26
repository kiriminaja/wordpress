<?php

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/helpers/sdk-diagnostic-logs.php';

/** Real SDK client and repository, with only the PSR-18 HTTP client replaced. */
final class CancelShipmentTransportRuntimeTest extends TestCase {
	private function cancel( int $http_status, string $body ): array {
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/cancel-shipment-transport-runtime.php', (string) $http_status, $body ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$fixture = json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
		$this->assertCount( 1, $fixture['requests'] );
		$fixture['sdk_logs']    = array_values( array_filter( $fixture['logs'], static fn( array $entry ): bool => 'kiriminaja_sdk' === $entry[2]['source'] ) );
		$fixture['domain_logs'] = kiriof_test_domain_logs( $this, $fixture['logs'], array( 'PRIVATE-AWB', 'private reason', 'private-token', 'Private upstream text' ) );
		return $fixture;
	}

	public function test_bodyless_cancel_sends_an_explicit_zero_content_length(): void {
		$fixture = $this->cancel( 200, '{"status":true,"text":"Canceled","data":[]}' );
		$this->assertSame(
			array(
				'method'         => 'POST',
				'uri'            => 'https://cancel-api.invalid/api/mitra/v3/cancel_shipment?awb=PRIVATE-AWB&reason=private%20reason',
				'content_length' => '0',
				'body'           => '',
			),
			$fixture['requests'][0]
		);
		$this->assertTrue( $fixture['result']['status'] );
		$this->assertSame( 'Canceled', $fixture['result']['data']['text'] );
		$this->assertSame( array(), $fixture['domain_logs'] );
	}

	public function test_http_failure_is_logged_as_an_identifiable_error(): void {
		$fixture = $this->cancel( 411, 'Length Required' );
		$this->assertFalse( $fixture['result']['status'] );
		$this->assertSame( 'HTTP request failed with status code 411', $fixture['result']['data'] );
		$this->assertCount( 1, $fixture['domain_logs'] );
		[ $level, $message, $context ] = $fixture['domain_logs'][0];
		$this->assertSame( 'error', $level );
		$this->assertSame( 'KiriminAja shipment cancellation failed.', $message );
		$this->assertSame( 'api/mitra/v3/cancel_shipment', $context['endpoint'] );
		$this->assertSame( 'transport_failure', $context['reason'] );
		$this->assertSame( 411, $context['http_status'] );
		$this->assertSame( 'error', $fixture['sdk_logs'][0][0] );
		$this->assertSame( 'http_error', $fixture['sdk_logs'][0][2]['error_code'] );
		$this->assertSame( 'api/mitra/v3/cancel_shipment', $fixture['sdk_logs'][0][2]['endpoint'] );
	}

	public function test_api_rejection_keeps_its_message_for_the_merchant_but_not_the_log(): void {
		$fixture = $this->cancel( 200, '{"status":false,"text":"Private upstream text"}' );
		$this->assertFalse( $fixture['result']['status'] );
		$this->assertSame( 'Private upstream text', $fixture['result']['data'] );
		$this->assertCount( 1, $fixture['domain_logs'] );
		$this->assertSame( 'error', $fixture['domain_logs'][0][0] );
		$this->assertSame( 'api_rejection', $fixture['domain_logs'][0][2]['reason'] );
	}

	public function test_response_without_a_status_is_never_treated_as_canceled(): void {
		$this->assertFalse( $this->cancel( 200, '{"text":"Unclear"}' )['result']['status'] );
	}
}
