<?php

namespace KiriminAjaOfficial\Services;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use KiriminAjaOfficial\Base\BaseService;

/** Announcement content; visibility is a browser-local UI preference. */
final class RevampAnnouncementService extends BaseService {
	public const string ANNOUNCEMENT_VERSION = '2.4.0';
	private const string REVIEW_URL = 'https://wordpress.org/plugins/kiriminaja-official/#reviews';

	public function register() {
		// No server-side dismissal hooks: the browser owns this UI preference.
	}

	/**
	 * Prepare the announcement payload for the shared Svelte workspace toolbar.
	 *
	 * @return array<string, mixed>|null
	 */
	public function get_announcement(): ?array {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return null;
		}


		return array(
			'version'       => self::ANNOUNCEMENT_VERSION,
			'imageUrl'      => ( defined( 'KIRIOF_URL' ) ? KIRIOF_URL : '' ) . 'assets/admin/img/revamp-announcement.svg',
			'title'         => __( 'KiriminAja has a new look', 'kiriminaja-official' ),
			'description'   => __( 'Transactions, Pickup, Settings, and Tracking are now easier to navigate.', 'kiriminaja-official' ),
			'feedbackUrl'   => self::REVIEW_URL,
			'feedbackLabel' => __( 'Rate KiriminAja', 'kiriminaja-official' ),
			'continueLabel' => __( 'Continue to KiriminAja', 'kiriminaja-official' ),
		);
	}

	/**
	 * Attach the announcement payload to a toolbar array when available.
	 *
	 * @param array<string, mixed> $toolbar Toolbar payload.
	 * @return array<string, mixed>
	 */
	public static function attach_announcement( array $toolbar ): array {
		$announcement = ( new self() )->get_announcement();
		if ( null !== $announcement ) {
			$toolbar['announcement'] = $announcement;
		}

		return WorkspaceToolbarService::attach_onboarding( $toolbar );
	}

}
