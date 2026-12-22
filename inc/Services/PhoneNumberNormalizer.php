<?php
namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** Normalize valid Indonesian phone numbers for provider payloads. */
final class PhoneNumberNormalizer {
    /** Keep local 08 or international 62 digits; reject rather than salvage unknown input. */
    public static function normalize( $value ): string {
        if ( ! is_string( $value ) || ! preg_match( '/\A[0-9+ ()-]+\z/', $value ) ) {
            return '';
        }
        $value = trim( $value, ' ' );
        if ( 1 !== preg_match( '/\A(?:(?:\+?62|0[1-9])(?:[0-9]|[ -]|\([0-9]+\))*|\(0[1-9][0-9]+\)(?:[0-9]|[ -]|\([0-9]+\))*)\z/', $value ) ) {
            return '';
        }
        if ( str_starts_with( $value, '+' ) ) {
            if ( ! str_starts_with( $value, '+62' ) ) {
                return '';
            }
            $value = substr( $value, 1 );
        }
        if ( false !== strpos( $value, '+' ) ) {
            return '';
        }
        $digits = str_replace( array( ' ', '-', '(', ')' ), '', $value );
        if ( str_starts_with( $digits, '0' ) && ! str_starts_with( $digits, '08' ) ) {
            $digits = '62' . substr( $digits, 1 );
        }
        return 1 === preg_match( '/\A(?:08|62)[0-9]+\z/', $digits ) ? $digits : '';
    }

    /** Stored +62 sender numbers go to the provider in the local 08 form it has always received. */
    public static function to_local( $value ) {
        return is_string( $value ) && 1 === preg_match( '/\A\+62([1-9][0-9]{6,11})\z/', $value, $match ) ? '0' . $match[1] : $value;
    }

    /** Canonical +62 form for stored sender numbers, or '' when it is not an Indonesian number. */
    public static function to_e164( $value ): string {
        if ( ! is_string( $value ) ) {
            return '';
        }
        $value = trim( $value );
        if ( str_starts_with( $value, '8' ) ) {
            $value = '0' . $value;
        }
        $digits = self::normalize( $value );
        if ( str_starts_with( $digits, '0' ) ) {
            $digits = '62' . substr( $digits, 1 );
        }
        $digits = preg_replace( '/\A620/', '62', $digits );
        return 1 === preg_match( '/\A62[1-9][0-9]{6,11}\z/', $digits ) ? '+' . $digits : '';
    }
}
