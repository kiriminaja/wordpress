<?php
namespace KiriminAjaOfficial\Services;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * "About KiriminAja" announcements from the public content feed.
 *
 * The request carries no merchant data. Everything received is sanitized before it
 * reaches the page.
 */
final class HomeAboutService {
	private const string ENDPOINT = 'https://kiriminaja.com/intl-api/about-ka';
	private const int PAGE_SIZE   = 10;
	private const int MAX_PAGE    = 50;

	/**
	 * One page of published announcements, newest first.
	 *
	 * @param int $page Page number, starting at 1.
	 * @return array{items: array<int, array<string, mixed>>, page: int, totalPages: int}|null Null when the feed is unavailable.
	 */
	public function page( int $page ): ?array {
		$page   = max( 1, min( self::MAX_PAGE, $page ) );
		$key    = 'kiriof_about_ka_' . $page;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}

		$response = wp_safe_remote_get(
			add_query_arg(
				array(
					'page'  => $page,
					'limit' => self::PAGE_SIZE,
				),
				self::ENDPOINT
			),
			array( 'timeout' => 8 )
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$body = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $body ) || ! is_array( $body['items'] ?? null ) ) {
			return null;
		}

		$items = array();
		foreach ( $body['items'] as $item ) {
			if ( is_array( $item ) ) {
				$items[] = $this->item( $item );
			}
		}
		$result = array(
			'items'      => $items,
			'page'       => $page,
			'totalPages' => max( 1, min( self::MAX_PAGE, (int) ( $body['meta']['totalPages'] ?? 1 ) ) ),
		);
		set_transient( $key, $result, HOUR_IN_SECONDS );

		return $result;
	}

	/**
	 * Keep only the fields the page renders.
	 *
	 * @param array<string, mixed> $item Feed item.
	 * @return array<string, mixed>
	 */
	private function item( array $item ): array {
		$text    = static fn( string $field ): string => is_scalar( $item[ $field ] ?? null ) ? (string) $item[ $field ] : '';
		$created = strtotime( $text( 'created_at' ) );

		return array(
			'id'          => (int) $text( 'id' ),
			'title'       => sanitize_text_field( html_entity_decode( $text( 'title' ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) ),
			'description' => links_add_target( wp_kses_post( $text( 'description' ) ) ),
			'image'       => esc_url_raw( $text( 'media' ), array( 'https' ) ),
			'link'        => esc_url_raw( $text( 'reference_url' ), array( 'https' ) ),
			'category'    => sanitize_key( $text( 'category' ) ),
			'date'        => $created ? wp_date( 'd M Y, H:i', $created ) : '',
		);
	}
}
