<?php
/** Route-specific Vite dependency discovery for the WordPress admin head. */

namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class WorkspaceAssets {
	/** Settings sections rendered by the workspace; other sections still use the legacy page. */
	public const array SETTINGS_SECTIONS = array( '', 'account', 'couriers', 'tracking', 'technical', 'warehouse' );

	private const string WORKSPACE_ENTRY  = 'src/entries/admin-workspace.ts';
	private const string ONBOARDING_ENTRY = 'src/entries/onboarding-progress.ts';

	/**
	 * Return unique local JavaScript files, following static imports only.
	 *
	 * @param string $manifest_path Absolute generated manifest path.
	 * @param string $page          Sanitized admin page slug.
	 * @param string $section       Sanitized settings section.
	 * @return string[]
	 */
	public function modules( string $manifest_path, string $page, string $section = '' ): array {
		return $this->graph( $manifest_path, $page, $section )['modules'];
	}

	/**
	 * Return the hashed stylesheets a route needs before it can mount, dependencies first.
	 *
	 * Without them in the head, the bundle requests them only after it runs and waits for all
	 * of them. Entry stylesheets have fixed names and are enqueued separately.
	 *
	 * @param string $manifest_path Absolute generated manifest path.
	 * @param string $page          Sanitized admin page slug.
	 * @param string $section       Sanitized settings section.
	 * @return string[]
	 */
	public function styles( string $manifest_path, string $page, string $section = '' ): array {
		return $this->graph( $manifest_path, $page, $section )['styles'];
	}

	/**
	 * Walk the static import graph of the entry and route behind an admin page.
	 *
	 * @param string $manifest_path Absolute generated manifest path.
	 * @param string $page          Sanitized admin page slug.
	 * @param string $section       Sanitized settings section.
	 * @return array{modules: string[], styles: string[]}
	 */
	private function graph( string $manifest_path, string $page, string $section ): array {
		$empty  = array(
			'modules' => array(),
			'styles'  => array(),
		);
		$routes = array(
			'kiriminaja-home'                  => 'src/lib/home/HomeApp.svelte',
			'kiriminaja-transaction'           => 'src/lib/transactions/TransactionsApp.svelte',
			'kiriminaja-transaction-detail'    => 'src/lib/transaction-detail/TransactionDetail.svelte',
			'kiriminaja-request-pickup'        => 'src/lib/payments/PaymentsList.svelte',
			'kiriminaja-request-pickup-detail' => 'src/lib/pickup-detail/PickupDetail.svelte',
			'kiriminaja-setting'               => 'src/lib/SettingsRoot.svelte',
			'kiriminaja-onboarding'            => self::ONBOARDING_ENTRY,
		);
		$section = sanitize_key( $section );
		if ( in_array( $section, array( 'cache', 'webhooks' ), true ) ) {
			$section = 'technical';
		}
		if ( ! isset( $routes[ $page ] ) || ! is_readable( $manifest_path ) ) {
			return $empty;
		}

		$sections = array(
			'account'   => 'AccountSection',
			'couriers'  => 'CouriersSection',
			'warehouse' => 'WarehouseSection',
			'tracking'  => 'TrackingSection',
			'technical' => 'TechnicalSection',
		);
		if ( 'kiriminaja-setting' === $page && isset( $sections[ $section ] ) ) {
			$routes[ $page ] = 'src/lib/settings/' . $sections[ $section ] . '.svelte';
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local generated build metadata, not a remote request.
		$manifest = json_decode( (string) file_get_contents( $manifest_path ), true );
		if ( ! is_array( $manifest ) ) {
			return $empty;
		}

		$seen   = array();
		$files  = array();
		$styles = array();
		$visit  = static function ( string $key ) use ( &$visit, &$seen, &$files, &$styles, $manifest ): void {
			if ( isset( $seen[ $key ] ) || ! isset( $manifest[ $key ] ) || ! is_array( $manifest[ $key ] ) ) {
				return;
			}
			$seen[ $key ] = true;
			$chunk        = $manifest[ $key ];
			$file         = $chunk['file'] ?? '';
			if ( is_string( $file ) && preg_match( '/\A[a-zA-Z0-9_-][a-zA-Z0-9_\/-]*\.js\z/', $file ) && false === strpos( $file, '..' ) ) {
				$files[ $file ] = $file;
			}
			$imports = isset( $chunk['imports'] ) && is_array( $chunk['imports'] ) ? $chunk['imports'] : array();
			foreach ( $imports as $dependency ) {
				if ( is_string( $dependency ) ) {
					$visit( $dependency );
				}
			}
			$css = isset( $chunk['css'] ) && is_array( $chunk['css'] ) ? $chunk['css'] : array();
			foreach ( $css as $style ) {
				if ( is_string( $style ) && preg_match( '/\Aassets\/[a-zA-Z0-9_-]+\.css\z/', $style ) ) {
					$styles[ $style ] = $style;
				}
			}
		};
		if ( self::ONBOARDING_ENTRY !== $routes[ $page ] ) {
			$visit( self::WORKSPACE_ENTRY );
		}
		$visit( $routes[ $page ] );
		return array(
			'modules' => array_values( $files ),
			'styles'  => array_values( $styles ),
		);
	}
}
