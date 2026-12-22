<?php
namespace KiriminAjaOfficial\Services;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use \KiriminAjaOfficial\Base\BaseService;
use KiriminAjaOfficial\Repositories\KiriminajaApiRepository;
use KiriminAjaOfficial\Repositories\SettingRepository;

class SettingService extends BaseService
{
    private readonly SettingRepository $setting_repository;
    private readonly KiriminajaApiRepository $api_repository;

    public function __construct(
        ?SettingRepository $setting_repository = null,
        ?KiriminajaApiRepository $api_repository = null
    ) {
        $this->setting_repository = $setting_repository ?? new SettingRepository();
        $this->api_repository = $api_repository ?? new KiriminajaApiRepository();
    }

    private function getDefaultCallbackUrl(): string {
        return esc_url_raw( add_query_arg( 'feed', 'kiriminaja-callback', home_url( '/' ) ) );
    }

    public function getIntegrationData()
    {
        try {
            $repo = $this->setting_repository->getIntegrationData();
            if (!$repo) {
                return self::error([], 'Server Error');
            }
            $response = [];
            foreach ($repo as $repoItem) {
                $response[$repoItem->key] = sanitize_text_field($repoItem->value);
            }
        } catch (\Throwable $th) {
            return self::error([], $th->getMessage());
        }
        return self::success($response);
    }
    public function processingSetupKey($setupKey)
    {
        try {
            $validate = (new \KiriminAjaOfficial\Base\Validator())->validateMultiple([[$setupKey, 'setup key', ['required']]]);
            if (!$validate['status']) {
                return self::error([], $validate['msg']);
            }
            //custom url validation when local set to dev kj only development test
            $setupPayload = [
                'setup_key' => $setupKey,
                'callback_url' => $this->getDefaultCallbackUrl(),
            ];
            $repo = $this->api_repository->processSetupKey($setupPayload);
            $arrayRepo = (array) $repo;
            $arrayRepoData = (array) ( $arrayRepo['data'] ?? null );
            if ( empty( $arrayRepo['status'] ) || empty( $arrayRepoData['status'] ) ) {
                $code = $arrayRepo['error_code'] ?? 'invalid_response';
                $message = __( 'Could not connect to KiriminAja. Please try again or check the connection logs.', 'kiriminaja-official' );
                if ( 'setup_rejected' === $code ) {
                    $message = __( 'KiriminAja rejected the setup key. Please generate a new key and try again.', 'kiriminaja-official' );
                } elseif ( 'invalid_response' === $code ) {
                    $message = __( 'KiriminAja returned an invalid connection response. Please try again.', 'kiriminaja-official' );
                }
                return self::error( array(), $message, 400, 'setup_connection_failed' );
            }
            /** Storing result to DB*/
            $arrayRepoDataData = (array) $arrayRepoData['result'];
            $integration_data = array(
                'api_key' => sanitize_text_field($arrayRepoDataData['api_key']),
                'oid_prefix' => sanitize_text_field($arrayRepoDataData['oid_prefix']),
                'setup_key' => sanitize_text_field($setupPayload['setup_key']),
                'callback_url' => $setupPayload['callback_url'],
                'is_top' => false,
            );
            // Persist the new token before constructing the API service. The SDK
            // reads its token during construction, so resolving the profile first
            // would keep using the old/empty credential in this request.
            $this->setting_repository->storeIntegrationData($integration_data);
            $this->setting_repository->clearCache();
            $api_service = new \KiriminAjaOfficial\Services\KiriminajaApiService();
            $api_service->invalidateProfileCache();
            $api_service->invalidateCouriersCache();
            $profile_service = $api_service->getProfile();
            $profile = 200 === $profile_service->status && ! empty( $profile_service->data )
                ? $profile_service->data
                : null;
            // Keep the established TOP-resolution path. Request Pickup relies on
            // the persisted is_top value to hide payment methods for TOP users.
            $integration_data['is_top'] = self::resolveIsTop();
            $this->setting_repository->storeIntegrationData($integration_data);
            kiriof_log(
                'notice',
                'KiriminAja setup key was processed successfully.',
                array(
                    'source'       => 'kiriminaja_settings',
                    'callback_url' => $setupPayload['callback_url'],
                )
            );
        } catch (\Throwable $th) {
            kiriof_log(
                'error',
                'KiriminAja setup key processing failed.',
                array(
                    'source'  => 'kiriminaja_settings',
                    'message' => $th->getMessage(),
                )
            );
            return self::error([], $th->getMessage());
        }
        return self::success(
            array(
                'connected'    => true,
                'profile'      => $profile,
                'profileError' => null === $profile,
            )
        );
    }
    public function disconnectIntegration()
    {
        try {
            (new \KiriminAjaOfficial\Services\KiriminajaApiService())->invalidateProfileCache();
            (new \KiriminAjaOfficial\Services\KiriminajaApiService())->invalidateCouriersCache();
            $repo = $this->setting_repository->disconnectIntegration();
            kiriof_log(
                'notice',
                'KiriminAja integration settings were disconnected.',
                array(
                    'source' => 'kiriminaja_settings',
                )
            );
        } catch (\Throwable $th) {
            kiriof_log(
                'error',
                'KiriminAja integration disconnect failed.',
                array(
                    'source'  => 'kiriminaja_settings',
                    'message' => $th->getMessage(),
                )
            );
            return self::error([], $th->getMessage());
        }
        return self::success([]);
    }
    public function getOriginData()
    {
        try {
            $repo = $this->setting_repository->getOriginData();
            if (!$repo) {
                return self::error([], 'Server Error');
            }
            $response = [];
            foreach ($repo as $repoItem) {
                $response[$repoItem->key] = sanitize_text_field($repoItem->value);
            }
        } catch (\Throwable $th) {
            return self::error([], $th->getMessage());
        }
        return self::success($response);
    }
    public function storeOriginData(array $payloads)
    {
        try {
            $validate = (new \KiriminAjaOfficial\Base\Validator())->validateMultiple([
                [$payloads['origin_name'] ?? '', 'Nama Toko / Pengirim', ['required', 'max:250']],
                [$payloads['origin_phone'] ?? '', 'No. Hp', ['required', 'max:15']],
                [$payloads['origin_address'] ?? '', 'Alamat', ['required', 'max:250']],
                [$payloads['origin_latitude'] ?? '', 'Latitude', ['required', 'max:250']],
                [$payloads['origin_longitude'] ?? '', 'Longitude', ['required', 'max:250']],
                [$payloads['origin_sub_district_id'] ?? '', 'Area Pengirim', ['required']],
                [$payloads['origin_sub_district_name'], 'Area Pengirim', ['required', 'max:250']],
                [$payloads['origin_zip_code'] ?? '', 'Zipcode', ['required', 'max:10']],
                [$payloads['origin_whitelist_expedition_id'], 'Whitelist Expedition', []],
                [$payloads['origin_whitelist_expedition_name'], 'Whitelist Expedition', []],
            ]);
            if (!$validate['status']) {
                return self::error([], $validate['msg']);
            }
            /** Storing to DB*/
            $whitelist_ids = array();
            if ( ! empty( $payloads['origin_whitelist_expedition_id'] ) && is_array( $payloads['origin_whitelist_expedition_id'] ) ) {
                foreach ( $payloads['origin_whitelist_expedition_id'] as $expedition_id ) {
                    $expedition_id = sanitize_key( (string) $expedition_id );
                    if ( '' !== $expedition_id ) {
                        $whitelist_ids[] = $expedition_id;
                    }
                }
            }

            $whitelist_names = array();
            if ( ! empty( $payloads['origin_whitelist_expedition_name'] ) && is_array( $payloads['origin_whitelist_expedition_name'] ) ) {
                foreach ( $payloads['origin_whitelist_expedition_name'] as $expedition_name ) {
                    $expedition_name = sanitize_text_field( (string) $expedition_name );
                    if ( '' !== $expedition_name ) {
                        $whitelist_names[] = $expedition_name;
                    }
                }
            }

            // Store readable numbers as E.164; leave anything else for the merchant to correct.
            $e164 = PhoneNumberNormalizer::to_e164( (string) $payloads['origin_phone'] );
            if ( '' !== $e164 ) {
                $payloads['origin_phone'] = $e164;
            }

            $this->setting_repository->storeOriginData([
                'origin_name'                       => sanitize_text_field( (string) $payloads['origin_name'] ),
                'origin_phone'                      => sanitize_text_field( (string) $payloads['origin_phone'] ),
                'origin_address'                    => sanitize_textarea_field( (string) $payloads['origin_address'] ),
                'origin_latitude'                   => sanitize_text_field( (string) $payloads['origin_latitude'] ),
                'origin_longitude'                  => sanitize_text_field( (string) $payloads['origin_longitude'] ),
                'origin_sub_district_id'            => sanitize_text_field( (string) $payloads['origin_sub_district_id'] ),
                'origin_sub_district_name'          => sanitize_text_field( (string) $payloads['origin_sub_district_name'] ),
                'origin_zip_code'                   => sanitize_text_field( (string) $payloads['origin_zip_code'] ),
                'origin_whitelist_expedition_id'    => ! empty( $whitelist_ids ) ? implode( ',', $whitelist_ids ) : null,
                'origin_whitelist_expedition_name'  => ! empty( $whitelist_names ) ? implode( ',', $whitelist_names ) : null,
            ]);

            update_option( 'kiriof_wc_origin_name', sanitize_text_field( (string) $payloads['origin_name'] ) );
            update_option( 'kiriof_wc_origin_phone', sanitize_text_field( (string) $payloads['origin_phone'] ) );
            update_option( 'kiriof_wc_origin_area', sanitize_text_field( (string) $payloads['origin_sub_district_id'] ) );
            update_option( 'woocommerce_store_address', sanitize_textarea_field( (string) $payloads['origin_address'] ) );
            update_option( 'woocommerce_store_postcode', sanitize_text_field( (string) $payloads['origin_zip_code'] ) );
        } catch (\Throwable $th) {
            kiriof_log(
                'error',
                'Origin shipping settings update failed.',
                array(
                    'source'  => 'kiriminaja_settings',
                    'message' => $th->getMessage(),
                )
            );
            return self::error([], $th->getMessage());
        }
        kiriof_log(
            'notice',
            'Origin shipping settings were updated.',
            array(
                'source'               => 'kiriminaja_settings',
                'origin_sub_district'  => sanitize_text_field( (string) ( $payloads['origin_sub_district_id'] ?? '' ) ),
                'whitelist_ids_count'  => count( $whitelist_ids ),
                'whitelist_names_count' => count( $whitelist_names ),
            )
        );
        return self::success([]);
    }
    public function getCallbackData()
    {
        try {
            $repo = $this->setting_repository->getCallbackData();
            if (!$repo) {
                return self::error([], 'Server Error');
            }
            $response = [];
            foreach ($repo as $repoItem) {
                $response[$repoItem->key] = sanitize_text_field($repoItem->value);
            }
        } catch (\Throwable $th) {
            return self::error([], $th->getMessage());
        }
        return self::success($response);
    }
    public function storeCallbackData(array $payloads)
    {
        try {
            $callback_url = isset( $payloads['callback_url'] ) ? esc_url_raw( $payloads['callback_url'] ) : '';
            $validate = (new \KiriminAjaOfficial\Base\Validator())->validateMultiple([
                [$callback_url, 'Link Callback', ['required']],
            ]);
            if (!$validate['status']) {
                return self::error([], $validate['msg']);
            }
            /** Store to KJ*/
            $repo = $this->api_repository->setCallback($callback_url);
            if (!@$repo['status'] || !@$repo['data']->status) {
                kiriof_log(
                    'warning',
                    'Callback URL update was rejected by the KiriminAja API.',
                    array(
                        'source'       => 'kiriminaja_settings',
                        'callback_url' => $callback_url,
                        'response'     => $repo,
                    )
                );
                return self::error([], @$repo['data'] ?? 'Something is wrong');
            }
            /** Storing to DB*/
            $this->setting_repository->storeCallbackData([
                'callback_url' => $callback_url,
            ]);
        } catch (\Throwable $th) {
            kiriof_log(
                'error',
                'Callback URL update failed.',
                array(
                    'source'       => 'kiriminaja_settings',
                    'callback_url' => $callback_url,
                    'message'      => $th->getMessage(),
                )
            );
            return self::error([], $th->getMessage());
        }
        kiriof_log(
            'notice',
            'Callback URL was updated successfully.',
            array(
                'source'       => 'kiriminaja_settings',
                'callback_url' => $callback_url,
            )
        );
        return self::success([]);
    }
    public function storeConfigData(array $payloads)
    {
        try {
            $enable_cod = isset( $payloads['enable_cod'] ) ? sanitize_text_field( $payloads['enable_cod'] ) : 'no';
            $validate = (new \KiriminAjaOfficial\Base\Validator())->validateMultiple([
                [$enable_cod, 'Enable COD', ['required', 'in:yes,no']],
            ]);
            if (!$validate['status']) {
                return self::error([], $validate['msg']);
            }

            // Persist to KiriminAja settings table
            $this->setting_repository->storeConfigData([
                'enable_cod' => $enable_cod,
            ]);

            // Sync WooCommerce COD gateway settings
            $cod_settings = get_option( 'woocommerce_cod_settings', array() );
            if ( ! is_array( $cod_settings ) ) {
                $cod_settings = array();
            }

            // An active gateway with no restriction already covers every method.
            $covers_all_methods = 'yes' === ( $cod_settings['enabled'] ?? '' ) && empty( $cod_settings['enable_for_methods'] );
            $cod_settings['enabled'] = $enable_cod;

            // Auto-manage enable_for_methods: when COD is enabled, add
            // kiriminaja-official wildcard so all KiriminAja rates are covered,
            // without narrowing COD that other couriers already have
            if ( ! isset( $cod_settings['enable_for_methods'] ) || ! is_array( $cod_settings['enable_for_methods'] ) ) {
                $cod_settings['enable_for_methods'] = array();
            }

            if ( 'yes' === $enable_cod ) {
                if ( ! $covers_all_methods && ! in_array( 'kiriminaja-official', $cod_settings['enable_for_methods'], true ) ) {
                    $cod_settings['enable_for_methods'][] = 'kiriminaja-official';
                }
            } else {
                $cod_settings['enable_for_methods'] = array_values(
                    array_filter( $cod_settings['enable_for_methods'], function ( $method ) {
                        return 'kiriminaja-official' !== $method;
                    } )
                );
            }

            update_option( 'woocommerce_cod_settings', $cod_settings );
        } catch (\Throwable $th) {
            kiriof_log(
                'error',
                'COD configuration update failed.',
                array(
                    'source'  => 'kiriminaja_settings',
                    'message' => $th->getMessage(),
                )
            );
            return self::error([], $th->getMessage());
        }
        kiriof_log(
            'notice',
            'COD configuration was updated.',
            array(
                'source'     => 'kiriminaja_settings',
                'enable_cod' => $enable_cod,
            )
        );
        return self::success([]);
    }
    public function storeInsuranceData(array $payloads)
    {
        try {
            $enable_insurance = isset( $payloads['enable_insurance'] ) ? sanitize_text_field( $payloads['enable_insurance'] ) : 'no';
            $validate = (new \KiriminAjaOfficial\Base\Validator())->validateMultiple([
                [$enable_insurance, 'Enable Insurance', ['required', 'in:yes,no']],
            ]);
            if (!$validate['status']) {
                return self::error([], $validate['msg']);
            }
            $this->setting_repository->storeInsuranceData($enable_insurance);
        } catch (\Throwable $th) {
            kiriof_log(
                'error',
                'Insurance configuration update failed.',
                array(
                    'source'  => 'kiriminaja_settings',
                    'message' => $th->getMessage(),
                )
            );
            return self::error([], $th->getMessage());
        }
        kiriof_log(
            'notice',
            'Insurance configuration was updated.',
            array(
                'source'            => 'kiriminaja_settings',
                'enable_insurance'  => $enable_insurance,
            )
        );
        return self::success([]);
    }

    /**
     * Returns true when the connected merchant is a TOP (Term of Payment) member.
     * Reads the stored is_top flag from the settings table, which is set during
     * the initial setup via resolveIsTop().
     *
     * @return bool
     */
    public function isTopPaymentMethod(): bool
    {
        $setting = $this->setting_repository->getSettingByKey('is_top');
        if (!$setting || !isset($setting->value)) {
            return self::resolveIsTop();
        }

        return $setting->value === 'yes';
    }

    /**
     * Resolve merchant TOP status by calling /api/mitra/v6.2/profile.
     * Returns true when metadata.payment_method === "TOP".
     * Falls back to false if the profile call fails (non-blocking).
     */
    private static function resolveIsTop(): bool {
        try {
            $profile = (new \KiriminAjaOfficial\Services\KiriminajaApiService())->getProfile();
            if ( 200 !== $profile->status || empty( $profile->data ) ) {
                kiriof_log(
                    'warning',
                    'Merchant TOP status fallback returned false because the profile request did not succeed.',
                    array(
                        'source' => 'kiriminaja_settings',
                        'status' => $profile->status,
                    )
                );
                return false;
            }
            $paymentMethod = (string) ( $profile->data->metadata->payment_method ?? '' );
            return strtoupper( $paymentMethod ) === 'TOP';
        } catch ( \Throwable $th ) {
            kiriof_log(
                'warning',
                'Merchant TOP status fallback returned false because the profile request threw an exception.',
                array(
                    'source'  => 'kiriminaja_settings',
                    'message' => $th->getMessage(),
                )
            );
            return false;
        }
    }
}
