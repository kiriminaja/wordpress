<?php

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class HomeAboutRuntimeTest extends TestCase {
	/** @return array<string, mixed> */
	private function load( ?array $response, int $page = 1 ): array {
		$scenario = json_encode( array( 'response' => $response, 'page' => $page ), JSON_THROW_ON_ERROR );
		$output   = array();
		$status   = 0;
		exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( PLUGIN_DIR . '/tests/fixtures/home-about-runtime.php' ) . ' ' . escapeshellarg( $scenario ) . ' 2>&1', $output, $status );
		self::assertSame( 0, $status, implode( "\n", $output ) );
		return json_decode( implode( "\n", $output ), true, 512, JSON_THROW_ON_ERROR );
	}

	public function test_feed_items_are_sanitized_and_cached_without_sending_merchant_data(): void {
		$body   = array(
			'items' => array(
				array(
					'id'            => '7',
					'title'         => '<b>Ongkir</b> Flat &amp; Hemat',
					'description'   => '<p><a href="https://kiriminaja.com">Info</a></p><script>alert(1)</script>',
					'media'         => 'https://storage.googleapis.com/x/Seputar KA.png',
					'reference_url' => 'javascript:alert(1)',
					'category'      => '1',
					'created_at'    => '2026-12-15T23:47:10.000Z',
				),
			),
			'meta'  => array( 'totalPages' => 3 ),
		);
		$result = $this->load( array( 'code' => 200, 'body' => json_encode( $body ) ) );

		self::assertSame(
			array(
				'id'          => 7,
				'title'       => 'Ongkir Flat & Hemat',
				'description' => '<p><a target="_blank" href="https://kiriminaja.com">Info</a></p>',
				'image'       => 'https://storage.googleapis.com/x/Seputar%20KA.png',
				'link'        => '',
				'category'    => '1',
				'date'        => '15 Dec 2026, 23:47',
			),
			$result['first']['items'][0]
		);
		self::assertSame( 3, $result['first']['totalPages'] );
		self::assertSame( $result['first'], $result['second'] );
		self::assertSame( array( array( 'https://kiriminaja.com/intl-api/about-ka?page=1&limit=10', array( 'timeout' => 8 ) ) ), $result['requests'] );
	}

	/** @return array<string, array{array<string, mixed>|null}> */
	public static function failures(): array {
		return array(
			'transport error' => array( null ),
			'server error'    => array( array( 'code' => 500, 'body' => '{"items":[]}' ) ),
			'not JSON'        => array( array( 'code' => 200, 'body' => '<html>' ) ),
			'missing items'   => array( array( 'code' => 200, 'body' => '{"meta":{}}' ) ),
		);
	}

	#[DataProvider( 'failures' )]
	public function test_an_unavailable_feed_is_not_cached( ?array $response ): void {
		$result = $this->load( $response );
		self::assertNull( $result['first'] );
		self::assertCount( 2, $result['requests'] );
	}
}
