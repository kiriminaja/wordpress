<?php
/** Admin requests for the warehouse (pickup location) settings page. */
namespace KiriminAjaOfficial\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use KiriminAjaOfficial\Services\ShipmentLocationService;

class WarehouseController {
	public function register(): void {
		add_action( 'admin_init', array( $this, 'redirect_woocommerce_tab' ), 20 );
		add_action( 'wp_ajax_kiriof_save_warehouse', array( $this, 'save' ) );
		add_action( 'wp_ajax_kiriof_delete_warehouse', array( $this, 'delete' ) );
		add_action( 'wp_ajax_kiriof_toggle_warehouse', array( $this, 'toggle' ) );
		add_action( 'wp_ajax_kiriof_set_primary_warehouse', array( $this, 'set_primary' ) );
	}

	/** The WooCommerce "Warehouses" tab and old bookmarks open the plugin page. */
	public function redirect_woocommerce_tab(): void {
		// Read-only routing: no action is processed from these query parameters.
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen routing.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin screen routing.
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : '';
		if ( 'wc-settings' !== $page || 'kiriminaja_warehouses' !== $tab || wp_doing_ajax() || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		wp_safe_redirect( admin_url( 'admin.php?page=kiriminaja-setting&section=warehouse' ) );
		exit;
	}

	public function save(): void {
		$this->handle(
			static function ( ShipmentLocationService $service, array $input ): bool {
				$id = absint( $input['id'] ?? 0 );
				return $service->save(
					$id,
					array(
						'name'              => sanitize_text_field( $input['name'] ?? '' ),
						'phone'             => sanitize_text_field( $input['phone'] ?? '' ),
						'address'           => sanitize_textarea_field( $input['address'] ?? '' ),
						'address_2'         => sanitize_text_field( $input['address_2'] ?? '' ),
						'city'              => sanitize_text_field( $input['city'] ?? '' ),
						'country'           => sanitize_text_field( $input['country'] ?? 'ID' ),
						'state'             => sanitize_text_field( $input['state'] ?? '' ),
						'sub_district_id'   => absint( $input['sub_district_id'] ?? 0 ),
						'sub_district_name' => sanitize_text_field( $input['sub_district_name'] ?? '' ),
						'zip_code'          => sanitize_text_field( $input['zip_code'] ?? '' ),
						'latitude'          => sanitize_text_field( $input['latitude'] ?? '' ),
						'longitude'         => sanitize_text_field( $input['longitude'] ?? '' ),
						'is_active'         => 0 === $id || '1' === ( $input['is_active'] ?? '' ) ? 1 : 0,
					)
				);
			},
			__( 'Shipment location could not be saved. Check all required fields and try again.', 'kiriminaja-official' )
		);
	}

	public function delete(): void {
		$this->handle(
			static function ( ShipmentLocationService $service, array $input ): bool {
				return $service->remove( absint( $input['id'] ?? 0 ) );
			},
			__( 'Shipment location could not be deleted.', 'kiriminaja-official' )
		);
	}

	public function toggle(): void {
		$this->handle(
			static function ( ShipmentLocationService $service, array $input ): bool {
				return $service->setActive( absint( $input['id'] ?? 0 ), '1' === ( $input['is_active'] ?? '' ) );
			},
			__( 'Shipment location could not be saved. Check all required fields and try again.', 'kiriminaja-official' )
		);
	}

	public function set_primary(): void {
		$this->handle(
			static function ( ShipmentLocationService $service, array $input ): bool {
				return $service->makeDefault( absint( $input['id'] ?? 0 ) );
			},
			__( 'Only an active location can be the primary one.', 'kiriminaja-official' )
		);
	}

	/** Shared capability and nonce boundary; replies with the refreshed list. */
	private function handle( callable $mutation, string $failure ): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'status' => 403, 'message' => __( 'Insufficient permissions', 'kiriminaja-official' ) ) );
			return;
		}
		$nonce = isset( $_POST['data']['nonce'] ) && is_string( $_POST['data']['nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['data']['nonce'] ) ) : '';
		if ( ! wp_verify_nonce( $nonce, KIRIOF_NONCE ) ) {
			wp_send_json_error( array( 'status' => 403, 'message' => __( 'Security check failed', 'kiriminaja-official' ) ) );
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each field is sanitized by type in the mutation.
		$input = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? array_filter( wp_unslash( $_POST['data'] ), 'is_string' ) : array();
		$service = new ShipmentLocationService();
		if ( ! $mutation( $service, $input ) ) {
			wp_send_json_error( array( 'status' => 400, 'message' => $failure ) );
			return;
		}

		wp_send_json_success( array( 'status' => 200, 'data' => $service->adminData() ) );
	}
}
