<?php

namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Repositories\CodFeeApiRepository;
use KiriminAjaOfficial\Repositories\KiriminajaApiRepository;
use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Repositories\ShipmentLocationRepository;
use KiriminAjaOfficial\Repositories\TransactionRepository;
use KiriminAjaOfficial\Repositories\WpPostMetaRepository;
use KiriminAjaOfficial\Services\CheckoutServices\CheckoutCalculationService;
use KiriminAjaOfficial\Services\CheckoutServices\CodDeficitService;
use KiriminAjaOfficial\Services\CheckoutServices\CreateTransactionService;
use KiriminAjaOfficial\Services\CheckoutServices\OngkirPricingService;
use KiriminAjaOfficial\Services\KiriminAja\GenerateOrderId;
use KiriminAjaOfficial\Services\UtilServices\GetWCCartAttributeService;
use KiriminAjaOfficial\Utils\ServiceResponse;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class CheckoutServiceFactory
{
    private const int DISTRICT_FAILURE_TTL = 30;

    private readonly SettingRepository $setting_repository;
    private readonly TransactionRepository $transaction_repository;
    private readonly WpPostMetaRepository $post_meta_repository;
    private readonly KiriminajaApiRepository $api_repository;
    private readonly CodFeeApiRepository $cod_fee_repository;
    private readonly ShipmentLocationService $shipment_location_service;

    public function __construct(
        SettingRepository $setting_repository,
        TransactionRepository $transaction_repository,
        WpPostMetaRepository $post_meta_repository,
        KiriminajaApiRepository $api_repository,
        CodFeeApiRepository $cod_fee_repository,
        ShipmentLocationService $shipment_location_service
    ) {
        $this->setting_repository          = $setting_repository;
        $this->transaction_repository      = $transaction_repository;
        $this->post_meta_repository        = $post_meta_repository;
        $this->api_repository              = $api_repository;
        $this->cod_fee_repository          = $cod_fee_repository;
        $this->shipment_location_service   = $shipment_location_service;
        if ( function_exists( 'add_action' ) && function_exists( 'has_action' ) && ! has_action( AddressHierarchyResolver::REFRESH_HOOK ) ) {
            add_action( AddressHierarchyResolver::REFRESH_HOOK, array( $this, 'refreshAddressHierarchy' ) );
        }
    }

    public function refreshAddressHierarchy( $postcode ): void {
        if ( is_string( $postcode ) && 1 === preg_match( '/\A[0-9]{5}\z/', $postcode ) ) {
            $this->districtSearch( $postcode, true );
        }
    }

    public function districtSearch( string $search, bool $revalidate = false ): ServiceResponse
    {
        // Bound shared lookups to exact postcodes; free-text searches stay live.
        $cache_key = preg_match( '/^\d{5}$/D', $search ) === 1
            ? 'kiriof_district_search_v4_' . md5( $search )
            : null;
        $failure_key = null !== $cache_key ? 'kiriof_district_failure_v1_' . md5( $search ) : null;
        // Legacy ID/label-only entries cannot establish an official hierarchy.
        $cacheable = static function ( $rows ) use ( $search ): bool {
            return AddressHierarchyResolver::rememberCachedRows( $rows, $search );
        };
        if ( ! $revalidate && null !== $cache_key && function_exists( 'get_transient' ) ) {
            $cached = get_transient( $cache_key );
            if ( $cacheable( $cached ) ) {
                AddressHierarchyResolver::scheduleRefresh( $search );
                return new ServiceResponse( $cached, 'success', 200 );
            }
            if ( null !== $failure_key && false !== get_transient( $failure_key ) ) {
                return new ServiceResponse( array(), 'Could not load subdistricts.', 400, 'address_lookup_cooldown' );
            }
        }

        $response = ( new KiriminajaApiService( $this->api_repository ) )->sub_district_search( $search );
        if ( null !== $cache_key && 200 === $response->status && $cacheable( $response->data ) && function_exists( 'set_transient' ) ) {
            set_transient( $cache_key, $response->data, 300 );
            if ( function_exists( 'delete_transient' ) && null !== $failure_key ) {
                delete_transient( $failure_key );
            }
        } elseif ( null !== $failure_key && 'subdistrict_lookup_transient' === $response->customCode && function_exists( 'set_transient' ) ) {
            set_transient( $failure_key, 1, self::DISTRICT_FAILURE_TTL );
        }

        return $response;
    }

    public function calculation( array $payload ): CheckoutCalculationService
    {
        return new CheckoutCalculationService(
            $payload,
            $this->setting_repository,
            $this->api_repository,
            $this->post_meta_repository
        );
    }

    public function pricing( array $payload ): OngkirPricingService
    {
        return new OngkirPricingService(
            $payload,
            $this->setting_repository,
            $this->api_repository,
            $this->post_meta_repository
        );
    }

    public function cartAttributes( array $payload ): GetWCCartAttributeService
    {
        return new GetWCCartAttributeService( $payload, $this->post_meta_repository );
    }

    public function codDeficit(): CodDeficitService
    {
        return new CodDeficitService( $this->cod_fee_repository, $this->setting_repository );
    }

    public function createTransaction( array $payload ): CreateTransactionService
    {
        return new CreateTransactionService(
            $payload,
            $this->transaction_repository,
            $this->setting_repository,
            $this->post_meta_repository,
            $this->codDeficit(),
            $this->shipment_location_service,
            new GenerateOrderId( $this->setting_repository, $this->transaction_repository ),
            $this
        );
    }
}
