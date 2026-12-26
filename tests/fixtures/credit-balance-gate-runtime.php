<?php
/** Real balance service with only account readiness and the API replaced. */
namespace KiriminAjaOfficial\Services {
	class KiriminajaApiService {
		public function isAccountReady(): bool { return 'ready' === $GLOBALS['argv'][1]; }
	}
}
namespace KiriminAjaOfficial\Repositories {
	class KiriminajaApiRepository {
		public function getCreditBalance(): array {
			++$GLOBALS['requests'];
			return array( 'status' => true, 'data' => (object) array( 'balance' => 5000 ) );
		}
	}
}
namespace {
	define( 'ABSPATH', dirname( __DIR__, 2 ) . '/' );
	function __( $text, $domain = '' ) { return $text; }
	function kiriof_log( ...$args ) { $GLOBALS['logs'][] = $args; }
	require ABSPATH . 'vendor/autoload.php';
	$requests = 0;
	$logs     = array();
	$result   = ( new \KiriminAjaOfficial\Services\TransactionProcessServices\GetCreditBalanceService() )->call();
	echo json_encode( array( 'status' => $result->status, 'code' => $result->customCode, 'data' => $result->data, 'requests' => $requests, 'logs' => $logs ), JSON_THROW_ON_ERROR );
}
