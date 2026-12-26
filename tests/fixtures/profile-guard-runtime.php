<?php
/** Isolated admin routing with real settings service and repository. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
require dirname( __DIR__, 2 ) . '/vendor/autoload.php';
$scenario = $argv[1] ?? 'lifecycle';
if ( 'rest' === $scenario ) { define( 'REST_REQUEST', true ); }
if ( 'cli' === $scenario ) { define( 'WP_CLI', true ); }
$GLOBALS['allowed'] = true;
$GLOBALS['ajax'] = false;
$GLOBALS['cron'] = false;
$GLOBALS['admin'] = true;
$GLOBALS['network'] = false;
$GLOBALS['pagenow'] = 'admin.php';
$GLOBALS['transients'] = array();
$GLOBALS['hooks'] = array();
function is_admin() { return $GLOBALS['admin']; }
function is_network_admin() { return $GLOBALS['network']; }
function current_user_can( $capability ) { return 'manage_woocommerce' === $capability && $GLOBALS['allowed']; }
function wp_doing_ajax() { return $GLOBALS['ajax']; }
function wp_doing_cron() { return $GLOBALS['cron']; }
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( $value ) ); }
function wp_unslash( $value ) { return stripslashes( $value ); }
function plugin_dir_path( $path ) { return dirname( $path ) . '/'; }
function plugin_dir_url( $path ) { return 'https://example.test/plugin/'; }
function plugin_basename( $path ) { return basename( $path ); }
function get_transient( $key ) { return $GLOBALS['transients'][ $key ] ?? false; }
function delete_transient( $key ) { unset( $GLOBALS['transients'][ $key ] ); return true; }
function kiriof_log( ...$args ) {}
function kiriof_setting_repository() { return $GLOBALS['settings']; }
function apply_filters( $hook, $value ) { return $value; }
function untrailingslashit( $value ) { return rtrim( $value, '/' ); }
function trailingslashit( $value ) { return rtrim( $value, '/' ) . '/'; }
function get_temp_dir() { return sys_get_temp_dir(); }
function add_action( $hook, $callback, $priority = 10 ) { $GLOBALS['hooks'][] = array( $hook, $callback, $priority ); }
function admin_url( $path ) { return 'https://example.test/wp-admin/' . $path; }
function wp_safe_redirect( $url ) { $GLOBALS['redirect_url'] = $url; throw new RuntimeException( 'redirect captured' ); }
function guard_check( $condition, $message ) { if ( ! $condition ) { throw new RuntimeException( $message ); } }

$GLOBALS['wpdb'] = new class() {
	public string $prefix = 'wp_';
	public string $last_error = '';
	public array $values = array( 'setup_key' => 'setup', 'api_key' => 'token', 'oid_prefix' => 'PREFIX', 'callback_url' => 'https://example.test/callback', 'is_top' => 'yes', 'origin_name' => 'Warehouse' );
	public function prepare( $query, ...$args ) { return $args[0]; }
	public function get_row( $key ) { return (object) array( 'value' => $this->values[ $key ] ?? null ); }
	public function update( $table, $data, $where ) { $this->values[ $where['key'] ] = $data['value']; return 1; }
};
$settings = new \KiriminAjaOfficial\Repositories\SettingRepository();
$GLOBALS['settings'] = $settings;
$profiles = new class() extends \KiriminAjaOfficial\Services\KiriminajaApiService {
	public int $calls = 0;
	public bool $valid = true;
	public bool $throws = false;
	public ?string $code = 'account_rejected';
	public function __construct() {}
	public function getProfile() {
		++$this->calls;
		if ( $this->throws ) { throw new RuntimeException( 'Unavailable' ); }
		return (object) array( 'status' => $this->valid ? 200 : 400, 'data' => $this->valid ? (object) array( 'name' => 'Merchant' ) : array(), 'customCode' => $this->valid ? null : $this->code );
	}
};
$guard = new class( $settings, $profiles ) extends \KiriminAjaOfficial\Controllers\ProfileGuardController {
	public int $redirects = 0;
	protected function redirect_to_account(): void { ++$this->redirects; }
};
if ( in_array( $scenario, array( 'rest', 'cli' ), true ) ) {
	$guard->validate_account();
	guard_check( 0 === $profiles->calls, 'REST and CLI must bypass the guard.' );
	echo 'ok';
	return;
}
if ( 'redirect' === $scenario ) {
	$profiles->valid = false;
	try {
		( new \KiriminAjaOfficial\Controllers\ProfileGuardController( $settings, $profiles ) )->validate_account();
		throw new RuntimeException( 'Expected redirect.' );
	} catch ( RuntimeException $exception ) {
		guard_check( 'redirect captured' === $exception->getMessage(), 'Expected the production redirect path.' );
	}
	guard_check( admin_url( 'admin.php?page=kiriminaja-setting&section=account' ) === $GLOBALS['redirect_url'], 'Wrong reconnect URL.' );
	echo 'ok';
	return;
}
$guard->register();
guard_check( array( 'admin_init', array( $guard, 'validate_account' ), 10 ) === $GLOBALS['hooks'][0], 'Guard must run before onboarding.' );
guard_check( in_array( \KiriminAjaOfficial\Controllers\ProfileGuardController::class, \KiriminAjaOfficial\Init::get_services(), true ), 'Guard must be registered.' );
foreach ( array( 'dashboard', 'kiriminaja-setting', 'kiriminaja-transaction', 'kiriminaja-request-pickup', 'kiriminaja-onboarding', 'wc-orders' ) as $page ) {
	$_GET = array( 'page' => $page );
	$guard->validate_account();
}
$baseline = $profiles->calls;
guard_check( 6 === $baseline && 0 === $guard->redirects, 'Every admin page should validate without redirecting valid accounts.' );
foreach ( array( 'allowed', 'ajax', 'cron', 'admin', 'network' ) as $flag ) {
	$original = $GLOBALS[ $flag ];
	$GLOBALS[ $flag ] = ! $original;
	$guard->validate_account();
	$GLOBALS[ $flag ] = $original;
}
foreach ( array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ) as $script ) {
	$GLOBALS['pagenow'] = $script;
	$guard->validate_account();
}
$GLOBALS['pagenow'] = 'admin.php';
guard_check( $baseline === $profiles->calls, 'Excluded requests must not fetch profiles.' );
foreach ( array( 'setup_key', 'api_key' ) as $missing ) {
	$value = $GLOBALS['wpdb']->values[ $missing ];
	$GLOBALS['wpdb']->values[ $missing ] = '';
	$settings->clearCache();
	foreach ( array(
		array( array( 'page' => 'kiriminaja-home' ), 1 ),
		array( array( 'page' => 'kiriminaja-transaction' ), 1 ),
		array( array( 'page' => 'kiriminaja-request-pickup' ), 1 ),
		array( array( 'page' => 'kiriminaja-setting' ), 1 ),
		array( array( 'page' => 'kiriminaja-setting', 'section' => 'couriers' ), 1 ),
		array( array( 'page' => 'kiriminaja-setting', 'section' => 'account' ), 0 ),
		array( array( 'page' => 'wc-orders' ), 0 ),
		array( array(), 0 ),
	) as list( $query, $expected ) ) {
		$_GET = $query;
		$guard->redirects = 0;
		$guard->validate_account();
		guard_check( $expected === $guard->redirects, 'Unconnected store routing is wrong for ' . json_encode( $query ) );
	}
	$guard->redirects = 0;
	$_GET = array( 'page' => 'wc-orders' );
	$GLOBALS['wpdb']->values[ $missing ] = $value;
	$settings->clearCache();
}
guard_check( $baseline === $profiles->calls, 'Partial setup must not fetch profiles.' );
$GLOBALS['transients'] = array_fill_keys( array( 'kiriof_profile_cache', 'kiriof_profile_last_success_cache', 'kiriof_couriers_list_v2', 'kiriof_couriers_all_v1', 'kiriof_couriers_last_success_cache', 'kiriof_couriers_all_last_success_v1' ), 'cached' );
$profiles->valid = false;
$guard->validate_account();
guard_check( 1 === $guard->redirects, 'Invalid account must redirect.' );
foreach ( array( 'setup_key', 'api_key', 'oid_prefix', 'callback_url' ) as $key ) {
	guard_check( null === $settings->getSettingByKey( $key )->value, 'Disconnected credentials must not survive in repository cache.' );
}
guard_check( 'no' === $settings->getSettingByKey( 'is_top' )->value, 'TOP status must reset.' );
guard_check( 'Warehouse' === $settings->getSettingByKey( 'origin_name' )->value, 'Warehouse settings must survive disconnect.' );
guard_check( array() === $GLOBALS['transients'], 'Disconnect must clear profile and courier caches.' );
$guard->validate_account();
guard_check( $baseline + 1 === $profiles->calls, 'Disconnected account must not keep hitting the API.' );
$GLOBALS['wpdb']->values['setup_key'] = 'new setup';
$GLOBALS['wpdb']->values['api_key'] = 'new token';
$settings->clearCache();
$_GET = array( 'page' => 'kiriminaja-setting', 'section' => 'account' );
$guard->validate_account();
guard_check( 1 === $guard->redirects, 'Account configuration must not redirect to itself.' );
$GLOBALS['wpdb']->values['setup_key'] = 'new setup';
$GLOBALS['wpdb']->values['api_key'] = 'new token';
$settings->clearCache();
$profiles->code = null;
foreach ( array( false, true ) as $throws ) {
	$profiles->throws = $throws;
	foreach ( array(
		array( array( 'page' => 'kiriminaja-transaction' ), 1 ),
		array( array( 'page' => 'kiriminaja-setting', 'section' => 'couriers' ), 1 ),
		array( array( 'page' => 'kiriminaja-setting', 'section' => 'account' ), 0 ),
		array( array( 'page' => 'wc-orders' ), 0 ),
	) as list( $query, $expected ) ) {
		$_GET = $query;
		$guard->redirects = 0;
		$guard->validate_account();
		guard_check( $expected === $guard->redirects, 'Outage routing is wrong for ' . json_encode( $query ) );
		guard_check( 'new setup' === $settings->getSettingByKey( 'setup_key' )->value && 'new token' === $settings->getSettingByKey( 'api_key' )->value, 'An outage must not delete credentials.' );
	}
}
$guard->redirects = 2;
$profiles->throws = false;
$profiles->valid = true;
$GLOBALS['wpdb']->values['setup_key'] = 'reconnected setup';
$GLOBALS['wpdb']->values['api_key'] = 'reconnected token';
$settings->clearCache();
$guard->validate_account();
guard_check( 2 === $guard->redirects && 'reconnected token' === $settings->getSettingByKey( 'api_key' )->value, 'Successful reconnect must restore normal navigation.' );
echo 'ok';
