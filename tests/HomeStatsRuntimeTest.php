<?php

use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;

#[RequiresPhpExtension( 'pdo_sqlite' )]
final class HomeStatsRuntimeTest extends TestCase {
	private static array $result;

	public static function setUpBeforeClass(): void {
		$output = array();
		$status = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/home-stats-runtime.php' ) . ' 2>&1', $output, $status );
		self::assertSame( 0, $status, implode( "\n", $output ) );
		self::$result = json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_overview_counts_every_status_except_canceled(): void {
		self::assertSame( array( 'total' => 6, 'onDelivery' => 1, 'delivered' => 2, 'returned' => 1, 'problem' => 1 ), self::$result['overview'] );
	}

	public function test_date_filters_use_the_site_day_and_each_columns_clock(): void {
		// 17:30 UTC on 1 March is already 2 March in Jakarta.
		self::assertSame( array( 'total' => 5, 'onDelivery' => 1, 'delivered' => 2, 'returned' => 0, 'problem' => 1 ), self::$result['created_day'] );
		self::assertSame( array( 'total' => 3, 'onDelivery' => 1, 'delivered' => 2, 'returned' => 0, 'problem' => 0 ), self::$result['shipped_day'] );
	}

	public function test_courier_performance_counts_picked_up_shipments_only(): void {
		self::assertSame(
			array(
				array( 'code' => 'jne', 'name' => 'JNE Express', 'shipped' => 3, 'delivered' => 1, 'returned' => 1 ),
				array( 'code' => 'gosend', 'name' => 'GoSend', 'shipped' => 1, 'delivered' => 1, 'returned' => 0 ),
			),
			self::$result['couriers']
		);
		self::assertSame( array( 2, 1 ), array_column( self::$result['couriers_day'], 'shipped' ) );
	}

	public function test_sold_items_cover_live_shipments_and_survive_deleted_products(): void {
		self::assertSame( array( 10, 21, 30 ), array_column( self::$result['products'], 'id' ) );
		self::assertSame( array( 5, 4, 1 ), array_column( self::$result['products'], 'sold' ) );
		self::assertSame( 'https://fixture.test/image-99.png', self::$result['products'][0]['image'] );
		self::assertSame( array( 'id' => 30, 'name' => 'Line 30', 'sku' => '', 'image' => 'https://fixture.test/placeholder.png', 'sold' => 1 ), self::$result['products'][2] );
		self::assertSame( array( 10, 30 ), array_column( self::$result['products_day'], 'id' ) );
	}

	public function test_invalid_periods_mean_all_period(): void {
		self::assertSame( array( null, null, null, null ), self::$result['invalid_ranges'] );
	}

	public function test_a_failed_query_is_not_reported_as_zero(): void {
		self::assertSame( array( null, null, null ), self::$result['broken_database'] );
	}
}
