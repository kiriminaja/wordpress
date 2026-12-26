<?php
/** Standalone profile cache lifecycle with a controllable clock. */
define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'DAY_IN_SECONDS', 86400 );
require dirname( __DIR__, 2 ) . '/vendor/autoload.php';

$GLOBALS['profile_clock'] = 1000;
$GLOBALS['profile_transients'] = array();
function get_transient( $key ) {
	$entry = $GLOBALS['profile_transients'][ $key ] ?? null;
	return null !== $entry && $entry['expires'] > $GLOBALS['profile_clock'] ? $entry['value'] : false;
}
function set_transient( $key, $value, $ttl ) {
	$GLOBALS['profile_transients'][ $key ] = array( 'value' => $value, 'expires' => $GLOBALS['profile_clock'] + $ttl );
	return true;
}
function delete_transient( $key ) {
	unset( $GLOBALS['profile_transients'][ $key ] );
	return true;
}
function profile_check( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( $message );
	}
}

$repository = new class() extends \KiriminAjaOfficial\Repositories\KiriminajaApiRepository {
	public int $calls = 0;
	public array $response = array();
	public function __construct() {}
	public function getProfile() {
		++$this->calls;
		return $this->response;
	}
};
$service = new \KiriminAjaOfficial\Services\KiriminajaApiService( $repository );
$profile = (object) array( 'name' => 'Merchant', 'metadata' => (object) array( 'is_top' => false ) );
$repository->response = array( 'status' => true, 'data' => (object) array( 'status' => true, 'results' => $profile ) );
profile_check( $service->getProfile()->data === $profile, 'Initial profile missing.' );
profile_check( $repository->calls === 1, 'Initial request missing.' );
$GLOBALS['profile_clock'] += 299;
profile_check( $service->getProfile()->data === $profile && $repository->calls === 1, 'Warm cache should avoid API calls.' );
$GLOBALS['profile_clock'] += 1;
$updated = (object) array( 'name' => 'Updated merchant', 'metadata' => (object) array( 'is_top' => true ) );
$repository->response['data']->results = $updated;
profile_check( $service->getProfile()->data === $updated && $repository->calls === 2, 'Profile should refresh at exactly five minutes.' );
profile_check( false === get_transient( 'kiriof_profile_last_success_cache' ), 'Must not retain a long-lived profile fallback.' );

foreach ( array(
	array( 'status' => false, 'data' => 'Account blocked' ),
	array( 'status' => false, 'data' => 'Network unavailable' ),
	array( 'status' => true, 'data' => (object) array( 'status' => false, 'message' => 'Invalid account' ) ),
	array( 'status' => true, 'data' => (object) array( 'status' => true ) ),
) as $failure ) {
	$GLOBALS['profile_clock'] += 300;
	// Simulate a fallback left behind by the previous plugin version.
	set_transient( 'kiriof_profile_last_success_cache', $profile, DAY_IN_SECONDS );
	$repository->response = $failure;
	$result = $service->getProfile();
	profile_check( 200 !== $result->status && array() === $result->data, 'Failed refresh must not serve an old profile.' );
	profile_check( false === get_transient( 'kiriof_profile_cache' ), 'Failed refresh must not renew the cache.' );
	profile_check( null === $result->customCode, 'Only a refused token may report a rejected account.' );
	$calls = $repository->calls;
	$GLOBALS['profile_clock'] += 59;
	profile_check( 200 !== $service->getProfile()->status && $calls === $repository->calls, 'An outage must not repeat the request on every page.' );
}
$GLOBALS['profile_clock'] += 1;
$repository->response = array( 'status' => true, 'data' => (object) array( 'status' => true, 'results' => $updated ) );
profile_check( 200 === $service->getProfile()->status, 'Profile should recover after a failed refresh.' );
set_transient( 'kiriof_profile_last_success_cache', $profile, DAY_IN_SECONDS );
$service->invalidateProfileCache();
profile_check( false === get_transient( 'kiriof_profile_cache' ) && false === get_transient( 'kiriof_profile_last_success_cache' ), 'Disconnect must clear current and legacy caches.' );

// Balance requests need stored credentials and a readable profile.
$settings = new class() {
	public array $values = array( 'setup_key' => 'setup', 'api_key' => 'token' );
	public function getSettingByKey( $key ) { return (object) array( 'value' => $this->values[ $key ] ?? null ); }
};
function kiriof_setting_repository() { return $GLOBALS['settings']; }
profile_check( $service->isAccountReady(), 'A connected account with a readable profile is ready.' );
foreach ( array( 'setup_key', 'api_key' ) as $missing ) {
	$value = $settings->values[ $missing ];
	$settings->values[ $missing ] = '';
	$calls = $repository->calls;
	profile_check( ! $service->isAccountReady() && $calls === $repository->calls, 'Missing credentials must not reach the API.' );
	$settings->values[ $missing ] = $value;
}
set_transient( 'kiriof_admin_bar_credit_balance', 5000, 300 );
$service->invalidateProfileCache();
profile_check( false === get_transient( 'kiriof_admin_bar_credit_balance' ), 'A balance must not outlive its account.' );
$repository->response = array( 'status' => false, 'data' => 'Account blocked' );
profile_check( ! $service->isAccountReady(), 'An unreadable profile is not ready.' );
$service->invalidateProfileCache();
$repository->response = array( 'status' => false, 'data' => 'Refused', 'error_code' => 'unauthorized' );
profile_check( 'account_rejected' === $service->getProfile()->customCode, 'A refused token must report a rejected account.' );
$repository->response = array( 'status' => true, 'data' => (object) array( 'status' => true, 'results' => $updated ) );
profile_check( 200 === $service->getProfile()->status, 'A rejection must not delay a reconnect.' );
echo 'ok';
