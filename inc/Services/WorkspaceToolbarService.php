<?php

namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use KiriminAjaOfficial\Pages\Onboarding;

/** Shared optional setup data for workspace toolbars. */
final class WorkspaceToolbarService {
	/**
	 * Add onboarding without redirecting or blocking workspace access.
	 *
	 * @param array<string, mixed> $toolbar Toolbar payload.
	 * @return array<string, mixed>
	 */
	public static function attach_onboarding( array $toolbar ): array {
		if ( ! function_exists( 'current_user_can' ) || ! current_user_can( 'manage_woocommerce' ) ) {
			return $toolbar;
		}

		$onboarding = ( new Onboarding() )->get_workspace_bootstrap();
		if ( null !== $onboarding ) {
			$toolbar['onboarding'] = $onboarding;
		}

		return $toolbar;
	}
}
