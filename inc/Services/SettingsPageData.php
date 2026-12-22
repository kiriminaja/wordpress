<?php

namespace KiriminAjaOfficial\Services;

use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Repositories\ShippingDiscountRegionRepository;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Prepares settings page view data outside the template layer.
 */
class SettingsPageData {
	private readonly SettingRepository $setting_repository;
	private readonly ProductVolumetricReadinessService $product_readiness_service;
	private readonly KiriminajaApiService $api_service;
	private readonly ShippingDiscountRegionRepository $region_repository;
	private readonly ShippingDiscountRegionCacheService $region_cache_service;

	public function __construct(
		?SettingRepository $setting_repository = null,
		?ProductVolumetricReadinessService $product_readiness_service = null,
		?KiriminajaApiService $api_service = null,
		?ShippingDiscountRegionRepository $region_repository = null,
		?ShippingDiscountRegionCacheService $region_cache_service = null
	) {
		$this->setting_repository        = $setting_repository ?? new SettingRepository();
		$this->product_readiness_service = $product_readiness_service ?? new ProductVolumetricReadinessService();
		$this->api_service               = $api_service ?? new KiriminajaApiService();
		$this->region_repository         = $region_repository ?? new ShippingDiscountRegionRepository();
		$this->region_cache_service      = $region_cache_service ?? new ShippingDiscountRegionCacheService();
	}

	/**
	 * @param array<string, mixed> $account Prepared account data.
	 * @return array<string, mixed>
	 */
	public function prepareAccountBootstrap( array $account ): array {
		$is_connected = (bool) $account['kiriof_is_connected'];
		$profile      = $account['kiriof_profile'];
		$couriers = array();
		foreach ( $account['kiriof_wl_id_arr'] as $code ) {
			$couriers[] = array(
				'code' => $code,
				'name' => $account['kiriof_wl_map'][ $code ] ?? strtoupper( $code ),
			);
		}

		return array(
			'view'         => 'account',
			'toolbar'      => $this->settingsToolbar( __( 'Account Configuration', 'kiriminaja-official' ) ),
			'connected'    => $is_connected,
			'profileError' => (bool) $account['kiriof_profile_err'],
			'profile'      => $profile ? array(
				'name'          => (string) ( $profile->name ?? '' ),
				'email'         => (string) ( $profile->email ?? '' ),
				'status'        => (string) ( $profile->status ?? '' ),
				'paymentMethod' => (string) ( $profile->metadata->payment_method ?? '' ),
			) : null,
			'couriers'      => $couriers,
			'termsUrl'      => 'https://kiriminaja.com/syarat-ketentuan',
			'privacyUrl'    => 'https://kiriminaja.com/privacy-policy',
			'dashboardUrl'  => 'https://app.kiriminaja.com',
			'i18n'          => array(
				'refresh'              => __( 'Refresh', 'kiriminaja-official' ),
                'credentialsHelp'      => __( 'How to obtain credentials', 'kiriminaja-official' ),
                /* translators: %s: number of enabled couriers. */
                'couriersEnabled'      => __( '%s couriers enabled', 'kiriminaja-official' ),
                'enabledCouriers'      => __( 'Enabled Couriers', 'kiriminaja-official' ),
				'connection'           => __( 'Connection', 'kiriminaja-official' ),
				'setupKey'             => __( 'Setup Key', 'kiriminaja-official' ),
				'setupKeyPlaceholder'  => __( 'Input your setup key for KiriminAja', 'kiriminaja-official' ),
				'connect'              => __( 'Connect', 'kiriminaja-official' ),
				'updateConnection'     => __( 'Update Connection', 'kiriminaja-official' ),
				'linkedAccount'        => __( 'Linked Account', 'kiriminaja-official' ),
				'credentialsTitle'     => __( 'How to Obtain Your KiriminAja Credentials', 'kiriminaja-official' ),
				'privacyTitle'         => __( 'Accept Our Privacy & Policy', 'kiriminaja-official' ),
				'credentialsSteps'     => array(
					__( 'Log in to your KiriminAja dashboard.', 'kiriminaja-official' ),
					__( 'Go to the Settings menu and select App Integrations.', 'kiriminaja-official' ),
					__( 'Click Add Integration and choose WooCommerce.', 'kiriminaja-official' ),
					__( 'Enter your store domain.', 'kiriminaja-official' ),
					__( 'Allow up to two business days for API generation.', 'kiriminaja-official' ),
					__( 'The Setup Key will appear on the App Integrations page.', 'kiriminaja-official' ),
					__( 'Copy and paste the Setup Key into the field.', 'kiriminaja-official' ),
					__( 'Update the connection and continue using KiriminAja.', 'kiriminaja-official' ),
				),
				'connecting'           => __( 'Connecting…', 'kiriminaja-official' ),
				'disconnect'           => __( 'Disconnect', 'kiriminaja-official' ),
				'disconnecting'        => __( 'Disconnecting…', 'kiriminaja-official' ),
				'disconnectConfirm'    => __( 'Disconnect KiriminAja integration?', 'kiriminaja-official' ),
				'accountUnavailable'   => __( 'Unable to load account information. Your integration may be incomplete.', 'kiriminaja-official' ),
				'connectedUnavailable' => __( 'Account is connected, but profile details are unavailable right now.', 'kiriminaja-official' ),
				'enterSetupKey'        => __( 'Please enter a setup key.', 'kiriminaja-official' ),
				'connectionFailed'     => __( 'Connection failed. Please check your setup key.', 'kiriminaja-official' ),
				'disconnectFailed'     => __( 'Disconnect failed.', 'kiriminaja-official' ),
				'agreementPrefix'      => __( 'By clicking Connect, you agree to accept KiriminAja\'s', 'kiriminaja-official' ),
				'terms'                => __( 'terms and conditions', 'kiriminaja-official' ),
				'agreementAnd'         => __( 'and its', 'kiriminaja-official' ),
				'privacy'              => __( 'privacy policy', 'kiriminaja-official' ),
			),
		);
	}

	/**
	 * @param array<int, object> $pages Tracking pages.
	 * @return array<string, mixed>
	 */
	public function prepareTrackingBootstrap( array $pages ): array {
		$serialized_pages = array();
		foreach ( $pages as $page ) {
			$serialized_pages[] = array(
				'id'      => (int) $page->ID,
				'title'   => (string) $page->post_title,
				'url'     => get_permalink( $page->ID ),
				'editUrl' => get_edit_post_link( $page->ID ),
			);
		}

		return array(
			'view'  => 'tracking',
			'toolbar' => $this->settingsToolbar( __( 'Tracking Page', 'kiriminaja-official' ) ),
			'pages' => $serialized_pages,
			'i18n'  => array(
				'guideTitle'       => __( 'How to Add a Tracking Page', 'kiriminaja-official' ),
				'guideSteps'       => array(
					__( 'Go to Pages › Add New in your WordPress admin.', 'kiriminaja-official' ),
					__( 'Give your page a title, e.g. "Track Your Order".', 'kiriminaja-official' ),
					__( 'Add the KiriminAja tracking shortcode to the content editor.', 'kiriminaja-official' ),
					__( 'Publish the page.', 'kiriminaja-official' ),
				),
				'pagesTitle'       => __( 'Pages Using Tracking Shortcode', 'kiriminaja-official' ),
				'emptyTitle'       => __( 'You haven\'t configured any tracking page yet.', 'kiriminaja-official' ),
				'emptyDescription' => __( 'Add the shortcode [kiriminaja-tracking-front-page] to a page to enable order tracking for your customers.', 'kiriminaja-official' ),
				'view'             => __( 'View', 'kiriminaja-official' ),
				'edit'             => __( 'Edit', 'kiriminaja-official' ),
			),
		);
	}

	/**
	 * @return array<string, string>
	 */
	private function settingsToolbar( string $title ): array {
		$logo_url = defined( 'KIRIOF_URL' )
			? KIRIOF_URL . 'assets/admin/img/icon-128x128.png'
			: 'assets/admin/img/icon-128x128.png';

		$toolbar = array(
			'logoUrl'   => $logo_url,
			'rootUrl'   => admin_url( 'admin.php?page=kiriminaja-setting' ),
			'rootLabel' => __( 'Settings', 'kiriminaja-official' ),
			'title'     => $title,
		);
		if ( defined( 'HOUR_IN_SECONDS' ) && class_exists( PluginUpdateNoticeService::class ) ) {
			$toolbar_update = ( new PluginUpdateNoticeService() )->get_toolbar_update();
			if ( $toolbar_update ) {
				$toolbar['update'] = $toolbar_update;
			}
		}
		$toolbar['menu'] = array(
			'label' => __( 'More actions', 'kiriminaja-official' ),
			'items' => array(
				array(
					'label' => __( 'Get Help', 'kiriminaja-official' ),
					'href'  => 'https://help.kiriminaja.com/category/plugin',
				),
				array(
					'label' => __( 'Go to Dashboard', 'kiriminaja-official' ),
					'href'  => 'https://app.kiriminaja.com',
				),
			),
		);

		return RevampAnnouncementService::attach_announcement( $toolbar );
	}

	/**
	 * @return array<string, mixed>
	 */
	public function prepareCouriersBootstrap(): array {
		return array(
			'view' => 'couriers',
			'toolbar' => $this->settingsToolbar( __( 'Courier List', 'kiriminaja-official' ) ),
			'i18n' => array_merge( CourierServiceUiData::translations(), array(
				'enableAll'  => __( 'Enable All', 'kiriminaja-official' ),
				'disableAll' => __( 'Disable All', 'kiriminaja-official' ),
				'loading'    => __( 'Loading couriers…', 'kiriminaja-official' ),
				'noCouriers' => __( 'No couriers are available for this account.', 'kiriminaja-official' ),
				'loadFailed' => __( 'Could not load couriers. Reload this page and try again.', 'kiriminaja-official' ),
				'saveFailed' => __( 'Could not save courier settings.', 'kiriminaja-official' ),
				/* translators: %1$s: enabled couriers, %2$s: total couriers. */
				'count'      => __( '%1$s of %2$s enabled', 'kiriminaja-official' ),
				/* translators: %1$s: enabled services, %2$s: total services. */
				'serviceCount' => __( '%1$s of %2$s enabled', 'kiriminaja-official' ),
				/* translators: %s: courier name. */
				'enableCourier' => __( 'Enable %s services', 'kiriminaja-official' ),
				/* translators: %1$s: service name, %2$s: courier name. */
				'enableService' => __( 'Enable %1$s for %2$s', 'kiriminaja-official' ),
				'allServices' => __( 'All services', 'kiriminaja-official' ),
				'unavailable' => __( 'Unavailable', 'kiriminaja-official' ),
				'retry' => __( 'Retry', 'kiriminaja-official' ),
			) ),
		);
	}

	/** Prepare the warehouse (pickup location) list and its editor. */
	public function prepareWarehouseBootstrap(): array {
		$service = new ShipmentLocationService();
		if ( empty( $service->repository()->getAll() ) ) {
			$service->seedDefaultFromGlobalOrigin();
		}

		return array(
			'view'    => 'warehouse',
			'toolbar' => $this->settingsToolbar( __( 'Warehouses', 'kiriminaja-official' ) ),
			'data'    => $service->adminData(),
			'map'     => InstantDetailMapData::mapConfig(),
			'i18n'    => array(
				'add'               => __( 'Add warehouse', 'kiriminaja-official' ),
				'edit'              => __( 'Edit', 'kiriminaja-official' ),
				'delete'            => __( 'Delete', 'kiriminaja-official' ),
				'setPrimary'        => __( 'Set Primary', 'kiriminaja-official' ),
				'primary'           => __( 'Primary', 'kiriminaja-official' ),
				'active'            => __( 'Active', 'kiriminaja-official' ),
				'empty'             => __( 'No warehouses yet.', 'kiriminaja-official' ),
				/* translators: 1: current custom location count, 2: custom location limit. */
				'usage'             => __( '%1$d of %2$d custom shipment addresses used. The default origin is not counted.', 'kiriminaja-official' ),
				'addTitle'          => __( 'Add warehouse', 'kiriminaja-official' ),
				'editTitle'         => __( 'Edit warehouse', 'kiriminaja-official' ),
				'deleteTitle'       => __( 'Delete warehouse', 'kiriminaja-official' ),
				/* translators: %s: warehouse name. */
				'deleteConfirm'     => __( 'Delete %s? This action cannot be undone.', 'kiriminaja-official' ),
				'save'              => __( 'Save', 'kiriminaja-official' ),
				'cancel'            => __( 'Cancel', 'kiriminaja-official' ),
				'name'              => __( 'Sender Name', 'kiriminaja-official' ),
				'phone'             => __( 'Sender Phone', 'kiriminaja-official' ),
				'address'           => __( 'Address', 'kiriminaja-official' ),
				'address2'          => __( 'Address line 2 (Optional)', 'kiriminaja-official' ),
				'city'              => __( 'City (Optional)', 'kiriminaja-official' ),
				'area'              => __( 'Area', 'kiriminaja-official' ),
				'searchArea'        => __( 'Search for sub-district or area…', 'kiriminaja-official' ),
				'areaLoading'       => __( 'Searching…', 'kiriminaja-official' ),
				'areaEmpty'         => __( 'No results found.', 'kiriminaja-official' ),
				'areaTypeMore'      => __( 'Type at least 3 characters.', 'kiriminaja-official' ),
				'areaFailed'        => __( 'Could not search areas.', 'kiriminaja-official' ),
				'zip'               => __( 'Zip', 'kiriminaja-official' ),
				'pin'               => __( 'Pin Location', 'kiriminaja-official' ),
				'myLocation'        => __( 'My Location', 'kiriminaja-official' ),
				'mapUnavailable'    => __( 'Map unavailable', 'kiriminaja-official' ),
				'locationFailed'    => __( 'Your location is unavailable.', 'kiriminaja-official' ),
				'invalidPhone'      => __( 'Enter a valid Indonesian phone number, for example +6281234567890.', 'kiriminaja-official' ),
				'required'          => __( 'Complete all required fields and place the pin.', 'kiriminaja-official' ),
				'saved'             => __( 'Warehouse saved.', 'kiriminaja-official' ),
				'deleted'           => __( 'Warehouse deleted.', 'kiriminaja-official' ),
				'failed'            => __( 'Something went wrong.', 'kiriminaja-official' ),
			),
		);
	}

	/**
	 * Prepare the serializable contract for the Svelte settings root.
	 *
	 * @param bool                 $connected         Whether the integration is already connected.
	 * @param array<string, mixed> $list_data         Prepared settings-list data.
	 * @param array<string, mixed> $product_readiness Prepared product-readiness data.
	 * @return array<string, mixed>
	 */
	public function prepareRootBootstrap( bool $connected, array $list_data = array(), array $product_readiness = array() ): array {
		$base_url = admin_url( 'admin.php?page=kiriminaja-setting' );
		$bootstrap = array(
			'view'    => 'root',
			'toolbar' => $this->settingsToolbar( __( 'Settings', 'kiriminaja-official' ) ),
			'mode'    => $connected ? 'configured' : 'unconfigured',
			'helpUrl' => 'https://help.kiriminaja.com/article/setup-wordpress',
			'i18n'    => array(
				'setupKey'            => __( 'Setup Key (Secret)', 'kiriminaja-official' ),
				'setupKeyPlaceholder' => __( 'Put your setup key here', 'kiriminaja-official' ),
				'connect'             => __( 'Connect Now', 'kiriminaja-official' ),
				'connecting'          => __( 'Connecting…', 'kiriminaja-official' ),
				'howToConnect'        => __( 'How to Connect', 'kiriminaja-official' ),
				'enterSetupKey'       => __( 'Please enter a setup key.', 'kiriminaja-official' ),
				'connectionFailed'    => __( 'Connection failed. Please check your setup key.', 'kiriminaja-official' ),
				'saveFailed'          => __( 'Save failed.', 'kiriminaja-official' ),
                'internationalInsurance' => __( 'International Insurance', 'kiriminaja-official' ),
                'domesticInsurance' => __( 'Domestic Insurance', 'kiriminaja-official' ),
                'comingSoon' => __( 'Coming Soon', 'kiriminaja-official' ),
                'clearDataOnUninstall' => __( 'Clear Data on Uninstall', 'kiriminaja-official' ),
                'clearDataUnavailable' => __( 'Automatic data cleanup on uninstall is not available yet.', 'kiriminaja-official' ),
			),
		);

		if ( ! $connected ) {
			return $bootstrap;
		}

		if ( empty( $list_data ) ) {
			$list_data = $this->prepareList();
		}
		if ( empty( $product_readiness ) ) {
			$product_readiness = $this->product_readiness_service->getReadiness();
		}
		$product_status = $product_readiness['ready']
			? __( 'All Product Configured', 'kiriminaja-official' )
			: sprintf(
				/* translators: %1$d: configured products, %2$d: total products */
				__( '%1$d / %2$d Need Action', 'kiriminaja-official' ),
				$product_readiness['configured'],
				$product_readiness['total']
			);

		$bootstrap['toggles'] = array(
			'insurance' => 'yes' === $list_data['kiriof_insurance_enabled'],
			'cod'       => 'yes' === $list_data['kiriof_cod_enabled'],
		);
		$bootstrap['productAlert'] = array(
			'title'       => __( 'Product Volumetric Configurations', 'kiriminaja-official' ),
			'description' => __( 'Set weight, length, width, and height for every product and variation.', 'kiriminaja-official' ),
			'href'        => admin_url( 'edit.php?post_type=product' ),
			'status'      => $product_status,
			'tone'        => $product_readiness['ready'] ? 'ready' : 'warning',
		);
		$bootstrap['groups'] = array(
			array(
				'label' => __( 'Configuration', 'kiriminaja-official' ),
				'items' => array(
					$this->settingsRootItem( 'account', __( 'Account Configuration', 'kiriminaja-official' ), __( 'Manage your KiriminAja account connection and profile.', 'kiriminaja-official' ), 'account', $base_url . '&section=account' ),
				),
			),
			array(
				'label' => __( 'Online Store', 'kiriminaja-official' ),
				'items' => array(
					$this->settingsRootItem( 'tracking', __( 'Tracking Page', 'kiriminaja-official' ), __( 'Configure the order tracking page for your customers.', 'kiriminaja-official' ), 'tracking', $base_url . '&section=tracking' ),
				),
			),
			array(
				'label' => __( 'Shipping', 'kiriminaja-official' ),
				'items' => array(
					/* translators: %d: number of enabled couriers. */
					$this->settingsRootItem( 'couriers', __( 'Courier List', 'kiriminaja-official' ), __( 'Choose which couriers are available at checkout.', 'kiriminaja-official' ), 'courier', $base_url . '&section=couriers', sprintf( __( '%d Enabled', 'kiriminaja-official' ), (int) ( $list_data['kiriof_enabled_courier_count'] ?? 0 ) ), (int) ( $list_data['kiriof_enabled_courier_count'] ?? 0 ) > 0 ? 'ready' : 'warning' ),
					$this->settingsRootItem( 'insurance', __( 'Shipping Insurance', 'kiriminaja-official' ), __( 'Require shipping insurance on all orders.', 'kiriminaja-official' ), 'insurance', '', '', '', 'insurance' ),
					$this->settingsRootItem( 'cod', __( 'Cash on Delivery', 'kiriminaja-official' ), __( 'Allow customers to pay when they receive their order.', 'kiriminaja-official' ), 'cod', '', '', '', 'cod' ),
					$this->settingsRootItem( 'locations', __( 'Manage Locations', 'kiriminaja-official' ), __( 'Set your default and additional pickup addresses for accurate shipping rates.', 'kiriminaja-official' ), 'location', admin_url( 'admin.php?page=kiriminaja-setting&section=warehouse' ), ! empty( $list_data['kiriof_default_address_ready'] ) ? __( 'Default address ready', 'kiriminaja-official' ) : __( 'Add default address', 'kiriminaja-official' ), ! empty( $list_data['kiriof_default_address_ready'] ) ? 'ready' : 'warning' ),
				),
			),
			array(
				'label' => __( 'Others', 'kiriminaja-official' ),
				'items' => array(
					$this->settingsRootItem( 'technical', __( 'Technical', 'kiriminaja-official' ), __( 'Manage cache and download KiriminAja plugin-only diagnostic logs.', 'kiriminaja-official' ), 'technical', $base_url . '&section=technical' ),
				),
			),
		);

		return $bootstrap;
	}

	/**
	 * @return array<string, mixed>
	 */
	/**
	 * @param array<string, mixed> $technical Prepared technical diagnostics.
	 * @return array<string, mixed>
	 */
	public function prepareTechnicalBootstrap( array $technical ): array {
		return array(
			'view'           => 'technical',
			'toolbar'        => $this->settingsToolbar( __( 'Technical', 'kiriminaja-official' ) ),
			'downloadLogUrl' => $technical['downloadLogUrl'],
			'googleMaps'     => array_merge( ( new GoogleMapsSettings() )->settingsSummary(), array(
				'nonce' => wp_create_nonce( GoogleMapsSettings::NONCE_ACTION ),
				'browserCheckUrl' => add_query_arg( '_wpnonce', wp_create_nonce( GoogleMapsSettings::NONCE_ACTION ), add_query_arg( 'kiriof_google_maps_browser_check', '1', home_url( '/' ) ) ),
				'i18n'  => array(
					'title'       => __( 'Google Maps', 'kiriminaja-official' ),
					'guidance'    => __( 'Enable the Maps JavaScript API and billing in Google Cloud. Restrict this browser key to your website HTTP referrers and the Maps JavaScript API. Browser keys are public when maps load.', 'kiriminaja-official' ),
					'configured'  => __( 'Saved browser key', 'kiriminaja-official' ),
					'notConfigured' => __( 'No browser key saved. Maps use OpenStreetMap.', 'kiriminaja-official' ),
					'keyLabel'    => __( 'Browser API key', 'kiriminaja-official' ),
					'placeholder' => __( 'Leave blank to keep the saved key', 'kiriminaja-official' ),
					'save'        => __( 'Save key', 'kiriminaja-official' ),
					'remove'      => __( 'Remove key', 'kiriminaja-official' ),
					'busy'        => __( 'Updating…', 'kiriminaja-official' ),
					'saved'       => __( 'Google Maps settings updated.', 'kiriminaja-official' ),
					'failed'      => __( 'Unable to update Google Maps settings.', 'kiriminaja-official' ),
					'keyHint' => __( 'Browser key is public when a map loads.', 'kiriminaja-official' ),
					'showKey' => __( 'Show key', 'kiriminaja-official' ),
					'hideKey' => __( 'Hide key', 'kiriminaja-official' ),
					'browserCheckTitle' => __( 'Browser origin check', 'kiriminaja-official' ),
					'browserCheckGuidance' => __( 'Tests the configured WordPress website origin, including WP_HOME from wp-config.php. The preview requires the same WordPress login session; separate-site cookies may block it. Checkout path restrictions may differ. Requests may count toward Google Maps usage.', 'kiriminaja-official' ),
					'originLabel' => __( 'Tested origin', 'kiriminaja-official' ),
					'checking' => __( 'Checking Google Maps in this browser…', 'kiriminaja-official' ),
					'checkAgain' => __( 'Recheck', 'kiriminaja-official' ),
					'browserReady' => __( 'Map loaded successfully.', 'kiriminaja-official' ),
					'browserFailed' => __( 'Google Maps could not be verified. Review allowed HTTP referrers, API restrictions, billing, and quota in Google Cloud.', 'kiriminaja-official' ),
					'browserNetwork' => __( 'Google Maps could not load. Check your network, content security policy, and browser blockers.', 'kiriminaja-official' ),
					'browserTimeout' => __( 'The preview did not finish loading. Check the configured website URL, WordPress login session, iframe and cookie restrictions, network, and Google Cloud settings, then try again.', 'kiriminaja-official' ),
					'browserNotConfigured' => __( 'Save a browser key to run this check.', 'kiriminaja-official' ),
					'previewTitle' => __( 'Google Maps browser-origin preview', 'kiriminaja-official' ),
					'details' => __( 'Details', 'kiriminaja-official' ),
				),
			) ),
			'callbacks'      => array_values( array_filter( array_unique( $technical['callbacks'] ) ) ),
			'region'         => array(
				'state'         => $technical['state'],
				'lastError'     => $technical['cacheStatus']['last_error'] ?? '',
				'provinceCount' => $technical['provinceCount'],
				'cityCount'     => $technical['cityCount'],
				'updated'       => $technical['cacheStatus']['last_completed_at'] ?? '—',
				'validUntil'    => $technical['regionValidUntil'],
			),
			'couriers'       => array(
				'cached'     => $technical['courierCached'],
				'count'      => $technical['courierCount'],
				'updated'    => $technical['courierUpdated'],
				'validUntil' => $technical['courierValidUntil'],
			),
			'i18n'           => array(
				'cacheTitle'         => __( 'Cache', 'kiriminaja-official' ),
                'cacheName'          => __( 'Name', 'kiriminaja-official' ),
                'cacheEntries'       => __( 'Entries', 'kiriminaja-official' ),
                'cacheAction'        => __( 'Action', 'kiriminaja-official' ),
                'regionTitle'        => __( 'Region Coverage Cache', 'kiriminaja-official' ),
				'regionDescription'  => __( 'Province and city data used for coupon area restrictions. Re-validate to fetch the latest data from the KiriminAja API.', 'kiriminaja-official' ),
				'courierTitle'       => __( 'Courier List Cache', 'kiriminaja-official' ),
				'courierDescription' => __( 'Courier names and types fetched from the KiriminAja API. Used for proper labelling in the transactions filter and coupon courier restrictions. Cached for 24 hours.', 'kiriminaja-official' ),
				'logsTitle'          => __( 'Diagnostic Logs', 'kiriminaja-official' ),
				'callbacksTitle'     => __( 'Registered Callbacks', 'kiriminaja-official' ),
				'callbacksDescription' => __( 'These endpoints are registered and maintained automatically by the plugin. They are read-only and update during integration or plugin lifecycle events.', 'kiriminaja-official' ),
				'noCallbacks'        => __( 'No callback endpoint is currently registered.', 'kiriminaja-official' ),
				'logsDescription'    => __( 'Download WooCommerce logs generated only by the KiriminAja plugin. The export excludes general WooCommerce and WordPress logs.', 'kiriminaja-official' ),
				'logsPrivacy'        => __( 'KiriminAja does not collect this diagnostic data automatically or send it directly to KiriminAja. Please download the file and send it to the KiriminAja support team only with your consent.', 'kiriminaja-official' ),
				'status'             => __( 'Status', 'kiriminaja-official' ),
				'provinces'          => __( 'Provinces', 'kiriminaja-official' ),
				'cities'             => __( 'Cities', 'kiriminaja-official' ),
				'couriers'           => __( 'couriers', 'kiriminaja-official' ),
				'lastUpdated'        => __( 'Last Updated', 'kiriminaja-official' ),
				'validUntil'         => __( 'Valid Until', 'kiriminaja-official' ),
				'refreshRegion'      => __( 'Re-Validate', 'kiriminaja-official' ),
				'scheduling'         => __( 'Scheduling…', 'kiriminaja-official' ),
				'refreshing'         => __( 'Refreshing…', 'kiriminaja-official' ),
				'cacheUpdated'       => __( 'Cache updated successfully.', 'kiriminaja-official' ),
				'refreshFailed'      => __( 'Re-validate failed.', 'kiriminaja-official' ),
				'flushCouriers'      => __( 'Re-Validate', 'kiriminaja-official' ),
				'flushing'           => __( 'Flushing…', 'kiriminaja-official' ),
				'cacheRefreshed'     => __( 'Cache refreshed.', 'kiriminaja-official' ),
				'flushFailed'        => __( 'Flush failed. Please try again.', 'kiriminaja-official' ),
				'cached'             => __( 'Cached', 'kiriminaja-official' ),
				'notCached'          => __( 'Expired', 'kiriminaja-official' ),
				'downloadLog'        => __( 'Download Log', 'kiriminaja-official' ),
			),
		);
	}

	/**
	 * @return array<string, mixed>
	 */
	private function settingsRootItem( string $key, string $label, string $description, string $icon, string $href = '', string $status = '', string $status_tone = '', string $toggle = '' ): array {
		$item = array(
			'key'         => $key,
			'label'       => $label,
			'description' => $description,
			'icon'        => $icon,
		);

		if ( '' !== $href ) {
			$item['href'] = $href;
		}
		if ( '' !== $status ) {
			$item['status'] = $status;
			$item['statusTone'] = $status_tone;
		}
		if ( '' !== $toggle ) {
			$item['toggle'] = $toggle;
		}

		return $item;
	}

	/**
	 * Prepare data shared by the setup and connected settings views.
	 *
	 * @param bool $include_product_readiness Whether to load catalog readiness eagerly.
	 * @return array<string, mixed>
	 */
	public function prepare( bool $include_product_readiness = true ): array {
		$shipping_settings = $this->setting_repository->getSettingByArray(
			array(
				'origin_name',
				'origin_phone',
				'origin_address',
				'origin_latitude',
				'origin_longitude',
				'origin_sub_district_id',
				'origin_sub_district_name',
				'origin_zip_code',
				'origin_whitelist_expedition_id',
				'origin_whitelist_expedition_name',
			)
		);
		$advanced_settings = $this->setting_repository->getSettingByArray( array( 'callback_url' ) );
		$input_values      = array();

		foreach ( array_merge( $shipping_settings, $advanced_settings ) as $setting ) {
			$input_values[ $setting->key ] = $setting->value;
		}

		$origin_ready = true;
		foreach ( $shipping_settings as $setting ) {
			if ( in_array( $setting->key, array( 'origin_whitelist_expedition_id', 'origin_whitelist_expedition_name' ), true ) ) {
				continue;
			}
			if ( empty( $setting->value ?? null ) ) {
				$origin_ready = false;
				break;
			}
		}

		return array(
			'locale'                           => get_locale(),
			'approvedSetupKey'                 => $this->setting_repository->getSettingByKey( 'setup_key' ),
			'shippingRepo'                     => $shipping_settings,
			'advancedRepo'                     => $advanced_settings,
			'inputValueArr'                    => $input_values,
			'isOriginShippingDataReady'        => $origin_ready,
			'productVolumetricReadiness'       => $include_product_readiness ? $this->product_readiness_service->getReadiness() : array(),
		);
	}

	/**
	 * Prepare connected settings list data.
	 *
	 * @return array<string, mixed>
	 */
	public function prepareList(): array {
		$cod_settings      = get_option( 'woocommerce_cod_settings', array() );
		$insurance_setting = $this->setting_repository->getSettingByKey( 'enable_insurance' );
		$ship_to_countries = get_option( 'woocommerce_ship_to_countries', '' );
		$shipping_countries = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries->get_shipping_countries() : array();
		$origin_settings = $this->setting_repository->getSettingByArray(
			array(
				'origin_name',
				'origin_phone',
				'origin_address',
				'origin_latitude',
				'origin_longitude',
				'origin_sub_district_id',
				'origin_sub_district_name',
				'origin_zip_code',
			)
		);
		$courier_setting = $this->setting_repository->getSettingByKey( 'origin_whitelist_expedition_id' );
		$enabled_courier_ids = is_object( $courier_setting ) && ! empty( $courier_setting->value )
			? array_values( array_unique( array_filter( array_map( 'trim', explode( ',', (string) $courier_setting->value ) ) ) ) )
			: array();
		$default_address_ready = 8 === count( $origin_settings );
		foreach ( $origin_settings as $setting ) {
			if ( empty( $setting->value ?? null ) ) {
				$default_address_ready = false;
				break;
			}
		}

		return array(
			'kiriof_cod_settings'             => $cod_settings,
			'kiriof_cod_enabled'              => $cod_settings['enabled'] ?? 'yes',
			'kiriof_insurance_setting'        => $insurance_setting,
			'kiriof_insurance_enabled'        => ( $insurance_setting && 'yes' === $insurance_setting->value ) ? 'yes' : 'no',
			'kiriof_ship_to_countries'        => $ship_to_countries,
			'kiriof_shipping_countries'       => $shipping_countries,
			'kiriof_shipping_locations_ready' => ( 'disabled' !== $ship_to_countries && ! empty( $shipping_countries ) ),
			'kiriof_default_address_ready'    => $default_address_ready,
			'kiriof_enabled_courier_count'    => count( $enabled_courier_ids ),
		);
	}

	/**
	 * Prepare account section data, including profile and whitelist names.
	 *
	 * @return array<string, mixed>
	 */
	public function prepareAccount(): array {
		$setup_key_row = $this->setting_repository->getSettingByKey( 'setup_key' );
		$is_connected  = ! empty( $setup_key_row->value ?? null );
		$profile       = null;
		$profile_error = false;

		if ( $is_connected ) {
			try {
				$profile_result = $this->api_service->getProfile();
				if ( 200 === $profile_result->status && ! empty( $profile_result->data ) ) {
					$profile = $profile_result->data;
				} else {
					$profile_error = true;
				}
			} catch ( \Throwable $throwable ) {
				$profile_error = true;
			}
		}

		$whitelist_rows  = $this->setting_repository->getSettingByArray( array( 'origin_whitelist_expedition_id', 'origin_whitelist_expedition_name' ) );
		$whitelist_ids   = '';
		$whitelist_names = '';
		foreach ( $whitelist_rows as $whitelist_row ) {
			if ( 'origin_whitelist_expedition_id' === $whitelist_row->key ) {
				$whitelist_ids = $whitelist_row->value;
			}
			if ( 'origin_whitelist_expedition_name' === $whitelist_row->key ) {
				$whitelist_names = $whitelist_row->value;
			}
		}

		$whitelist_id_array   = $whitelist_ids ? array_map( 'trim', explode( ',', $whitelist_ids ) ) : array();
		$whitelist_name_array = $whitelist_names ? array_map( 'trim', explode( ',', $whitelist_names ) ) : array();
		$whitelist_name_array = array_slice( array_pad( $whitelist_name_array, count( $whitelist_id_array ), '' ), 0, count( $whitelist_id_array ) );
		$whitelist_map        = empty( $whitelist_id_array ) ? array() : array_combine( $whitelist_id_array, $whitelist_name_array );

		if ( ! empty( $whitelist_id_array ) ) {
			try {
				$courier_result = $this->api_service->get_couriers();
				if ( 200 === $courier_result->status && ! empty( $courier_result->data ) ) {
					foreach ( $courier_result->data as $courier ) {
						if ( in_array( $courier->code, $whitelist_id_array, true ) && empty( $whitelist_map[ $courier->code ] ) ) {
							$whitelist_map[ $courier->code ] = $courier->name;
						}
					}
				}
			} catch ( \Throwable $throwable ) {
				// Non-critical: retain stored whitelist names.
			}
		}

		return array(
			'kiriof_setup_key_row' => $setup_key_row,
			'kiriof_is_connected'  => $is_connected,
			'kiriof_profile'       => $profile,
			'kiriof_profile_err'   => $profile_error,
			'kiriof_wl'            => $whitelist_rows,
			'kiriof_wl_ids'        => $whitelist_ids,
			'kiriof_wl_names'      => $whitelist_names,
			'kiriof_wl_id_arr'     => $whitelist_id_array,
			'kiriof_wl_name_arr'   => $whitelist_name_array,
			'kiriof_wl_map'        => $whitelist_map,
		);
	}

	/**
	 * Prepare region and courier cache diagnostics.
	 *
	 * @return array<string, mixed>
	 */
	public function prepareTechnical(): array {
		$cache_status   = $this->region_cache_service->getStatus();
		$state          = $cache_status['state'] ?? 'unknown';
		$courier_result = $this->api_service->get_couriers();
		$courier_cached = false !== get_transient( 'kiriof_couriers_list_v2' );
		$courier_timeout = (int) get_option( '_transient_timeout_kiriof_couriers_list_v2', 0 );
		$callback_row    = $this->setting_repository->getSettingByKey( 'callback_url' );
		$stored_callback = is_object( $callback_row ) ? esc_url_raw( (string) ( $callback_row->value ?? '' ) ) : '';
		$system_callback = esc_url_raw( add_query_arg( 'feed', 'kiriminaja-callback', home_url( '/' ) ) );

		return array(
			'cacheStatus'       => $cache_status,
			'provinceCount'     => $this->region_repository->getProvinceCount(),
			'cityCount'         => $this->region_repository->getCityCount(),
			'nonce'             => wp_create_nonce( KIRIOF_NONCE ),
			'state'             => $state,
			'stateColors'       => array( 'ready' => '#00a32a', 'error' => '#d63638' ),
			'stateColor'        => ( array( 'ready' => '#00a32a', 'error' => '#d63638' ) )[ $state ] ?? '#dba617',
			'regionValidUntil'  => 'ready' === $state ? __( 'Manual refresh only', 'kiriminaja-official' ) : '—',
			'downloadLogUrl'    => add_query_arg( '_wpnonce', wp_create_nonce( 'kiriof_download_plugin_logs' ), admin_url( 'admin-post.php?action=kiriof_download_plugin_logs' ) ),
			'courierResult'     => $courier_result,
			'courierCount'      => ( 200 === $courier_result->status && is_array( $courier_result->data ) ) ? count( $courier_result->data ) : 0,
			'courierCached'     => $courier_cached,
			'courierTimeout'    => $courier_timeout,
			'courierUpdated'    => ( $courier_cached && $courier_timeout > DAY_IN_SECONDS ) ? wp_date( 'Y-m-d H:i:s', $courier_timeout - DAY_IN_SECONDS ) : '—',
			'courierValidUntil' => ( $courier_cached && $courier_timeout > 0 ) ? wp_date( 'Y-m-d H:i:s', $courier_timeout ) : '—',
			'courierBadgeBg'    => $courier_cached ? '#00a32a' : '#dba617',
			'courierBadgeTxt'   => $courier_cached ? __( 'Cached', 'kiriminaja-official' ) : __( 'Not cached', 'kiriminaja-official' ),
			'callbacks'         => array( $stored_callback, $system_callback ),
		);
	}
}
