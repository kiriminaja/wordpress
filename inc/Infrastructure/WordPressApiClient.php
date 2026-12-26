<?php
namespace KiriminAjaOfficial\Infrastructure;

use KiriminAja\Base\Api\Api;
use Psr\Http\Message\RequestInterface;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** SDK request construction with the WordPress integration identity. */
class WordPressApiClient extends Api {
	protected function createRequest( string $method, string $endpoint, mixed $data, bool $queryOnly = false ): RequestInterface {
		$request = parent::createRequest( $method, $endpoint, $data, $queryOnly )->withHeader( 'User-Agent', 'wordpress' );
		// The cURL client omits Content-Length for an empty POST, which the API rejects with HTTP 411.
		if ( 'POST' === $request->getMethod() && 0 === $request->getBody()->getSize() ) {
			$request = $request->withHeader( 'Content-Length', '0' );
		}
		return $request;
	}
}
