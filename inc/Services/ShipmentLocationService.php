<?php

namespace KiriminAjaOfficial\Services;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use KiriminAjaOfficial\Repositories\ShipmentLocationRepository;
use KiriminAjaOfficial\Repositories\SettingRepository;

/**
 * ShipmentLocationService
 *
 * Business logic for the "Shipment Locations" address book:
 *  - CRUD pass-through to the repository
 *  - Seeding/migration of the default location from the legacy global origin
 *  - Resolving the effective origin for a seller-selected pickup location,
 *    falling back to the active default location
 *  - Mapping a location row to the origin array shape the pricing and
 *    transaction services already understand.
 */
class ShipmentLocationService
{
    /**
     * @var ShipmentLocationRepository
     */
    private $repository;
    private readonly SettingRepository $setting_repository;

    /**
     * In-request cache of resolved default location.
     *
     * @var object|null|false
     */
    private $defaultCache = null;

    public function __construct(
        ?ShipmentLocationRepository $repository = null,
        ?SettingRepository $setting_repository = null
    )
    {
        $this->repository         = $repository ?? new ShipmentLocationRepository();
        $this->setting_repository = $setting_repository ?? new SettingRepository();
    }

    /**
     * @return ShipmentLocationRepository
     */
    public function repository()
    {
        return $this->repository;
    }

    /**
     * Whether at least one shipment location row exists.
     *
     * @return bool
     */
    public function hasLocations()
    {
        return $this->repository->count() > 0;
    }

    /**
     * Seed the default shipment location from the legacy global origin
     * settings when no locations exist yet. Idempotent.
     *
     * @return int|false Location ID on success, false otherwise.
     */
    public function seedDefaultFromGlobalOrigin()
    {
        if ($this->hasLocations()) {
            $this->repository->ensureDefaultExists();
            return false;
        }

        $settings = $this->setting_repository->getSettingByArray(array(
            'origin_name',
            'origin_phone',
            'origin_address',
            'origin_sub_district_id',
            'origin_sub_district_name',
            'origin_zip_code',
            'origin_latitude',
            'origin_longitude',
        ));

        $origin = array();
        if (is_array($settings)) {
            foreach ($settings as $setting) {
                $origin[$setting->key] = $setting->value;
            }
        }

        // Only seed when the merchant has actually configured an origin.
        $hasOrigin = !empty($origin['origin_address'])
            || !empty($origin['origin_sub_district_id'])
            || !empty($origin['origin_zip_code']);

        // Fall back to the native WooCommerce Store Address values so the
        // default location is always populated from the existing store data.
        if (!$hasOrigin) {
            $origin['origin_address']  = (string) get_option( 'woocommerce_store_address', '' );
            $origin['origin_zip_code'] = (string) get_option( 'woocommerce_store_postcode', '' );
            $hasOrigin                 = '' !== $origin['origin_address'] || '' !== $origin['origin_zip_code'];
        }

        // Always backfill the remaining native Store Address fields so the
        // seeded default location mirrors the full WooCommerce store address.
        $origin['origin_address_2'] = (string) get_option( 'woocommerce_store_address_2', '' );
        $origin['origin_city']      = (string) get_option( 'woocommerce_store_city', '' );
        $origin['origin_country']   = (string) get_option( 'woocommerce_default_country', '' );

        if (!$hasOrigin) {
            return false;
        }

        $seed_country_state = isset($origin['origin_country']) ? $origin['origin_country'] : '';
        $seed_country       = $seed_country_state;
        $seed_state         = '';
        if (false !== strpos($seed_country_state, ':')) {
            list($seed_country, $seed_state) = explode(':', $seed_country_state, 2);
        }

        return $this->repository->insert(array(
            'name'            => !empty($origin['origin_name']) ? $origin['origin_name'] : __('Default Location', 'kiriminaja-official'),
            'phone'           => isset($origin['origin_phone']) ? $origin['origin_phone'] : '',
            'address'         => isset($origin['origin_address']) ? $origin['origin_address'] : '',
            'sub_district_id' => isset($origin['origin_sub_district_id']) ? (int) $origin['origin_sub_district_id'] : 0,
            'sub_district_name' => isset($origin['origin_sub_district_name']) ? (string) $origin['origin_sub_district_name'] : '',
            'zip_code'        => isset($origin['origin_zip_code']) ? $origin['origin_zip_code'] : '',
            'address_2'       => isset($origin['origin_address_2']) ? $origin['origin_address_2'] : '',
            'city'            => isset($origin['origin_city']) ? $origin['origin_city'] : '',
            'country'         => $seed_country,
            'state'           => $seed_state,
            'latitude'        => isset($origin['origin_latitude']) ? $origin['origin_latitude'] : '',
            'longitude'       => isset($origin['origin_longitude']) ? $origin['origin_longitude'] : '',
            'is_default'      => 1,
            'is_active'       => 1,
        ));
    }

    /**
     * Get the default location, seeding from the global origin if needed.
     *
     * @return object|null
     */
    public function getDefaultLocation()
    {
        if (null !== $this->defaultCache) {
            return $this->defaultCache ?: null;
        }

        // Healthy checkout reads must not issue the default-repair UPDATE.
        $default = $this->repository->getDefault();
        if ( ! $default ) {
            if ( ! $this->repository->ensureDefaultExists() ) {
                $this->defaultCache = false;
                return null;
            }
            $default = $this->repository->getDefault();
        }
        if (!$default) {
            $this->seedDefaultFromGlobalOrigin();
            $default = $this->repository->getDefault();
        }

        $this->defaultCache = $default ? $default : false;
        return $default ? $default : null;
    }

    /**
     * Get a location row by ID, falling back to the default when missing,
     * inactive, or when no ID is provided.
     *
     * @param int $locationId
     * @return object|null
     */
    public function getLocationOrDefault($locationId)
    {
        $locationId = (int) $locationId;
        if ($locationId > 0) {
            $location = $this->repository->getById($locationId);
            if ($location && (int) $location->is_active === 1) {
                return $location;
            }
        }
        return $this->getDefaultLocation();
    }

    /**
     * Resolve the origin array for a seller-selected pickup location.
     *
     * @param int $locationId Selected location ID (0 = default).
     * @return array Origin array in the shape pricing/transaction services expect.
     */
    public function originForLocation($locationId)
    {
        return $this->locationToOrigin($this->getLocationOrDefault($locationId));
    }

    /**
     * Map a location row to the origin array shape used by pricing/transaction
     * services. Returns an empty array when the location is invalid.
     *
     * @param object|null $location
     * @return array
     */
    public function locationToOrigin($location)
    {
        if (!$location || !is_object($location)) {
            return array();
        }

        return array(
            'id'                     => (int) $location->id,
            'location_id'            => (int) $location->id,
            'location_name'          => (string) $location->name,
            'origin_name'            => (string) $location->name,
            'origin_phone'           => (string) $location->phone,
            'origin_address'         => (string) $location->address,
            'origin_address_2'       => (string) ( $location->address_2 ?? '' ),
            'origin_sub_district'    => (string) ( $location->sub_district_name ?? '' ),
            'origin_city'            => (string) ( $location->city ?? '' ),
            'origin_state'           => (string) ( $location->state ?? '' ),
            'origin_country'         => (string) ( $location->country ?? '' ),
            'origin_sub_district_id' => (int) $location->sub_district_id,
            'origin_zip_code'        => (string) $location->zip_code,
            'origin_latitude'        => (string) $location->latitude,
            'origin_longitude'       => (string) $location->longitude,
        );
    }

    /**
     * Build a compact human-readable address for a shipment location.
     *
     * @param object|array|null $location Location row or origin snapshot.
     * @return string
     */
    public function formatAddress($location)
    {
        $data = is_object($location) ? get_object_vars($location) : (array) $location;
        $lines = array_filter(array(
            trim((string) ($data['address'] ?? $data['origin_address'] ?? '')),
            trim((string) ($data['address_2'] ?? $data['origin_address_2'] ?? '')),
            implode(', ', array_filter(array(
                trim((string) ($data['sub_district_name'] ?? $data['origin_sub_district'] ?? '')),
                trim((string) ($data['city'] ?? $data['origin_city'] ?? '')),
                trim((string) ($data['state'] ?? $data['origin_state'] ?? '')),
                trim((string) ($data['zip_code'] ?? $data['origin_zip_code'] ?? '')),
            ))),
        ));

        return implode(' · ', $lines);
    }

    /** Whether a location has everything pricing and pickup need. */
    public static function isValid(array $data): bool
    {
        $latitude  = isset($data['latitude']) && is_numeric($data['latitude']) ? (float) $data['latitude'] : null;
        $longitude = isset($data['longitude']) && is_numeric($data['longitude']) ? (float) $data['longitude'] : null;
        $name      = trim((string) ($data['name'] ?? ''));
        $length    = function_exists('mb_strlen') ? mb_strlen($name) : strlen($name);

        return 3 <= $length
            && 40 >= $length
            && '' !== trim((string) ($data['phone'] ?? ''))
            && '' !== trim((string) ($data['address'] ?? ''))
            && 0 < (int) ($data['sub_district_id'] ?? 0)
            && '' !== trim((string) ($data['zip_code'] ?? ''))
            && null !== $latitude
            && -90 <= $latitude
            && 90 >= $latitude
            && null !== $longitude
            && -180 <= $longitude
            && 180 >= $longitude;
    }

    /**
     * Create (ID 0) or update one location.
     *
     * @param int   $id   Location ID.
     * @param array $data Sanitized column values.
     */
    public function save(int $id, array $data): bool
    {
        // An unreadable number becomes empty and fails validation below.
        $data['phone'] = PhoneNumberNormalizer::to_e164((string) ($data['phone'] ?? ''));

        if (0 < $id) {
            $existing = $this->repository->getById($id);
            if (! $existing) {
                return false;
            }
            // The default origin can never be switched off.
            if (1 === (int) $existing->is_default) {
                $data['is_active']  = 1;
                $data['is_default'] = 1;
            }
            if (! self::isValid($data) || ! $this->repository->update($id, $data)) {
                return false;
            }
        } elseif (! $this->repository->canCreateCustomLocation() || ! self::isValid($data) || false === $this->repository->insert($data)) {
            return false;
        }

        return $this->syncDefaultOrigin();
    }

    /** Switch one location on or off; the default origin always stays on. */
    public function setActive(int $id, bool $active): bool
    {
        $location = $this->repository->getById($id);

        return $location
            && 1 !== (int) $location->is_default
            && $this->repository->update($id, array('is_active' => $active ? 1 : 0));
    }

    public function remove(int $id): bool
    {
        return $this->repository->delete($id) && $this->syncDefaultOrigin();
    }

    public function makeDefault(int $id): bool
    {
        return $this->repository->getById($id) && $this->repository->setDefault($id) && $this->syncDefaultOrigin();
    }

    /** Rows and limits for the admin warehouse page. */
    public function adminData(): array
    {
        $locations = array();
        $custom    = 0;
        foreach ($this->repository->getAll() as $row) {
            $custom += empty($row->is_default) ? 1 : 0;
            $locations[] = array(
                'id'                => (int) $row->id,
                'name'              => (string) $row->name,
                'phone'             => (string) $row->phone,
                'address'           => (string) $row->address,
                'address_2'         => (string) ($row->address_2 ?? ''),
                'city'              => (string) ($row->city ?? ''),
                'country'           => (string) ($row->country ?? ''),
                'state'             => (string) ($row->state ?? ''),
                'sub_district_id'   => (int) $row->sub_district_id,
                'sub_district_name' => (string) ($row->sub_district_name ?? ''),
                'zip_code'          => (string) $row->zip_code,
                'latitude'          => (string) $row->latitude,
                'longitude'         => (string) $row->longitude,
                'is_default'        => 1 === (int) $row->is_default,
                'is_active'         => 1 === (int) $row->is_active,
            );
        }

        return array(
            'locations'   => $locations,
            'customCount' => $custom,
            'customLimit' => defined('KIRIOF_MAX_CUSTOM_SHIPMENT_LOCATIONS') ? max(0, (int) KIRIOF_MAX_CUSTOM_SHIPMENT_LOCATIONS) : 5,
        );
    }

    /** Keep the WooCommerce store address and legacy origin settings on the default location. */
    private function syncDefaultOrigin(): bool
    {
        $this->defaultCache = null;
        if (! $this->repository->ensureDefaultExists()) {
            return false;
        }

        $default = $this->repository->getDefault();
        if (! $default) {
            return true;
        }

        $payload = array(
            'origin_name'              => (string) $default->name,
            'origin_phone'             => (string) $default->phone,
            'origin_address'           => (string) $default->address,
            'origin_zip_code'          => (string) $default->zip_code,
            'origin_sub_district_id'   => (string) $default->sub_district_id,
            'origin_sub_district_name' => (string) $default->sub_district_name,
            'origin_latitude'          => (string) $default->latitude,
            'origin_longitude'         => (string) $default->longitude,
        );

        update_option('kiriof_wc_origin_name', $payload['origin_name']);
        update_option('kiriof_wc_origin_phone', $payload['origin_phone']);
        update_option('kiriof_wc_origin_area', $payload['origin_sub_district_id']);
        update_option('woocommerce_store_address', $payload['origin_address']);
        update_option('woocommerce_store_postcode', $payload['origin_zip_code']);
        update_option('woocommerce_store_address_2', (string) $default->address_2);
        update_option('woocommerce_store_city', (string) $default->city);
        update_option('woocommerce_default_country', (string) $default->country . ('' !== (string) $default->state ? ':' . (string) $default->state : ''));

        $this->setting_repository->storeOriginMirrorData($payload);

        return true;
    }
}
