<?php

use PHPUnit\Framework\TestCase;

final class SetupConnectionRuntimeTest extends TestCase {
	public function test_pairing_uses_wordpress_transport_and_safe_failure_categories(): void {
		$lines = array();
		$status = 1;
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/setup-connection.php' ) ) . ' 2>&1', $lines, $status );
		$this->assertSame( 0, $status, implode( "\n", $lines ) );
		$cases = json_decode( implode( "\n", $lines ), true, 512, JSON_THROW_ON_ERROR );
		$success = $cases['success'];
		$this->assertTrue( $success['result']['status'] );
		$this->assertSame( 'private-api-key', $success['result']['data']['result']['api_key'] );
		$this->assertSame( array(), $success['logs'] );
		$this->assertCount( 1, $success['requests'] );
		$request = $success['requests'][0];
		$this->assertSame( 'https://client.example/api/service/api-request/integrate', $request['url'] );
		$args = $request['args'];
		$this->assertSame( array( 'setup_key' => 'private-setup-key', 'callback_url' => 'https://shop.example/?feed=kiriminaja-callback' ), json_decode( $args['body'], true ) );
		$this->assertSame( 'wordpress', $args['headers']['User-Agent'] );
		$this->assertSame( 'application/json', $args['headers']['Content-Type'] );
		$this->assertSame( 'application/json', $args['headers']['Accept'] );
		$this->assertStringContainsString( 'KiriminAjaOfficial/', $args['headers']['X-WP-Agent'] );
		$this->assertStringContainsString( 'https://shop.example', $args['headers']['X-WP-Agent'] );
		$this->assertArrayNotHasKey( 'Authorization', $args['headers'] );
		$this->assertTrue( $args['sslverify'] );
		$this->assertSame( 0, $args['redirection'] );
		$this->assertSame( 30, $args['timeout'] );
		$this->assertSame( 1048576, $args['limit_response_size'] );
		unset( $cases['success'] );
		foreach ( $cases as $name => $case ) {
			$this->assertFalse( $case['result']['status'], $name );
			$this->assertSame( 400, $case['service']['status'], $name );
			$this->assertNotSame( 'Invalid Setup Key', $case['service']['message'], $name );
			$this->assertStringNotContainsString( 'private-', json_encode( array( $case['logs'], $case['result'], $case['service'] ) ), $name );
			$this->assertSame( $case['result']['error_code'], $case['logs'][0]['error_code'], $name );
		}
		$this->assertSame( 'transport_error', $cases['transport']['result']['error_code'] );
		$this->assertSame( 'transport_error', $cases['exception']['result']['error_code'] );
		$this->assertSame( 'setup_rejected', $cases['rejected']['result']['error_code'] );
		$this->assertSame( 'http_error', $cases['http_400']['result']['error_code'] );
		$this->assertSame( 400, $cases['http_400']['logs'][0]['http_status'] );
		$this->assertSame( 'invalid_response', $cases['missing_credentials']['result']['error_code'] );
	}
}
