<?php

error_reporting( E_ALL );
$root         = dirname( __DIR__, 2 );
$upgrade_root = sys_get_temp_dir() . '/payment-migration-' . uniqid( '', true );
mkdir( $upgrade_root . '/wp-admin/includes', 0777, true );
file_put_contents( $upgrade_root . '/wp-admin/includes/upgrade.php', '<?php function dbDelta( $sql ) { $GLOBALS["wpdb"]->create_table( $sql ); }' );
register_shutdown_function(
	static function () use ( $upgrade_root ) {
		unlink( $upgrade_root . '/wp-admin/includes/upgrade.php' );
		rmdir( $upgrade_root . '/wp-admin/includes' );
		rmdir( $upgrade_root . '/wp-admin' );
		rmdir( $upgrade_root );
	}
);
define( 'ABSPATH', $upgrade_root . '/' );

function esc_sql( $value ) {
	return addslashes( $value );
}

function get_option( $key, $default = '' ) {
	$GLOBALS['option_calls'][] = array( 'get', $key );
	return $default;
}

function update_option( $key, $value, $autoload = false ) {
	$GLOBALS['option_calls'][] = array( 'update', $key, $value );
	return true;
}

final class PaymentMigrationDb {
	public $prefix           = 'traffic_';
	public $table_name       = 'traffic_kiriminaja_payments';
	public $exists           = true;
	public $last_error       = '';
	public $status;
	public $payment_status   = 'unpaid';
	public $queries          = array();
	public $metadata_queries = array();
	public $schemas          = array();
	public $events           = array();
	public $read_failures    = 0;
	public $missing_reads    = 0;
	public $alter_failures   = 0;

	public function __construct() {
		$this->status = (object) array(
			'Field'   => 'status',
			'Type'    => "enum('paid','unpaid')",
			'Null'    => 'YES',
			'Default' => null,
		);
	}

	public function prepare( $sql, ...$arguments ) {
		return preg_replace_callback(
			'/%[si]/',
			static function ( $match ) use ( &$arguments ) {
				$value = (string) array_shift( $arguments );
				return '%i' === $match[0] ? '`' . str_replace( '`', '``', $value ) . '`' : "'" . addslashes( $value ) . "'";
			},
			$sql
		);
	}

	public function get_var( $sql ) {
		$this->last_error = '';
		if ( "SHOW TABLES LIKE '" . $this->table_name . "'" !== $sql ) {
			throw new RuntimeException( 'Unexpected table query: ' . $sql );
		}
		return $this->exists ? $this->table_name : null;
	}

	public function get_row( $sql ) {
		$this->last_error         = '';
		$this->metadata_queries[] = $sql;
		$this->events[]           = 'inspect';
		if ( "SHOW COLUMNS FROM `" . $this->table_name . "` LIKE 'status'" !== $sql ) {
			throw new RuntimeException( 'Unexpected metadata query: ' . $sql );
		}
		if ( 0 < $this->read_failures ) {
			--$this->read_failures;
			$this->last_error = 'Metadata read failed';
			return null;
		}
		if ( 0 < $this->missing_reads ) {
			--$this->missing_reads;
			return null;
		}
		return clone $this->status;
	}

	public function query( $sql ) {
		$this->last_error = '';
		$this->queries[]  = $sql;
		if ( preg_match( '/^ALTER TABLE `' . preg_quote( $this->table_name, '/' ) . '` MODIFY COLUMN `?status`? (enum\(.*\)) (?:NULL )?DEFAULT NULL$/i', trim( $sql ), $matches ) ) {
			$this->events[] = 'alter';
			if ( 0 < $this->alter_failures ) {
				--$this->alter_failures;
				$this->last_error = 'Schema change failed';
				return false;
			}
			$this->status->Type = $matches[1];
			return 0;
		}
		if ( str_starts_with( $sql, 'UPDATE `' . $this->table_name . '` AS p' ) ) {
			$this->events[] = 'reconcile';
			// Simulate MySQL rejecting cancellation until the schema admits it.
			if ( false === strpos( $this->status->Type, "'cancelled'" ) ) {
				$this->last_error = 'Invalid enum value: cancelled';
				return false;
			}
			$eligible = array( 'unpaid' );
			if ( preg_match( '/WHERE p\.status IN \(([^)]+)\)/', $sql, $matches ) ) {
				preg_match_all( "/'([^']*)'/", $matches[1], $values );
				$eligible = $values[1];
			}
			if ( in_array( $this->payment_status, $eligible, true ) ) {
				$this->payment_status = 'cancelled';
				return 1;
			}
			return 0;
		}
		throw new RuntimeException( 'Unexpected write query: ' . $sql );
	}

	public function create_table( $sql ) {
		$this->schemas[] = $sql;
		if ( ! preg_match( '/`status` (enum\(.*\)) DEFAULT NULL/', $sql, $matches ) ) {
			throw new RuntimeException( 'Missing payment status schema: ' . $sql );
		}
		$this->exists       = true;
		$this->status->Type = $matches[1];
	}
}

require $root . '/inc/Migration/SetupMigration.php';
require $root . '/inc/Repositories/PaymentRepository.php';

$GLOBALS['option_calls'] = array();
$scenario                = $argv[1] ?? 'legacy';
$wpdb                    = new PaymentMigrationDb();
$migration               = new KiriminAjaOfficial\Migration\SetupMigration();

switch ( $scenario ) {
	case 'current':
		$wpdb->status->Type = "enum('paid','unpaid','cancelled')";
		break;
	case 'invalid_status':
		$wpdb->payment_status = '';
		break;
	case 'alter_failure':
		$wpdb->alter_failures = 1;
		break;
	case 'read_failure':
		$wpdb->read_failures = 1;
		break;
	case 'missing_status':
		$wpdb->missing_reads = 1;
		break;
	case 'fresh':
		$wpdb->exists = false;
		break;
	case 'suffix':
		$migration->suffix = '_archive`!';
		$wpdb->table_name .= '_archive';
		break;
	case 'legacy':
		break;
	default:
		throw new RuntimeException( 'Unknown scenario: ' . $scenario );
}

$method          = new ReflectionMethod( $migration, 'paymentsTable' );
$repository      = new KiriminAjaOfficial\Repositories\PaymentRepository();
$repository->table = $wpdb->table_name;
$alter_counts    = array();
$reconciled      = array();
$payment_history = array();
for ( $request = 0; $request < 3; ++$request ) {
	$method->invoke( $migration );
	$reconciled[]      = $repository->reconcileCancelledPayments( 'PICKUP-1' );
	$payment_history[] = $wpdb->payment_status;
	$alter_counts[]    = count(
		array_filter(
			$wpdb->queries,
			static function ( $sql ) {
				return str_starts_with( $sql, 'ALTER TABLE' );
			}
		)
	);
}

echo json_encode(
	array(
		'alter_counts'     => $alter_counts,
		'reconciled'       => $reconciled,
		'payment_history'  => $payment_history,
		'queries'          => $wpdb->queries,
		'metadata_queries' => $wpdb->metadata_queries,
		'schemas'          => $wpdb->schemas,
		'status'           => $wpdb->status,
		'events'           => $wpdb->events,
		'option_calls'     => $GLOBALS['option_calls'],
	),
	JSON_THROW_ON_ERROR
);
