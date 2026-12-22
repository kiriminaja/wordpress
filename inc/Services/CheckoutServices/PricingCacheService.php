<?php
namespace KiriminAjaOfficial\Services\CheckoutServices;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class PricingCacheService {
    private const string SESSION_KEY = 'kiriof_shipping_price_cache';
    private const string TRANSIENT_PREFIX = 'kiriof_ship_price_';
    private const int MAX_ENTRIES = 8;
    private const int TTL_SECONDS = 300;
    private static array $runtime_cache = array();

    public static function get( array $payload ) {
        $key   = self::cacheKey( $payload );
        if ( isset( self::$runtime_cache[ $key ] ) && self::isFresh( self::$runtime_cache[ $key ] ) ) {
            return self::copyData( self::$runtime_cache[ $key ]['data'] );
        }

        $cache = self::getCache();
        if ( isset( $cache[ $key ] ) && self::isFresh( $cache[ $key ] ) ) {
            self::$runtime_cache[ $key ] = $cache[ $key ];
            return self::copyData( $cache[ $key ]['data'] );
        }

        $transient_entry = get_transient( self::transientKey( $key ) );
        if ( self::isFresh( $transient_entry ) ) {
            self::storeEntry( $key, $transient_entry );
            return self::copyData( $transient_entry['data'] );
        }

        $base_key = self::baseKey( $payload );
        $couriers = self::normalizeCouriers( $payload['courier'] ?? null );
        foreach ( $cache as $entry ) {
            if ( ! self::isFresh( $entry ) || ( $entry['base_key'] ?? '' ) !== $base_key ) {
                continue;
            }

            $entry_couriers = isset( $entry['couriers'] ) && is_array( $entry['couriers'] )
                ? $entry['couriers']
                : array();
            if ( self::couriersAreCompatible( $couriers, $entry_couriers ) ) {
                return self::copyData( $entry['data'] );
            }
        }

        return null;
    }

    public static function put( array $payload, $pricing_data ): void {
        if ( ! self::isPricingData( $pricing_data ) ) {
            return;
        }

        $key   = self::cacheKey( $payload );
        $entry = array(
            'base_key'  => self::baseKey( $payload ),
            'couriers'  => self::normalizeCouriers( $payload['courier'] ?? null ),
            'data'      => self::copyData( $pricing_data ),
            'stored_at' => time(),
        );

        self::storeEntry( $key, $entry );
    }

    private static function storeEntry( string $key, array $entry ): void {
        self::$runtime_cache[ $key ] = $entry;
        set_transient( self::transientKey( $key ), $entry, self::TTL_SECONDS );

        if ( ! self::hasSession() ) {
            return;
        }

        $cache = self::getCache();
        $cache[ $key ] = $entry;
        $cache = array_filter( $cache, array( self::class, 'isFresh' ) );
        if ( count( $cache ) > self::MAX_ENTRIES ) {
            $cache = array_slice( $cache, -self::MAX_ENTRIES, null, true );
        }

        WC()->session->set( self::SESSION_KEY, $cache );
    }

    private static function transientKey( string $key ): string {
        return self::TRANSIENT_PREFIX . $key;
    }

    private static function getCache(): array {
        if ( ! self::hasSession() ) {
            return array();
        }

        $cache = WC()->session->get( self::SESSION_KEY, array() );
        return is_array( $cache ) ? $cache : array();
    }

    private static function hasSession(): bool {
        return function_exists( 'WC' ) && WC() && isset( WC()->session ) && WC()->session;
    }

    private static function isFresh( $entry ): bool {
        if ( ! is_array( $entry ) || empty( $entry['stored_at'] ) || ! is_numeric( $entry['stored_at'] )
            || ! isset( $entry['base_key'], $entry['couriers'], $entry['data'] )
            || ! is_string( $entry['base_key'] ) || '' === $entry['base_key']
            || ! is_array( $entry['couriers'] ) || ! self::isPricingData( $entry['data'] ) ) {
            return false;
        }

        return ( time() - (int) $entry['stored_at'] ) <= self::TTL_SECONDS;
    }

    private static function isPricingData( $data ): bool {
        if ( ! ( $data instanceof \stdClass ) || empty( $data->status )
            || ! isset( $data->results ) || ! is_array( $data->results ) ) {
            return false;
        }

        foreach ( $data->results as $row ) {
            if ( ! ( $row instanceof \stdClass ) ) {
                return false;
            }
        }

        return true;
    }

    /** Detach JSON pricing graphs without changing their object/array shape. */
    private static function copyData( $value ) {
        if ( is_array( $value ) ) {
            foreach ( $value as $key => $child ) {
                $value[ $key ] = self::copyData( $child );
            }
        } elseif ( $value instanceof \stdClass ) {
            $value = clone $value;
            foreach ( $value as $key => $child ) {
                $value->{$key} = self::copyData( $child );
            }
        }

        return $value;
    }

    private static function cacheKey( array $payload ): string {
        return md5(
            wp_json_encode(
                array(
                    'base_key' => self::baseKey( $payload ),
                    'couriers' => self::normalizeCouriers( $payload['courier'] ?? null ),
                )
            )
        );
    }

    private static function baseKey( array $payload ): string {
        return md5(
            wp_json_encode(
                array(
                    'subdistrict_origin'      => (int) ( $payload['subdistrict_origin'] ?? 0 ),
                    'subdistrict_destination' => (int) ( $payload['subdistrict_destination'] ?? 0 ),
                    'origin_postcode'          => (string) ( $payload['origin_postcode'] ?? '' ),
                    'destination_postcode'     => (string) ( $payload['destination_postcode'] ?? '' ),
                    'weight'                  => (float) ( $payload['weight'] ?? 0 ),
                    'length'                  => (float) ( $payload['length'] ?? 0 ),
                    'width'                   => (float) ( $payload['width'] ?? 0 ),
                    'height'                  => (float) ( $payload['height'] ?? 0 ),
                    'insurance'               => (int) ( $payload['insurance'] ?? 0 ),
                    'item_value'              => (int) ( $payload['item_value'] ?? 0 ),
                    'pickup_option'           => isset( $payload['pickup_option'] ) ? (array) $payload['pickup_option'] : array( 'PICKUP' ),
                )
            )
        );
    }

    private static function normalizeCouriers( $courier ): array {
        if ( empty( $courier ) ) {
            return array();
        }

        $couriers = is_array( $courier ) ? $courier : array( $courier );
        $couriers = array_filter(
            array_map(
                static function ( $value ) {
                    return strtolower( trim( sanitize_text_field( (string) $value ) ) );
                },
                $couriers
            )
        );
        sort( $couriers );

        return array_values( array_unique( $couriers ) );
    }

    private static function couriersAreCompatible( array $requested_couriers, array $cached_couriers ): bool {
        if ( empty( $requested_couriers ) ) {
            return empty( $cached_couriers );
        }

        if ( empty( $cached_couriers ) ) {
            return true;
        }

        return empty( array_diff( $requested_couriers, $cached_couriers ) );
    }
}
