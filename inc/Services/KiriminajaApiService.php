<?php
namespace KiriminAjaOfficial\Services;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use \KiriminAjaOfficial\Base\BaseService;
use KiriminAjaOfficial\Repositories\KiriminajaApiRepository;
class KiriminajaApiService extends BaseService{
    private const string KIRIOF_PROFILE_CACHE_KEY = 'kiriof_profile_cache';
    private const string KIRIOF_PROFILE_LAST_SUCCESS_CACHE_KEY = 'kiriof_profile_last_success_cache';
    public const string KIRIOF_ADMIN_BAR_BALANCE_CACHE_KEY = 'kiriof_admin_bar_credit_balance';
    private const string KIRIOF_PROFILE_UNAVAILABLE_CACHE_KEY = 'kiriof_profile_unavailable';
    /** getProfile() code for a refused API token, as opposed to a temporary failure. */
    public const string KIRIOF_ACCOUNT_REJECTED = 'account_rejected';
    private const int KIRIOF_PROFILE_CACHE_TTL = 300; // Five minutes, shared by every profile consumer.

    private readonly KiriminajaApiRepository $repository;

    public function __construct( ?KiriminajaApiRepository $repository = null ) {
        $this->repository = $repository ?? new KiriminajaApiRepository();
    }

    public function sub_district_search($search)
    {
        $repo = $this->repository->sub_district_search($search);
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || false === ( $repo['data']->status ?? true ) || ! is_array( $repo['data']->result ?? null ) ) {
            // Upstream errors can contain request details; keep this public and
            // subsequently logged message fixed, and do not return partial data.
            return self::error( array(), 'Could not load subdistricts.', 400, true === ( $repo['retryable'] ?? false ) ? 'subdistrict_lookup_transient' : null );
        }
        return self::success($repo['data']->result);
    }
    public function getPayment($payment_id)
    {
        $repo = $this->repository->getPayment([
            'payment_id'=>$payment_id
        ]);
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || empty( $repo['data']->status ) ) {
            return self::error( array(), $this->extractErrorMessage( $repo, 'Something is wrong' ) );
        }
        return self::success($repo['data']->data);
    }
    public function getTracking($order_id)
    {
        $repo = $this->repository->getTracking([
            'order_id'=>$order_id
        ]);
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || empty( $repo['data']->status ) ) {
            return self::error( array(), $this->extractErrorMessage( $repo, 'Something is wrong' ) );
        }
        return self::success($repo['data']);
    }
    private const string KIRIOF_COURIERS_CACHE_KEY = 'kiriof_couriers_list_v2';
    private const string KIRIOF_COURIERS_LAST_SUCCESS_CACHE_KEY = 'kiriof_couriers_last_success_cache';
    private const int KIRIOF_COURIERS_CACHE_TTL = DAY_IN_SECONDS;
	private const string KIRIOF_ALL_COURIERS_CACHE_KEY = 'kiriof_couriers_all_v1';
	private const string KIRIOF_ALL_COURIERS_LAST_SUCCESS_CACHE_KEY = 'kiriof_couriers_all_last_success_v1';

    public function get_couriers( bool $include_instant = false ){
		$cache_key = $include_instant ? self::KIRIOF_ALL_COURIERS_CACHE_KEY : self::KIRIOF_COURIERS_CACHE_KEY;
		$fallback_key = $include_instant ? self::KIRIOF_ALL_COURIERS_LAST_SUCCESS_CACHE_KEY : self::KIRIOF_COURIERS_LAST_SUCCESS_CACHE_KEY;
		$delivery_type = $include_instant ? null : 'express';
        $cached = get_transient( $cache_key );
        if ( false !== $cached ) {
            return self::success( CourierServiceCatalog::filterSupported( (array) $cached, $delivery_type ) );
        }

        $repo = $this->repository->get_couriers();
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || true !== ( $repo['data']->status ?? null ) || ! $this->validCourierRows( $repo['data']->datas ?? null ) ) {
            $last_success = get_transient( $fallback_key );
            if ( false !== $last_success ) {
                $last_success = CourierServiceCatalog::filterSupported( (array) $last_success, $delivery_type );
                kiriof_log(
                    'warning',
                    'Courier lookup used the cached fallback because the live API request failed.',
                    array( 'source' => 'kiriminaja_api' )
                );
                return self::success( $last_success, 'Using cached courier data.', 'courier_cache_fallback' );
            }

            return self::error( array(), $this->extractErrorMessage( $repo, 'Something is wrong' ) );
        }

		// Both views come from one response; a refresh must not leave settings stale.
		$all = CourierServiceCatalog::filterSupported( $repo['data']->datas, null );
		$express = CourierServiceCatalog::filterSupported( $all, 'express' );
		foreach ( array( self::KIRIOF_ALL_COURIERS_CACHE_KEY => $all, self::KIRIOF_COURIERS_CACHE_KEY => $express ) as $key => $rows ) {
			set_transient( $key, $rows, self::KIRIOF_COURIERS_CACHE_TTL );
		}
		set_transient( self::KIRIOF_ALL_COURIERS_LAST_SUCCESS_CACHE_KEY, $all, WEEK_IN_SECONDS );
		set_transient( self::KIRIOF_COURIERS_LAST_SUCCESS_CACHE_KEY, $express, WEEK_IN_SECONDS );
		return self::success( $include_instant ? $all : $express );
    }

	/**
	 * Validate courier rows before either cache family is updated.
	 *
	 * @param mixed $rows Decoded courier list; an empty list is valid.
	 * @return bool Whether every row contains a nonempty courier code.
	 */
	private function validCourierRows( $rows ): bool {
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return false;
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) && ! is_object( $row ) ) {
				return false;
			}
			$row = (array) $row;
			if ( ! is_string( $row['code'] ?? null ) || '' === trim( $row['code'] ) ) {
				return false;
			}
		}
		return true;
	}

    public function invalidateCouriersCache( bool $include_last_success = true ): void {
        delete_transient( self::KIRIOF_COURIERS_CACHE_KEY );
		delete_transient( self::KIRIOF_ALL_COURIERS_CACHE_KEY );
        if ( $include_last_success ) {
            delete_transient( self::KIRIOF_COURIERS_LAST_SUCCESS_CACHE_KEY );
			delete_transient( self::KIRIOF_ALL_COURIERS_LAST_SUCCESS_CACHE_KEY );
        }
    }

    public function invalidateProfileCache(): void {
        delete_transient( self::KIRIOF_PROFILE_CACHE_KEY );
        delete_transient( self::KIRIOF_PROFILE_LAST_SUCCESS_CACHE_KEY );
        delete_transient( self::KIRIOF_PROFILE_UNAVAILABLE_CACHE_KEY );
        // The balance belongs to the same account as the profile.
        delete_transient( self::KIRIOF_ADMIN_BAR_BALANCE_CACHE_KEY );
    }

    /** Whether credentials are stored and the account profile can be read (cached for five minutes). */
    public function isAccountReady(): bool {
        $settings = kiriof_setting_repository();
        foreach ( array( 'setup_key', 'api_key' ) as $key ) {
            $row = $settings->getSettingByKey( $key );
            if ( ! is_object( $row ) || empty( $row->value ) ) {
                return false;
            }
        }
        $profile = $this->getProfile();
        return 200 === $profile->status && ! empty( $profile->data );
    }

    /**
     * Returns a map of courier_code => label built from the API list.
     *
     * @return array<string, string>
     */
    public function getCourierNameMap(): array {
        $service = $this->get_couriers();
        if ( 200 !== $service->status || empty( $service->data ) ) {
            return array();
        }

        $map = array();
        foreach ( (array) $service->data as $courier ) {
            $courier = (object) $courier;
            if ( empty( $courier->code ) ) {
                continue;
            }
            $label = ! empty( $courier->name ) ? (string) $courier->name : strtoupper( (string) $courier->code );
            if ( ! empty( $courier->type ) ) {
                $label .= ' (' . (string) $courier->type . ')';
            }
            $map[ strtolower( (string) $courier->code ) ] = $label;
        }

        return $map;
    }
    public function getProvinces(){
        $repo = $this->repository->getProvinces();
        $rows = $this->extractListRows($repo);
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || true !== ( $repo['data']->status ?? null ) || empty( $rows ) ) {
            return self::error([], $this->extractErrorMessage($repo, __('Failed to load provinces.', 'kiriminaja-official')));
        }

        return self::success($rows);
    }
    public function getCitiesByProvinceId($provinceId){
        $repo = $this->repository->getCitiesByProvinceId($provinceId);
        $rows = $this->extractListRows($repo);
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || true !== ( $repo['data']->status ?? null ) ) {
            return self::error([], $this->extractErrorMessage($repo, __('Failed to load cities.', 'kiriminaja-official')));
        }

        return self::success($rows);
    }
    /**
     * Revalidate the account on access after at most five minutes.
     *
     * Expired profiles are never a fallback for rejected or failed requests.
     *
     * @return \KiriminAjaOfficial\Utils\ServiceResponse Profile or refresh error.
     */
    public function getProfile(){
        $cachedProfile = get_transient(self::KIRIOF_PROFILE_CACHE_KEY);
        if (false !== $cachedProfile) {
            return self::success($cachedProfile);
        }
        // During an outage, do not make every admin page wait for another failing request.
        if ( false !== get_transient( self::KIRIOF_PROFILE_UNAVAILABLE_CACHE_KEY ) ) {
            return self::error( array(), 'Failed to load profile' );
        }

        $repo = $this->repository->getProfile();
        if ( empty( $repo['status'] ) || ! is_object( $repo['data'] ?? null ) || empty( $repo['data']->status ) ) {
            // Account validity must never fall back to an expired profile.
            $this->invalidateProfileCache();
            $message = $this->extractErrorMessage( $repo, 'Failed to load profile' );
            if ( 'unauthorized' === ( $repo['error_code'] ?? null ) ) {
                return self::error( array(), $message, 400, self::KIRIOF_ACCOUNT_REJECTED );
            }
            set_transient( self::KIRIOF_PROFILE_UNAVAILABLE_CACHE_KEY, 1, MINUTE_IN_SECONDS );
            return self::error( array(), $message );
        }

        $body = $repo['data'];
        $profile = $body->results ?? $body->result ?? $body->data ?? null;
        if ( null === $profile && ( isset( $body->name ) || isset( $body->email ) || isset( $body->metadata ) ) ) {
            $profile = $body;
        }
        if ( empty( $profile ) ) {
            $this->invalidateProfileCache();
            set_transient( self::KIRIOF_PROFILE_UNAVAILABLE_CACHE_KEY, 1, MINUTE_IN_SECONDS );
            return self::error( array(), $this->extractErrorMessage( $repo, 'Failed to load profile' ) );
        }
        set_transient(self::KIRIOF_PROFILE_CACHE_KEY, $profile, self::KIRIOF_PROFILE_CACHE_TTL);

        return self::success($profile);
    }

    private function extractListRows($repo){
        if (empty($repo['data'])) {
            return array();
        }

        $data = $repo['data'];

        if (is_array($data)) {
            return $data;
        }

        $candidates = array(
            $data->result ?? null,
            $data->results ?? null,
            $data->datas ?? null,
            $data->data ?? null,
        );

        foreach ($candidates as $candidate) {
            if (is_array($candidate)) {
                return $candidate;
            }

            if ($candidate instanceof \Traversable) {
                return iterator_to_array($candidate);
            }
        }

        return array();
    }

    private function extractErrorMessage($repo, string $fallback): string {
        if (!isset($repo['data'])) {
            return $fallback;
        }

        $data = $repo['data'];
        if (is_string($data) && '' !== trim($data)) {
            return trim($data);
        }

        if (is_object($data)) {
            $candidates = array(
                $data->text ?? null,
                $data->message ?? null,
                $data->error ?? null,
                $data->errors->message ?? null,
                $data->data->message ?? null,
            );

            foreach ( $candidates as $candidate ) {
                if ( is_string( $candidate ) && '' !== trim( $candidate ) ) {
                    return trim( $candidate );
                }
            }

            if (isset($data->success) && false === $data->success) {
                return $fallback;
            }
        }

        return $fallback;
    }
}
