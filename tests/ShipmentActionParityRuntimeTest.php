<?php

use PHPUnit\Framework\TestCase;

/** Exercise the real list and detail factories with identical persisted evidence. */
final class ShipmentActionParityRuntimeTest extends TestCase {
	private function render( string $fixture, array $payload, string $mode ): array {
		$output = array();
		exec( kiriof_test_fixture_php_shell( array( PLUGIN_DIR . '/tests/fixtures/' . $fixture . '.php', json_encode( array_replace( $payload, array( 'mode' => $mode ) ), JSON_THROW_ON_ERROR ) ) ) . ' 2>&1', $output, $status );
		$this->assertSame( 0, $status, implode( "\n", $output ) );
		$result = json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
		return $result['transaction'] ?? $result;
	}

	private function assertActionParity( array $payload, bool $print, bool $track ): void {
		foreach ( array( 'transaction-instant-ui-runtime', 'shipment-detail-amounts-runtime' ) as $fixture ) {
			$list   = $this->render( $fixture, $payload, 'list' );
			$detail = $this->render( $fixture, $payload, 'detail' );
			$label  = $fixture . '/' . json_encode( $payload, JSON_THROW_ON_ERROR );
			$this->assertSame( $print, $list['selection']['canPrint'], $label );
			$this->assertSame( array( $print, $track ), array( $list['actions']['print'], $list['actions']['track'] ), $label );
			$this->assertSame( array( $print, $track ), array( $detail['actions']['print'], $detail['actions']['track'] ), $label );
			if ( $print ) {
				$this->assertNotEmpty( $detail['shipment']['printUrl'], $label );
			}
		}
	}

	public function test_regular_print_and_track_flags_match_for_every_status_and_awb(): void {
		foreach ( array( 'new', 'request_pickup', 'shipped', 'canceled' ) as $status ) {
			foreach ( array( '', 'AWB-1' ) as $awb ) {
				$this->assertActionParity(
					array( 'delivery_type' => 'express', 'service' => 'jne', 'status' => $status, 'awb' => $awb ),
					'request_pickup' === $status && '' !== $awb,
					false
				);
			}
		}
	}

	public function test_instant_print_and_tracking_match_for_new_unsupported_and_booked_shipments(): void {
		$booked = array(
			'delivery_type'              => 'instant',
			'service'                    => 'gosend',
			'status'                     => 'request_pickup',
			'awb'                        => 'GOSEND-AWB-1',
			'wc_order'                   => array( 'status' => 'processing' ),
			'shipment_location_snapshot' => json_encode( array( 'origin_name' => 'Warehouse', 'origin_address' => 'Origin street' ), JSON_THROW_ON_ERROR ),
			'shipping_info'              => json_encode( array( '_shipping_first_name' => 'Recipient', '_shipping_address_1' => 'Destination street', 'instant_items' => array( array( 'name' => 'Booked item', 'qty' => 1 ) ) ), JSON_THROW_ON_ERROR ),
		);
		$route = json_encode( array( 'polyline' => array( array( -6.2, 106.8 ), array( -6.3, 106.9 ) ) ), JSON_THROW_ON_ERROR );
		foreach ( array( 'gosend', 'grab_express' ) as $service ) {
			$payload = array_replace( $booked, array( 'service' => $service ) );
			$this->assertActionParity( $payload, true, false );
			// A link alone cannot replace persisted route evidence.
			$this->assertActionParity( array_replace( $payload, array( 'live_tracking_url' => 'https://tracking.example.test/42' ) ), true, false );
			$this->assertActionParity( array_replace( $payload, array( 'instant_tracking_payload' => $route ) ), true, true );
			$this->assertActionParity( array_replace( $payload, array( 'instant_tracking_payload' => $route, 'live_tracking_url' => 'https://tracking.example.test/42' ) ), true, true );
			$this->assertActionParity( array_replace( $payload, array( 'status' => 'new', 'awb' => '', 'instant_tracking_payload' => $route ) ), false, false );
			$this->assertActionParity( array_replace( $payload, array( 'instant_tracking_payload' => '{invalid' ) ), true, false );
			$this->assertActionParity( array_replace( $payload, array( 'status' => 'shipped', 'instant_tracking_payload' => $route ) ), true, true );
		}
		$this->assertActionParity( array_replace( $booked, array( 'service' => 'jne', 'instant_tracking_payload' => $route ) ), false, false );
		$this->assertActionParity( array_replace( $booked, array( 'status' => 'canceled' ) ), false, false );
	}
}
