<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use InvalidArgumentException;
use OCA\Stackiq\Service\Environment\ReleasePlanService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 */
class ReleasePlanServiceTest extends TestCase {

	public function testTwelveOfThirtyOnePlanned(): void {
		$environments = [];
		for ($i = 1; $i <= 31; $i++) {
			$environments[] = ['id' => 'env-'.$i, 'kind' => 'instance', 'status' => 'active'];
		}

		// Not counted: self-hosted, suspended.
		$environments[] = ['id' => 'self', 'kind' => 'self-hosted', 'status' => 'active'];
		$environments[] = ['id' => 'off', 'kind' => 'platform', 'status' => 'suspended'];

		$windows = [];
		for ($i = 1; $i <= 12; $i++) {
			$windows[] = ['environment' => 'env-'.$i, 'release' => '2026.12', 'status' => 'planned'];
		}

		$windows[] = ['environment' => 'env-1', 'release' => '2026.12', 'status' => 'completed'];
		$windows[] = ['environment' => 'env-13', 'release' => '2026.12', 'status' => 'cancelled'];
		$windows[] = ['environment' => 'env-14', 'release' => '2027.01', 'status' => 'planned'];
		$windows[] = ['environment' => 'self', 'release' => '2026.12', 'status' => 'planned'];
		$windows[] = ['module' => 'x', 'release' => '2026.12', 'status' => 'planned'];

		$this->assertSame(['planned' => 12, 'total' => 31], ReleasePlanService::count(environments: $environments, windows: $windows, release: '2026.12'));
	}//end testTwelveOfThirtyOnePlanned()

	public function testIncompleteInputIsRefused(): void {
		$service = new ReleasePlanService($this->createMock(ContainerInterface::class));

		$this->expectException(InvalidArgumentException::class);
		$service->planFor(release: '2026.12', environments: ['env-1'], window: ['title' => 'Release 2026.12', 'startsAt' => '2026-12-18T20:00:00+01:00']);
	}//end testIncompleteInputIsRefused()

	public function testNoEnvironmentsIsRefused(): void {
		$service = new ReleasePlanService($this->createMock(ContainerInterface::class));

		$this->expectException(InvalidArgumentException::class);
		$service->planFor(release: '2026.12', environments: [], window: ['title' => 't', 'startsAt' => 'a', 'endsAt' => 'b']);
	}//end testNoEnvironmentsIsRefused()
}//end class
