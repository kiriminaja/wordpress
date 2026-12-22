<?php

declare(strict_types=1);

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DeficitCancellationRuntimeTest extends TestCase {
	private function cancel( array $input = array() ): array {
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/deficit-cancellation-runtime.php' ) . ' ' . escapeshellarg( json_encode( (object) $input, JSON_THROW_ON_ERROR ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_carrier_is_called_once_and_the_canceled_status_is_stored(): void {
		$result = $this->cancel();

		$this->assertSame( array( array( 'AWB-1', 'Deficit COD order cancelled by merchant' ) ), $result['calls'] );
		$this->assertSame( 'canceled', $result['row']['status'] );
		$this->assertSame( 0, $result['row']['is_deficit'] );
		$this->assertMatchesRegularExpression( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', (string) $result['row']['canceled_at'] );
		$this->assertSame( array( 'success' => true, 'data' => array( 'message' => 'Order cancelled successfully' ) ), $result['response'] );
		$this->assertSame( 'cancelled', $result['order']['status'] );
		$this->assertSame( '0', $result['order']['meta']['cod-deficit'] );
		$this->assertSame( array( 'Deficit COD order cancelled by merchant via KiriminAja.' ), $result['order']['notes'] );
		$this->assertSame( 1, $result['order']['saves'] );
		$this->assertFalse( $result['guard_active'], 'Later merchant cancellations must reach the listener.' );
	}

	#[DataProvider( 'failedWrites' )]
	public function test_failed_write_is_reported_without_touching_the_order( string $write ): void {
		$result = $this->cancel( array( 'write' => $write ) );

		$this->assertCount( 1, $result['calls'] );
		$this->assertFalse( $result['response']['success'] );
		$this->assertSame( 500, $result['response']['data']['status'] );
		$this->assertSame( 'processing', $result['order']['status'] );
		$this->assertSame( array(), $result['order']['notes'] );
		$this->assertSame( 'error', $result['logs'][0][0] );
		$this->assertSame( 'KA-1', $result['logs'][0][1]['order_package_id'] );
	}

	public static function failedWrites(): array {
		return array(
			'database error'  => array( 'error' ),
			'no matching row' => array( 'no_match' ),
		);
	}

	#[DataProvider( 'blockedRequests' )]
	public function test_guards_and_carrier_refusal_leave_local_state_unchanged( array $input, int $status, int $calls ): void {
		$result = $this->cancel( $input );

		$this->assertCount( $calls, $result['calls'] );
		$this->assertFalse( $result['response']['success'] );
		$this->assertSame( $status, $result['response']['data']['status'] );
		$this->assertSame( 'request_pickup', $result['row']['status'] );
		$this->assertSame( 'processing', $result['order']['status'] );
	}

	public static function blockedRequests(): array {
		return array(
			'instant order'     => array( array( 'row' => array( 'delivery_type' => 'instant' ) ), 422, 0 ),
			'missing AWB'       => array( array( 'row' => array( 'awb' => '' ) ), 400, 0 ),
			'not a deficit'     => array( array( 'row' => array( 'is_deficit' => '0' ) ), 400, 0 ),
			'carrier refusal'   => array( array( 'accept' => false ), 400, 1 ),
		);
	}
}
