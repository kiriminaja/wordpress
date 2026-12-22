<?php
namespace KiriminAjaOfficial\Services\CheckoutServices;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use KiriminAjaOfficial\Base\BaseService;
use KiriminAjaOfficial\Repositories\KiriminajaApiRepository;
use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Repositories\WpPostMetaRepository;
use KiriminAjaOfficial\Services\UtilServices\GetWCCartAttributeService;
class OngkirPricingService extends BaseService{
    
    private bool $is_cod = false;
    private int $destination_area_id = 0;
    private array $wc_cart_contents = [];
    private int $origin_sub_district_id = 0;
    private array $package_overrides = [];
    private array $address_postcodes = [];
    private readonly SettingRepository $setting_repository;
    private readonly KiriminajaApiRepository $api_repository;
    private readonly WpPostMetaRepository $post_meta_repository;
    public function __construct(
        $payload,
        SettingRepository $setting_repository,
        KiriminajaApiRepository $api_repository,
        WpPostMetaRepository $post_meta_repository
    )
    {
        $this->is_cod               = @$payload['is_cod'];
        $this->address_postcodes = array_intersect_key( $payload, array_flip( array( 'origin_postcode', 'destination_postcode' ) ) );
        $this->destination_area_id  = @$payload['destination_area_id'];
        $this->wc_cart_contents     = ! empty( $payload['wc_cart_contents'] ) && is_array( $payload['wc_cart_contents'] )
            ? $payload['wc_cart_contents']
            : [];
        $this->origin_sub_district_id = ! empty( $payload['origin_sub_district_id'] ) ? (int) $payload['origin_sub_district_id'] : 0;
        $this->package_overrides    = ! empty( $payload['package_overrides'] ) && is_array( $payload['package_overrides'] ) ? $payload['package_overrides'] : [];
        $this->setting_repository   = $setting_repository;
        $this->api_repository       = $api_repository;
        $this->post_meta_repository = $post_meta_repository;
        return $this;
    }
    public function call(){
        
        $settingRepository = $this->setting_repository;
        $settingRepo = $settingRepository->getSettingByKey('origin_sub_district_id');
        if ( 0 === $this->origin_sub_district_id && ( ! $settingRepo || $settingRepo->value === null ) ) {
            return self::error([],'Terjadi Kesalahan!');
        }  
        $courier_filter = $settingRepository->getWhitelistExpeditionIds();
        
        if ( ! empty( $this->package_overrides ) ) {
            $weight     = (float) ( $this->package_overrides['weight'] ?? 0 );
            $length     = (float) ( $this->package_overrides['length'] ?? 0 );
            $width      = (float) ( $this->package_overrides['width'] ?? 0 );
            $height     = (float) ( $this->package_overrides['height'] ?? 0 );
            $item_value = (int) ( $this->package_overrides['item_value'] ?? 0 );
        } else {
            $cartAttributes = (new GetWCCartAttributeService([
                'wc_cart_contents' => $this->wc_cart_contents
            ], $this->post_meta_repository))->call();
            if ($cartAttributes->status !== 200){
                return self::error([],'Terjadi Kesalahan!');
            }
            $weight     = (float) $cartAttributes->data['weight'];
            $length     = (float) $cartAttributes->data['length'];
            $width      = (float) $cartAttributes->data['width'];
            $height     = (float) $cartAttributes->data['height'];
            $item_value = (int) $cartAttributes->data['item_value'];
        }
        
        $pricingPayload = [
            'origin_postcode' => (string) ( $this->address_postcodes['origin_postcode'] ?? ( $this->origin_sub_district_id > 0 ? '' : ( $settingRepository->getSettingByKey( 'origin_zip_code' )->value ?? '' ) ) ),
            'destination_postcode' => (string) ( $this->address_postcodes['destination_postcode'] ?? ( function_exists( 'WC' ) && WC() && isset( WC()->customer ) ? WC()->customer->get_shipping_postcode() : '' ) ),
            'subdistrict_origin'        => $this->origin_sub_district_id > 0 ? $this->origin_sub_district_id : (int) $settingRepo->value,
            'subdistrict_destination'   => $this->destination_area_id,
            'weight'                    => $weight,
            "length"                    => $length,
            "width"                     => $width,
            "height"                    => $height,
            'insurance'                 => 1,
            'item_value'                => $item_value,
            'courier'                   => ! empty( $courier_filter ) ? $courier_filter : null
        ];
        
        
        $cachedPricingData = PricingCacheService::get( $pricingPayload );
        if ( $cachedPricingData ) {
            $kiriofPricing = array(
                'status' => true,
                'data'   => $cachedPricingData,
            );
        } else {
            $kiriofPricing = $this->api_repository->getPricing($pricingPayload);
            if ( ! empty( $kiriofPricing['status'] ) && ! empty( $kiriofPricing['data'] ) ) {
                PricingCacheService::put( $pricingPayload, $kiriofPricing['data'] );
            }
        }
        
        if ( empty( $kiriofPricing['status'] ) || ! is_object( $kiriofPricing['data'] ?? null ) || empty( $kiriofPricing['data']->status ) ) {
            return self::error([],@$kiriofPricing['data'] ?? 'Terjadi Kesalahan!');
        }
        
        return self::success([
            'options' => $this->filterOptions($kiriofPricing['data'])
        ]);
    }
    
    private function filterOptions($pricingData){
        $options = @$pricingData->results ?? [];
        $options = ( new \KiriminAjaOfficial\Repositories\SettingRepository() )->validateWhiteListExpedition( $options );
        $filteredOptions = [];
        $allOptions = [];
        foreach ($options as $option){
            if ( ! \KiriminAjaOfficial\Services\CourierServiceCatalog::isSupportedCourier( (string) ( $option->service ?? '' ), (array) $option, 'express' ) ) {
                continue;
            }
            $kiriof_raw_price = max( 0, (float) ( $option->cost ?? 0 ) );
            $kiriof_discount  = min( $kiriof_raw_price, max( 0, (float) ( $option->discount_amount ?? 0 ) ) );
            $kiriof_price     = max( 0, $kiriof_raw_price - $kiriof_discount );
            $kiriof_service_type = (string) ( $option->service_type ?? $option->service_name ?? '' );
            $kiriof_courier_code = (string) ( $option->service ?? '' );
            $kiriof_display_name = kiriof_helper()->formatServiceName( $kiriof_courier_code, $kiriof_service_type );
            $rateOption = [
                'key'=>$kiriof_courier_code.'_'.$kiriof_service_type,
                'value'=>$kiriof_display_name.' (Rp'.(kiriof_money_format($kiriof_price, false)).')',
                'courier' => $kiriof_display_name,
                'service' => $kiriof_service_type,
                'service_code' => $kiriof_courier_code,
                'service_type' => $kiriof_service_type,
                // Transactions and pickup payloads use this field as the API
                // service type. Keep it non-empty even when service_name is omitted.
                'service_name' => $kiriof_service_type,
                'price' => $kiriof_price,
                'raw_price' => $kiriof_raw_price,
                'discount_amount' => $kiriof_discount,
                'etd' => (string) ( $option->etd ?? '' ),
            ];
            $allOptions[] = $rateOption;

            if (!$this->is_cod || $this->isCodCapableOption($option)){
                $filteredOptions[] = $rateOption;
            }
        }
        return $filteredOptions;
    }

    private function isCodCapableOption($option){
        $codValue = $option->cod ?? null;
        if ($this->isTruthyCodValue($codValue)) {
            return true;
        }

        $setting = is_object($option) && isset($option->setting) && is_object($option->setting)
            ? $option->setting
            : null;
        if (!$setting) {
            return false;
        }

        foreach (array('cod', 'is_cod', 'cod_enabled', 'cod_available') as $key) {
            if (isset($setting->{$key}) && $this->isTruthyCodValue($setting->{$key})) {
                return true;
            }
        }

        foreach (array('cod_fee_amount', 'minimum_cod_fee', 'cod_fee') as $key) {
            if (isset($setting->{$key}) && (float) $setting->{$key} > 0) {
                return true;
            }
        }

        return false;
    }

    private function isTruthyCodValue($value){
        if (is_bool($value)) {
            return $value;
        }
        if (is_numeric($value)) {
            return (float) $value > 0;
        }
        if (is_string($value)) {
            return in_array(strtolower(trim($value)), array('1', 'true', 'yes', 'y', 'available', 'enabled'), true);
        }

        return false;
    }
}
