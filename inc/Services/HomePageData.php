<?php
namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Bootstrap payload for the Home workspace page. */
final class HomePageData {
	private const string DASHBOARD_URL = 'https://app.kiriminaja.com';

	public function __construct( private readonly HomeStatsService $stats = new HomeStatsService() ) {}

	/**
	 * All-period statistics render with the page; only period changes and the remote balance use AJAX.
	 *
	 * @return array<string, mixed>
	 */
	public function bootstrap(): array {
		return array(
			'toolbar' => $this->toolbar(),
			// TOP accounts are invoiced, so KA Credit does not apply to them.
			'credit'  => KIRIOF_ENABLE_KA_CREDIT && ! ( new SettingService() )->isTopPaymentMethod()
				? array(
					'topUpUrl'   => self::DASHBOARD_URL . '/credit/top-up',
					'historyUrl' => self::DASHBOARD_URL . '/credit',
				)
				: null,
			'stats'   => array(
				'overview' => $this->stats->overview( null ),
				'products' => $this->stats->sold_items( null ),
				'couriers' => $this->stats->couriers( null ),
			),
			'ajax'    => array(
				'url'   => admin_url( 'admin-ajax.php' ),
				'nonce' => wp_create_nonce( KIRIOF_NONCE ),
			),
			'i18n'    => $this->translations(),
		);
	}

	/** @return array<string, mixed> */
	private function toolbar(): array {
		$toolbar = array(
			'logoUrl'   => KIRIOF_URL . 'assets/admin/img/icon-128x128.png',
			'rootUrl'   => admin_url( 'admin.php?page=kiriminaja-home' ),
			'rootLabel' => __( 'Home', 'kiriminaja-official' ),
			'title'     => __( 'Home', 'kiriminaja-official' ),
			'menu'      => array(
				'label' => __( 'More actions', 'kiriminaja-official' ),
				'items' => array(
					array(
						'label' => __( 'Get Help', 'kiriminaja-official' ),
						'href'  => 'https://help.kiriminaja.com/category/plugin',
					),
					array(
						'label' => __( 'Go to Dashboard', 'kiriminaja-official' ),
						'href'  => self::DASHBOARD_URL,
					),
				),
			),
		);
		$update  = ( new PluginUpdateNoticeService() )->get_toolbar_update();
		if ( $update ) {
			$toolbar['update'] = $update;
		}
		return WorkspaceToolbarService::attach_onboarding( RevampAnnouncementService::attach_announcement( $toolbar ) );
	}

	/** @return array<string, string> */
	private function translations(): array {
		return array(
			'about'              => __( 'About KiriminAja', 'kiriminaja-official' ),
			'seeMore'            => __( 'See More', 'kiriminaja-official' ),
			'seeReference'       => __( 'See Reference', 'kiriminaja-official' ),
			'loadMore'           => __( 'Load more', 'kiriminaja-official' ),
			'noContent'          => __( 'No content available', 'kiriminaja-official' ),
			'contentError'       => __( 'Unable to load content.', 'kiriminaja-official' ),
			'categoryInfo'       => __( 'Info', 'kiriminaja-official' ),
			'categoryShipment'   => __( 'Shipment', 'kiriminaja-official' ),
			'categoryFeature'    => __( 'New Feature', 'kiriminaja-official' ),
			'credit'             => __( 'KA Credit', 'kiriminaja-official' ),
			'topUp'              => __( 'Top Up Credit', 'kiriminaja-official' ),
			'history'            => __( 'History', 'kiriminaja-official' ),
			'creditUnavailable'  => __( 'Unable to verify credit balance.', 'kiriminaja-official' ),
			'retry'              => __( 'Retry', 'kiriminaja-official' ),
			'overview'           => __( 'Logistic Overview', 'kiriminaja-official' ),
			'totalOrder'         => __( 'Total Order', 'kiriminaja-official' ),
			'onDelivery'         => __( 'On Delivery', 'kiriminaja-official' ),
			'delivered'          => __( 'Delivered', 'kiriminaja-official' ),
			'returned'           => __( 'Return', 'kiriminaja-official' ),
			'problem'            => __( 'Problem', 'kiriminaja-official' ),
			'soldItems'          => __( 'Sold Items', 'kiriminaja-official' ),
			'productName'        => __( 'Product Name', 'kiriminaja-official' ),
			'totalSold'          => __( 'Total Sold', 'kiriminaja-official' ),
			'courierPerformance' => __( 'Courier Performance', 'kiriminaja-official' ),
			'courier'            => __( 'Courier', 'kiriminaja-official' ),
			'totalShipped'       => __( 'Total Shipped', 'kiriminaja-official' ),
			'allPeriod'          => __( 'All Period', 'kiriminaja-official' ),
			'filterBy'           => __( 'Filter by date', 'kiriminaja-official' ),
			'createdAt'          => __( 'Created At', 'kiriminaja-official' ),
			'pickupRequest'      => __( 'Pickup Request', 'kiriminaja-official' ),
			'shipped'            => __( 'Shipped', 'kiriminaja-official' ),
			'finished'           => __( 'Finish', 'kiriminaja-official' ),
			'apply'              => __( 'Apply', 'kiriminaja-official' ),
			'reset'              => __( 'Reset', 'kiriminaja-official' ),
			'today'              => __( 'Today', 'kiriminaja-official' ),
			'yesterday'          => __( 'Yesterday', 'kiriminaja-official' ),
			'last7Days'          => __( 'Last 7 Days', 'kiriminaja-official' ),
			'last30Days'         => __( 'Last 30 Days', 'kiriminaja-official' ),
			'thisMonth'          => __( 'This Month', 'kiriminaja-official' ),
			'lastMonth'          => __( 'Last Month', 'kiriminaja-official' ),
			'loading'            => __( 'Loading…', 'kiriminaja-official' ),
			'loadError'          => __( 'Unable to load statistics.', 'kiriminaja-official' ),
			'empty'              => __( 'No data yet', 'kiriminaja-official' ),
			'previous'           => __( 'Previous', 'kiriminaja-official' ),
			'next'               => __( 'Next', 'kiriminaja-official' ),
		);
	}
}
