<?php

use PHPUnit\Framework\TestCase;

/** Profile freshness checks isolated from shared WordPress stubs. */
final class ProfileCacheRuntimeTest extends TestCase {
	public function test_profile_cache_expires_and_never_reuses_stale_account_data(): void {
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/profile-cache-runtime.php' ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$this->assertSame( 'ok', implode( "\n", $output ) );
	}
}
