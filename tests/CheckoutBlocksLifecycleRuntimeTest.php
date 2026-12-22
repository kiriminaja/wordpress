<?php
/** Regression coverage for WC 11 Blocks and checkout field lifecycle ordering. */
use PHPUnit\Framework\TestCase;

final class CheckoutBlocksLifecycleRuntimeTest extends TestCase {
	private function run_case( string $mode ): array {
		exec( kiriof_test_fixture_php_shell( array( __DIR__ . '/fixtures/checkout-blocks-lifecycle-runtime.php', $mode ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	private function assert_extensions( array $registrations ): void {
		$this->assertSame( array( 'kiriminaja-official' ), $registrations['updates'] );
		$this->assertSame(
			array(
				array( 'checkout', 'kiriminaja-official' ),
				array( 'cart', 'kiriminaja-official-instant-coverage' ),
				array( 'cart', 'kiriminaja-official-instant-checkout' ),
			),
			$registrations['schemas']
		);
	}

	public function test_blocks_already_loaded_register_extensions_but_defer_additional_field(): void {
		$result = $this->run_case( 'already' );
		$this->assert_extensions( $result['after_register'] );
		$this->assertSame( array(), $result['after_register']['fields'] );
		$this->assert_registration_once( $result );
	}

	public function test_upcoming_blocks_register_extensions_without_registering_field_early(): void {
		$result = $this->run_case( 'upcoming' );
		$this->assertSame( array( 'fields' => array(), 'schemas' => array(), 'updates' => array() ), $result['after_register'] );
		$this->assert_extensions( $result['after_blocks'] );
		$this->assertSame( array(), $result['after_blocks']['fields'] );
		$this->assert_registration_once( $result );
	}

	public function test_late_service_registration_catches_up_without_duplicate_registrations(): void {
		$result = $this->run_case( 'late' );
		$this->assertSame( $result['after_wc_init'], $result['after_register'] );
		$this->assert_registration_once( $result );
	}

	private function assert_registration_once( array $result ): void {
		$this->assert_extensions( $result['after_wc_init'] );
		$this->assertCount( 1, $result['after_wc_init']['fields'] );
		$this->assertSame( 'kiriminaja-official/kiriof_destination_area', $result['after_wc_init']['fields'][0]['id'] );
		$this->assertSame( 'text', $result['after_wc_init']['fields'][0]['type'] );
		$this->assertSame( $result['after_wc_init'], $result['final'] );
	}
}
