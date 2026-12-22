<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ProfileGuardRuntimeTest extends TestCase {
	public static function scenarios(): iterable {
		foreach ( array( 'lifecycle', 'rest', 'cli', 'redirect' ) as $scenario ) {
			yield $scenario => array( $scenario );
		}
	}

	#[DataProvider( 'scenarios' )]
	public function test_admin_profile_guard_routes_invalid_accounts_to_reconfiguration( string $scenario ): void {
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/profile-guard-runtime.php' ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertSame( 'ok', implode( "\n", $output ) );
	}
}
