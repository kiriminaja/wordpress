<?php

use KiriminAjaOfficial\Repositories\SettingRepository;
use KiriminAjaOfficial\Repositories\ShipmentLocationRepository;
use KiriminAjaOfficial\Services\ShipmentLocationService;
use PHPUnit\Framework\TestCase;

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', PLUGIN_DIR . '/' );
}

final class WarehouseLocationServiceTest extends TestCase {
	private const LOCATION = array(
		'name' => 'Main Warehouse', 'phone' => '081234567890', 'address' => 'Jalan Utama 1',
		'sub_district_id' => 123, 'zip_code' => '12345', 'latitude' => '-6.2', 'longitude' => '106.8', 'is_active' => 0,
	);

	public function test_the_primary_location_stays_active_when_edited(): void {
		$repository = $this->createMock( ShipmentLocationRepository::class );
		$repository->method( 'getById' )->willReturn( (object) array( 'is_default' => 1 ) );
		$repository->method( 'ensureDefaultExists' )->willReturn( true );
		$repository->expects( $this->once() )->method( 'update' )
			->with( 7, $this->callback( static fn ( array $data ): bool => 1 === $data['is_active'] && 1 === $data['is_default'] && '+6281234567890' === $data['phone'] ) )
			->willReturn( true );

		$this->assertTrue( $this->service( $repository )->save( 7, self::LOCATION ) );
	}

	public function test_invalid_or_over_limit_locations_are_never_written(): void {
		$repository = $this->createMock( ShipmentLocationRepository::class );
		$repository->method( 'canCreateCustomLocation' )->willReturnOnConsecutiveCalls( true, false );
		$repository->expects( $this->never() )->method( 'insert' );
		$service = $this->service( $repository );

		$this->assertFalse( $service->save( 0, array_merge( self::LOCATION, array( 'phone' => '' ) ) ) );
		$this->assertFalse( $service->save( 0, self::LOCATION ) );
	}

	public function test_only_non_primary_locations_can_be_switched_off(): void {
		$repository = $this->createMock( ShipmentLocationRepository::class );
		$repository->method( 'getById' )->willReturnOnConsecutiveCalls( (object) array( 'is_default' => 1 ), (object) array( 'is_default' => 0 ) );
		$repository->expects( $this->once() )->method( 'update' )->with( 2, array( 'is_active' => 0 ) )->willReturn( true );
		$service = $this->service( $repository );

		$this->assertFalse( $service->setActive( 1, false ) );
		$this->assertTrue( $service->setActive( 2, false ) );
	}

	private function service( ShipmentLocationRepository $repository ): ShipmentLocationService {
		return new ShipmentLocationService( $repository, $this->createStub( SettingRepository::class ) );
	}
}
