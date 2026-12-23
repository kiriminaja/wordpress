<?php
/**
 * Run the Home statistics against a real database engine.
 *
 * SQLite by default. Set KIRIOF_HOME_DSN, KIRIOF_HOME_DB_USER and KIRIOF_HOME_DB_PASSWORD
 * to run the same scenario against a disposable MySQL database.
 */

define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );

require ABSPATH . 'vendor/autoload.php';

function __( $text ) {
	return $text;
}
function wp_timezone() {
	return new DateTimeZone( 'Asia/Jakarta' );
}
function wc_get_product( $id ) {
	// Product 30 was deleted after it was sold.
	if ( 30 === (int) $id ) {
		return false;
	}
	return new class( (int) $id ) {
		public function __construct( private int $id ) {}
		public function get_name() {
			return 'Product ' . $this->id;
		}
		public function get_sku() {
			return 'SKU-' . $this->id;
		}
		public function get_image_id() {
			return 10 === $this->id ? 99 : 0;
		}
	};
}
function wp_get_attachment_image_url( $id ) {
	return $id ? 'https://fixture.test/image-' . $id . '.png' : false;
}
function wc_placeholder_img_src() {
	return 'https://fixture.test/placeholder.png';
}

final class Home_Stats_Wpdb {
	public string $prefix     = 'wp_';
	public string $last_error = '';

	public function __construct( public PDO $pdo ) {}

	public function prepare( $query, ...$values ) {
		return preg_replace_callback(
			'/%[isd]/',
			function ( array $placeholder ) use ( &$values ) {
				$value = array_shift( $values );
				return match ( $placeholder[0] ) {
					'%i' => '`' . str_replace( '`', '``', (string) $value ) . '`',
					'%d' => (string) (int) $value,
					default => $this->pdo->quote( (string) $value ),
				};
			},
			$query
		);
	}

	public function get_results( $query ) {
		try {
			$this->last_error = '';
			return $this->pdo->query( $query )->fetchAll( PDO::FETCH_OBJ );
		} catch ( PDOException $exception ) {
			$this->last_error = $exception->getMessage();
			return array();
		}
	}
}

$dsn = getenv( 'KIRIOF_HOME_DSN' );
$pdo = $dsn
	? new PDO( $dsn, (string) getenv( 'KIRIOF_HOME_DB_USER' ), (string) getenv( 'KIRIOF_HOME_DB_PASSWORD' ) )
	: new PDO( 'sqlite::memory:' );
$pdo->setAttribute( PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION );
$GLOBALS['wpdb'] = new Home_Stats_Wpdb( $pdo );

$pdo->exec( 'CREATE TABLE wp_kiriminaja_transactions (wp_wc_order_stat_order_id int, status varchar(20), service varchar(50), delivery_type varchar(20), created_at datetime, request_pickup_at datetime, shipped_at datetime, finished_at datetime)' );
$pdo->exec( 'CREATE TABLE wp_woocommerce_order_items (order_item_id int, order_id int, order_item_type varchar(20), order_item_name varchar(100))' );
$pdo->exec( 'CREATE TABLE wp_woocommerce_order_itemmeta (order_item_id int, meta_key varchar(50), meta_value varchar(50))' );

$shipment = $pdo->prepare( 'INSERT INTO wp_kiriminaja_transactions VALUES (?, ?, ?, ?, ?, ?, ?, ?)' );
foreach ( array(
	// Order, status, courier, type, created (UTC), pickup (UTC), shipped, finished.
	// Express webhooks store shipped_at in WIB: 00:30 on 2 March in Jakarta.
	array( 1, 'finished', 'jne', 'express', '2026-03-01 17:30:00', null, '2026-03-02 00:30:00', '2026-03-03 10:00:00' ),
	array( 2, 'shipped', 'jne', 'express', '2026-03-02 05:00:00', null, '2026-03-02 14:00:00', null ),
	array( 3, 'returned', 'jne', 'express', '2026-03-05 05:00:00', null, '2026-03-05 14:00:00', null ),
	// Instant stores UTC: the same Jakarta morning.
	array( 4, 'finished', 'gosend', 'instant', '2026-03-01 17:40:00', null, '2026-03-01 17:45:00', '2026-03-01 18:00:00' ),
	array( 5, 'rejected', 'jnt', 'express', '2026-03-02 06:00:00', null, null, null ),
	array( 6, 'canceled', 'jnt', 'express', '2026-03-02 07:00:00', null, null, null ),
	array( 7, 'new', '', 'express', '2026-03-02 08:00:00', null, null, null ),
) as $row ) {
	$shipment->execute( $row );
}

$item = $pdo->prepare( 'INSERT INTO wp_woocommerce_order_items VALUES (?, ?, ?, ?)' );
$meta = $pdo->prepare( 'INSERT INTO wp_woocommerce_order_itemmeta VALUES (?, ?, ?)' );
foreach ( array(
	// Item, order, type, product, variation, quantity.
	array( 1, 1, 'line_item', 10, 0, 2 ),
	array( 2, 2, 'line_item', 10, 0, 3 ),
	array( 3, 3, 'line_item', 20, 21, 4 ),
	array( 4, 4, 'line_item', 30, 0, 1 ),
	// Rejected and canceled shipments sold nothing.
	array( 5, 5, 'line_item', 10, 0, 50 ),
	array( 6, 6, 'line_item', 10, 0, 60 ),
	// An order without a shipment is not a KiriminAja sale.
	array( 7, 8, 'line_item', 10, 0, 70 ),
	array( 8, 1, 'shipping', 0, 0, 1 ),
) as $row ) {
	$item->execute( array( $row[0], $row[1], $row[2], 'Line ' . $row[3] ) );
	foreach ( array( '_product_id' => $row[3], '_variation_id' => $row[4], '_qty' => $row[5] ) as $key => $value ) {
		$meta->execute( array( $row[0], $key, $value ) );
	}
}

$stats = new KiriminAjaOfficial\Services\HomeStatsService();
$day   = static fn( string $column ) => $stats->range( '2026-03-02', '2026-03-02', $column );

echo json_encode(
	array(
		'overview'         => $stats->overview( null ),
		'created_day'      => $stats->overview( $day( 'created_at' ) ),
		'shipped_day'      => $stats->overview( $day( 'shipped_at' ) ),
		'couriers'         => $stats->couriers( null ),
		'couriers_day'     => $stats->couriers( $day( 'shipped_at' ) ),
		'products'         => $stats->sold_items( null ),
		'products_day'     => $stats->sold_items( $day( 'created_at' ) ),
		'invalid_ranges'   => array(
			$stats->range( '', '', 'created_at' ),
			$stats->range( '2026-03-02', '2026-03-01', 'created_at' ),
			$stats->range( '2026-02-30', '2026-03-01', 'created_at' ),
			$stats->range( '2026-03-01', '2026-03-02', 'status' ),
		),
		'broken_database'  => ( function () use ( $pdo, $stats ) {
			$pdo->exec( 'DROP TABLE wp_kiriminaja_transactions' );
			return array( $stats->overview( null ), $stats->couriers( null ), $stats->sold_items( null ) );
		} )(),
	),
	JSON_THROW_ON_ERROR
);
