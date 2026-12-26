<?php
namespace {
	define( 'ABSPATH', __DIR__ );
	function wp_json_encode( $value ) { return json_encode( $value ); }
	function kiriof_log( ...$args ) { $GLOBALS['logs'][] = $args; }
	require __DIR__ . '/../../vendor/autoload.php';

	\KiriminAja\Base\Config\Cache\Cache::setStore( new class() implements \KiriminAja\Contracts\CacheStoreContract {
		private array $values = array();
		public function get( string $key ): mixed { return $this->values[ $key ] ?? null; }
		public function put( string $key, mixed $value, int $expiry ): bool { $this->values[ $key ] = $value; return true; }
		public function remove( string $key ): bool { unset( $this->values[ $key ] ); return true; }
	} );
	\KiriminAja\Base\Config\KiriminAjaConfig::setBaseUrl( 'https://cancel-api.invalid' );
	\KiriminAja\Base\Config\KiriminAjaConfig::setApiTokenKey( 'private-token' );

	$GLOBALS['logs'] = $GLOBALS['requests'] = array();
	$http = new class( (int) $argv[1], (string) $argv[2] ) implements \Psr\Http\Client\ClientInterface {
		public function __construct( private int $status, private string $body ) {}
		public function sendRequest( \Psr\Http\Message\RequestInterface $request ): \Psr\Http\Message\ResponseInterface {
			$GLOBALS['requests'][] = array(
				'method'         => $request->getMethod(),
				'uri'            => (string) $request->getUri(),
				'content_length' => $request->getHeaderLine( 'Content-Length' ),
				'body'           => (string) $request->getBody(),
			);
			return new \Nyholm\Psr7\Response( $this->status, array(), $this->body );
		}
	};
	$client = new \KiriminAjaOfficial\Infrastructure\WordPressApiClient( $http );
	$repository = new class( $client ) extends \KiriminAjaOfficial\Repositories\KiriminajaApiRepository {
		public function __construct( private \KiriminAjaOfficial\Infrastructure\WordPressApiClient $client ) {}
		protected function create_api_client(): \KiriminAjaOfficial\Infrastructure\WordPressApiClient { return $this->client; }
	};
	$result = $repository->cancelShipment( 'PRIVATE-AWB', 'private reason' );
	echo json_encode( array( 'result' => $result, 'requests' => $GLOBALS['requests'], 'logs' => $GLOBALS['logs'] ), JSON_THROW_ON_ERROR );
}
