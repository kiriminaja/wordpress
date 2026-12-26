<?php
namespace KiriminAjaOfficial\Utils;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Records local failures as safe facts: never exception text, query values, or customer data. */
final class FailureLog {
	/** @var array<string, bool> */
	private static array $reported = array();

	/** Log a database error once per request and operation; repeated reads must not flood the log. */
	public static function database( string $operation, string $error ): void {
		$operation = self::operation( $operation );
		$error     = self::databaseError( $error );
		$key       = $operation . '|' . $error;
		if ( '' === $error || isset( self::$reported[ $key ] ) ) {
			return;
		}
		self::$reported[ $key ] = true;

		global $wpdb;
		$last_error = $wpdb->last_error ?? null;
		self::write(
			'error',
			'KiriminAja database operation failed.',
			array(
				'source'    => 'kiriminaja_database',
				'operation' => $operation,
				'db_error'  => $error,
			)
		);
		// A database log handler clears this, but callers still use it to detect the failure.
		if ( null !== $last_error ) {
			$wpdb->last_error = $last_error;
		}
	}

	/**
	 * Log where an exception came from without its message, which can contain request data.
	 *
	 * @param string     $source    Log source.
	 * @param string     $operation Failed operation.
	 * @param \Throwable $error     Caught exception.
	 * @param array      $facts     Additional facts that are safe to log.
	 */
	public static function exception( string $source, string $operation, \Throwable $error, array $facts = array() ): void {
		self::write(
			'error',
			'KiriminAja operation failed with an exception.',
			array_merge(
				$facts,
				array(
					'source'    => $source,
					'operation' => $operation,
					'exception' => get_class( $error ),
					'file'      => basename( $error->getFile() ),
					'line'      => $error->getLine(),
				)
			)
		);
	}

	/** Logging must never replace the caller's own failure handling. */
	private static function write( string $level, string $message, array $context ): void {
		if ( ! function_exists( 'kiriof_log' ) ) {
			return;
		}
		try {
			kiriof_log( $level, $message, $context + array( 'backtrace' => false ) );
		} catch ( \Throwable $error ) {
			return;
		}
	}

	/** Reduce a __METHOD__ value to Class::method. */
	private static function operation( string $operation ): string {
		$position = strrpos( $operation, '\\' );
		return false === $position ? $operation : substr( $operation, $position + 1 );
	}

	/** Keep schema names, and cut every other message at its first quoted value. */
	private static function databaseError( string $error ): string {
		$error = trim( $error );
		if ( 1 === preg_match( "/\\A(?:Table '[\\w.\\-]+' doesn't exist|Unknown column '[\\w.]+' in '[\\w ]+'|Field '\\w+' doesn't have a default value|Column '\\w+' cannot be null|Data too long for column '\\w+' at row \\d+)\\z/", $error ) ) {
			return $error;
		}
		$position = strcspn( $error, "'\"`" );
		return $position < strlen( $error ) ? trim( substr( $error, 0, $position ) ) . ' [redacted]' : $error;
	}
}
