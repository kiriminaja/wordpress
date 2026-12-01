<?php
/**
 * Runtime regression coverage for cancelled pickup rescheduling.
 *
 * @package KiriminAjaOfficial
 */

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

final class ShippingReschedulePickupRuntimeTest extends TestCase {
	#[Test]
	public function cancelled_payment_returns_json_before_detail_schedule_or_api_access(): void {
		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/shipping-reschedule-pickup-runtime.php' ) . ' 2>&1', $output, $status );
		$text = implode( "\n", $output );
		$this->assertSame( 0, $status, $text );
		$result = json_decode( $text, true, 512, JSON_THROW_ON_ERROR );
		$response = json_decode( $result['json'], true, 512, JSON_THROW_ON_ERROR );

		$this->assertSame(
			array(
				'success' => false,
				'data'    => array(
					'data'       => array( 'payment_status' => 'cancelled' ),
					'message'    => 'This payment has been cancelled. You can no longer pay or reschedule it.',
					'status'     => 400,
					'customCode' => null,
				),
			),
			$response
		);
		$this->assertSame( array( array( 'reconcile', 'PICKUP-CANCELLED' ), array( 'read', 'PICKUP-CANCELLED' ) ), $result['payment_calls'] );
		$this->assertSame( 1, $result['json_calls'] );
		$this->assertSame( 0, $result['detail_calls'] );
		$this->assertSame( 0, $result['schedule_calls'] );
		$this->assertSame( 0, $result['api_calls'] );
		$this->assertTrue( $result['returned'] );
	}
}
