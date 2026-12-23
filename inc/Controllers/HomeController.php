<?php
namespace KiriminAjaOfficial\Controllers;

use KiriminAjaOfficial\Services\HomeAboutService;
use KiriminAjaOfficial\Services\HomeStatsService;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Home page requests: statistics for a period, and announcement pages. */
final class HomeController {
	public function register(): void {
		add_action( 'wp_ajax_kiriof_home_stats', array( $this, 'stats' ) );
		add_action( 'wp_ajax_kiriof_home_about', array( $this, 'about' ) );
	}

	/** Send one page of announcements. */
	public function about(): void {
		$this->authorize();
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- Verified in authorize().
		$data = ( new HomeAboutService() )->page( absint( wp_unslash( $_POST['page'] ?? 1 ) ) );
		if ( null === $data ) {
			wp_send_json_error( array( 'message' => __( 'Unable to load content.', 'kiriminaja-official' ) ) );
		}
		wp_send_json_success( $data );
	}

	/** Stop unless the request carries a valid nonce from a store manager. */
	private function authorize(): void {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions', 'kiriminaja-official' ) ), 403 );
		}
		if ( ! isset( $_POST['nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['nonce'] ) ), KIRIOF_NONCE ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed', 'kiriminaja-official' ) ), 403 );
		}
	}

	/** Send one statistics widget for the requested period. */
	public function stats(): void {
		$this->authorize();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Verified in authorize().

		$widget = sanitize_key( wp_unslash( $_POST['widget'] ?? '' ) );
		$from   = sanitize_text_field( wp_unslash( $_POST['date_from'] ?? '' ) );
		$to     = sanitize_text_field( wp_unslash( $_POST['date_to'] ?? '' ) );
		$column = sanitize_key( wp_unslash( $_POST['date_type'] ?? '' ) );

		// phpcs:enable WordPress.Security.NonceVerification.Missing

		$stats = new HomeStatsService();
		$data  = match ( $widget ) {
			'overview' => $stats->overview( $stats->range( $from, $to, $column ) ),
			'products' => $stats->sold_items( $stats->range( $from, $to ) ),
			'couriers' => $stats->couriers( $stats->range( $from, $to, 'shipped_at' ) ),
			default    => null,
		};
		if ( null === $data ) {
			wp_send_json_error( array( 'message' => __( 'Unable to load statistics.', 'kiriminaja-official' ) ) );
		}
		wp_send_json_success( $data );
	}
}
