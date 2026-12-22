<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

/** Exercises the production factory against live CRUD orders and query snapshots. */
final class TransactionListStatusPresentationRuntimeTest extends TestCase {
	private function render( array $payload ): array {
		$output = shell_exec( kiriof_test_fixture_php_shell( array( PLUGIN_DIR . '/tests/fixtures/transaction-instant-ui-runtime.php', json_encode( $payload, JSON_THROW_ON_ERROR ) ) ) );
		return json_decode( $output, true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_live_status_normalizes_legacy_and_hpos_snapshots_for_display_and_pickup(): void {
		foreach ( array( 'processing', 'wc-processing' ) as $live ) {
			foreach ( array( 'post_status', 'wc_status' ) as $source ) {
				$row = $this->render( array( 'post_status' => null, $source => 'draft', 'wc_order' => array( 'status' => $live ), 'status' => 'new' ) );
				$this->assertSame( 'new', $row['status']['key'] );
				$this->assertSame( 'Waiting for Shipment', $row['status']['label'] );
				$this->assertSame( 'info', $row['status']['tone'] );
				$this->assertTrue( $row['selection']['canPickup'] );
				$this->assertFalse( $row['selection']['disabled'] );
				$this->assertTrue( $row['actions']['changeOrigin'] );
			}
		}
	}

	public function test_wc_labels_never_borrow_tones_from_hidden_shipment_states(): void {
		$statuses = array(
			'draft' => array( 'Draft', 'neutral' ),
			'on-hold' => array( 'On Hold', 'warning' ),
			'pending' => array( 'Pending Payment', 'warning' ),
			'failed' => array( 'Failed', 'critical' ),
			'cancelled' => array( 'Canceled', 'critical' ),
			'refunded' => array( 'Refunded', 'critical' ),
			'completed' => array( 'Completed', 'success' ),
		);
		foreach ( $statuses as $status => $expected ) {
			foreach ( array( 'finished', 'canceled', 'new' ) as $shipment ) {
				$row = $this->render( array( 'wc_order' => array( 'status' => $status ), 'status' => $shipment ) );
				$this->assertSame( 'wc-' . $status, $row['status']['key'] );
				$this->assertSame( $expected, array( $row['status']['label'], $row['status']['tone'] ) );
				$this->assertFalse( $row['selection']['canPickup'] );
				$this->assertFalse( $row['actions']['changeOrigin'] );
			}
		}
	}

	public function test_processing_retains_the_canonical_shipment_mapping(): void {
		$tones = array( 'new' => 'info', 'request_pickup' => 'info', 'pending' => 'caution', 'finished' => 'success', 'shipped' => 'teal', 'return' => 'warning', 'returned' => 'warning', 'rejected' => 'critical', 'canceled' => 'critical' );
		foreach ( $tones as $status => $tone ) {
			$row = $this->render( array( 'status' => $status, 'wc_order' => array( 'status' => 'processing' ), 'post_status' => 'draft' ) );
			$this->assertSame( $status, $row['status']['key'] );
			$this->assertSame( $tone, $row['status']['tone'] );
			$this->assertNotSame( 'Draft', $row['status']['label'] );
		}
	}

	public function test_missing_or_invalid_live_status_falls_back_to_normalized_query_status(): void {
		foreach ( array( null, '', 'not a status' ) as $live ) {
			$payload = array( 'post_status' => '', 'wc_status' => 'failed', 'status' => 'finished' );
			if ( null !== $live ) {
				$payload['wc_order'] = array( 'status' => $live );
			}
			$row = $this->render( $payload );
			$this->assertSame( 'wc-failed', $row['status']['key'] );
			$this->assertSame( 'Failed', $row['status']['label'] );
			$this->assertSame( 'critical', $row['status']['tone'] );
		}
		foreach ( array( 'finished', 'canceled' ) as $shipment ) {
			$row = $this->render( array( 'post_status' => 'draft', 'status' => $shipment ) );
			$this->assertSame( 'wc-draft', $row['status']['key'] );
			$this->assertSame( 'Draft', $row['status']['label'] );
			$this->assertSame( 'neutral', $row['status']['tone'] );
		}
	}

	public function test_booked_print_selection_does_not_depend_on_the_list_filter(): void {
		foreach ( array( 'all', 'processed', 'wc-processing', 'order-issue', 'request_pickup' ) as $filter ) {
			$row = $this->render( array( 'status_filter' => $filter, 'status' => 'request_pickup' ) );
			$this->assertTrue( $row['selection']['canPrint'] );
			$this->assertFalse( $row['selection']['disabled'] );
			$this->assertSame( '', $row['selection']['title'] );
			$this->assertTrue( $row['actions']['print'] );
		}
		$row = $this->render( array( 'status_filter' => 'wc-processing', 'status' => 'request_pickup', 'awb' => '' ) );
		$this->assertFalse( $row['selection']['canPrint'] );
		$this->assertTrue( $row['selection']['disabled'] );
	}

	public function test_deficit_and_phone_issue_overrides_have_explicit_keys(): void {
		$row = $this->render( array( 'status' => 'finished', 'is_deficit' => 1 ) );
		$this->assertSame( 'cod_deficit', $row['status']['key'] );
		$this->assertSame( 'COD Deficit', $row['status']['label'] );
		$this->assertSame( 'critical', $row['status']['tone'] );
		$this->assertTrue( $row['status']['deficit'] );
		$row = $this->render( array( 'awb' => '', 'is_deficit' => 1, 'shipping_info' => '{"_billing_phone":"bad"}' ) );
		$this->assertSame( 'invalid_recipient_phone', $row['status']['key'] );
		$this->assertSame( 'warning', $row['status']['tone'] );
		$this->assertNotEmpty( $row['status']['issue'] );
		$this->assertFalse( $row['selection']['canPickup'] );
	}
}
