<?php

use PHPUnit\Framework\TestCase;

final class SchemaGateRuntimeTest extends TestCase {
	private function run_fixture( array $input = array() ): array {
		$lines  = array();
		$status = 1;
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/schema-gate-runtime.php', json_encode( $input, JSON_THROW_ON_ERROR | JSON_FORCE_OBJECT ) ) ) . ' 2>&1', $lines, $status );
		$this->assertSame( 0, $status, implode( "\n", $lines ) );
		return json_decode( implode( "\n", $lines ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_verified_schema_costs_no_queries_on_later_requests(): void {
		$result = $this->run_fixture();
		$this->assertTrue( $result['requests'][0]['ran'] );
		$this->assertSame( '9.9.9', $result['requests'][0]['version'] );
		$this->assertTrue( $result['autoload'], 'The gate itself must not need a separate option query.' );
		foreach ( array( 1, 2 ) as $request ) {
			$this->assertSame( array( 'ran' => false, 'queries' => 0, 'version' => '9.9.9' ), $result['requests'][ $request ] );
		}
	}

	public function test_plugin_update_runs_the_migrations_again(): void {
		$result = $this->run_fixture( array( 'options' => array( 'kiriof_schema_version' => '9.9.8' ) ) );
		$this->assertTrue( $result['requests'][0]['ran'] );
		$this->assertSame( '9.9.9', $result['requests'][0]['version'] );
	}

	public function test_every_failed_table_is_retried_until_it_exists(): void {
		foreach ( array( 'settings', 'payments', 'provinces', 'cities', 'shipment_location', 'transactions' ) as $table ) {
			$result = $this->run_fixture( array( 'broken_table' => 'wp_kiriminaja_' . $table ) );
			$this->assertNull( $result['requests'][0]['version'], $table );
			$this->assertTrue( $result['requests'][1]['ran'], $table );
			$this->assertNull( $result['requests'][1]['version'], $table );
			$this->assertSame( '9.9.9', $result['requests'][2]['version'], $table );
			$this->assertContains( 'wp_kiriminaja_' . $table, $result['tables'] );
		}
	}

	public function test_failed_engine_conversion_is_retried(): void {
		$result = $this->run_fixture( array( 'engine' => 'MyISAM' ) );
		$this->assertSame( array( null, null, '9.9.9' ), array_column( $result['requests'], 'version' ) );
	}
}
