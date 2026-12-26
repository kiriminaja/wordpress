<?php
namespace KiriminAjaOfficial\Base;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use \KiriminAjaOfficial\Base\BaseInit;
class Enqueue extends BaseInit{
    
    public function register(){
        /** enqueue js & CSS */
        /* admin */
        add_action('admin_enqueue_scripts', array($this,'enqueueAdmin'));
        // After every page style, matching the order the bundle would append them in.
        add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_workspace_chunk_styles' ), 100 );
        add_action( 'admin_head', array( $this, 'preload_workspace_modules' ) );
        add_action( 'admin_footer', array( $this, 'renderOrderPreviewTemplate' ) );
        add_filter( 'script_loader_tag', array( $this, 'filter_module_script_tag' ), 10, 3 );
        add_filter( 'style_loader_tag', array( $this, 'filter_workspace_chunk_style_tag' ), 10, 2 );
        /* WP */
        add_action('wp_enqueue_scripts', array($this,'enqueueWp'));
    }

    private function classic_instant_enabled(): bool {
        return ! empty( ( new \KiriminAjaOfficial\Services\InstantCheckoutQuoteService(
            new \KiriminAjaOfficial\Repositories\SettingRepository(),
            new \KiriminAjaOfficial\Services\ShipmentLocationService()
        ) )->enabledInstant() );
    }

	/**
	 * Enqueue the single Svelte entry shared by the internal KiriminAja workspace pages.
	 *
	 * @param string $workspace_script Absolute path to the generated entry.
	 * @param array  $dependencies    Legacy scripts required by the active route.
	 * @return void
	 */
	private function enqueue_workspace_script( string $workspace_script, array $dependencies = array() ): void {
		if ( ! file_exists( $workspace_script ) ) {
			return;
		}

		wp_enqueue_script(
			'kiriof-admin-workspace',
			$this->plugin_url . 'assets/admin/dist/kiriminaja-admin-workspace.js',
			$dependencies,
			(string) filemtime( $workspace_script ),
			true
		);
		wp_script_add_data( 'kiriof-admin-workspace', 'type', 'module' );
		$this->enqueue_money_format_config( 'kiriof-admin-workspace' );
	}

	/**
	 * Publish display-only WooCommerce money settings before an admin entry.
	 *
	 * @param string $handle Registered script handle.
	 * @return void
	 */
	private function enqueue_money_format_config( string $handle ): void {
		$before = (array) wp_scripts()->get_data( $handle, 'before' );
		foreach ( $before as $script ) {
			if ( is_string( $script ) && false !== strpos( $script, 'window.kiriofMoneyFormat =' ) ) {
				return;
			}
		}

		wp_add_inline_script(
			$handle,
			'window.kiriofMoneyFormat = ' . wp_json_encode( \KiriminAjaOfficial\Services\MoneyFormatter::settings(), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';',
			'before'
		);
	}

	/**
	 * Resolve the generated files behind the current admin page.
	 *
	 * @param string $type Either modules or styles.
	 * @return string[]
	 */
	private function workspace_files( string $type ): array {
		if ( ! wp_script_is( 'kiriof-admin-workspace', 'enqueued' ) && ! wp_script_is( 'kiriof-onboarding-progress', 'enqueued' ) ) {
			return array();
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only asset routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only asset routing.
		$section  = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		$assets   = new \KiriminAjaOfficial\Services\WorkspaceAssets();
		$manifest = KIRIOF_DIR . 'assets/admin/dist/workspace-manifest.json';
		return 'styles' === $type ? $assets->styles( $manifest, $page, $section ) : $assets->modules( $manifest, $page, $section );
	}

	/** Load the current route's chunk styles with the page instead of after the bundle runs. */
	public function enqueue_workspace_chunk_styles(): void {
		foreach ( $this->workspace_files( 'styles' ) as $file ) {
			// The hash in the name is the version. A ?ver= would stop the bundle from recognising
			// the stylesheet as loaded, and it would download it again.
			// phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- The file name carries a content hash; see above.
			wp_enqueue_style( 'kiriof-workspace-chunk-' . basename( $file, '.css' ), $this->plugin_url . 'assets/admin/dist/' . $file, array(), null );
		}
	}

	/** Preload only the current route and its static dependencies, never other pages. */
	public function preload_workspace_modules(): void {
		foreach ( $this->workspace_files( 'modules' ) as $file ) {
			$url = $this->plugin_url . 'assets/admin/dist/' . $file;
			// Entries have fixed names and are enqueued with ?ver=; hashed chunks are not.
			if ( ! str_starts_with( $file, 'assets/' ) ) {
				$path = KIRIOF_DIR . 'assets/admin/dist/' . $file;
				if ( file_exists( $path ) ) {
					$url = add_query_arg( 'ver', (string) filemtime( $path ), $url );
				}
			}
			echo '<link rel="modulepreload" crossorigin href="' . esc_url( $url ) . '">' . "\n";
		}
	}

	/**
	 * Enqueue styles emitted by the one shared workspace entry.
	 *
	 * @return void
	 */
	/**
	 * Enqueue the Kiriof design tokens and component contracts shared by all
	 * plugin admin pages. Page styles may add layout only; they must not own
	 * component geometry or theme variables.
	 *
	 * @return void
	 */
	private function enqueue_kiriof_design_system(): void {
		$var_style       = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-kiriof-var.css';
		$component_style = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-kiriof-component.css';
		$theme_script    = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-admin-theme.js';

		if ( file_exists( $theme_script ) ) {
			wp_enqueue_script(
				'kiriof-admin-theme',
				$this->plugin_url . 'assets/admin/dist/kiriminaja-admin-theme.js',
				array(),
				(string) filemtime( $theme_script ),
				true
			);
			wp_script_add_data( 'kiriof-admin-theme', 'type', 'module' );
		}

		if ( file_exists( $var_style ) ) {
			wp_enqueue_style(
				'kiriof-var-style',
				$this->plugin_url . 'assets/admin/dist/kiriminaja-kiriof-var.css',
				array(),
				(string) filemtime( $var_style )
			);
		}

		if ( file_exists( $component_style ) ) {
			wp_enqueue_style(
				'kiriof-component-style',
				$this->plugin_url . 'assets/admin/dist/kiriminaja-kiriof-component.css',
				file_exists( $var_style ) ? array( 'kiriof-var-style' ) : array(),
				(string) filemtime( $component_style )
			);
		}
	}

	private function enqueue_workspace_style(): void {
		$this->enqueue_kiriof_design_system();
		$workspace_style = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-admin-workspace.css';
		$admin_list_style = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-admin-list.css';
		if ( ! file_exists( $workspace_style ) ) {
			return;
		}

		$dependencies = wp_style_is( 'kiriof-component-style', 'enqueued' ) ? array( 'kiriof-component-style' ) : array();
		if ( file_exists( $admin_list_style ) ) {
			wp_enqueue_style(
				'kiriof-workspace-admin-list-style',
				$this->plugin_url . 'assets/admin/dist/kiriminaja-admin-list.css',
				$dependencies,
				(string) filemtime( $admin_list_style )
			);
			$dependencies[] = 'kiriof-workspace-admin-list-style';
		}

		wp_enqueue_style(
			'kiriof-admin-workspace-style',
			$this->plugin_url . 'assets/admin/dist/kiriminaja-admin-workspace.css',
			$dependencies,
			(string) filemtime( $workspace_style )
		);
	}

    /**
     * WordPress versions before module script metadata support need an explicit
     * type attribute for the Vite ESM entries.
     *
     * @param string $tag    Script tag.
     * @param string $handle Script handle.
     * @param string $src    Script source URL.
     * @return string
     */
    public function filter_module_script_tag( string $tag, string $handle, string $src ): string {
        unset( $src );

        $module_handles = array(
			'kiriof-coupon-panels',
			'kiriof-admin-workspace',
			'kiriof-admin-theme',
			'kiriof-onboarding-progress',
			'kiriof-order-metabox',
        );

        if ( ! in_array( $handle, $module_handles, true ) || false !== strpos( $tag, ' type=' ) ) {
            return $tag;
        }
        return str_replace( '<script ', '<script type="module" ', $tag );
    }

	/**
	 * Request chunk styles the way the bundle does. Without CORS, the bundle cannot tell a style
	 * served by a CDN from one that failed to load.
	 *
	 * @param string $tag    Link tag.
	 * @param string $handle Style handle.
	 * @return string
	 */
	public function filter_workspace_chunk_style_tag( $tag, $handle ) {
		return str_starts_with( (string) $handle, 'kiriof-workspace-chunk-' ) ? str_replace( '<link ', '<link crossorigin ', $tag ) : $tag;
	}

    /**
     * Render WooCommerce's order preview template on the custom transactions page.
     *
     * WooCommerce normally prints this template only on its native order list
     * screens. The Transactions page uses the same preview button, so it needs
     * the template explicitly.
     *
     * @return void
     */
    public function renderOrderPreviewTemplate() {
        $page = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS );

        if ( 'kiriminaja-transaction' !== $page ) {
            return;
        }

        if ( class_exists( '\Automattic\WooCommerce\Internal\Admin\Orders\ListTable' ) && function_exists( 'wc_get_container' ) ) {
            $list_table_class = '\Automattic\WooCommerce\Internal\Admin\Orders\ListTable';
            $list_table       = wc_get_container()->get( $list_table_class );

            if ( method_exists( $list_table, 'get_order_preview_template' ) ) {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
                echo $list_table->get_order_preview_template();
                return;
            }
        }

        if ( class_exists( 'WC_Admin_List_Table_Orders' ) ) {
            $orders_table = new \WC_Admin_List_Table_Orders();

            if ( method_exists( $orders_table, 'order_preview_template' ) ) {
                $orders_table->order_preview_template();
            }
        }
    }

    public function buyer_checkout_config(): array {
        $wc = function_exists( 'WC' ) && ( ! function_exists( 'is_admin' ) || ! is_admin() ) ? WC() : null;
        $session = $wc->session ?? null;
        $customer = $wc->customer ?? null;
        $district = $customer ? ( new \KiriminAjaOfficial\Services\CustomerDistrictService() )->get( $customer, 'shipping' ) : array( 'id' => '', 'name' => '' );
        $setting = $wc ? ( new \KiriminAjaOfficial\Repositories\SettingRepository() )->getSettingByKey( 'enable_insurance' ) : null;

        return array(
            'enabled' => function_exists( 'woocommerce_store_api_register_update_callback' ) && function_exists( 'woocommerce_store_api_register_endpoint_data' ) && class_exists( '\Automattic\WooCommerce\StoreApi\Schemas\V1\CheckoutSchema' ),
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce' => wp_create_nonce( KIRIOF_NONCE ),
            'globalInsurance' => $setting && 'yes' === $setting->value,
            'map' => $this->map_checkout_config(),
            'savedDistrictByPostcode' => $session ? (array) $session->get( 'kiriof_destination_postcode_map', array() ) : array(),
            'savedDestination' => ( new \KiriminAjaOfficial\Services\CustomerShippingDestinationService() )->forCheckout( $session ),
            'district' => $district,
            'districtPostcode' => $customer ? (string) $customer->get_shipping_postcode() : '',
            'billingCountry' => $customer && method_exists( $customer, 'get_billing_country' ) ? (string) $customer->get_billing_country() : '',
            'shippingCountry' => $customer && method_exists( $customer, 'get_shipping_country' ) ? (string) $customer->get_shipping_country() : '',
            'indonesiaStates' => $wc && isset( $wc->countries ) && is_callable( array( $wc->countries, 'get_states' ) ) ? (array) $wc->countries->get_states( 'ID' ) : array(),
            'i18n' => array(
                'district' => __( 'Subdistrict', 'kiriminaja-official' ),
                'districtNotSet' => __( 'Subdistrict Not Set', 'kiriminaja-official' ),
                'checkingDistrict' => __( 'Checking Subdistrict…', 'kiriminaja-official' ),
                'pinLocation' => __( 'Pin Location', 'kiriminaja-official' ),
                'needPinLocation' => __( 'Need Pin Location', 'kiriminaja-official' ),
                'pinRequirement' => __( 'Optional for Express. Required for Instant delivery.', 'kiriminaja-official' ),
                'selectDistrict' => __( 'Select Subdistrict', 'kiriminaja-official' ),
                'postcodeRequired' => __( 'Enter your shipping postcode to find your subdistrict.', 'kiriminaja-official' ),
                'districtRequired' => __( 'Please select your Subdistrict to view shipping options.', 'kiriminaja-official' ),
                'loading' => __( 'Loading subdistricts…', 'kiriminaja-official' ),
                'empty' => __( 'No subdistricts found. Check your shipping postcode.', 'kiriminaja-official' ),
                'emptyRetry' => __( 'No subdistricts were returned for this postcode. Retry the lookup or check your shipping postcode.', 'kiriminaja-official' ),
                'lookupFailed' => __( 'Subdistricts could not be loaded. Please retry.', 'kiriminaja-official' ),
                'lookupSecurityFailed' => __( 'Checkout security session expired. Reload checkout and try again.', 'kiriminaja-official' ),
                'lookupTimeout' => __( 'Subdistrict lookup timed out. Please retry.', 'kiriminaja-official' ),
                'saveStalled' => __( 'Shipping update is taking too long. Reload checkout if it does not finish; your order has not been placed.', 'kiriminaja-official' ),
                'reloadCheckout' => __( 'Reload checkout', 'kiriminaja-official' ),
                'quoteRefreshFailed' => __( 'Instant prices could not be refreshed. Please retry before placing your order.', 'kiriminaja-official' ),
                'shippingSelectionChanged' => __( 'Shipping options changed. Please review and select your courier again before placing the order.', 'kiriminaja-official' ),
                'shippingSelectionUpdating' => __( 'Updating shipping options…', 'kiriminaja-official' ),
                'instantUnavailable' => __( 'Instant delivery is unavailable. Choose another method or update the shipping address.', 'kiriminaja-official' ),
                'saving' => __( 'Updating shipping totals…', 'kiriminaja-official' ),
                'updateFailed' => __( 'Shipping totals could not be updated. Please retry.', 'kiriminaja-official' ),
                'retry' => __( 'Retry', 'kiriminaja-official' ),
                'mapTitle' => __( 'Delivery pin', 'kiriminaja-official' ),
                'mapHelp' => __( 'Tap the map to place your delivery pin.', 'kiriminaja-official' ),
                'mapPlaced' => __( 'Delivery pin placed.', 'kiriminaja-official' ),
                'mapLocate' => __( 'Use my current location', 'kiriminaja-official' ),
                'mapUnavailable' => __( 'Map is unavailable in this checkout.', 'kiriminaja-official' ),
            ),
        );
    }
    /** Public map settings: initial viewport is not buyer-selected coordinates. */
    public function map_checkout_config(): array {
        $coverage_service = new \KiriminAjaOfficial\Services\InstantMapCoverageService();
        $coverage = function_exists( 'is_account_page' ) && is_account_page()
            ? $coverage_service->defaultCoverage()
            : $coverage_service->checkoutCoverage();
        $tiles = (string) apply_filters( 'kiriof_map_checkout_tiles_url', 'https://tile.openstreetmap.org/{z}/{x}/{y}.png' );
        if ( 0 !== strpos( $tiles, 'https://' ) ) {
            $tiles = 'https://tile.openstreetmap.org/{z}/{x}/{y}.png';
        }
        return array_merge( ( new \KiriminAjaOfficial\Services\GoogleMapsSettings() )->config(), array(
            'enabled' => (bool) apply_filters( 'kiriof_map_checkout_enabled', true ),
            'defaultCenter' => array( -6.2088, 106.8456 ),
            'coverage' => $coverage,
            'zoom' => 13,
            'tiles' => $tiles,
            'attribution' => wp_kses_post( (string) apply_filters( 'kiriof_map_checkout_attribution', '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors' ) ),
            'i18n' => array(
                'mapTitle' => __( 'Delivery pin', 'kiriminaja-official' ),
                'mapHelp' => __( 'Delivery location map', 'kiriminaja-official' ),
                'mapDeviceNotice' => __( 'Current device location may differ from the delivery address. Check the pin and move it to the intended destination.', 'kiriminaja-official' ),
                'mapCoverage' => __( 'Instant coverage: 40 km straight-line from the pickup origin. Express addresses may be outside this area.', 'kiriminaja-official' ),
                'mapCoverageBadge' => __( 'Instant ≤ 40 km', 'kiriminaja-official' ),
                'mapOutsideRadius' => __( 'This pin is outside the 40 km Instant coverage area. You can still save this address for Express delivery.', 'kiriminaja-official' ),
                'mapKeyboard' => __( 'Use arrow keys to move the map. Press Enter to select the center location.', 'kiriminaja-official' ),
                'mapLocate' => __( 'Current location', 'kiriminaja-official' ),
                'mapLocating' => __( 'Requesting location permission…', 'kiriminaja-official' ),
                'mapPermission' => __( 'Location permission was denied. You can still choose a delivery pin on the map.', 'kiriminaja-official' ),
                'mapLocationFailed' => __( 'Your location is unavailable or the request timed out. You can still choose a delivery pin on the map.', 'kiriminaja-official' ),
                'mapInvalid' => __( 'This map location is invalid. Please choose another location.', 'kiriminaja-official' ),
                'mapPlaced' => __( 'Delivery pin placed.', 'kiriminaja-official' ),
                'mapMoving' => __( 'Move the map to position your delivery pin…', 'kiriminaja-official' ),
                'mapUnavailable' => __( 'Map unavailable. You can continue with your shipping address.', 'kiriminaja-official' ),
            ),
        ) );
    }

    /** Google is loaded asynchronously by the map bundle; Leaflet remains local. */
    public function register_map_provider_assets(): void {
        $leaflet = 'leaflet' === ( new \KiriminAjaOfficial\Services\GoogleMapsSettings() )->config()['provider'];
        if ( $leaflet ) {
            if ( ! wp_script_is( 'kiriof-leaflet', 'registered' ) ) {
                wp_register_script( 'kiriof-leaflet', $this->plugin_url . 'assets/lib/leaflet/leaflet.js', array(), '2.0.0-beta.5', true );
            }
            if ( ! wp_style_is( 'kiriof-leaflet', 'registered' ) ) {
                wp_register_style( 'kiriof-leaflet', $this->plugin_url . 'assets/lib/leaflet/leaflet.css', array(), '2.0.0-beta.5' );
            }
        }
        if ( ! wp_script_is( 'kiriof-map-provider', 'registered' ) ) {
            wp_register_script( 'kiriof-map-provider', false, $leaflet ? array( 'kiriof-leaflet' ) : array(), KIRIOF_VERSION, true );
        }
    }

    private function map_style_dependencies(): array {
        return 'leaflet' === ( new \KiriminAjaOfficial\Services\GoogleMapsSettings() )->config()['provider'] ? array( 'kiriof-leaflet' ) : array();
    }

    /** Shared IIFE state/map factories have no WordPress or Blocks dependency. */
    private function register_buyer_state_assets(): void {
        if ( ! wp_script_is( 'kiriof-buyer-state', 'registered' ) ) {
            $path = 'assets/buyer/dist/kiriminaja-buyer-state.js';
            wp_register_script( 'kiriof-buyer-state', $this->plugin_url . $path, array(), file_exists( KIRIOF_DIR . $path ) ? (string) filemtime( KIRIOF_DIR . $path ) : KIRIOF_VERSION, true );
        }
        foreach ( array( 'kiriof-checkout-session', 'kiriof-shipping-selection', 'kiriof-map-checkout-classic', 'kiriof-classic-checkout-core' ) as $handle ) {
            if ( ! wp_script_is( $handle, 'registered' ) ) {
                wp_register_script( $handle, false, array( 'kiriof-buyer-state' ), KIRIOF_VERSION, true );
            }
        }
    }

    /** Register once for native Blocks and the legacy frontend fallback. */
    public function register_buyer_checkout_assets( bool $localize = false ): void {
        $this->register_buyer_state_assets();
        $this->register_map_provider_assets();
        $scripts = array(
            'kiriof-buyer-blocks' => array( 'assets/buyer/dist/kiriminaja-buyer-blocks.js', array( 'kiriof-buyer-state', 'wp-element', 'wp-data', 'wp-plugins', 'wc-blocks-checkout', 'wc-settings', 'kiriof-map-provider' ) ),
            'kiriof-buyer-checkout' => array( false, array( 'kiriof-buyer-blocks' ) ),
            'kiriof-map-checkout' => array( false, array( 'kiriof-buyer-blocks' ) ),
            'kiriof-address-presentation' => array( false, array( 'kiriof-buyer-blocks' ) ),
            'kiriof-block-checkout' => array( false, array( 'kiriof-buyer-blocks' ) ),
            'kiriof-map-checkout-editor' => array( 'blocks/map-checkout/edit.js', array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-i18n' ) ),
            'kiriof-checkout-district-editor' => array( 'blocks/checkout-district/edit.js', array( 'wp-blocks', 'wp-block-editor', 'wp-element', 'wp-i18n' ) ),
        );
        foreach ( $scripts as $handle => $asset ) {
            if ( ! wp_script_is( $handle, 'registered' ) ) {
                $asset_path = KIRIOF_DIR . $asset[0];
                $asset_version = $asset[0] && file_exists( $asset_path ) ? (string) filemtime( $asset_path ) : KIRIOF_VERSION;
                wp_register_script( $handle, false === $asset[0] ? false : $this->plugin_url . $asset[0], $asset[1], $asset_version, true );
            }
        }
        if ( function_exists( 'wp_set_script_translations' ) ) {
            foreach ( array( 'kiriof-map-checkout-editor', 'kiriof-checkout-district-editor' ) as $editor_handle ) {
                wp_set_script_translations( $editor_handle, 'kiriminaja-official', KIRIOF_DIR . 'lang' );
            }
        }

        if ( ! wp_style_is( 'kiriof-buyer-checkout', 'registered' ) ) {
            $style_path = KIRIOF_DIR . 'assets/buyer/css/kiriof-buyer-checkout.css';
            wp_register_style( 'kiriof-buyer-checkout', $this->plugin_url . 'assets/buyer/css/kiriof-buyer-checkout.css', $this->map_style_dependencies(), file_exists( $style_path ) ? (string) filemtime( $style_path ) : KIRIOF_VERSION );
        }
        if ( $localize ) {
            $data = wp_scripts()->get_data( 'kiriof-buyer-blocks', 'data' );
            $needs_map = ! is_string( $data ) || false === strpos( $data, 'kiriofMapCheckoutConfig' );
            $needs_buyer = ! is_string( $data ) || false === strpos( $data, 'kiriofBuyerCheckoutConfig' );
            if ( $needs_buyer ) {
                $buyer_config = $this->buyer_checkout_config();
            }
            if ( $needs_map ) {
                wp_localize_script( 'kiriof-buyer-blocks', 'kiriofMapCheckoutConfig', $needs_buyer ? $buyer_config['map'] : $this->map_checkout_config() );
            }
            if ( $needs_buyer ) {
                wp_localize_script( 'kiriof-buyer-blocks', 'kiriofBuyerCheckoutConfig', $buyer_config );
            }
            $coupon_data = wp_scripts()->get_data( 'kiriof-buyer-blocks', 'data' );
            if ( ! is_string( $coupon_data ) || false === strpos( $coupon_data, 'kiriofBlockCheckoutStrings' ) ) {
                wp_localize_script( 'kiriof-buyer-blocks', 'kiriofBlockCheckoutStrings', array(
                    /* translators: 1: shipping coupon code, 2: other applied coupon codes. */
                    'couponCombined' => __( 'Shipping discount "%1$s" applied and combined with: %2$s.', 'kiriminaja-official' ),
                    /* translators: %s: shipping coupon code. */
                    'couponApplied' => __( 'Shipping discount "%s" applied to your cart.', 'kiriminaja-official' ),
                ) );
            }
        }
    }

    /** Register Classic checkout without a dependency on WooCommerce Blocks APIs. */
    public function register_classic_checkout_assets( bool $localize = false ): void {
        $this->register_buyer_state_assets();
        $this->register_map_provider_assets();
        $scripts = array(
            'kiriof-classic-checkout' => array( 'assets/buyer/dist/kiriminaja-buyer-pin.js', array( 'jquery', 'kiriof-buyer-state', 'kiriof-map-provider' ) ),
        );
        foreach ( $scripts as $handle => $asset ) {
            if ( ! wp_script_is( $handle, 'registered' ) ) {
                $asset_path = KIRIOF_DIR . $asset[0];
                $asset_version = $asset[0] && file_exists( $asset_path ) ? (string) filemtime( $asset_path ) : KIRIOF_VERSION;
                wp_register_script( $handle, false === $asset[0] ? false : $this->plugin_url . $asset[0], $asset[1], $asset_version, true );
            }
        }
        $styles = array(
            'kiriof-classic-checkout' => array( 'assets/buyer/css/kiriof-classic-checkout.css', $this->map_style_dependencies() ),
        );
        foreach ( $styles as $handle => $asset ) {
            if ( ! wp_style_is( $handle, 'registered' ) ) {
                $asset_path = KIRIOF_DIR . $asset[0];
                wp_register_style( $handle, $this->plugin_url . $asset[0], $asset[1], file_exists( $asset_path ) ? (string) filemtime( $asset_path ) : KIRIOF_VERSION );
            }
        }
        if ( $localize ) {
            $data = wp_scripts()->get_data( 'kiriof-classic-checkout', 'data' );
            if ( ! is_string( $data ) || false === strpos( $data, 'kiriofClassicCheckoutConfig' ) ) {
                $config = $this->buyer_checkout_config();
                // Classic checkout does not require Store API registration support.
                $config['enabled'] = $this->classic_instant_enabled();
                $config['ownsDistrict'] = false;
                $session = function_exists( 'WC' ) && WC() ? WC()->session : null;
                $config['savedPinDrafts'] = $session ? \KiriminAjaOfficial\Services\ClassicPinDraftService::initialPoints( $session ) : array();
                $config['i18n']['pinSaveFailed'] = __( 'Could not save the delivery pin. Please retry.', 'kiriminaja-official' );
                $config['i18n']['pinSaving'] = __( 'Saving delivery pin…', 'kiriminaja-official' );
                $config['i18n']['pinCompleteAddress'] = __( 'Pin saved. Complete your address and subdistrict to check shipping.', 'kiriminaja-official' );
                $config['i18n']['pinOutsideCoverage'] = __( 'Pin saved. This location is outside the 40 km Instant delivery area. You can still use regular shipping.', 'kiriminaja-official' );
                $config['i18n']['pinPostcodeRequired'] = __( 'Enter a 5-digit postcode to save the delivery pin.', 'kiriminaja-official' );
                $config['i18n']['pinDistrictRequired'] = __( 'Select a subdistrict to save the delivery pin.', 'kiriminaja-official' );
                $config['i18n']['pinAddressRequired'] = __( 'Complete the street, city and province to save the delivery pin.', 'kiriminaja-official' );
                $config['pinErrors'] = array(
                    'kiriof_pin_instant_disabled' => __( 'Instant delivery is not enabled.', 'kiriminaja-official' ),
                    'kiriof_pin_address_mismatch' => __( 'The delivery pin country or postcode does not match the checkout address. Please select the pin again.', 'kiriminaja-official' ),
                    'kiriof_pin_snapshot_mismatch' => __( 'The delivery pin address has changed. Please select the pin again.', 'kiriminaja-official' ),
                    'kiriof_pin_district_mismatch' => __( 'The selected subdistrict has changed. Please select the delivery pin again.', 'kiriminaja-official' ),
                    'kiriof_pin_district_changed' => __( 'The selected subdistrict changed while verifying the delivery pin. Please try again.', 'kiriminaja-official' ),
                    'kiriof_pin_district_not_mapped' => __( 'The selected subdistrict does not belong to the delivery pin postcode. Please select the subdistrict again.', 'kiriminaja-official' ),
                    'kiriof_pin_lookup_unavailable' => __( 'Could not verify the delivery pin subdistrict. Please try again.', 'kiriminaja-official' ),
                    'kiriof_pin_invalid_coordinates' => __( 'The delivery pin coordinates or address snapshot are invalid. Please select the pin again.', 'kiriminaja-official' ),
                    'kiriof_pin_invalid_destination' => __( 'The delivery pin destination is invalid. Please select it again.', 'kiriminaja-official' ),
                    'kiriof_pin_invalid_scope' => __( 'The delivery pin address scope is invalid.', 'kiriminaja-official' ),
                    'kiriof_pin_checkout_unavailable' => __( 'The checkout session is not available for a delivery pin. Please refresh checkout.', 'kiriminaja-official' ),
                );
                $config['i18n']['contactInformation'] = __( 'Contact Information', 'kiriminaja-official' );
                $config['needsShipping'] = function_exists( 'WC' ) && WC() && WC()->cart ? WC()->cart->needs_shipping() : true;
                wp_localize_script( 'kiriof-classic-checkout', 'kiriofClassicCheckoutConfig', $config );
            }
            $map_data = wp_scripts()->get_data( 'kiriof-classic-checkout', 'data' );
            if ( ! is_string( $map_data ) || false === strpos( $map_data, 'kiriofMapCheckoutConfig' ) ) {
                wp_localize_script( 'kiriof-classic-checkout', 'kiriofMapCheckoutConfig', isset( $config ) ? $config['map'] : $this->map_checkout_config() );
            }
        }
    }

    /** Only the editable shortcode checkout is owned by the Classic adapter. */
    private function isClassicCheckoutPage(): bool {
        return function_exists( 'is_checkout' ) && is_checkout()
            && ! $this->isBlockCartOrCheckoutPage()
            && ! ( function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'order-received' ) );
    }

    /** Add Enqueue CSS & JS*/
    function enqueueWp(){
        // Only load on pages where the plugin's UI actually runs: cart, checkout,
        // account pages, and anywhere the [kiriminaja_tracking] shortcode is used.
        if ( ! $this->shouldEnqueueFront() ) {
            return;
        }

        wp_enqueue_script( 'select2' );
        wp_enqueue_style( 'select2' );
        $front_style = KIRIOF_DIR . 'assets/buyer/css/kj-wp-style.css';
        wp_enqueue_style( 'kiriof-style', $this->plugin_url . 'assets/buyer/css/kj-wp-style.css', array(), file_exists( $front_style ) ? (string) filemtime( $front_style ) : KIRIOF_VERSION, 'all' );
        wp_enqueue_style( 'kiriof-badge-style', $this->plugin_url . 'assets/admin/css/kj-badge.css', array( 'kiriof-style' ), KIRIOF_VERSION, 'all' );

        // Tracking shortcode-specific styles. Loaded as a real stylesheet so the
        // rules are present in <head> by the time [kiriminaja-tracking-front-page]
        // (or its legacy alias [wp-tracking-front-page]) renders inside
        // the_content. wp_add_inline_style from the shortcode handler runs after
        // wp_head and would be silently dropped.
        if ( $this->isTrackingPage() ) {
            wp_enqueue_style(
                'kiriof-tracking-style',
                $this->plugin_url . 'assets/buyer/css/kj-tracking.css',
                array( 'kiriof-style' ),
                KIRIOF_VERSION,
                'all'
            );

        }

        // Option 1: Manually enqueue the wp-util library.
        wp_enqueue_script( 'wp-util' );
        // Option 2: Make wp-util a dependency of your script (usually better).
        wp_enqueue_script(
            'kiriof-script',
            $this->plugin_url . 'assets/buyer/js/kj-wp-script.js',
            array( 'wp-util', 'jquery', 'select2' ),
            KIRIOF_VERSION,
            array( 'in_footer' => true )
        );
        $legacy_dependencies = $this->isBlockCartOrCheckoutPage() ? array( 'kiriof-script', 'kiriof-buyer-checkout' ) : ( $this->isClassicCheckoutPage() && $this->classic_instant_enabled() ? array( 'kiriof-script', 'kiriof-classic-checkout' ) : array( 'kiriof-script' ) );
        $this->register_buyer_state_assets();
        if ( $this->isClassicCheckoutPage() ) { $legacy_dependencies[] = 'kiriof-shipping-selection'; }
        foreach ( array( 'state', 'blocks-compatibility', 'classic-district', 'shipping-payment' ) as $module ) {
            $handle = 'kiriof-checkout-' . $module;
            $relative_path = 'assets/buyer/js/checkout/' . $module . '.js';
            wp_register_script( $handle, $this->plugin_url . $relative_path, $legacy_dependencies, (string) filemtime( KIRIOF_DIR . $relative_path ), array( 'in_footer' => true ) );
            $legacy_dependencies = array( $handle );
        }
        if ( $this->isClassicCheckoutPage() ) {
            wp_register_style( 'kiriof-classic-choices', $this->plugin_url . 'assets/buyer/dist/kiriminaja-buyer-classic.css', array( 'kiriof-style' ), file_exists( KIRIOF_DIR . 'assets/buyer/dist/kiriminaja-buyer-classic.css' ) ? (string) filemtime( KIRIOF_DIR . 'assets/buyer/dist/kiriminaja-buyer-classic.css' ) : KIRIOF_VERSION );
            wp_register_style( 'kiriof-classic-shipping-layout', $this->plugin_url . 'assets/buyer/css/kiriof-classic-choices.css', array( 'kiriof-classic-choices' ), (string) filemtime( KIRIOF_DIR . 'assets/buyer/css/kiriof-classic-choices.css' ) );
            wp_register_script( 'kiriof-classic-choices', $this->plugin_url . 'assets/buyer/dist/kiriminaja-buyer-classic.js', array_merge( $legacy_dependencies, array( 'kiriof-buyer-state', 'wc-country-select' ) ), file_exists( KIRIOF_DIR . 'assets/buyer/dist/kiriminaja-buyer-classic.js' ) ? (string) filemtime( KIRIOF_DIR . 'assets/buyer/dist/kiriminaja-buyer-classic.js' ) : KIRIOF_VERSION, array( 'in_footer' => true ) );
            $legacy_dependencies[] = 'kiriof-classic-choices';
            wp_register_script( 'kiriof-classic-shipping-options', $this->plugin_url . 'assets/buyer/js/checkout/shipping-options.js', $legacy_dependencies, (string) filemtime( KIRIOF_DIR . 'assets/buyer/js/checkout/shipping-options.js' ), array( 'in_footer' => true ) );
            $legacy_dependencies[] = 'kiriof-classic-shipping-options';
            wp_enqueue_style( 'kiriof-classic-shipping-layout' );
        }
        wp_register_script(
            'kiriof-form-billing-address',
            $this->plugin_url . 'assets/buyer/js/form-billing-address.js',
            $legacy_dependencies,
            (string) filemtime( KIRIOF_DIR . 'assets/buyer/js/form-billing-address.js' ),
            array( 'in_footer' => true )
        );
        if ( function_exists( 'is_account_page' ) && is_account_page() && function_exists( 'is_wc_endpoint_url' ) && is_wc_endpoint_url( 'edit-address' ) && 'shipping' !== get_query_var( 'edit-address' ) ) {
            wp_enqueue_script(
                'kiriof-account-address',
                KIRIOF_URL . 'assets/buyer/js/account-address.js',
                array( 'kiriof-script', 'jquery', 'select2' ),
                KIRIOF_VERSION,
                array( 'in_footer' => true )
            );
            wp_localize_script(
                'kiriof-account-address',
                'kiriofAccountAddress',
                array(
                    'selectOption' => __( 'Select Option', 'kiriminaja-official' ),
                )
            );

			if ( $is_order_screen ) {
				$order_metabox_script = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-order-metabox.js';
				if ( file_exists( $order_metabox_script ) ) {
					wp_enqueue_script( 'kiriof-order-metabox', $this->plugin_url . 'assets/admin/dist/kiriminaja-order-metabox.js', array( 'kiriof-cod-adjustment' ), (string) filemtime( $order_metabox_script ), true );
					wp_script_add_data( 'kiriof-order-metabox', 'type', 'module' );
				}
			}
        }

        // Localize script to pass ajax URL and nonce
        wp_localize_script(
            'kiriof-script',
            'kiriofAjax',
            array(
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( KIRIOF_NONCE ),
                'destination_nonce' => wp_create_nonce( 'kiriof-destination' ),
                'update_checkout_nonce' => wp_create_nonce( 'kiriof-update-checkout' ),
            )
        );

        if ( $this->isTrackingPage() ) {
            $tracking_path = 'assets/buyer/dist/kiriminaja-buyer-tracking.js';
            wp_enqueue_script(
                'kiriof-tracking-script',
                $this->plugin_url . $tracking_path,
                array( 'kiriof-script' ),
                file_exists( KIRIOF_DIR . $tracking_path ) ? (string) filemtime( KIRIOF_DIR . $tracking_path ) : KIRIOF_VERSION,
                array( 'in_footer' => true )
            );

            wp_localize_script(
                'kiriof-tracking-script',
                'kiriofTracking',
                array(
                    'i18n' => array(
                        'orderNumber' => __( 'Nomor Order', 'kiriminaja-official' ),
                        'awbNumber'   => __( 'Nomor Resi', 'kiriminaja-official' ),
                        'courier'     => __( 'Kurir', 'kiriminaja-official' ),
                        'notFound'    => __( 'Order tidak ditemukan', 'kiriminaja-official' ),
                    ),
                )
            );
        }

        if ( $this->isClassicCheckoutPage() && $this->classic_instant_enabled() ) {
            $this->register_classic_checkout_assets( true );
            wp_enqueue_script( 'kiriof-classic-checkout' );
            wp_enqueue_style( 'kiriof-classic-checkout' );
        }

        if ( $this->isBlockCartOrCheckoutPage() ) {
            $this->register_buyer_checkout_assets( true );
            wp_enqueue_script( 'kiriof-buyer-checkout' );
            wp_enqueue_script( 'kiriof-map-checkout' );
            wp_enqueue_style( 'kiriof-buyer-checkout' );
        }
    }

    private function isBlockCartOrCheckoutPage() {
        global $post;
        if ( function_exists( 'has_block' ) && $post && ( has_block( 'woocommerce/checkout', $post ) || has_block( 'woocommerce/cart', $post ) ) ) {
            return true;
        }
        return false;
    }

    private function isTrackingPage() {
        global $post;
        if (
            $post instanceof \WP_Post
            && (
                has_shortcode( (string) $post->post_content, 'kiriminaja-tracking-front-page' )
                || has_shortcode( (string) $post->post_content, 'wp-tracking-front-page' )
            )
        ) {
            return true;
        }

        $tracking_page_id = function_exists( 'kiriof_get_tracking_page_id' ) ? kiriof_get_tracking_page_id() : 0;
        if ( $tracking_page_id > 0 && is_page( $tracking_page_id ) ) {
            return true;
        }

        return false;
    }

    /**
     * Whether the frontend assets should be enqueued on the current request.
     * Restricts output to WooCommerce commerce pages and tracking shortcode pages
     * to satisfy Plugin Check EnqueuedScriptsScope / EnqueuedStylesScope rules.
     *
     * @return bool
     */
    private function shouldEnqueueFront() {
        if ( $this->isBlockCartOrCheckoutPage() ) {
            return true;
        }
        // WooCommerce commerce pages.
        if ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) ) {
            return true;
        }

        // Tracking shortcode page (used by the public tracking front page).
        // Accepts the legacy [wp-tracking-front-page] alias for backward
        // compatibility with pages created by older plugin versions.
        if ( $this->isTrackingPage() ) {
            return true;
        }

        /**
         * Filters whether to force-enqueue the KiriminAja frontend assets.
         *
         * Useful for themes or plugins with custom checkout templates that
         * need the shipping UI outside the standard WooCommerce pages.
         *
         * @param bool $enqueue Whether to enqueue the frontend assets. Default false.
         */
        return (bool) apply_filters( 'kiriof_enqueue_frontend_assets', false );
    }
    
    function enqueueAdmin(){
        $page   = filter_input( INPUT_GET, 'page', FILTER_SANITIZE_SPECIAL_CHARS );
        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        $screen_id = $screen ? $screen->id : '';

		if ( 'kiriminaja-onboarding' === $page || 'kiriminaja_page_kiriminaja-onboarding' === $screen_id ) {
			$this->enqueueOnboarding();
			return;
		}

        $is_plugin_page = in_array( $page, array(
            'kiriminaja-home',
            'kiriminaja-setting',
            'kiriminaja-transaction',
            'kiriminaja-transaction-detail',
            'kiriminaja-request-pickup',
        ), true );

        $is_order_screen = in_array( $screen_id, array( 'shop_order', 'woocommerce_page_wc-orders' ), true );

        $tab = filter_input( INPUT_GET, 'tab', FILTER_SANITIZE_SPECIAL_CHARS );
        $is_wc_general_settings    = 'woocommerce_page_wc-settings' === $screen_id
                                     && ( 'general' === $tab || '' === $tab || null === $tab );

        if ( ! $is_plugin_page && ! $is_order_screen && ! $is_wc_general_settings ) {
            return;
        }

        // Heartbeat is already loaded by WP admin. We hook into it to push
        // a fresh nonce back to the client so long-idle pages don't 403.
        add_filter( 'heartbeat_received', array( $this, 'kiriof_heartbeat_nonce_refresh' ), 10, 2 );
        // Ensure the heartbeat script is present (it usually is in admin,
        // but an explicit enqueue is harmless and guarantees availability).
        wp_enqueue_script( 'heartbeat' );

        wp_enqueue_style( 'list-tables' );
        add_filter( 'admin_body_class', static function ( string $classes ): string {
            return trim( $classes . ' kiriof-admin' );
        } );
        
        wp_enqueue_style( 'kiriof-style', $this->plugin_url . 'assets/admin/css/kj-admin-style.css', array(), KIRIOF_VERSION, 'all' );
        $this->enqueue_kiriof_design_system();
        wp_enqueue_style( 'kiriof-badge-style', $this->plugin_url . 'assets/admin/css/kj-badge.css', array( 'kiriof-style', 'kiriof-component-style' ), KIRIOF_VERSION, 'all' );



        // Lists can navigate into detail through the workspace without a full reload.
        $needs_leaflet = 'leaflet' === ( new \KiriminAjaOfficial\Services\GoogleMapsSettings() )->config()['provider'] && ( in_array( $page, array( 'kiriminaja-home', 'kiriminaja-setting', 'kiriminaja-transaction', 'kiriminaja-transaction-detail', 'kiriminaja-request-pickup', 'kiriminaja-request-pickup-detail' ), true ) || $is_wc_general_settings );

        if ( $needs_leaflet ) {
            wp_enqueue_style( 'kiriof-leaflet-style', $this->plugin_url . 'assets/lib/leaflet/leaflet.css', array(), '2.0.0-beta.5' );
            wp_register_script( 'kiriof-leaflet-script', $this->plugin_url . 'assets/lib/leaflet/leaflet.js', array(), '2.0.0-beta.5', true );
        }

        // Workspace pages load Leaflet when a map opens. Legacy scripts read window.L directly.
        $section       = sanitize_key( (string) filter_input( INPUT_GET, 'section', FILTER_SANITIZE_SPECIAL_CHARS ) );
        $is_workspace  = $is_plugin_page && ( 'kiriminaja-setting' !== $page || in_array( $section, \KiriminAjaOfficial\Services\WorkspaceAssets::SETTINGS_SECTIONS, true ) );
        $eager_leaflet = $needs_leaflet && ! $is_workspace;
        if ( $eager_leaflet ) {
            wp_enqueue_script( 'kiriof-leaflet-script' );
        }

        $kiriof_script_dependencies = array( 'jquery', 'select2' );
        if ( $is_wc_general_settings ) {
            $map_bridge_path = 'assets/buyer/dist/kiriminaja-buyer-admin-maps.js';
            wp_enqueue_script( 'kiriof-admin-maps', $this->plugin_url . $map_bridge_path, array(), file_exists( KIRIOF_DIR . $map_bridge_path ) ? (string) filemtime( KIRIOF_DIR . $map_bridge_path ) : KIRIOF_VERSION, true );
            wp_localize_script( 'kiriof-admin-maps', 'kiriofAdminMapsConfig', ( new \KiriminAjaOfficial\Services\GoogleMapsSettings() )->config() );
            $kiriof_script_dependencies[] = 'kiriof-admin-maps';
        }
        if ( $eager_leaflet ) {
            $kiriof_script_dependencies[] = 'kiriof-leaflet-script';
        }

        wp_enqueue_script( 'kiriof-script', $this->plugin_url . 'assets/admin/js/kj-admin-script.js', $kiriof_script_dependencies, KIRIOF_VERSION, true );
		$this->enqueue_money_format_config( 'kiriof-script' );
        if ( $needs_leaflet && $is_workspace ) {
            $this->publish_leaflet_url( 'kiriof-script' );
        }
        
        // Localize script to pass ajax URL and nonce
        wp_localize_script(
            'kiriof-script',
            'kiriofAjax',
            array(
                'ajaxurl' => admin_url( 'admin-ajax.php' ),
                'nonce'   => wp_create_nonce( KIRIOF_NONCE ),
                'destination_nonce' => wp_create_nonce( 'kiriof-destination' ),
                'update_checkout_nonce' => wp_create_nonce( 'kiriof-update-checkout' ),
            )
        );
        
        if ( in_array( $page, array( 'kiriminaja-transaction', 'kiriminaja-transaction-detail' ), true ) ) {
            wp_enqueue_style( 'woocommerce_admin_styles' );
			$workspace_script = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-admin-workspace.js';
			$this->enqueue_workspace_style();
            $this->enqueue_workspace_script( $workspace_script );
        }

        /** Select 2 - use WooCommerce's bundled copy */
        wp_enqueue_script( 'select2' );

        // WooCommerce only registers the 'select2' style handle on the
        // frontend (WC_Frontend_Scripts). On admin pages it is missing,
        // so register it ourselves from WC's bundled CSS file.
        if ( ! wp_style_is( 'select2', 'registered' ) && defined( 'WC_PLUGIN_FILE' ) ) {
            // Always check for WC_VERSION in the global namespace
            $wc_version = defined('WC_VERSION') ? \WC_VERSION : null;
            if ( ! $wc_version && function_exists('get_plugin_data') ) {
                $plugin_data = get_plugin_data( WC_PLUGIN_FILE );
                $wc_version = isset($plugin_data['Version']) ? $plugin_data['Version'] : ( defined('KIRIOF_VERSION') ? KIRIOF_VERSION : '1.0.0' );
            }
            if ( ! $wc_version ) {
                $wc_version = defined('KIRIOF_VERSION') ? KIRIOF_VERSION : '1.0.0';
            }
            wp_register_style(
                'select2',
                plugin_dir_url( WC_PLUGIN_FILE ) . 'assets/css/select2.css',
                array(),
                $wc_version
            );
        }
        wp_enqueue_style( 'select2' );

        // Override WP admin CSS rules that break Select2 rendering.
        wp_add_inline_style( 'select2', '
            .select2-container .select2-selection--multiple .select2-selection__rendered > li { margin-bottom: 0; }
            .select2-container .select2-selection--multiple .select2-selection__choice__remove { min-height: auto; line-height: 1; }
            .select2-container .select2-search--inline .select2-search__field { border: none; box-shadow: none; background-color: transparent; }
        ' );

        /**
         * COD Adjustment JS — enqueued on the order edit screen and transaction process page.
         */
        if ( $is_order_screen ) {
            wp_enqueue_script(
                'kiriof-cod-adjustment',
                $this->plugin_url . 'assets/js/kiriof-cod-adjustment.js',
                array( 'jquery', 'backbone', 'wc-backbone-modal' ),
                KIRIOF_VERSION,
                true
            );
            wp_localize_script(
                'kiriof-cod-adjustment',
                'kiriofCodAdj',
                array(
                    'ajaxUrl'       => admin_url( 'admin-ajax.php' ),
                    'nonce'         => wp_create_nonce( KIRIOF_NONCE ),
                    'hintMin'       => __( 'Minimum {min} to avoid COD Settlement deficit', 'kiriminaja-official' ),
                    'hintMax'       => __( 'Must not exceed {max}', 'kiriminaja-official' ),
                    'hintPayout'    => __( 'Estimated payout must not be negative', 'kiriminaja-official' ),
                    'processing'    => __( 'Processing…', 'kiriminaja-official' ),
                    'confirm'       => __( 'Confirm & Process', 'kiriminaja-official' ),
                    'cancelConfirm' => __( 'Are you sure you want to cancel this deficit COD order? This cannot be undone.', 'kiriminaja-official' ),
                    'hintCodInvalid' => __( 'Please correct the COD value.', 'kiriminaja-official' ),
                    'errorGeneral'  => __( 'An error occurred.', 'kiriminaja-official' ),
                )
            );
        }


        if ( in_array( $page, array( 'kiriminaja-home', 'kiriminaja-request-pickup' ), true ) ) {
			$workspace_script = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-admin-workspace.js';
			$this->enqueue_workspace_style();
			$this->enqueue_workspace_script( $workspace_script );
        }

   
    }

	private function enqueueOnboarding(): void {
		$this->register_map_provider_assets();
		$needs_leaflet = 'leaflet' === ( new \KiriminAjaOfficial\Services\GoogleMapsSettings() )->config()['provider'];
		if ( $needs_leaflet ) {
			wp_enqueue_style( 'kiriof-leaflet' );
		}
		$progress_script = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-onboarding-progress.js';
		if ( file_exists( $progress_script ) ) {
			$progress_style = KIRIOF_DIR . 'assets/admin/dist/kiriminaja-onboarding-progress.css';
			$this->enqueue_kiriof_design_system();
			if ( file_exists( $progress_style ) ) {
				wp_enqueue_style(
					'kiriof-onboarding-progress',
					$this->plugin_url . 'assets/admin/dist/kiriminaja-onboarding-progress.css',
					wp_style_is( 'kiriof-component-style', 'enqueued' ) ? array( 'kiriof-component-style' ) : array(),
					(string) filemtime( $progress_style )
				);
			}
			wp_enqueue_script(
				'kiriof-onboarding-progress',
				$this->plugin_url . 'assets/admin/dist/kiriminaja-onboarding-progress.js',
				array(),
				(string) filemtime( $progress_script ),
				true
			);
			wp_script_add_data( 'kiriof-onboarding-progress', 'type', 'module' );
			$this->enqueue_money_format_config( 'kiriof-onboarding-progress' );
			if ( $needs_leaflet ) {
				$this->publish_leaflet_url( 'kiriof-onboarding-progress' );
			}
		}
	}

	/**
	 * Tell the bundle where Leaflet is, so it can load it when a map opens.
	 *
	 * @param string $handle Script that needs the URL.
	 * @return void
	 */
	private function publish_leaflet_url( string $handle ): void {
		wp_add_inline_script( $handle, 'window.kiriofLeafletUrl = ' . wp_json_encode( $this->plugin_url . 'assets/lib/leaflet/leaflet.js?ver=2.0.0-beta.5', JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT ) . ';', 'before' );
	}

    /**
     * Heartbeat API callback: returns a fresh nonce so long-idle admin pages
     * can keep making valid AJAX requests without a full page reload.
     *
     * The client-side listener (in the first inline script block of each
     * admin template) writes the returned value back into kiriofAjax.nonce,
     * which every AJAX call already references.
     *
     * @param array $response Heartbeat response data.
     * @param array $data     Heartbeat request data.
     * @return array
     */
    public function kiriof_heartbeat_nonce_refresh( $response, $data ) {
        if ( ! empty( $data['kiriof_nonce_check'] ) ) {
            $response['kiriof_new_nonce'] = wp_create_nonce( KIRIOF_NONCE );
        }
        return $response;
    }
}
