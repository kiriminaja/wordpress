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
}
