<?php
namespace KiriminAjaOfficial\Services\TransactionProcessServices;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use KiriminAjaOfficial\Base\BaseService;
use KiriminAjaOfficial\Repositories\KiriminajaApiRepository;
use KiriminAjaOfficial\Repositories\PaymentRepository;
use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Repositories\TransactionRepository;
use KiriminAjaOfficial\Services\KiriminajaApiService;
use KiriminAjaOfficial\Services\PackageTypeService;
use KiriminAjaOfficial\Services\SettingService;
use KiriminAjaOfficial\Services\ShipmentLocationService;
use KiriminAjaOfficial\Services\TransactionDeliveryType;
use KiriminAjaOfficial\Services\CheckoutPhoneValidation;
use KiriminAjaOfficial\Services\TransactionPhoneIssue;
use KiriminAjaOfficial\Enums\DeliveryType;
use KiriminAjaOfficial\Enums\ShipmentStatus;
require_once dirname( __DIR__ ) . '/PhoneNumberNormalizer.php';

class SendRequestPickupTransactionService extends BaseService
{
    public array $orderIds = [];
    public string $schedule = '';
    public string $paymentMethod = '';
    public string $pin = '';
    private $originDataCache = null;
    private $helperCache = null;
    private readonly TransactionRepository $transactionRepository;
    private readonly PaymentRepository $paymentRepository;
    private readonly SettingRepository $settingRepository;
    private readonly KiriminajaApiRepository $apiRepository;
    private readonly ShipmentLocationService $shipmentLocationService;
    private readonly SettingService $settingService;
    private readonly KiriminajaApiService $apiService;
    private readonly RecipientDataResolver $recipientDataResolver;

    public function __construct(
        TransactionRepository $transactionRepository,
        PaymentRepository $paymentRepository,
        SettingRepository $settingRepository,
        KiriminajaApiRepository $apiRepository,
        ShipmentLocationService $shipmentLocationService,
        SettingService $settingService,
        KiriminajaApiService $apiService,
        RecipientDataResolver $recipientDataResolver
    ) {
        $this->transactionRepository   = $transactionRepository;
        $this->paymentRepository       = $paymentRepository;
        $this->settingRepository       = $settingRepository;
        $this->apiRepository           = $apiRepository;
        $this->shipmentLocationService = $shipmentLocationService;
        $this->settingService          = $settingService;
        $this->apiService              = $apiService;
        $this->recipientDataResolver   = $recipientDataResolver;
    }
    public function orderIds($orderIds)
    {
        $this->orderIds = $orderIds;
        return $this;
    }
    public function schedule($schedule)
    {
        $this->schedule = $schedule;
        return $this;
    }
    public function paymentMethod($paymentMethod)
    {
        $this->paymentMethod = $paymentMethod;
        return $this;
    }
    public function pin($pin)
    {
        $this->pin = $pin;
        return $this;
    }

    private function helper()
    {
        if ($this->helperCache === null) {
            $this->helperCache = kiriof_helper();
        }
        return $this->helperCache;
    }

    private function isTopPaymentMethod(): bool
    {
        $isTop = $this->settingService->isTopPaymentMethod();

        try {
            $profile = $this->apiService->getProfile();
            $profilePaymentMethod = strtoupper((string) ($profile->data->metadata->payment_method ?? ''));
            if ($profilePaymentMethod !== '') {
                $isTop = $profilePaymentMethod === 'TOP';
            }
        } catch (\Throwable $th) {
            kiriof_log('warning', 'Unable to refresh merchant payment method before request pickup.', [
                'exception_class' => get_class($th),
            ], 'kiriminaja_request_pickup');
        }

        return $isTop;
    }

    private function sanitizeApiName($value)
    {
        $decodedValue = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return preg_replace('/[^a-zA-Z\d\s]/', '', $decodedValue);
    }

    private function buildDestinationData($shippingInfo, $order, $transaction): array
    {
        $recipient = $this->recipientDataResolver->resolve($order, $shippingInfo, $transaction);
        $destinationName = trim($recipient['first_name'] . ' ' . $recipient['last_name']);
        $destinationAddressParts = array_filter([
            trim($recipient['address_1'] . ' ' . $recipient['address_2']),
            $transaction->destination_sub_district ?? '',
            $recipient['city'],
            $recipient['state'],
            $recipient['country'],
        ]);

        return [
            'name' => $this->sanitizeApiName($destinationName),
            'phone' => $recipient['phone'],
            'address' => implode(', ', $destinationAddressParts),
            'zipcode' => $recipient['postcode'],
            'summary' => [
                'name_present' => '' !== $destinationName,
                'phone_present' => '' !== $recipient['phone'],
                'address_present' => !empty($destinationAddressParts),
                'zipcode_present' => '' !== $recipient['postcode'],
            ],
        ];
    }

    private function appendPickupDiscountFields(array $payload, $transaction)
    {
        $discountAmount = (float) ($transaction->discount_amount ?? 0);
        $shippingCost = (float) ($transaction->shipping_cost ?? 0);
        $discountPercentage = $transaction->discount_percentage ?? null;

        // discount_amount is the KiriminAja shipping discount returned by the
        // latest validated rate. Do not infer it from a stale Woo shipping line.
        $discountFields = [
            'discount_amount',
            'woocommerce_discount_amount',
        ];

        foreach ($discountFields as $field) {
            $value = $transaction->$field ?? null;

            if ($value !== null && (float) $value > 0) {
                $payload[$field] = (int) round((float) $value);
            }
        }

        if ($discountAmount > 0) {
            if ($discountPercentage !== null && (float) $discountPercentage > 0) {
                $payload['discount_percentage'] = (float) $discountPercentage;
            } elseif ($shippingCost > 0) {
                $payload['discount_percentage'] = round(($discountAmount / $shippingCost) * 100, 2);
            } else {
                $payload['discount_percentage'] = 0.0;
            }
        }

        $description = trim((string) ($transaction->woocommerce_discount_description ?? ''));
        if ($description !== '') {
            $payload['woocommerce_discount_description'] = $description;
        }

        return $payload;
    }

    private function hasNonCodPackage(array $packages): bool
    {
        foreach ($packages as $package) {
            if (!$this->isCodPackage($package)) {
                return true;
            }
        }

        return false;
    }

    private function validatePickupSchedule(): ?string
    {
        try {
            // Express schedules are WIB wall-clock values, not WordPress/site time.
            $timezone = new \DateTimeZone( 'Asia/Jakarta' );
            $schedule = \DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $this->schedule, $timezone );
            $errors = \DateTimeImmutable::getLastErrors();
            if ( ! $schedule || $schedule->format( 'Y-m-d H:i:s' ) !== $this->schedule || ( is_array( $errors ) && ( $errors['warning_count'] > 0 || $errors['error_count'] > 0 ) ) ) {
                return __( 'Please choose a valid pickup date and time.', 'kiriminaja-official' );
            }

            $now = new \DateTimeImmutable( 'now', $timezone );
            $earliest = $now->modify( '+1 hour' );
            $latest = $now->modify( '+7 days' );
            $hour = (int) $schedule->format( 'G' );
            $minute = (int) $schedule->format( 'i' );

            if ( $schedule < $earliest ) {
                return __( 'Pickup must be scheduled at least one hour from now.', 'kiriminaja-official' );
            }
            if ( $schedule > $latest ) {
                return __( 'Pickup must be scheduled within the next seven days.', 'kiriminaja-official' );
            }
            if ( $minute !== 0 || '00' !== $schedule->format( 's' ) || $hour < 8 || $hour > 21 ) {
                return __( 'Please choose one of the available pickup time slots.', 'kiriminaja-official' );
            }
        } catch ( \Throwable $throwable ) {
            return __( 'Please choose a valid pickup date and time.', 'kiriminaja-official' );
        }

        return null;
    }

    private function isCodPackage(array $package): bool
    {
        return !empty($package['is_cod']) || (float) ($package['cod'] ?? 0) > 0;
    }

    private function hasAwbInTransactions($transactions): bool
    {
        foreach ((array) $transactions as $transaction) {
            if (trim((string) ($transaction->awb ?? '')) !== '') {
                return true;
            }
        }

        return false;
    }

    public function call()
    {
        if (empty($this->orderIds)) {
            return self::error([], 'There is no id');
        }
        $preflight_error = $this->expressPreflight();
        if ( null !== $preflight_error ) {
            return $preflight_error;
        }
        if (empty($this->schedule)) {
            return self::error([], 'Schedule is required');
        }
        $scheduleError = $this->validatePickupSchedule();
        if ( $scheduleError !== null ) {
            return self::error( [], $scheduleError );
        }
        
        $getOriginData = $this->getOriginData();
        if (empty($getOriginData)) {
            return self::error([], __('Selected transactions use different shipment origins. Request pickup separately for each origin.', 'kiriminaja-official'));
        }
        $getPackageData = $this->getPackagesData();
        
        if (empty($getPackageData)) {
            return self::error([], 'No valid packages found');
        }
        $hasNonCodPackage = $this->hasNonCodPackage($getPackageData);
        $isTopPaymentMethod = $this->isTopPaymentMethod();
        $apiPackages = array_map(
            static function ($package) {
                if (isset($package['destination_summary'])) {
                    unset($package['destination_summary']);
                }
                if (isset($package['is_cod'])) {
                    unset($package['is_cod']);
                }

                return $package;
            },
            $getPackageData
        );
        
        $payload = [
            "address"       => $getOriginData['origin_address'] ?? '',
            "phone"         => \KiriminAjaOfficial\Services\PhoneNumberNormalizer::to_local( $getOriginData['origin_phone'] ?? '' ),
            "kelurahan_id"  => (int) ($getOriginData['origin_sub_district_id'] ?? 0),
            "packages"      => $apiPackages,
            "name"          => $this->sanitizeApiName($getOriginData['origin_name'] ?? ''),
            "zipcode"       => $getOriginData['origin_zip_code'] ?? '',
            "schedule"      => $this->schedule,
            "platform_name" => 'wordpress',
            "dropoff"        => false,
        ];
        /** 
         * Lion dan Pos Indonesia 
         * Set Lat dan Long
         **/
        $firstService = $getPackageData[0]['service'] ?? '';
        if (in_array($firstService, ['lion', 'posindonesia'], true)) {
            $payload['latitude'] = (float) ($getOriginData['origin_latitude'] ?? 0);
            $payload['longitude'] = (float) ($getOriginData['origin_longitude'] ?? 0);
        }

        $isKaCreditEnabled = KIRIOF_ENABLE_KA_CREDIT;
        if (!$isKaCreditEnabled && $this->paymentMethod === 'credit') {
            return self::error([], __('KA Credit is temporarily unavailable.', 'kiriminaja-official'));
        }
        if (!$isTopPaymentMethod && !empty($this->paymentMethod)) {
            $payload['payment_method'] = $this->paymentMethod;
        }
        if (!$isTopPaymentMethod && $this->paymentMethod === 'credit' && 1 !== preg_match('/\A[0-9]{6}\z/', $this->pin)) {
            return self::error([], __('A six-digit KA Credit PIN is required.', 'kiriminaja-official'));
        }
        if (!$isTopPaymentMethod && $isKaCreditEnabled && $this->paymentMethod === 'credit' && !empty($this->pin)) {
            $payload['pin'] = $this->pin;
        }

        // Package/profile lookups can take time; never send a now-expired slot.
        $scheduleError = $this->validatePickupSchedule();
        if ( null !== $scheduleError ) {
            return self::error( array(), $scheduleError );
        }
        $pickupRequest = $this->apiRepository->sendPickupRequest($payload);
        if (empty($pickupRequest['status']) || empty($pickupRequest['data']->status)) {
            $apiData = $pickupRequest['data'] ?? null;
            $errorResult = $apiData->results ?? null;
            $errorCode = $errorResult->error ?? '';

            $pickupDiagnostics = $this->apiRepository->pickupFailureDiagnostics();
            kiriof_log('warning', 'Request pickup API request failed.', [
                'order_ids' => $this->orderIds,
                'package_count' => count($apiPackages),
                'endpoint' => 'api/mitra/v6.2/request_pickup',
                'request_payload_json' => $this->apiRepository->pickupRequestPayloadJson(),
                'error_code' => in_array($errorCode, ['PIN_INVALID', 'PIN_MAX_ATTEMPT_REACHED', 'BALANCE_NOT_ENOUGH'], true) ? $errorCode : 'UNKNOWN',
                'http_status' => $pickupDiagnostics['http_status'],
                'transport_code' => $pickupDiagnostics['transport_code'],
                'backtrace' => false,
            ], 'kiriminaja_request_pickup');

            if (in_array($errorCode, ['PIN_INVALID', 'PIN_MAX_ATTEMPT_REACHED', 'BALANCE_NOT_ENOUGH'], true)) {
                return self::error(
                    [
                        'error_code'     => $errorCode,
                        'error_metafield' => $errorResult->error_metafield ?? null,
                    ],
                    $apiData->text ?? $errorCode
                );
            }

            return self::error([], $apiData->text ?? $apiData ?? 'Something is wrong');
        }
        $pickupNumber = $pickupRequest['data']->pickup_number ?? '';
        $currentTime = gmdate('Y-m-d H:i:s');
        
        /** Update Package Status to Request Pickup*/
        foreach ($this->orderIds as $orderId) {
            $payload = [
                'changes' => [
                    'status' => ShipmentStatus::RequestPickup->value,
                    'pickup_number' => $pickupNumber,
                    'request_pickup_at' => $currentTime,
                ],
                'condition' => [
                    'order_id' => $orderId
                ]
            ];
            $this->transactionRepository->updateTransactionByCallback($payload);
        }
        $pickupTransactions = $this->transactionRepository->getTransactionByPickupNumber($pickupNumber);
        $hasAwbAfterPickup = $this->hasAwbInTransactions($pickupTransactions);
        /** Create Payment*/
        $paymentMethod = $isTopPaymentMethod ? 'TOP' : $this->paymentMethod;
        if (empty($paymentMethod)) {
            $paymentMethod = $hasNonCodPackage ? 'qris' : 'cod';
        }
        $normalizedPaymentMethod = strtolower((string) $paymentMethod);
        $apiPaymentStatus = strtolower((string) ($pickupRequest['data']->payment_status ?? ''));
        $localPaymentStatus = 'unpaid';
        if ($normalizedPaymentMethod !== 'qris' && $apiPaymentStatus === 'paid') {
            $localPaymentStatus = 'paid';
        }
        if ($normalizedPaymentMethod === 'top') {
            $localPaymentStatus = 'paid';
        }
        if ($normalizedPaymentMethod === 'cod') {
            $localPaymentStatus = 'paid';
        }
        if ($normalizedPaymentMethod === 'qris' && ! $hasAwbAfterPickup && $apiPaymentStatus !== 'paid') {
            $localPaymentStatus = 'unpaid';
        }

        $this->paymentRepository->createPayment([
            'pickup_number'     => $pickupNumber,
            'status'            => $localPaymentStatus,
            'method'            => $paymentMethod,
            'order_amt'         => count($getPackageData),
            'pickup_schedule'   => $this->schedule,
            'created_at'        => $currentTime,
        ]);
        kiriof_log('info', 'Request pickup local payment created.', [
            'pickup_number' => $pickupNumber,
            'payment_method' => $paymentMethod,
            'local_payment_status' => $localPaymentStatus,
            'package_count' => count($getPackageData),
            'backtrace' => false,
        ], 'kiriminaja_request_pickup');

        return self::success([
            'pickup_number'  => $pickupNumber,
            'open_payment'   => $localPaymentStatus !== 'paid' && $hasNonCodPackage && $normalizedPaymentMethod === 'qris',
            'payment_method' => $paymentMethod,
            'payment_status' => $localPaymentStatus,
        ], 'success');
    }
    /** Reject the complete batch before reading origins, calling APIs, or mutating state. */
    public function expressPreflight(): ?object
    {
        $transactions = $this->transactionRepository->getTransactionByOrderIds( $this->orderIds );
        foreach ( (array) $transactions as $transaction ) {
            if ( DeliveryType::Instant === TransactionDeliveryType::of( $transaction ) ) {
                return self::error( array(), __( 'Instant shipment processing is not available yet.', 'kiriminaja-official' ) );
            }
            if ( in_array( strtolower( (string) ( $transaction->status ?? '' ) ), array( 'canceled', 'cancelled' ), true ) ) {
                return self::error( array( 'payment_status' => 'cancelled' ), __( 'This shipment has been cancelled. Refresh the payments page before requesting pickup.', 'kiriminaja-official' ) );
            }
        }
        foreach ( (array) $transactions as $transaction ) {
            $order = wc_get_order( (int) ( $transaction->wp_wc_order_stat_order_id ?? 0 ) );
            if ( $order ) {
                $snapshot = json_decode( (string) ( $transaction->shipping_info ?? '' ) );
                $recipient = $this->recipientDataResolver->resolve( $order, $snapshot, $transaction );
                if ( ! CheckoutPhoneValidation::valid( $recipient['phone'] ) ) {
                    return self::error( array( 'error_code' => 'invalid_recipient_phone' ), TransactionPhoneIssue::message() );
                }
            }
        }

        return null;
    }

    private function getOriginData()
    {
        if ($this->originDataCache !== null) {
            return $this->originDataCache;
        }

        $locationId = 0;
        $originSnapshot = array();
        if (! empty($this->orderIds)) {
            $transactions = $this->transactionRepository->getTransactionByOrderIds($this->orderIds);
            $savedLocationIds = [];
            $savedOrigins = [];
            $defaultLocationId = 0;
            foreach ((array) $transactions as $transaction) {
                $transactionSnapshot = json_decode((string) ($transaction->shipment_location_snapshot ?? ''), true);
                $snapshotLocationId = is_array($transactionSnapshot)
                    ? (int) ($transactionSnapshot['location_id'] ?? $transactionSnapshot['id'] ?? 0)
                    : 0;
                if ($snapshotLocationId > 0) {
                    $effectiveLocationId = $snapshotLocationId;
                } elseif (! empty($transaction->shipment_location_id)) {
                    $effectiveLocationId = (int) $transaction->shipment_location_id;
                } else {
                    if ($defaultLocationId < 1) {
                        $defaultLocation = $this->shipmentLocationService->getDefaultLocation();
                        $defaultLocationId = (int) ($defaultLocation->id ?? 0);
                    }
                    $effectiveLocationId = $defaultLocationId;
                }
                $savedLocationIds[] = $effectiveLocationId;
                if (is_array($transactionSnapshot) && ! empty($transactionSnapshot['origin_sub_district_id'])) {
                    $savedOrigins[$effectiveLocationId] = $transactionSnapshot;
                }
            }
            $savedLocationIds = array_values(array_unique($savedLocationIds));
            if (count($savedLocationIds) > 1) {
                return array();
            }
            $locationId = (int) ($savedLocationIds[0] ?? 0);
            $originSnapshot = is_array($savedOrigins[$locationId] ?? null) ? $savedOrigins[$locationId] : array();
        }

        if (! empty($originSnapshot)) {
            $this->originDataCache = $originSnapshot;
            return $this->originDataCache;
        }

        $location = $this->shipmentLocationService->getLocationOrDefault($locationId);
        if ($location) {
            $this->originDataCache = $this->shipmentLocationService->locationToOrigin($location);
            return $this->originDataCache;
        }

        $repo = $this->settingRepository->getSettingByArray([
            'origin_name',
            'origin_phone',
            'origin_address',
            'origin_sub_district_id',
            'origin_zip_code',
            'origin_latitude',
            'origin_longitude'
        ]);
        $array = [];
        foreach ($repo as $setting) {
            $array[$setting->key] = $setting->value;
        }

        $this->originDataCache = $array;
        return $array;
    }
    private function getPackagesData(){
        $repo = $this->transactionRepository->getTransactionByOrderIds($this->orderIds);
        
        if (empty($repo)) {
            return [];
        }
        
        $helper = $this->helper();
        $homeUrl = get_home_url();
        
        $packages = array_map(function ($transaction) use ($helper, $homeUrl) {
            $shipping_info = json_decode($transaction->shipping_info ?? '{}');
            $order = wc_get_order($transaction->wp_wc_order_stat_order_id);
            
            if (!$order) {
                kiriof_log('warning', 'Request pickup skipped a shipment without a WooCommerce order.', [
                    'order_id' => $transaction->order_id ?? '',
                    'wc_order_id' => (int) ($transaction->wp_wc_order_stat_order_id ?? 0),
                    'backtrace' => false,
                ], 'kiriminaja_request_pickup');
                return null;
            }
            
            $itemNames = [];
            $quantity = 0;
            
            foreach ($order->get_items() as $item) {
                $itemName = $item->get_name();
                $itemNames[] = $itemName;
                $quantity += max( 0, (int) $item->get_quantity() );
                
            }
            $quantity = max( 1, $quantity );
            // Optimize item name generation
            $combinedItemNames = implode(", ", $itemNames);
            if (strlen($combinedItemNames) > 255) {
                $countItemNames = count($itemNames);
                if ($countItemNames > 1 && isset($itemNames[0]) && strlen($itemNames[0]) <= 200) {
                    $combinedItemNames = $itemNames[0] . " dan " . ($countItemNames - 1) . " produk lainnya";
                } else {
                    $combinedItemNames = $countItemNames . " Bundle";
                }
            }
            
            $note = "Order No : " . $transaction->wp_wc_order_stat_order_id . " | " . $homeUrl;
            $note = preg_replace('/[^a-zA-Z\d.\/:,\+\-()\'\"_&;?\s]/', '', $note);
            $destinationData = $this->buildDestinationData($shipping_info, $order, $transaction);
            
            $result = [
                "order_id"                  => $transaction->order_id,
                "destination_name"          => $destinationData['name'],
                "destination_phone"         => $destinationData['phone'],
                "destination_address"       => $destinationData['address'],
                "destination_kelurahan_id"  => (int) ($transaction->destination_sub_district_id ?? 0),
                "destination_zipcode"       => $destinationData['zipcode'],
                "weight"                    => (int) $helper->minAmount($transaction->weight),
                "width"                     => (int) $helper->minAmount($transaction->width),
                "height"                    => (int) $helper->minAmount($transaction->height),
                "length"                    => (int) $helper->minAmount($transaction->length),
                'qty'                       => (int) $quantity,
                "item_value"                => (int) round((float) ($transaction->transaction_value ?? 0)),
                "insurance_amount"          => (int) round((float) ($transaction->insurance_cost ?? 0)),
                "shipping_cost"             => (int) round((float) ($transaction->shipping_cost ?? 0)),
                "service"                   => $transaction->service,
                "service_type"              => $transaction->service_name,
                "item_name"                 => $combinedItemNames,
                "note"                      => $note,
                "package_type_id"           => PackageTypeService::resolveForOrder( $order ),
                "cod" => 0,
                "drop" => false,
                "is_with_insurance" => ( (float) ( $transaction->insurance_cost ?? 0 ) ) > 0,
                "destination_summary" => $destinationData['summary'],
            ];

            $isCodOrder = 'cod' === strtolower((string) $order->get_payment_method());
            if ($isCodOrder) {
                $result['cod'] = (int) round(
                    (float) ($transaction->transaction_value ?? 0) +
                    (float) ($transaction->shipping_cost ?? 0) -
                    (float) ($transaction->discount_amount ?? 0) +
                    (float) ($transaction->insurance_cost ?? 0) +
                    (float) ($transaction->cod_fee ?? 0)
                );
                $result['is_cod'] = true;
            }

            $result = $this->appendPickupDiscountFields($result, $transaction);
            
            return $result;
        }, $repo);

        return array_values(
            array_filter(
                $packages,
                static function ($package) {
                    return is_array($package) && !empty($package);
                }
            )
        );
    }
}
