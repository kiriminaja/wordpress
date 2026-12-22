<?php

use PHPUnit\Framework\TestCase;

/** Storing sender numbers as +62 must not change what the SDK receives. */
final class SenderPhoneWireFormatRuntimeTest extends TestCase {
	public function test_express_pickup_request_is_identical_for_an_e164_sender(): void {
		$local = $this->express( '081234567890' );
		$e164  = $this->express( '+6281234567890' );

		$this->assertSame( '081234567890', $local['phone'] );
		$this->assertSame( $local, $e164 );
	}

	public function test_instant_quote_is_identical_for_an_e164_sender(): void {
		$local = $this->run_fixture( 'instant-phone-number-runtime.php', array( 'origin_phone' => '081200001111' ) );
		$e164  = $this->run_fixture( 'instant-phone-number-runtime.php', array( 'origin_phone' => '+6281200001111' ) );

		$this->assertSame( '081200001111', $local['quote']['context']['origin']['phone'] );
		$this->assertSame( $local['quote']['context'], $e164['quote']['context'] );
	}

	public function test_instant_booking_context_is_identical_for_an_e164_sender(): void {
		$local = $this->run_fixture( 'instant-shipment-context-runtime.php', array( 'origin' => array( 'origin_phone' => '081234567890' ) ) );
		$e164  = $this->run_fixture( 'instant-shipment-context-runtime.php', array( 'origin' => array( 'origin_phone' => '+6281234567890' ) ) );

		$this->assertStringContainsString( '"phone":"081234567890"', json_encode( $local ) );
		$this->assertStringContainsString( '"phone":"081234567890"', json_encode( $e164 ) );
		$this->assertStringNotContainsString( '6281234567890', json_encode( $e164 ) );
	}

	/** The request body the SDK actually puts on the wire. */
	private function express( string $phone ): array {
		$origin = array( 'location_id' => 1, 'origin_sub_district_id' => 1, 'origin_address' => 'private-origin', 'origin_name' => 'Original Store', 'origin_phone' => $phone, 'origin_zip_code' => '12345' );
		$result = $this->run_fixture( 'express-pickup-payload-runtime.php', array( 'row' => array( 'shipment_location_snapshot' => json_encode( $origin ) ), 'schedule' => ( new DateTimeImmutable( 'tomorrow', new DateTimeZone( 'Asia/Jakarta' ) ) )->format( 'Y-m-d' ) . ' 11:00:00' ) );
		$this->assertSame( 200, $result['status'] );

		return $result['requests'][0]['payload'];
	}

	private function run_fixture( string $fixture, array $input ): array {
		exec( escapeshellarg( PHP_BINARY ) . ' -d error_reporting=' . ( E_ALL & ~E_DEPRECATED ) . ' ' . escapeshellarg( __DIR__ . '/fixtures/' . $fixture ) . ' ' . escapeshellarg( json_encode( $input ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}
}
