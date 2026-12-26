<?php
/** Account revalidation for administrative navigation. */
namespace KiriminAjaOfficial\Controllers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Services\KiriminajaApiService;
use KiriminAjaOfficial\Services\SettingService;

class ProfileGuardController {
	private readonly SettingRepository $settings;
	private readonly KiriminajaApiService $profiles;

	public function __construct( ?SettingRepository $settings = null, ?KiriminajaApiService $profiles = null ) {
		$this->settings = $settings ?? new SettingRepository();
		$this->profiles = $profiles ?? new KiriminajaApiService();
	}

	public function register(): void {
		add_action( 'admin_init', array( $this, 'validate_account' ), 10 );
	}

	/** Revalidate on every eligible page load, sharing the five-minute profile cache. */
	public function validate_account(): void {
		if ( ! is_admin() || is_network_admin() || ! current_user_can( 'manage_woocommerce' ) || wp_doing_ajax() || wp_doing_cron()
			|| ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return;
		}

		global $pagenow;
		if ( in_array( $pagenow, array( 'admin-post.php', 'admin-ajax.php', 'async-upload.php' ), true ) ) {
			return;
		}

		$setup_key = $this->settings->getSettingByKey( 'setup_key' );
		$api_key   = $this->settings->getSettingByKey( 'api_key' );
		if ( empty( $setup_key->value ) || empty( $api_key->value ) ) {
			// Other admin pages stay reachable, so an unconnected store is never locked out.
			if ( self::is_plugin_page() && ! self::is_account_configuration() ) {
				$this->redirect_to_account();
			}
			return;
		}

		$rejected = false;
		try {
			$profile = $this->profiles->getProfile();
			if ( 200 === $profile->status && ! empty( $profile->data ) ) {
				return;
			}
			$rejected = KiriminajaApiService::KIRIOF_ACCOUNT_REJECTED === $profile->customCode;
		} catch ( \Throwable $throwable ) {
			// An exception is a temporary failure, not proof that the account was refused.
		}

		if ( $rejected ) {
			( new SettingService( $this->settings ) )->disconnectIntegration();
		}
		// During an outage the credentials stay, and the rest of the admin stays reachable.
		if ( ( $rejected || self::is_plugin_page() ) && ! self::is_account_configuration() ) {
			$this->redirect_to_account();
		}
	}

	/** Every KiriminAja admin page shares this slug prefix. */
	private static function is_plugin_page(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing: no action is processed from this query parameter.
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		return str_starts_with( $page, 'kiriminaja-' );
	}

	/** Keep the reconnect destination accessible without an onboarding redirect loop. */
	public static function is_account_configuration(): bool {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing: no action is processed from this query parameter.
		$page    = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only routing: no action is processed from this query parameter.
		$section = isset( $_GET['section'] ) ? sanitize_key( wp_unslash( $_GET['section'] ) ) : '';
		return 'kiriminaja-setting' === $page && 'account' === $section;
	}

	protected function redirect_to_account(): void {
		wp_safe_redirect( admin_url( 'admin.php?page=kiriminaja-setting&section=account' ) );
		exit;
	}
}
