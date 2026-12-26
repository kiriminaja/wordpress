<?php
namespace KiriminAjaOfficial\Infrastructure;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use KiriminAja\Responses\ServiceResponse;

/** Always-enabled, best-effort SDK response diagnostics for infrastructure testing. */
final class SdkDiagnostics {
	public static function enabled(): bool {
		return true;
	}

	/** Normalize public object properties without invoking serializers, getters, or casts. */
	private static function normalize( mixed $value, int $depth = 0, int &$remaining = 2000 ): mixed {
		if ( --$remaining < 0 || $depth > 16 ) {
			return '[truncated]';
		}
		$is_object = is_object( $value );
		if ( $is_object ) {
			$value = get_object_vars( $value );
		}
		if ( is_array( $value ) ) {
			$result = array();
			$is_list = ! $is_object && array_is_list( $value );
			foreach ( $value as $key => $item ) {
				if ( $remaining <= 0 ) {
					$result[] = '[truncated]';
					break;
				}
				$safe_key = is_int( $key ) && ! $is_list ? 'field_' . count( $result ) : $key;
				$result[ $safe_key ] = self::normalize( $item, $depth + 1, $remaining );
			}
			return $result;
		}
		return is_scalar( $value ) || null === $value ? $value : '[unsupported]';
	}

	/** Keep schema/status facts, never arbitrary free text, identities, or financial values. */
	private static function redact( mixed $value, string $key = '', int $depth = 0, int &$remaining = 2000 ): mixed {
		if ( --$remaining < 0 || $depth > 16 ) {
			return '[truncated]';
		}
		if ( '[truncated]' === $value ) {
			return $value;
		}
		if ( preg_match( '/token|secret|password|authorization|cookie|key|pin|qr|name|address|phone|email|latitude|longitude|postcode|zipcode|description|note|amount|price|balance|cost|fee|account|bank|payment_id|payment_code|order_id|tracking|awb|reference|(^|_)id($|_)/i', $key ) && 'name' !== $key ) {
			return null === $value ? null : '[redacted]';
		}
		if ( 'name' === $key ) {
			return in_array( $value, array( 'SUCCESS', 'ERROR', 'FAILED', 'FAILURE', null ), true ) ? $value : '[redacted]';
		}
		if ( is_array( $value ) ) {
			$result = array();
			$is_list = array_is_list( $value );
			$fields = array( 'status', 'name', 'data', 'result', 'results', 'response', 'message', 'text', 'errors', 'error', 'code', 'status_code', 'payment_status', 'method', 'service', 'service_type', 'courier', 'couriers', 'packages', 'items', 'nested', 'metadata', 'success', 'error_code', 'http_status' );
			foreach ( $value as $field => $item ) {
				if ( $remaining <= 0 ) {
					$result[] = '[truncated]';
					break;
				}
				// Upstream object keys can themselves be customer identifiers.
				$safe_field = ( $is_list && is_int( $field ) ) || in_array( $field, $fields, true ) || preg_match( '/\A(?:payment_id|payment_code|order_id|id|amount|price|balance|shipping_cost|fee|pin|token|qr_content|qr_url|receiver_name|sender_name|address|phone|email|description|account|bank)\z/', (string) $field );
				$result[ $safe_field ? $field : 'field_' . count( $result ) ] = self::redact( $item, (string) $field, $depth + 1, $remaining );
			}
			return $result;
		}
		if ( is_string( $value ) ) {
			if ( strlen( $value ) <= 2048 && $depth < 16 ) {
				$decoded = json_decode( $value, false, 16 );
				if ( is_array( $decoded ) || is_object( $decoded ) ) {
					return self::redact( self::normalize( $decoded ), '', $depth + 1, $remaining );
				}
			}
			if ( in_array( $key, array( 'status', 'payment_status', 'code', 'method' ), true ) && in_array( strtolower( $value ), array( 'success', 'error', 'failed', 'failure', 'pending', 'unpaid', 'paid', 'cancelled', 'completed', 'get', 'post', 'delete' ), true ) ) {
				return $value;
			}
			return '[redacted text]';
		}
		if ( is_int( $value ) || is_float( $value ) ) {
			return in_array( $key, array( 'status', 'status_code', 'http_status', 'code' ), true ) ? $value : '[redacted number]';
		}
		return $value;
	}

	/** Keep optional transport metadata failures outside the application's control flow. */
	public static function clientResponse( string $method, bool $transport, mixed $response, object $client, string $operation, string $endpoint = '' ): void {
		try {
			$diagnostics = method_exists( $client, 'getLastRequestDiagnostics' ) ? $client->getLastRequestDiagnostics() : array();
			self::response( $method, $endpoint, $transport, $response, is_array( $diagnostics ) ? $diagnostics : array(), array(), $operation );
		} catch ( \Throwable $error ) {
			self::response( $method, $endpoint, $transport, $response, array(), array(), $operation );
		}
	}

	/** Only known static routes are safe; identifiers and query values are never logged. */
	private static function endpoint( string $endpoint ): string {
		$path = ltrim( explode( '?', $endpoint, 2 )[0], '/' );
		$routes = array(
			'api/mitra/v2/get_payment', 'api/mitra/couriers', 'api/mitra/province',
			'api/mitra/city', 'api/mitra/v2/schedules', 'api/mitra/v6.2/profile',
			'api/mitra/v6.2/credit/balance', 'api/mitra/v6.2/pin/validate',
			'api/mitra/v6.1/shipping_price', 'api/mitra/v6.2/instant/request_pickup',
			'api/mitra/tracking', 'api/mitra/v3/cancel_shipment',
		);
		foreach ( $routes as $route ) {
			if ( $path === $route || str_starts_with( $path, $route . '/' ) ) {
				return $route;
			}
		}
		foreach ( array( 'api/mitra/v4/instant/tracking/', 'api/mitra/v4/instant/pickup/void/' ) as $prefix ) {
			if ( str_starts_with( $path, $prefix ) ) {
				return $prefix . '[id]';
			}
		}
		return '[omitted]';
	}

	/** An explicit API rejection is a failure even when the HTTP request succeeded. */
	private static function level( bool $transport, mixed $response ): string {
		if ( ! $transport ) {
			return 'error';
		}
		if ( ! is_array( $response ) || false !== ( $response['status'] ?? null ) ) {
			return 'info';
		}
		// Code 2 with a null result is the documented "no tracking data yet" answer.
		$not_found = in_array( $response['code'] ?? null, array( 2, '2' ), true ) && array_key_exists( 'result', $response ) && null === $response['result'];
		return $not_found ? 'info' : 'warning';
	}

	/** Record a decoded envelope without request values or arbitrary endpoint paths. */
	public static function response( string $method, string $endpoint, bool $transport, mixed $response, array $diagnostics, array $request, string $operation = 'sdk.transport' ): void {
		if ( ! self::enabled() || ! function_exists( 'kiriof_log' ) ) {
			return;
		}
		try {
			$normalized = self::normalize( $response );
			if ( $response instanceof ServiceResponse && ! $response->status ) {
				// The SDK facade hides transport failures in fixed messages, sometimes JSON-encoded.
				if ( 1 === preg_match( '/\A"?HTTP request failed(?: with status code (\d{3}))?"?\z/', $response->message, $matches ) ) {
					$transport = false;
					$diagnostics['error_code'] ??= isset( $matches[1] ) ? 'http_error' : 'request_failed';
					if ( isset( $matches[1] ) ) {
						$diagnostics['http_status'] ??= (int) $matches[1];
					}
				}
			}
			$code = $diagnostics['error_code'] ?? $diagnostics['code'] ?? null;
			kiriof_log( self::level( $transport, $normalized ), 'KiriminAja SDK response before validation.', array(
				'source'        => 'kiriminaja_sdk',
				'operation'     => $operation,
				'method'        => in_array( $method, array( 'GET', 'POST', 'DELETE' ), true ) ? $method : 'SDK',
				'endpoint'      => self::endpoint( $endpoint ),
				'transport_ok'  => $transport,
				'elapsed_ms'    => is_int( $diagnostics['elapsed_ms'] ?? null ) ? $diagnostics['elapsed_ms'] : null,
				'submitted'     => is_bool( $diagnostics['submitted'] ?? null ) ? $diagnostics['submitted'] : null,
				'network_failure' => is_bool( $diagnostics['network_failure'] ?? null ) ? $diagnostics['network_failure'] : null,
				'http_status'   => is_int( $diagnostics['http_status'] ?? null ) ? $diagnostics['http_status'] : null,
				'error_code'    => in_array( $code, array( 'transport_success', 'transport_exception', 'http_failure', 'invalid_content_length', 'stalled_response', 'oversized_response', 'invalid_json', 'invalid_json_shape', 'method_unsupported', 'insecure_url', 'http_error', 'unexpected_response', 'request_failed' ), true ) ? $code : ( null === $code ? null : '[redacted]' ),
				'response_type' => gettype( $response ),
				'response'      => self::redact( $normalized ),
				'redaction'     => 'Personal/financial fields and arbitrary text removed; public object properties only; depth/item limits apply.',
				'backtrace'     => false,
			) );
		} catch ( \Throwable $error ) {
			// Diagnostics must not affect remote operations or their return values.
		}
	}

	/** Record only exception origin, never remote messages or request arguments. */
	public static function exception( string $operation, \Throwable $error ): void {
		if ( ! function_exists( 'kiriof_log' ) ) {
			return;
		}
		try {
			kiriof_log( 'error', 'SDK request failed with an exception.', array(
				'source'    => 'kiriminaja_sdk',
				'operation' => $operation,
				'exception' => get_class( $error ),
				'file'      => basename( $error->getFile() ),
				'line'      => $error->getLine(),
				'message'   => '[redacted text]',
				'backtrace' => false,
			) );
		} catch ( \Throwable $logging_error ) {
			// Preserve the original public failure even when logging is unavailable.
		}
	}
}
