<?php
namespace KiriminAjaOfficial\Pages;

// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use \KiriminAjaOfficial\Base\BaseInit;
use \KiriminAjaOfficial\Base\PageGenerator;
use KiriminAjaOfficial\Contracts\ProductVolumetricReadinessRepositoryInterface;
use KiriminAjaOfficial\Contracts\TrackingPageRepositoryInterface;
use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Services\WooCommerceShippingMethodRegistrationService;
class Admin extends BaseInit{
    private readonly ProductVolumetricReadinessRepositoryInterface $product_readiness_repository;
    private readonly TrackingPageRepositoryInterface $tracking_page_repository;
    private readonly SettingRepository $setting_repository;
    private WooCommerceShippingMethodRegistrationService $shipping_method_registration_service;

    public function __construct(
        ProductVolumetricReadinessRepositoryInterface $product_readiness_repository,
        TrackingPageRepositoryInterface $tracking_page_repository,
        SettingRepository $setting_repository,
        WooCommerceShippingMethodRegistrationService $shipping_method_registration_service
    ) {
        parent::__construct();
        $this->product_readiness_repository = $product_readiness_repository;
        $this->tracking_page_repository = $tracking_page_repository;
        $this->setting_repository = $setting_repository;
        $this->shipping_method_registration_service = $shipping_method_registration_service;
    }

	public function kiriof_prepare_settings_workspace( $screen = null ): void {
		if ( ! $this->is_settings_workspace() ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
		remove_all_actions( 'network_admin_notices' );
		remove_all_actions( 'user_admin_notices' );
	}

	public function kiriof_prepare_transactions_workspace( $screen = null ): void {
		unset( $screen );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		if ( 'kiriminaja-transaction' !== $page ) {
			return;
		}

		remove_all_actions( 'admin_notices' );
		remove_all_actions( 'all_admin_notices' );
	}

	public function kiriof_hide_transactions_screen_options( bool $show, $screen = null ): bool {
		unset( $screen );
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 'kiriminaja-transaction' === $page ? false : $show;
	}

	public function kiriof_hide_settings_screen_options( bool $show, $screen = null ): bool {
		unset( $screen );
		return $this->is_settings_workspace() ? false : $show;
	}

	private function is_settings_workspace(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin page routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return 'kiriminaja-setting' === $page;
	}

    public function register(){
        /** add pages*/
        
        $plugin_path = $this->plugin_path;

		// Per-page selection is handled inside the Svelte transactions workspace.
		add_action( 'current_screen', array( $this, 'kiriof_prepare_settings_workspace' ), 1 );
		add_filter( 'screen_options_show_screen', array( $this, 'kiriof_hide_settings_screen_options' ), 10, 2 );
		add_action( 'current_screen', array( $this, 'kiriof_prepare_transactions_workspace' ), 1 );
		add_filter( 'screen_options_show_screen', array( $this, 'kiriof_hide_transactions_screen_options' ), 10, 2 );
        if ( KIRIOF_ENABLE_KA_CREDIT ) {
            add_action( 'admin_bar_menu', array( $this, 'kiriof_add_credit_balance_admin_bar' ), 61 );
        }
        add_filter( 'set-screen-option', array( $this, 'kiriof_save_transaction_screen_options' ), 10, 3 );

        /**
         * Sub-pages are only registered when WooCommerce is active. Without
         * WooCommerce there is nothing meaningful to nest under the parent
         * "KiriminAja" menu, so we skip them entirely — otherwise WordPress
         * would auto-render a duplicate "KiriminAja" sub-link beneath the
         * top-level item (the legacy/"old plugin" UX issue users reported).
         *
         * The "Settings" entry re-uses the parent slug so that WordPress
         * replaces the auto-generated first sub-item and places it at the
         * bottom of the list instead.
         */
        $subPages = [];
        if( kiriof_check_woocommerce() ){
            $subPages = [
                // First entry, so the top-level menu opens it.
                [
                    'parent_slug'=>'kiriminaja-setting',
                    'page_title'=>__( 'KiriminAja Home', 'kiriminaja-official' ),
                    'menu_title'=>__( 'Home', 'kiriminaja-official' ),
                    'capability'=>'manage_woocommerce',
                    'menu_slug'=>'kiriminaja-home',
                    'callback'=> function() use ($plugin_path){
                        require_once $plugin_path.'templates/home/index.php';
                    }
                ],
                [
                    'parent_slug'=>'kiriminaja-setting',
                    'page_title'=>__( 'KiriminAja Transactions', 'kiriminaja-official' ),
                    'menu_title'=>__( 'Transactions', 'kiriminaja-official' ),
                    'capability'=>'manage_woocommerce',
                    'menu_slug'=>'kiriminaja-transaction',
                    'callback'=> function() use ($plugin_path){
                        require_once $plugin_path.'templates/transaction-process/index.php';
                    }
                ],
                [
                    'parent_slug'=>'kiriminaja-setting',
                    'page_title'=>__( 'Payments', 'kiriminaja-official' ),
                    'menu_title'=>__( 'Payments', 'kiriminaja-official' ),
                    'capability'=>'manage_woocommerce',
                    'menu_slug'=>'kiriminaja-request-pickup',
                    'callback'=> function() use ($plugin_path) {
                        require_once $plugin_path.'templates/request-pickup/index.php';
                    }
                ],

                [
                    'parent_slug'=>'kiriminaja-setting',
                    'page_title'=>__( 'Transaction Detail', 'kiriminaja-official' ),
                    'menu_title'=>__( 'Transaction Detail', 'kiriminaja-official' ),
                    'capability'=>'manage_woocommerce',
                    'menu_slug'=>'kiriminaja-transaction-detail',
                    'callback'=> function() use ($plugin_path) {
                        require_once $plugin_path.'templates/transaction-detail/index.php';
                    },
                    'hidden'=>true,
                ],
                [
                    'parent_slug'=>'kiriminaja-setting',
                    'page_title'=>__( 'KiriminAja Settings', 'kiriminaja-official' ),
                    'menu_title'=>__( 'Settings', 'kiriminaja-official' ),
                    'capability'=>'manage_woocommerce',
                    'menu_slug'=>'kiriminaja-setting',
                    'callback'=> function() use ($plugin_path){
                        require_once $plugin_path.'templates/setting/index.php';
                    }
                ]
            ];
        }
        
        
        (new PageGenerator())
            ->addPages([
                [
                    'page_title'=>'KiriminAja',
                    'menu_title'=> 'KiriminAja' . ( defined('KIRIOF_ENV') && KIRIOF_ENV !== 'prd' ? ' [' . strtoupper(KIRIOF_ENV) . ']' : '' ),
                    'capability'=>'manage_woocommerce',
                    'menu_slug'=>'kiriminaja-setting',
                    'callback'=> function() use ($plugin_path){
                        require_once $plugin_path.'templates/setting/index.php';
                    },
                    'icon_url'=>'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgdmlld0JveD0iMCAwIDEwMCAxMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxwYXRoIGQ9Ik03Ny41NjA4IDkuNDczOTNMNjYuMDUxOSA0NC40MzgyQzY1LjIzNzQgNDcuMjIxMiA2Mi45MzIyIDQ4LjI1NzIgNjEuMzQwNyA0Ni43Nzc5TDU4LjE0MzMgNDMuNjg5OUw1Ni42MzUyIDQyLjE1MDJMNDguMjQ2IDQ5Ljg5NzZDMzEuODczMyA2Ny42OTIgNDguNjYwNCA4NC40NzkxIDQ4LjY2MDQgODQuNDc5MUwyMi42OTg0IDU4LjUxNDJDMjIuNjA5MiA1OC40Mjc5IDIyLjUxMTMgNTguMzUzMSAyMi40MjUgNTguMjYzOEMyMi4zNTMxIDU4LjE5MTkgMjIuMjkyNiA1OC4xMTEzIDIyLjIyMzUgNTguMDM5NEwyMi4wNDUxIDU3Ljg2MDlMMjIuMDU5NSA1Ny44NTUyQzE3LjY5MDggNTMuMDE0NSAxOC4wNjIgNDUuODM5NyAyMi43MjQzIDQxLjE1NzNMMzkuMDY4MiAyNC40OTRMMzcuNjU4IDIzLjA1NUwzNC41MjM5IDIwLjIzNzVDMzIuOTI5NSAxOC43NTgyIDMzLjUxOTUgMTYuMDk2MSAzNS41ODMgMTUuNDQyOEw3My42MzgyIDYuODAzMTlDNzUuNzAxNiA2LjE0OTkgNzcuNjkzMiA3Ljk5NzU0IDc3LjU2NjYgOS40Nzk2OUw3Ny41NjA4IDkuNDczOTNaIiBmaWxsPSJ1cmwoI3BhaW50MF9saW5lYXJfNDVfMTIyNzIpIi8+CjxwYXRoIGQ9Ik03MS43MjQ2IDczLjM0NjdDNzYuNjU3NCA3OC4yNzM3IDc2LjcwMzQgODUuOTI5NyA3MS44ODI4IDkwLjcxQzY3LjA2MjIgOTUuNDkwMSA1OS41MzAxIDk1LjI1NjggNTQuNjMxOCA5MC4zNjcyTDQ4LjE0MjYgODMuOTE1QzQ1LjQzNzggODAuODU4MyAzMy42MzEzIDY1Ljc4MDMgNDguMjQ1MSA0OS44OTc1TDQ4LjI0NjEgNDkuODk2NUw3MS43MjQ2IDczLjM0NjdaTTIyLjIyMjcgNTguMDM5MUMyMi4yOTE3IDU4LjExMSAyMi4zNTE5IDU4LjE5MTcgMjIuNDIzOCA1OC4yNjM3QzIyLjUxMDEgNTguMzUyOCAyMi42MDgxIDU4LjQyNzQgMjIuNjk3MyA1OC41MTM3TDQwLjMyMTMgNzYuMTM5NkwyMi45OTUxIDU4LjkxNDFDMjIuNjU5MSA1OC41ODE5IDIyLjM0NiA1OC4yMzMgMjIuMDU0NyA1Ny44NzExTDIyLjIyMjcgNTguMDM5MVpNMjIuMDU4NiA1Ny44NTU1TDIyLjA0NDkgNTcuODU5NEMyMS45ODU3IDU3Ljc4NTYgMjEuOTI4NCA1Ny43MTA2IDIxLjg3MTEgNTcuNjM1N0MyMS45MzM2IDU3LjcwODMgMjEuOTk0IDU3Ljc4MzkgMjIuMDU4NiA1Ny44NTU1WiIgZmlsbD0idXJsKCNwYWludDFfbGluZWFyXzQ1XzEyMjcyKSIvPgo8ZGVmcz4KPGxpbmVhckdyYWRpZW50IGlkPSJwYWludDBfbGluZWFyXzQ1XzEyMjcyIiB4MT0iODkuNzU4MSIgeTE9IjI1LjMzMDciIHgyPSIxMS4yOTgyIiB5Mj0iNjUuODQyMiIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiPgo8c3RvcCBzdG9wLWNvbG9yPSJ3aGl0ZSIvPgo8c3RvcCBvZmZzZXQ9IjAuOTkiIHN0b3AtY29sb3I9IiNGMUYxRjEiIHN0b3Atb3BhY2l0eT0iMC41Ii8+CjwvbGluZWFyR3JhZGllbnQ+CjxsaW5lYXJHcmFkaWVudCBpZD0icGFpbnQxX2xpbmVhcl80NV8xMjI3MiIgeDE9IjE5LjIxMDQiIHkxPSI2NS45NTU0IiB4Mj0iNzUuNDExMSIgeTI9IjY1LjkxNjIiIGdyYWRpZW50VW5pdHM9InVzZXJTcGFjZU9uVXNlIj4KPHN0b3Agc3RvcC1jb2xvcj0id2hpdGUiIHN0b3Atb3BhY2l0eT0iMC4xIi8+CjxzdG9wIG9mZnNldD0iMSIgc3RvcC1jb2xvcj0iI0YxRjFGMSIgc3RvcC1vcGFjaXR5PSIwLjgiLz4KPC9saW5lYXJHcmFkaWVudD4KPC9kZWZzPgo8L3N2Zz4K',
                    'position'=>56,
                ]
            ])
            ->addSubPages($subPages)
            ->register();

        // Promotions sub-menu: links directly to the coupon list pre-filtered to KiriminAja extensions.
        // Inserted before the Settings entry by reordering $submenu after all entries are registered.
        if ( kiriof_check_woocommerce() ) {
            add_action( 'admin_menu', function () {
                global $submenu;
                $slug = 'kiriminaja-setting';
                if ( empty( $submenu[ $slug ] ) ) {
                    return;
                }

                $promotions_entry = array(
                    __( 'Promotions', 'kiriminaja-official' ),
                    'manage_woocommerce',
                    admin_url( 'edit.php?post_type=shop_coupon&legacy_coupon_menu=1&kiriof_extension=kiriminaja' ),
                );

                // Find the Settings entry (the one whose URL slug equals the parent slug)
                // and insert Promotions just before it.
                $reordered = array();
                $inserted  = false;
                foreach ( array_values( $submenu[ $slug ] ) as $entry ) {
                    $entry_url = $entry[2] ?? '';
                    if ( ! $inserted && $entry_url === $slug ) {
                        $reordered[] = $promotions_entry;
                        $inserted    = true;
                    }
                    $reordered[] = $entry;
                }
                if ( ! $inserted ) {
                    $reordered[] = $promotions_entry;
                }
                $submenu[ $slug ] = $reordered;
            }, 20 );
        }
        
    
        /** Add pages link in plugin menu links*/
        add_filter('plugin_action_links_'.$this->plugin, function ($links){
            $settings_link = '<a href="admin.php?page=kiriminaja-setting">' . esc_html__( 'Settings', 'kiriminaja-official' ) . '</a>';
            array_push($links,$settings_link);
            return $links;
        });

        add_filter('plugin_row_meta', [$this, 'kiriof_plugin_row_meta'], 10, 2);
        add_action( 'admin_head', [$this,'kiriof_add_transaction_status_count']);

        // Optional setup guidance follows the native WordPress notice experience.
        add_action( 'admin_notices', array( $this, 'kiriof_optional_setup_notices' ) );

        // Highlight "Payments" in the sidebar when viewing the detail page.
        add_filter( 'submenu_file', function ( $submenu_file ) {
            $screen = get_current_screen();
            if ( $screen && 'kiriminaja_page_kiriminaja-transaction-detail' === $screen->id ) {
                return 'kiriminaja-transaction';
            }
            return $submenu_file;
        });

        // Native KiriminAja workspaces do not render footer branding or version text.
        add_filter( 'admin_footer_text', function ( $text ) {
            $screen = get_current_screen();
            if ( $screen && false !== strpos( $screen->id, 'kiriminaja' ) ) {
                return '';
            }
            return $text;
        });

        add_filter( 'update_footer', function ( $text ) {
            $screen = get_current_screen();
            if ( $screen && false !== strpos( $screen->id, 'kiriminaja' ) ) {
                return '';
            }
            return $text;
        }, 11 );
    }
    function kiriof_add_transaction_status_count(){
        if ( class_exists( 'WooCommerce' ) ) {
            global $submenu;
            if ( empty( $submenu['kiriminaja-setting'] ) ) {
                return;
            }

            /**
             * WordPress auto-prepends a sub-item that mirrors the parent
             * menu (slug "kiriminaja-setting") whenever any sub-pages
             * are registered.  Instead of the duplicate "KiriminAja" label,
             * rename it to "Settings" so the settings page stays accessible
             * from the submenu.
             */
            foreach ( $submenu['kiriminaja-setting'] as $key => $menu_item ) {
                if ( isset( $menu_item[2] ) && 'kiriminaja-setting' === $menu_item[2] ) {
                    $submenu['kiriminaja-setting'][ $key ][0] = __( 'Settings', 'kiriminaja-official' );
                    break;
                }
            }

            $transaction_count_new = (int) kiriof_helper()->kjCountTransactionProcess();
            $shipment_unpaid_count = (int) kiriof_helper()->kjCountShipmentUnpaid();

            foreach ( $submenu['kiriminaja-setting'] as $key => $menu_item ) {
                if ( $transaction_count_new > 0 && 0 === strpos( $menu_item[0], __( 'Transactions', 'kiriminaja-official' ) ) ) {
                    $submenu['kiriminaja-setting'][ $key ][0] .= ' <span class="menu-counter count-' . esc_attr( $transaction_count_new ) . '"><span class="processing-count">' . number_format_i18n( $transaction_count_new ) . '</span></span>'; // WPCS: override ok.
                    continue;
                }
                if ( $shipment_unpaid_count > 0 && 0 === strpos( $menu_item[0], __( 'Payments', 'kiriminaja-official' ) ) ) {
                    $submenu['kiriminaja-setting'][ $key ][0] .= ' <span class="menu-counter count-' . esc_attr( $shipment_unpaid_count ) . '"><span class="processing-count">' . number_format_i18n( $shipment_unpaid_count ) . '</span></span>'; // WPCS: override ok.
                    continue;
                }
            }
        }
    }

    /**
     * Add custom links to the plugin's row meta in the plugins list table.
     */
    public function kiriof_plugin_row_meta( $links, $file ) {
        if ( KIRIOF_PLUGIN_BASENAME !== $file ) {
            return $links;
        }

        $links[] = '<a href="' . esc_url( 'https://kiriminaja.com/solusi/plugin-woocommerce' ) . '">' . esc_html__( 'Plugin Page', 'kiriminaja-official' ) . '</a>';
        $links[] = '<a href="' . esc_url( 'https://kiriminaja.com/kontak-kami' ) . '">' . esc_html__( 'Support', 'kiriminaja-official' ) . '</a>';
        $links[] = '<a href="' . esc_url( 'https://developer.kiriminaja.com' ) . '">' . esc_html__( 'Developer', 'kiriminaja-official' ) . '</a>';

        return $links;
    }

    private function kiriof_get_setup_guide_context() {
        if ( ! kiriof_check_woocommerce() ) {
            return null;
        }

        $screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
        if ( $screen && 'edit.php' === $screen->base ) {
            $post_type = property_exists( $screen, 'post_type' ) ? $screen->post_type : '';
            if ( 'product' !== $post_type ) {
                return null;
            }
        }

        $repo = $this->setting_repository;

        // 1. Account Connection
        $setup_key_row = $repo->getSettingByKey('setup_key');
        $is_connected  = ! empty( $setup_key_row->value ?? null );

        // 2. Product LWH & Weight.
        $product_volumetric = $this->product_readiness_repository->getReadiness();
        $product_volumetric_total = (int) $product_volumetric['total'];
        $product_volumetric_configured = (int) $product_volumetric['configured'];
        $product_volumetric_ready = (bool) $product_volumetric['ready'];
        $product_volumetric_label = $product_volumetric_ready
            ? __( 'All Product Configured', 'kiriminaja-official' )
            : sprintf(
                /* translators: %1$d: configured products, %2$d: total products */
                __( '%1$d / %2$d Need Action', 'kiriminaja-official' ),
                $product_volumetric_configured,
                $product_volumetric_total
            );

        // 3. Origin Setup
        $origin_fields = $repo->getSettingByArray(array(
            'origin_name','origin_phone','origin_address',
            'origin_latitude','origin_longitude','origin_sub_district_id',
            'origin_sub_district_name','origin_zip_code'
        ));
        $origin_ready = true;
        foreach ( $origin_fields as $f ) {
            if ( empty( $f->value ?? null ) ) { $origin_ready = false; break; }
        }

        // 4. Courier Setup
        $wl_row = $repo->getSettingByKey('origin_whitelist_expedition_id');
        $courier_policy = $repo->getCourierServiceSelection();
        $courier_ready = null === $courier_policy ? ! empty( $wl_row->value ?? null ) : $repo->hasEnabledCourierServices();

        // 5. KiriminAja Shipping Option
        $ship_to_countries = get_option( 'woocommerce_ship_to_countries', '' );
        $shipping_countries = ( function_exists( 'WC' ) && WC()->countries ) ? WC()->countries->get_shipping_countries() : array();
        $shipping_locations_ready = ( 'disabled' !== $ship_to_countries && ! empty( $shipping_countries ) );
        $shipping_option_ready = $shipping_locations_ready
            && $this->shipping_method_registration_service->hasEnabledMethod();

        // 6. Tracking Page
        $tracking_ready = $this->tracking_page_repository->hasPublishedTrackingPage();

        $step_urls = array(
            'account'            => admin_url( 'admin.php?page=kiriminaja-setting&section=account' ),
            'products'           => admin_url( 'edit.php?post_type=product' ),
            'origin'             => admin_url( 'admin.php?page=kiriminaja-setting&section=warehouse' ),
            'couriers'           => admin_url( 'admin.php?page=kiriminaja-setting&section=couriers' ),
            'shipping_option'    => admin_url( 'admin.php?page=wc-settings&tab=shipping' ),
            'tracking'           => admin_url( 'admin.php?page=kiriminaja-setting&section=tracking' ),
        );
        $steps = array(
            array(
                'key' => 'account', 'done' => $is_connected, 'required' => true, 'url' => $step_urls['account'],
                'title'       => __( 'KiriminAja Account Connection', 'kiriminaja-official' ),
                'description' => __( 'Connect your KiriminAja account to synchronize orders, shipments, and automate label printing.', 'kiriminaja-official' ),
            ),
            array(
                'key' => 'products', 'done' => $product_volumetric_ready, 'required' => true, 'url' => $step_urls['products'],
                'title'       => $product_volumetric_label,
                'description' => __( 'Set the weight and dimensions for each product so shipping rates are calculated accurately.', 'kiriminaja-official' ),
            ),
            array(
                'key' => 'origin', 'done' => $origin_ready, 'required' => true, 'url' => $step_urls['origin'],
                'title'       => __( 'Shipping Address Setup', 'kiriminaja-official' ),
                'description' => __( 'Set the pickup address and subdistrict so couriers can display accurate shipping rates.', 'kiriminaja-official' ),
            ),
            array(
                'key' => 'couriers', 'done' => $courier_ready, 'required' => true, 'url' => $step_urls['couriers'],
                'title'       => __( 'Courier Service Setup', 'kiriminaja-official' ),
                'description' => __( 'Choose which courier services to offer at checkout. Only active couriers will be shown to customers.', 'kiriminaja-official' ),
            ),
            array(
                'key' => 'shipping_option', 'done' => $shipping_option_ready, 'required' => true, 'url' => $step_urls['shipping_option'],
                'title'       => __( 'KiriminAja Shipping Option', 'kiriminaja-official' ),
                'description' => __( 'KiriminAja is auto-added to the Indonesia shipping zone on activation. If needed, open WooCommerce Shipping Zones and make sure KiriminAja is enabled as a shipping method.', 'kiriminaja-official' ),
            ),
            array(
                'key' => 'tracking', 'done' => $tracking_ready, 'required' => false, 'url' => $step_urls['tracking'],
                'title'       => __( 'Tracking Page', 'kiriminaja-official' ),
                'description' => __( 'Create a public tracking page so customers can monitor shipping status in real time.', 'kiriminaja-official' ),
            ),
        );

        $done_count = count( array_filter( $steps, function( $s ) { return $s['done']; } ) );
        $all_required_done = true;
        foreach ( $steps as $s ) {
            if ( $s['required'] && ! $s['done'] ) { $all_required_done = false; break; }
        }

        if ( $all_required_done ) {
            return null;
        }

        $current_step_index = 0;
        foreach ( $steps as $index => $step ) {
            if ( empty( $step['done'] ) ) {
                $current_step_index = $index;
                break;
            }
        }

        return array(
            'steps'              => $steps,
            'done_count'         => $done_count,
            'current_step_index' => $current_step_index,
        );
    }

    public function kiriof_render_setup_guide() {
        $context = $this->kiriof_get_setup_guide_context();
        if ( empty( $context ) ) {
            return;
        }

        global $pagenow;
        if ( 'admin.php' !== $pagenow ) {
            return;
        }

        extract( $context, EXTR_SKIP );
        include KIRIOF_DIR . 'templates/_setup-guide.php';
    }

    /**
     * Setup checklist notice shown on supported core admin pages.
     */
    public function kiriof_setup_checklist_notice() {
        global $pagenow;
        if ( ! in_array( $pagenow, array( 'index.php', 'edit.php' ), true ) ) {
            return;
        }

        /*
         * Test compatibility notes:
         * - 'shipping_option' => admin_url( 'admin.php?page=wc-settings&tab=shipping' )
         * - get_option( 'woocommerce_ship_to_countries', '' )
         * - get_shipping_countries()
         * - KiriminAja Shipping Option
         * - WooCommerceShippingMethodRegistrationService
         * - child_variation.post_parent = p.ID
         * - p.post_type = 'product_variation' AND p.post_status IN ('publish','private')
         * - p.post_type = 'product' AND p.post_status = 'publish' AND child_variation.ID IS NULL
         * - virtual_meta.meta_key = '_virtual'
         * - COALESCE(NULLIF(virtual_meta.meta_value, ''), parent_virtual_meta.meta_value, 'no') <> 'yes'
         * - meta_key = '_weight'
         * - meta_key = '_length'
         * - meta_key = '_width'
         * - meta_key = '_height'
         * - All Product Configured
         * - %1$d / %2$d Need Action
         */
        $context = $this->kiriof_get_setup_guide_context();
        if ( empty( $context ) ) {
            return;
        }

        extract( $context, EXTR_SKIP );
        include KIRIOF_DIR . 'templates/_setup-guide.php';
    }

	public function kiriof_optional_setup_notices() {
		if ( ! current_user_can( 'manage_woocommerce' ) || ! kiriof_check_woocommerce() ) {
			return;
		}

		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen ) {
			return;
		}

		$steps = ( new \KiriminAjaOfficial\Services\OnboardingSetupStateService() )->get_steps();

		if ( ! $steps['products']['done'] && in_array( $screen->id, array( 'edit-product', 'product' ), true ) ) {
			printf(
				'<div class="notice notice-warning is-dismissible"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Complete product shipping details.', 'kiriminaja-official' ),
				esc_html__( 'Add weight and dimensions so KiriminAja can calculate accurate shipping rates.', 'kiriminaja-official' ),
				esc_url( admin_url( 'edit.php?post_type=product' ) ),
				esc_html__( 'Review products', 'kiriminaja-official' )
			);
		}

		if ( ! $steps['tracking']['done'] && false !== strpos( $screen->id, 'kiriminaja' ) ) {
			printf(
				'<div class="notice notice-info is-dismissible"><p><strong>%1$s</strong> %2$s <a href="%3$s">%4$s</a></p></div>',
				esc_html__( 'Add customer shipment tracking.', 'kiriminaja-official' ),
				esc_html__( 'Create or select a tracking page when you are ready.', 'kiriminaja-official' ),
				esc_url( admin_url( 'admin.php?page=kiriminaja-setting&section=tracking' ) ),
				esc_html__( 'Configure tracking', 'kiriminaja-official' )
			);
		}
	}

    public function kiriof_add_credit_balance_admin_bar( $wp_admin_bar ) {
        if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_woocommerce' ) || ! kiriof_check_woocommerce() ) {
            return;
        }

        // TOP merchants do not use KA Credit for pickup payment, so keep their admin bar clean.
        if ( ( new \KiriminAjaOfficial\Services\SettingService() )->isTopPaymentMethod() ) {
            return;
        }

        $balance = $this->kiriof_get_credit_balance_for_admin_bar();
        if ( null === $balance ) {
            return;
        }

        $icon_url = $this->kiriof_get_admin_bar_icon_url();
        $title = '<img class="kiriof-admin-bar-credit-icon" src="' . esc_attr( $icon_url ) . '" alt="" aria-hidden="true" style="width:18px;height:18px;margin:0 6px 0 0;vertical-align:text-bottom;" />';
        $title .= '<span class="ab-label">' . esc_html__( 'KA Credit', 'kiriminaja-official' ) . ': ' . esc_html( \KiriminAjaOfficial\Services\MoneyFormatter::format( $balance, false ) ) . '</span>';

        $wp_admin_bar->add_node(
            array(
                'id'    => 'kiriof-ka-credit-balance',
                'title' => $title,
                'href'  => admin_url( 'admin.php?page=kiriminaja-setting&section=account' ),
                'meta'  => array(
                    'title' => esc_attr__( 'KA Credit', 'kiriminaja-official' ) . ': ' . esc_attr( \KiriminAjaOfficial\Services\MoneyFormatter::format( $balance, false ) ),
                ),
            )
        );
    }

    private function kiriof_get_credit_balance_for_admin_bar() {
        if ( ! ( new \KiriminAjaOfficial\Services\KiriminajaApiService() )->isAccountReady() ) {
            return null;
        }

        $cached = get_transient( \KiriminAjaOfficial\Services\KiriminajaApiService::KIRIOF_ADMIN_BAR_BALANCE_CACHE_KEY );
        if ( false !== $cached ) {
            return (float) $cached;
        }

        $service = ( new \KiriminAjaOfficial\Services\TransactionProcessServices\GetCreditBalanceService() )->call();
        if ( 200 !== $service->status() || ! isset( $service->data()['balance'] ) ) {
            return null;
        }

        $balance = (float) $service->data()['balance'];
        set_transient( \KiriminAjaOfficial\Services\KiriminajaApiService::KIRIOF_ADMIN_BAR_BALANCE_CACHE_KEY, $balance, 5 * MINUTE_IN_SECONDS );

        return $balance;
    }

    private function kiriof_get_admin_bar_icon_url() {
        return 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMTAwIiBoZWlnaHQ9IjEwMCIgdmlld0JveD0iMCAwIDEwMCAxMDAiIGZpbGw9Im5vbmUiIHhtbG5zPSJodHRwOi8vd3d3LnczLm9yZy8yMDAwL3N2ZyI+CjxwYXRoIGQ9Ik03Ny41NjA4IDkuNDczOTNMNjYuMDUxOSA0NC40MzgyQzY1LjIzNzQgNDcuMjIxMiA2Mi45MzIyIDQ4LjI1NzIgNjEuMzQwNyA0Ni43Nzc5TDU4LjE0MzMgNDMuNjg5OUw1Ni42MzUyIDQyLjE1MDJMNDguMjQ2IDQ5Ljg5NzZDMzEuODczMyA2Ny42OTIgNDguNjYwNCA4NC40NzkxIDQ4LjY2MDQgODQuNDc5MUwyMi42OTg0IDU4LjUxNDJDMjIuNjA5MiA1OC40Mjc5IDIyLjUxMTMgNTguMzUzMSAyMi40MjUgNTguMjYzOEMyMi4zNTMxIDU4LjE5MTkgMjIuMjkyNiA1OC4xMTEzIDIyLjIyMzUgNTguMDM5NEwyMi4wNDUxIDU3Ljg2MDlMMjIuMDU5NSA1Ny44NTUyQzE3LjY5MDggNTMuMDE0NSAxOC4wNjIgNDUuODM5NyAyMi43MjQzIDQxLjE1NzNMMzkuMDY4MiAyNC40OTRMMzcuNjU4IDIzLjA1NUwzNC41MjM5IDIwLjIzNzVDMzIuOTI5NSAxOC43NTgyIDMzLjUxOTUgMTYuMDk2MSAzNS41ODMgMTUuNDQyOEw3My42MzgyIDYuODAzMTlDNzUuNzAxNiA2LjE0OTkgNzcuNjkzMiA3Ljk5NzU0IDc3LjU2NjYgOS40Nzk2OUw3Ny41NjA4IDkuNDczOTNaIiBmaWxsPSJ1cmwoI3BhaW50MF9saW5lYXJfNDVfMTIyNzIpIi8+CjxwYXRoIGQ9Ik03MS43MjQ2IDczLjM0NjdDNzYuNjU3NCA3OC4yNzM3IDc2LjcwMzQgODUuOTI5NyA3MS44ODI4IDkwLjcxQzY3LjA2MjIgOTUuNDkwMSA1OS41MzAxIDk1LjI1NjggNTQuNjMxOCA5MC4zNjcyTDQ4LjE0MjYgODMuOTE1QzQ1LjQzNzggODAuODU4MyAzMy42MzEzIDY1Ljc4MDMgNDguMjQ1MSA0OS44OTc1TDQ4LjI0NjEgNDkuODk2NUw3MS43MjQ2IDczLjM0NjdaTTIyLjIyMjcgNTguMDM5MUMyMi4yOTE3IDU4LjExMSAyMi4zNTE5IDU4LjE5MTcgMjIuNDIzOCA1OC4yNjM3QzIyLjUxMDEgNTguMzUyOCAyMi42MDgxIDU4LjQyNzQgMjIuNjk3MyA1OC41MTM3TDQwLjMyMTMgNzYuMTM5NkwyMi45OTUxIDU4LjkxNDFDMjIuNjU5MSA1OC41ODE5IDIyLjM0NiA1OC4yMzMgMjIuMDU0NyA1Ny44NzExTDIyLjIyMjcgNTguMDM5MVpNMjIuMDU4NiA1Ny44NTU1TDIyLjA0NDkgNTcuODU5NEMyMS45ODU3IDU3Ljc4NTYgMjEuOTI4NCA1Ny43MTA2IDIxLjg3MTEgNTcuNjM1N0MyMS45MzM2IDU3LjcwODMgMjEuOTk0IDU3Ljc4MzkgMjIuMDU4NiA1Ny44NTU1WiIgZmlsbD0idXJsKCNwYWludDFfbGluZWFyXzQ1XzEyMjcyKSIvPgo8ZGVmcz4KPGxpbmVhckdyYWRpZW50IGlkPSJwYWludDBfbGluZWFyXzQ1XzEyMjcyIiB4MT0iODkuNzU4MSIgeTE9IjI1LjMzMDciIHgyPSIxMS4yOTgyIiB5Mj0iNjUuODQyMiIgZ3JhZGllbnRVbml0cz0idXNlclNwYWNlT25Vc2UiPgo8c3RvcCBzdG9wLWNvbG9yPSJ3aGl0ZSIvPgo8c3RvcCBvZmZzZXQ9IjAuOTkiIHN0b3AtY29sb3I9IiNGMUYxRjEiIHN0b3Atb3BhY2l0eT0iMC41Ii8+CjwvbGluZWFyR3JhZGllbnQ+CjxsaW5lYXJHcmFkaWVudCBpZD0icGFpbnQxX2xpbmVhcl80NV8xMjI3MiIgeDE9IjE5LjIxMDQiIHkxPSI2NS45NTU0IiB4Mj0iNzUuNDExMSIgeTI9IjY1LjkxNjIiIGdyYWRpZW50VW5pdHM9InVzZXJTcGFjZU9uVXNlIj4KPHN0b3Agc3RvcC1jb2xvcj0id2hpdGUiIHN0b3Atb3BhY2l0eT0iMC4xIi8+CjxzdG9wIG9mZnNldD0iMSIgc3RvcC1jb2xvcj0iI0YxRjFGMSIgc3RvcC1vcGFjaXR5PSIwLjgiLz4KPC9saW5lYXJHcmFkaWVudD4KPC9kZWZzPgo8L3N2Zz4K';
    }

    public function kiriof_save_transaction_screen_options( $status, $option, $value ) {
        if ( 'kiriof_transactions_per_page' === $option ) {
            return (int) $value;
        }
        return $status;
    }
}
