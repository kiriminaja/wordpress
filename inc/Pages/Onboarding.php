<?php
namespace KiriminAjaOfficial\Pages;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use KiriminAjaOfficial\Base\BaseInit;
use KiriminAjaOfficial\Services\OnboardingSetupStateService;

class Onboarding extends BaseInit {
	private const PAGE_SLUG = 'kiriminaja-onboarding';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'register_page' ), 20 );
		// Hide only after WordPress validates the registered page capability.
		add_action( 'admin_head', array( $this, 'hide_page' ) );
		add_action( 'admin_init', array( $this, 'redirect_legacy_page' ), 20 );
	}

	public function register_page(): void {
		add_submenu_page(
			'kiriminaja-setting',
			__( 'KiriminAja Setup', 'kiriminaja-official' ),
			__( 'Setup', 'kiriminaja-official' ),
			'manage_woocommerce',
			self::PAGE_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function hide_page(): void {
		remove_submenu_page( 'kiriminaja-setting', self::PAGE_SLUG );
	}

	/** Redirect bookmarks to the workspace before WordPress sends admin output. */
	public function redirect_legacy_page(): void {
		if ( ! is_admin() || is_network_admin() || wp_doing_ajax() || wp_doing_cron() || ! $this->is_onboarding_page() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		if ( ( defined( 'WP_CLI' ) && WP_CLI ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			return;
		}

		$this->render_page();
	}

	/** Legacy menu callback; onboarding now lives in the workspace toolbar. */
	public function render_page(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have sufficient permissions to access this page.', 'kiriminaja-official' ) );
		}

		wp_safe_redirect( admin_url( 'admin.php?page=kiriminaja-transaction' ) );
		exit;
	}

	/**
	 * Return modal data while any onboarding step is incomplete.
	 *
	 * @return array<string, mixed>|null Workspace onboarding bootstrap.
	 */
	public function get_workspace_bootstrap(): ?array {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return null;
		}

		$state_service = new OnboardingSetupStateService();
		$optional_completed = (bool) get_option( 'kiriof_onboarding_optional_completed', false );
		if ( $optional_completed ) {
			$required_steps = $state_service->get_required_steps();
			if ( $required_steps['account']['done'] && $required_steps['address']['done'] && $required_steps['couriers']['done'] ) {
				return null;
			}
		}
		$steps         = $state_service->get_onboarding_steps();
		// Merge optional readiness only for the modal; global shipping requirements remain unchanged.
		$steps['shipping']['required'] = false;
		$steps['shipping']['done']     = ( $steps['shipping']['done'] && $steps['products']['done'] )
			|| $optional_completed;
		$current_step = 'complete';
		foreach ( $steps as $key => $step ) {
			if ( 'products' === $key ) {
				continue;
			}
			if ( ! $step['done'] ) {
				$current_step = $key;
				break;
			}
		}
		if ( 'complete' === $current_step ) {
			return null;
		}

		$origin_values    = $state_service->get_origin_values();
		$connection_state = $state_service->get_connection_state();

		$kiriof_is_connected = $connection_state['is_connected'];
		$kiriof_profile      = $connection_state['profile'];
		$kiriof_profile_err  = $connection_state['profile_err'];
		return $this->build_bootstrap(
			$steps,
			$origin_values,
			$current_step,
			(bool) $kiriof_is_connected,
			$kiriof_profile,
			(bool) $kiriof_profile_err,
			$state_service->get_product_readiness()
		);
	}

	private function build_bootstrap( array $steps, array $origin_values, string $current_step, bool $is_connected, $profile, bool $profile_error, ?array $product_readiness = null ): array {
		$progress = array_filter(
			$steps,
			static function ( $key ) {
				return ! in_array( $key, array( 'complete', 'products' ), true );
			},
			ARRAY_FILTER_USE_KEY
		);
		$progress_steps = array_values(
			array_map(
				static function ( $step ) {
					return array(
						'key'   => $step['key'],
						'label' => $step['nav_title'] ?? $step['title'],
						'done'  => (bool) $step['done'],
						'required' => (bool) $step['required'],
					);
				},
				$progress
			)
		);

		$bootstrap = array(
			'map'          => \KiriminAjaOfficial\Services\InstantDetailMapData::mapConfig(),
			'initialStep'  => $current_step,
			'steps'        => $progress_steps,
			'ajaxUrl'      => admin_url( 'admin-ajax.php' ),
			'nonce'        => wp_create_nonce( KIRIOF_NONCE ),
			'shippingUrl'  => admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
			'dashboardUrl' => admin_url( 'admin.php?page=kiriminaja-transaction' ),
			'helpUrl'      => 'https://kiriminaja.com/solusi/plugin-woocommerce',
			'i18n'         => array(
				'stepProgress' => __( '%1$d of %2$d', 'kiriminaja-official' ),
				'welcomeTitle'              => __( 'Welcome to KiriminAja', 'kiriminaja-official' ),
				'welcomeDescription'        => __( 'Complete your setup to start shipping with KiriminAja.', 'kiriminaja-official' ),
				/* translators: %1$d: completed required steps, %2$d: total required steps. */
				'setupLabel'                => __( 'Complete setup (%1$d/%2$d)', 'kiriminaja-official' ),
				'dialogTitle'               => __( 'Set up KiriminAja', 'kiriminaja-official' ),
				'close'                     => __( 'Close', 'kiriminaja-official' ),
				'completeTitle'             => __( "You're done", 'kiriminaja-official' ),
				'completeDescription'       => __( 'Your account, address, and courier services are configured. You can manage optional shipping settings and product details later.', 'kiriminaja-official' ),
				'optionalTitle'             => __( 'Additional configuration', 'kiriminaja-official' ),
				'optionalDescription'       => __( 'Configure checkout shipping and product details now, or manage them later in settings.', 'kiriminaja-official' ),
				'checkShipping' => __( 'Check shipping settings', 'kiriminaja-official' ),
				'shippingChecked' => __( 'Shipping settings checked.', 'kiriminaja-official' ),
				'optionalLabel'             => __( 'Optional', 'kiriminaja-official' ),
				'dashboard'                 => __( 'Go to workspace', 'kiriminaja-official' ),
				'back'                      => __( 'Back', 'kiriminaja-official' ),
				'continue'                  => __( 'Continue', 'kiriminaja-official' ),
				'finish'                    => __( 'Finish setup', 'kiriminaja-official' ),
				'accountRequired'           => __( 'Connect your KiriminAja account before continuing.', 'kiriminaja-official' ),
				'saveFailed'                => __( 'Could not save this step.', 'kiriminaja-official' ),
				'networkError'              => __( 'Network error. Please try again.', 'kiriminaja-official' ),
				'disconnectConfirm'         => __( 'Disconnect KiriminAja integration?', 'kiriminaja-official' ),
				'disconnectFailed'          => __( 'Disconnect failed.', 'kiriminaja-official' ),
				'subdistrictLoading'        => __( 'Searching subdistricts...', 'kiriminaja-official' ),
				'subdistrictNoResults'      => __( 'No subdistricts found.', 'kiriminaja-official' ),
				'subdistrictTypeMore'       => __( 'Type at least 3 characters.', 'kiriminaja-official' ),
				'subdistrictSearchFailed'   => __( 'Could not search subdistricts. Check the KiriminAja connection and try again.', 'kiriminaja-official' ),
				'currentLocation'           => __( 'Use current location', 'kiriminaja-official' ),
				'currentLocationUnavailable' => __( 'Current location is not available in this browser.', 'kiriminaja-official' ),
				'currentLocationFailed'     => __( 'Could not detect your current location.', 'kiriminaja-official' ),
				'shippingAddressRequired'   => __( 'Complete all address fields and set the map pin.', 'kiriminaja-official' ),
				'courierRequired'           => __( 'Select at least one courier service.', 'kiriminaja-official' ),
				'shippingPrerequisite'      => __( 'Complete previous required steps before finishing.', 'kiriminaja-official' ),
				'addressSaved'              => __( 'Shipping address saved.', 'kiriminaja-official' ),
				'accountConnected'          => __( 'Account connected.', 'kiriminaja-official' ),
				'couriersSaved'             => __( 'Courier services saved.', 'kiriminaja-official' ),
				'shippingLocationsRequired' => __( 'Enable WooCommerce shipping locations before finishing.', 'kiriminaja-official' ),
			),
			'account'      => array(
				'connected'    => $is_connected,
				'profileError' => $profile_error,
				'profile'      => $profile ? array(
					'name'          => (string) ( $profile->name ?? '' ),
					'email'         => (string) ( $profile->email ?? '' ),
					'status'        => (string) ( $profile->status ?? '' ),
					'paymentMethod' => (string) ( $profile->metadata->payment_method ?? '' ),
				) : null,
				'title'        => $steps['account']['title'],
				'description'  => $steps['account']['description'],
				'helpUrl'      => 'https://help.kiriminaja.com/article/setup-wordpress',
				'i18n'         => array(
					'connection'          => __( 'Connection', 'kiriminaja-official' ),
					'setupKey'            => __( 'Setup key', 'kiriminaja-official' ),
					'setupKeyPlaceholder' => __( 'Paste your setup key', 'kiriminaja-official' ),
					'findKey'             => __( 'Find this key in your KiriminAja application.', 'kiriminaja-official' ),
					'learnHow'            => __( 'Learn how', 'kiriminaja-official' ),
					'disconnect'          => __( 'Disconnect', 'kiriminaja-official' ),
					'unavailable'         => __( 'Unable to load account information. Your integration may be incomplete.', 'kiriminaja-official' ),
				),
			),
			'address'      => array(
				'title'       => $steps['address']['title'],
				'description' => $steps['address']['description'],
				'values'      => array_map( 'strval', $origin_values ),
				'i18n'        => array(
					'senderName'        => __( 'Sender name', 'kiriminaja-official' ),
					'senderPhone'       => __( 'Sender phone', 'kiriminaja-official' ),
					'address'           => __( 'Address', 'kiriminaja-official' ),
					'zipcode'           => __( 'Zipcode', 'kiriminaja-official' ),
					'subdistrict'       => __( 'Subdistrict', 'kiriminaja-official' ),
					'searchSubdistrict' => __( 'Search subdistrict', 'kiriminaja-official' ),
					'loading' => __( 'Loading address search…', 'kiriminaja-official' ),
					'actionError' => __( 'Unable to load address search.', 'kiriminaja-official' ),
					'retry' => __( 'Retry', 'kiriminaja-official' ),
					'mapHelp'           => __( 'Move the map to place the pin at your pickup location.', 'kiriminaja-official' ),
				),
			),
			'couriers'     => array(
				'title'       => $steps['couriers']['title'],
				'description' => $steps['couriers']['description'],
				'i18n'        => array_merge( \KiriminAjaOfficial\Services\CourierServiceUiData::translations(), array(
					'enableAll'  => __( 'Enable all', 'kiriminaja-official' ),
					'loading'    => __( 'Loading couriers…', 'kiriminaja-official' ),
					'actionError' => __( 'Unable to load courier selection.', 'kiriminaja-official' ),
					'empty'      => __( 'No courier services are available.', 'kiriminaja-official' ),
					'enabled'    => __( 'enabled', 'kiriminaja-official' ),
					'enable'     => __( 'Enable', 'kiriminaja-official' ),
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
			),
			'shipping'     => array(
				'title'          => $steps['shipping']['title'],
				'description'    => $steps['shipping']['description'],
				'shippingReady'  => (bool) $steps['shipping']['shipping_ready'],
				'locationsReady' => (bool) $steps['shipping']['locations_ready'],
				'settingsUrl'    => admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
				'i18n'           => array(
					'methodTitle'          => __( 'KiriminAja shipping method enabled', 'kiriminaja-official' ),
					'methodDescription'    => __( 'Adds KiriminAja as an available WooCommerce shipping method for checkout rates.', 'kiriminaja-official' ),
					'locationsTitle'       => __( 'WooCommerce shipping locations configured', 'kiriminaja-official' ),
					'locationsDescription' => __( 'Confirms WooCommerce can show shipping choices to customers in supported regions.', 'kiriminaja-official' ),
					'help'                 => __( 'Shipping locations must be enabled in WooCommerce before rates can appear at checkout.', 'kiriminaja-official' ),
					'openSettings'         => __( 'Open shipping settings', 'kiriminaja-official' ),
				),
			),
		);
		if ( isset( $steps['products'] ) && null !== $product_readiness ) {
			$bootstrap['products'] = array(
				'title'       => $steps['products']['title'],
				'description' => $steps['products']['description'],
				'ready'       => (bool) $product_readiness['ready'],
				'total'       => (int) $product_readiness['total'],
				'incomplete'  => max( 0, (int) $product_readiness['total'] - (int) $product_readiness['configured'] ),
				'settingsUrl' => admin_url( 'edit.php?post_type=product' ),
				'editorI18n' => array(
					'weight' => __( 'Weight', 'kiriminaja-official' ),
					'length' => __( 'Length', 'kiriminaja-official' ),
					'width' => __( 'Width', 'kiriminaja-official' ),
					'height' => __( 'Height', 'kiriminaja-official' ),
					'variations' => __( 'Edit variations', 'kiriminaja-official' ),
					'backToProducts' => __( 'Back to products', 'kiriminaja-official' ),
					'inheritanceHint' => __( 'Variation fields are optional. Leave them blank to use the parent product values.', 'kiriminaja-official' ),
					'optional' => __( 'Optional override', 'kiriminaja-official' ),
					'loading' => __( 'Loading products…', 'kiriminaja-official' ),
					'loadFailed' => __( 'Could not load products.', 'kiriminaja-official' ),
					'retry' => __( 'Retry', 'kiriminaja-official' ),
					'previous' => __( 'Previous', 'kiriminaja-official' ),
					'next' => __( 'Next', 'kiriminaja-official' ),
					'empty' => __( 'No shippable products found.', 'kiriminaja-official' ),
				),
				'i18n'        => array(
					'openSettings' => __( 'Open product settings', 'kiriminaja-official' ),
					'checkAgain'   => __( 'Check again', 'kiriminaja-official' ),
					'ready'        => __( 'Product details are complete.', 'kiriminaja-official' ),
					'pending'      => __( 'Some products need weight and dimensions.', 'kiriminaja-official' ),
					'empty'        => __( 'No shippable products found.', 'kiriminaja-official' ),
				),
			);
		}
		return $bootstrap;
	}

	private function is_onboarding_page(): bool {
		return self::PAGE_SLUG === filter_input( INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS );
	}
}
