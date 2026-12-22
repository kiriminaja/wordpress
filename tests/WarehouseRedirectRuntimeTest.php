<?php

use PHPUnit\Framework\TestCase;

final class WarehouseRedirectRuntimeTest extends TestCase {
	private const TAB = array( 'page' => 'wc-settings', 'tab' => 'kiriminaja_warehouses' );

	public function test_old_tab_and_its_bookmarks_open_the_warehouse_page(): void {
		foreach ( array( self::TAB, self::TAB + array( 'kiriof_location' => '3' ) ) as $query ) {
			$this->assertSame( 'https://shop.test/wp-admin/admin.php?page=kiriminaja-setting&section=warehouse', $this->visit( $query ) );
		}
	}

	public function test_other_requests_are_left_alone(): void {
		$this->assertNull( $this->visit( array( 'page' => 'wc-settings', 'tab' => 'general' ) ) );
		$this->assertNull( $this->visit( array( 'page' => 'kiriminaja-setting', 'section' => 'warehouse' ) ) );
		$this->assertNull( $this->visit( self::TAB, false ) );
		$this->assertNull( $this->visit( self::TAB, true, true ) );
	}

	public function test_the_controller_is_registered_with_the_plugin(): void {
		$this->assertStringContainsString( 'Controllers\\WarehouseController::class', file_get_contents( PLUGIN_DIR . '/inc/Init.php' ) );
	}

	private function visit( array $query, bool $allowed = true, bool $ajax = false ): ?string {
		$input = json_encode( compact( 'query', 'allowed', 'ajax' ) );
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/warehouse-redirect-runtime.php' ) . ' ' . escapeshellarg( $input ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR )['location'];
	}
}
