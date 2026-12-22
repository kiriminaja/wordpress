<?php

namespace KiriminAjaOfficial\Services;

/** Formats admin display dates without changing stored/API date values. */
class AdminDateFormatter {
	/** Return a real timestamp using the source's wall-clock timezone. */
	public static function timestamp( string $value, string $source_timezone = 'UTC' ): ?int {
		$value = trim( $value );
		if ( '' === $value ) {
			return null;
		}
		$parts = date_parse( $value );
		if ( $parts['error_count'] || $parts['warning_count'] || empty( $parts['year'] ) || empty( $parts['month'] ) || empty( $parts['day'] ) ) {
			return null;
		}
		try {
			return ( new \DateTimeImmutable( $value, new \DateTimeZone( $source_timezone ) ) )->getTimestamp();
		} catch ( \Exception $error ) {
			return null;
		}
	}

	public static function format( string $value, string $source_timezone = 'UTC' ): string {
		$timestamp = self::timestamp( $value, $source_timezone );
		if ( null === $timestamp ) {
			return '';
		}
		$format = get_option( 'date_format', 'F j, Y' ) . ' ' . get_option( 'time_format', 'g:i a' );
		return wp_date( $format, $timestamp, wp_timezone() );
	}
}
