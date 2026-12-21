<?php

/**
 * Contract tests for the environment endpoints: release plans and environment health.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Stackiq\Controller\EnvironmentController;
use OCA\Stackiq\Service\Environment\EnvironmentHealthService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCA\Stackiq\Service\Environment\ReleasePlanService;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Stands in for OpenRegister's NotAuthorizedException: the controller maps it by class name.
 */
class NotAuthorizedException extends RuntimeException {
}//end class

/**
 * Status codes and bodies of EnvironmentController::releasePlan, ::planRelease and ::health.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 */
class EnvironmentControllerTest extends TestCase {

	/**
	 * The controller with the given services.
	 *
	 * @param ReleasePlanService       $plans  The release plans.
	 * @param EnvironmentHealthService $health The environment health.
	 *
	 * @return EnvironmentController The controller.
	 */
	private function controller(ReleasePlanService $plans, EnvironmentHealthService $health): EnvironmentController {
		return new EnvironmentController(
			$this->createMock(IRequest::class),
			$this->createMock(EnvironmentStaffGroups::class),
			$this->createMock(LoggerInterface::class),
			$plans,
			$health
		);
	}//end controller()

	/**
	 * GET /api/environments/release-plans/{release} returns the plan count as read.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testReleasePlanReturnsTheCount(): void {
		$plans = $this->createMock(ReleasePlanService::class);
		$plans->expects($this->once())->method('plan')->with('2026.12')
			->willReturn(['release' => '2026.12', 'planned' => 2, 'total' => 5]);

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))->releasePlan(release: '2026.12');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame(['release' => '2026.12', 'planned' => 2, 'total' => 5], $response->getData());
	}//end testReleasePlanReturnsTheCount()

	/**
	 * A failing read is a 500 with a fixed message, not the exception text.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testReleasePlanReadFailureIsA500(): void {
		$plans = $this->createMock(ReleasePlanService::class);
		$plans->method('plan')->willThrowException(new RuntimeException('database gone'));

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))->releasePlan(release: '2026.12');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The release plan could not be read'], $response->getData());
	}//end testReleasePlanReadFailureIsA500()

	/**
	 * POST /api/environments/release-plans/{release} creates windows and answers 201.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testPlanReleaseCreatesWindows(): void {
		$window = ['title' => 'Upgrade', 'startsAt' => '2026-12-20T20:00:00Z', 'endsAt' => '2026-12-20T22:00:00Z'];
		$plans  = $this->createMock(ReleasePlanService::class);
		$plans->expects($this->once())->method('planFor')->with('2026.12', ['env-1', 'env-2'], $window)
			->willReturn(['created' => ['env-1'], 'skipped' => ['env-2']]);

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))
			->planRelease(release: '2026.12', environments: ['env-1', 'env-2'], window: $window);

		$this->assertSame(201, $response->getStatus());
		$this->assertSame(['created' => ['env-1'], 'skipped' => ['env-2']], $response->getData());
	}//end testPlanReleaseCreatesWindows()

	/**
	 * A window that is not an object is refused before the service is asked.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testPlanReleaseRefusesAWindowThatIsNotAnObject(): void {
		$plans = $this->createMock(ReleasePlanService::class);
		$plans->expects($this->never())->method('planFor');

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))
			->planRelease(release: '2026.12', environments: ['env-1'], window: 'tonight');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'window must be an object'], $response->getData());
	}//end testPlanReleaseRefusesAWindowThatIsNotAnObject()

	/**
	 * Incomplete input reported by the service is a 400 with its message.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testPlanReleaseIncompleteInputIsA400(): void {
		$plans = $this->createMock(ReleasePlanService::class);
		$plans->method('planFor')->willThrowException(new InvalidArgumentException('environments must be a non-empty list'));

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))
			->planRelease(release: '2026.12', environments: [], window: ['title' => 'Upgrade']);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['error' => 'environments must be a non-empty list'], $response->getData());
	}//end testPlanReleaseIncompleteInputIsA400()

	/**
	 * A caller without the right to create windows gets 403.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testPlanReleaseWithoutTheRightIsA403(): void {
		$plans = $this->createMock(ReleasePlanService::class);
		$plans->method('planFor')->willThrowException(new NotAuthorizedException('no create right'));

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))
			->planRelease(release: '2026.12', environments: ['env-1'], window: ['title' => 'Upgrade']);

		$this->assertSame(403, $response->getStatus());
		$this->assertSame(['error' => 'You may not plan maintenance windows'], $response->getData());
	}//end testPlanReleaseWithoutTheRightIsA403()

	/**
	 * Any other write failure is a 500 with a fixed message.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function testPlanReleaseWriteFailureIsA500(): void {
		$plans = $this->createMock(ReleasePlanService::class);
		$plans->method('planFor')->willThrowException(new RuntimeException('database gone'));

		$response = $this->controller($plans, $this->createMock(EnvironmentHealthService::class))
			->planRelease(release: '2026.12', environments: ['env-1'], window: ['title' => 'Upgrade']);

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The release could not be planned'], $response->getData());
	}//end testPlanReleaseWriteFailureIsA500()

	/**
	 * GET /api/environments/{id}/health returns the health the service reads, for the asked period.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function testHealthReturnsTheEnvironmentHealth(): void {
		$body   = ['environment' => 'env-1', 'checks' => [], 'availability' => ['days' => 7], 'backups' => []];
		$health = $this->createMock(EnvironmentHealthService::class);
		$health->expects($this->once())->method('health')
			->with('env-1', 7, $this->isInstanceOf(\DateTimeImmutable::class))
			->willReturn($body);

		$response = $this->controller($this->createMock(ReleasePlanService::class), $health)->health(id: 'env-1', days: '7');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame($body, $response->getData());
	}//end testHealthReturnsTheEnvironmentHealth()

	/**
	 * A period outside 1 to 366 days, or not a number, is a 400 before any read.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function testHealthRefusesABadPeriod(): void {
		$health = $this->createMock(EnvironmentHealthService::class);
		$health->expects($this->never())->method('health');
		$controller = $this->controller($this->createMock(ReleasePlanService::class), $health);

		foreach ([0, 367, 'week'] as $days) {
			$response = $controller->health(id: 'env-1', days: $days);
			$this->assertSame(400, $response->getStatus());
			$this->assertSame(['error' => 'days must be between 1 and 366'], $response->getData());
		}
	}//end testHealthRefusesABadPeriod()

	/**
	 * An environment the caller cannot read is a 404.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function testHealthOfAnUnreadableEnvironmentIsA404(): void {
		$health = $this->createMock(EnvironmentHealthService::class);
		$health->method('health')->willReturn(null);

		$response = $this->controller($this->createMock(ReleasePlanService::class), $health)->health(id: 'env-x');

		$this->assertSame(404, $response->getStatus());
		$this->assertSame(['error' => 'Environment not found'], $response->getData());
	}//end testHealthOfAnUnreadableEnvironmentIsA404()

	/**
	 * A failing read is a 500 with a fixed message.
	 *
	 * @spec openspec/specs/environment-health-and-backups/spec.md#requirement-req-ehb-003-availability-is-recorded-per-day-and-summed-per-period
	 */
	public function testHealthReadFailureIsA500(): void {
		$health = $this->createMock(EnvironmentHealthService::class);
		$health->method('health')->willThrowException(new RuntimeException('database gone'));

		$response = $this->controller($this->createMock(ReleasePlanService::class), $health)->health(id: 'env-1');

		$this->assertSame(500, $response->getStatus());
		$this->assertSame(['error' => 'The environment health could not be read'], $response->getData());
	}//end testHealthReadFailureIsA500()
}//end class
