<?php
namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Instant responses may name GrabExpress "grab" although requests use "grab_express". */
final class InstantCourierCode {
	/** Resolve the one known alias; every other value stays untouched for strict checks. */
	public static function normalize( $code ) {
		return 'grab' === $code ? 'grab_express' : $code;
	}

	/** Compare a remote courier code with the canonical local one. */
	public static function same( $remote, $expected ): bool {
		return is_string( $remote ) && self::normalize( $remote ) === $expected;
	}

	/** Drop alias price rows when the canonical courier is priced too, so they never count as duplicates. */
	public static function preferCanonical( array $rows ): array {
		foreach ( $rows as $row ) {
			$row = (array) $row;
			if ( 'grab_express' === ( $row['name'] ?? null ) && ! empty( $row['costs'] ) ) {
				return array_values( array_filter( $rows, static fn( $other ) => 'grab' !== ( ( (array) $other )['name'] ?? null ) ) );
			}
		}
		return $rows;
	}
}
