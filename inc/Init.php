<?php
namespace KiriminAjaOfficial;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/** final : not extandable */
final class Init {
    
    /**
     * store all the classes inside array
     * @return string[]
     */
    public static function get_services(){
        return [
            Base\Enqueue::class,
            Pages\Onboarding::class,
            Pages\Admin::class,
            Services\PluginUpdateNoticeService::class,
            Services\RevampAnnouncementService::class,
            Services\ShipmentLocationService::class,
            Services\OriginAddressMigrationService::class,
            Controllers\ProductController::class,
            Controllers\SettingController::class,
            Controllers\HomeController::class,
            Controllers\ProfileGuardController::class,
            Controllers\WarehouseController::class,
            Controllers\GoogleMapsSettingsController::class,
            Controllers\CallbackController::class,
            Controllers\GeneralAjaxController::class,
            Controllers\ShippingProcessController::class,
            Controllers\TransactionProcessController::class,
            Controllers\ShippingDiscountCouponController::class,
            Services\CheckoutShippingSelectionGuard::class,
            Services\CheckoutPhoneValidation::class,
            Services\ClassicDistrictAddressSync::class,
            Services\ClassicPinDraftService::class,
            Services\ClassicCheckoutRecipientSync::class,
            Services\ClassicInstantRateRefresh::class,
            Services\InstantCheckoutStatusService::class,
            Services\TransactionPhoneIssueCache::class,
            Controllers\CheckoutController::class,
            Controllers\AccountAddressController::class,
            Blocks\BuyerCheckoutRegistration::class,
            Controllers\TrackingFrontPageController::class,
            Controllers\EditOrderController::class,
            Controllers\CodAdjustmentController::class,
            Controllers\InstantDeliveryController::class,
            Controllers\InstantCheckoutController::class,
            Controllers\AccountShippingDestinationController::class,
            Services\CustomerShippingDestinationService::class,
            Services\CustomerDestinationPrivacyService::class,
            Services\InstantCheckoutDiagnosticsService::class,
            Services\InstantShippingZoneProvisioningService::class,
        ];
    }
    /**
     * loop through the classes, initialize and call register if exist
     * @return void
     */
    public static function register_services(){
        $migrated = ( new Migration\SetupMigration() )->maybeRun();

        // Checkout seeds and repairs a missing default when it reads one, so buyer
        // requests skip this maintenance and its unconditional UPDATE.
        if ( $migrated || self::should_seed_default_location() ) {
            ( new Services\ShipmentLocationService() )->seedDefaultFromGlobalOrigin();
        }
        foreach (self::get_services() as $class){
            $service = self::instantiate($class);
            if (method_exists($service,'register')){
                $service->register();
            }
            
        }
    }

    /**
     * Whether this request maintains the default location.
     *
     * Cron is included because the origin address worker records completion when
     * it finds no location, so the default must be seeded before it runs.
     */
    private static function should_seed_default_location(): bool {
        return wp_doing_cron()
            || ( defined( 'WP_CLI' ) && WP_CLI )
            || ( is_admin() && ! wp_doing_ajax() );
    }

    /**
     * return new instance
     * @param $class
     * @return mixed
     */
    private static function instantiate($class ){
        // Stateful services must never fall through to the zero-argument factory.
        if ( Services\InstantShipmentState::class === $class ) {
            return new Services\InstantShipmentState( new Repositories\TransactionRepository() );
        }
        if ( Services\InstantCheckoutDiagnosticsService::class === $class ) {
            return new Services\InstantCheckoutDiagnosticsService();
        }
        if ( Controllers\InstantCheckoutController::class === $class ) {
            return new Controllers\InstantCheckoutController(
                new Repositories\SettingRepository(),
                new Repositories\TransactionRepository()
            );
        }
        $checkout_service_factory = kiriof_checkout_service_factory();

        if ( Controllers\AccountShippingDestinationController::class === $class ) {
            return new $class( new Services\CustomerShippingDestinationService(), $checkout_service_factory );
        }


        if ( Controllers\GeneralAjaxController::class === $class ) {
            return new $class( $checkout_service_factory );
        }

        if ( Controllers\CallbackController::class === $class ) {
            $setting_repository = new Repositories\SettingRepository();
            $api_key            = $setting_repository->getSettingByKey( 'api_key' );

            return new $class(
                new Services\CallbackHandlerService(
                    new Repositories\TransactionRepository(),
                    new Repositories\PaymentRepository(),
                    (string) ( $api_key->value ?? '' )
                )
            );
        }

        if ( Controllers\EditOrderController::class === $class ) {
            return new $class(
                new Repositories\TransactionRepository(),
                new Repositories\SettingRepository(),
                new Repositories\KiriminajaApiRepository()
            );
        }

        if ( Pages\Admin::class === $class ) {
            return new $class(
                new Repositories\ProductVolumetricReadinessRepository(),
                new Repositories\TrackingPageRepository(),
                new Repositories\SettingRepository(),
                new Services\WooCommerceShippingMethodRegistrationService()
            );
        }

        if ( Controllers\SettingController::class === $class ) {
            return new $class(
                new Repositories\TrackingPageRepository(),
                new Repositories\SettingRepository()
            );
        }

        if ( Controllers\ShippingProcessController::class === $class ) {
            $transaction_repository = new Repositories\TransactionRepository();
            $api_repository         = new Repositories\KiriminajaApiRepository();

            return new $class(
                $transaction_repository,
                new Services\ShippingProcessServices\GetShippingProcessPayment(
                    $api_repository,
                    new Repositories\PaymentRepository(),
                    $transaction_repository
                ),
                $transaction_repository,
                $api_repository,
                new Services\TransactionProcessServices\GetRequestPickupScheduleService(
                    $api_repository,
                    $transaction_repository
                ),
                $checkout_service_factory
            );
        }

        if ( Controllers\CheckoutController::class === $class ) {
            return new $class(
                new Repositories\SettingRepository(),
                new Repositories\TransactionRepository(),
                new Repositories\WpPostMetaRepository(),
                $checkout_service_factory
            );
        }

        if ( Controllers\TransactionProcessController::class === $class ) {
            $transaction_repository = new Repositories\TransactionRepository();
            $setting_repository     = new Repositories\SettingRepository();
            $api_repository         = new Repositories\KiriminajaApiRepository();

            return new $class(
                $transaction_repository,
                new Infrastructure\WordPressDatabaseTransactionManager(),
                new Services\TransactionProcessServices\SendRequestPickupTransactionService(
                    $transaction_repository,
                    new Repositories\PaymentRepository(),
                    $setting_repository,
                    $api_repository,
                    new Services\ShipmentLocationService(),
                    new Services\SettingService( $setting_repository, $api_repository ),
                    new Services\KiriminajaApiService( $api_repository ),
                    new Services\TransactionProcessServices\RecipientDataResolver()
                ),
                new Services\TransactionProcessServices\CancelTransactionService(
                    $transaction_repository,
                    $api_repository
                ),
                new Services\TransactionProcessServices\GetRequestPickupScheduleService(
                    $api_repository,
                    $transaction_repository
                ),
                $checkout_service_factory
            );
        }

        if ( Controllers\InstantDeliveryController::class === $class ) {
            $transaction_repository = new Repositories\TransactionRepository();
            $instant_api_repository = new Repositories\InstantDeliveryApiRepository();
            $instant_shipment_state = new Services\InstantShipmentState( $transaction_repository );

            return new $class(
                new Services\InstantDispatchService(
                    $transaction_repository,
                    $instant_api_repository,
                    new Services\InstantShipmentContext()
                ),
                new Services\InstantLabelService( $transaction_repository ),
                new Services\InstantOperationsService(
                    $transaction_repository,
                    $instant_api_repository,
                    $instant_shipment_state
                )
            );
        }

        if ( Controllers\CodAdjustmentController::class === $class ) {
            return new $class(
                new Repositories\TransactionRepository(),
                new Repositories\CodFeeApiRepository(),
                new Repositories\KiriminajaApiRepository()
            );
        }

        return new $class();
    }
}
