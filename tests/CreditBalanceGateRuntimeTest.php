<?php

use PHPUnit\Framework\TestCase;

final class CreditBalanceGateRuntimeTest extends TestCase {
	private function balance( string $account ): array {
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/credit-balance-gate-runtime.php', $account ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_account_that_is_not_ready_never_requests_a_balance(): void {
		$result = $this->balance( 'not-ready' );
		$this->assertSame( 0, $result['requests'] );
		$this->assertSame( 400, $result['status'] );
		$this->assertSame( 'account_not_ready', $result['code'] );
		$this->assertNull( $result['data']['balance'] );
		$this->assertSame( array(), $result['logs'] );
	}

	public function test_ready_account_requests_its_balance_once(): void {
		$result = $this->balance( 'ready' );
		$this->assertSame( 1, $result['requests'] );
		$this->assertSame( 200, $result['status'] );
		$this->assertEquals( 5000, $result['data']['balance'] );
	}
}
