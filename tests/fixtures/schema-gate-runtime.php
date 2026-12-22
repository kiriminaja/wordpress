<?php
/** Counts migration queries across requests, with an optional failed step. */
error_reporting( E_ALL );
$root = dirname( __DIR__, 2 );
$upgrade_root = sys_get_temp_dir() . '/schema-gate-' . uniqid( '', true );
mkdir( $upgrade_root . '/wp-admin/includes', 0777, true );
file_put_contents( $upgrade_root . '/wp-admin/includes/upgrade.php', '<?php function dbDelta( $sql ) { $GLOBALS["wpdb"]->create( $sql ); }' );
register_shutdown_function(
	static function () use ( $upgrade_root ) {
		unlink( $upgrade_root . '/wp-admin/includes/upgrade.php' );
		rmdir( $upgrade_root . '/wp-admin/includes' );
		rmdir( $upgrade_root . '/wp-admin' );
		rmdir( $upgrade_root );
	}
);
define( 'ABSPATH', $upgrade_root . '/' );
define( 'KIRIOF_VERSION', '9.9.9' );

$input = json_decode( $argv[1] ?? '{}', true, 512, JSON_THROW_ON_ERROR );
$GLOBALS['options'] = $input['options'] ?? array();
$GLOBALS['autoload'] = array();
function esc_sql( $value ) { return addslashes( $value ); }
function get_option( $key, $default = false ) { return $GLOBALS['options'][ $key ] ?? $default; }
function update_option( $key, $value, $autoload = null ) { $GLOBALS['options'][ $key ] = $value; $GLOBALS['autoload'][ $key ] = $autoload; return true; }

final class SchemaGateDb {
	public string $prefix = 'wp_';
	public string $last_error = '';
	public int $queries = 0;
	/** @var array<string, array<string, string>> */
	public array $tables = array();
	public ?string $broken_table = null;
	public string $engine = 'InnoDB';
	public bool $broken_insert = false;
	public int $is_top_rows = 0;

	public function get_charset_collate(): string { return ''; }
	public function prepare( string $sql, ...$args ): string {
		return preg_replace_callback(
			'/%[si]/',
			static function ( $match ) use ( &$args ) {
				$value = (string) array_shift( $args );
				return '%i' === $match[0] ? "`$value`" : "'$value'";
			},
			$sql
		);
	}
	public function create( string $sql ): void {
		++$this->queries;
		preg_match( '/CREATE TABLE `([^`]+)`/', $sql, $table );
		if ( $table[1] === $this->broken_table ) { return; }
		preg_match_all( '/^\s*`?(\w+)`?\s+((?:enum\([^)]*\)|\w+))/m', substr( $sql, strpos( $sql, '(' ) + 1 ), $columns, PREG_SET_ORDER );
		foreach ( $columns as $column ) { $this->tables[ $table[1] ][ $column[1] ] = $column[2]; }
	}
	public function get_var( string $sql ) {
		++$this->queries;
		return preg_match( "/SHOW TABLES LIKE '([^']+)'/", $sql, $match ) ? ( isset( $this->tables[ $match[1] ] ) ? $match[1] : null ) : ( str_contains( $sql, "'is_top'" ) ? $this->is_top_rows : 1 );
	}
	public function get_col( string $sql, int $column = 0 ): array {
		++$this->queries;
		preg_match( '/DESCRIBE `([^`]+)`/', $sql, $match );
		return array_keys( $this->tables[ $match[1] ] ?? array() );
	}
	public function get_row( string $sql ): ?object {
		++$this->queries;
		if ( str_starts_with( $sql, 'SHOW INDEX' ) ) { return (object) array( 'Key_name' => 'delivery_type' ); }
		if ( str_starts_with( $sql, 'SHOW TABLE STATUS' ) ) { return (object) array( 'Engine' => $this->engine ); }
		preg_match( "/FROM `([^`]+)` LIKE '([^']+)'/", $sql, $match );
		$type = $this->tables[ $match[1] ][ $match[2] ] ?? null;
		return null === $type ? null : (object) array( 'Type' => $type, 'Null' => 'NO', 'Default' => 'new' );
	}
	public function query( string $sql ): int { ++$this->queries; return 1; }
	public function insert( string $table, array $row ) {
		++$this->queries;
		if ( $this->broken_insert ) { return false; }
		$this->is_top_rows += 'is_top' === ( $row['key'] ?? '' ) ? 1 : 0;
		return 1;
	}
}

require_once __DIR__ . '/enum-autoload.php';
require $root . '/inc/Services/TransactionDeliveryType.php';
require $root . '/inc/Migration/SetupMigration.php';
$wpdb = new SchemaGateDb();
$wpdb->broken_table = $input['broken_table'] ?? null;
$wpdb->engine = $input['engine'] ?? 'InnoDB';
$wpdb->broken_insert = $input['broken_insert'] ?? false;
$requests = array();
for ( $request = 0; $request < 3; ++$request ) {
	if ( 2 === $request ) { $wpdb->broken_table = null; $wpdb->engine = 'InnoDB'; $wpdb->broken_insert = false; }
	$wpdb->queries = 0;
	$ran = ( new \KiriminAjaOfficial\Migration\SetupMigration() )->maybeRun();
	$requests[] = array( 'ran' => $ran, 'queries' => $wpdb->queries, 'version' => $GLOBALS['options']['kiriof_schema_version'] ?? null );
}
echo json_encode( array( 'requests' => $requests, 'autoload' => $GLOBALS['autoload']['kiriof_schema_version'] ?? null, 'tables' => array_keys( $wpdb->tables ) ), JSON_THROW_ON_ERROR );
