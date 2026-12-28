<?php

/**
 * Unit tests for every answer of EnvironmentController and EnvironmentFeedController.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use InvalidArgumentException;
use OCA\Stackiq\Controller\EnvironmentController;
use OCA\Stackiq\Controller\EnvironmentFeedController;
use OCA\Stackiq\Service\Environment\EnvironmentHealthService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCA\Stackiq\Service\Environment\ReleasePlanService;
use OCA\Stackiq\Service\EnvironmentFeedService;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/EnvironmentControllerTest.php';
use Psr\Log\LoggerInterface;

/**
 * Tests the status code and body of each environment endpoint, success and failure.
 */
#[CoversClass(\OCA\Stackiq\Controller\EnvironmentController::class)]
#[CoversClass(\OCA\Stackiq\Controller\EnvironmentFeedController::class)]
class EnvironmentControllersAnswersTest extends TestCase {

	/**
	 * The staff groups service.
	 *
	 * @var EnvironmentStaffGroups&MockObject
	 */
	private EnvironmentStaffGroups $staff;

	/**
	 * The release plan service.
	 *
	 * @var ReleasePlanService&MockObject
	 */
	private ReleasePlanService $plans;

	/**
	 * The health service.
	 *
	 * @var EnvironmentHealthService&MockObject
	 */
	private EnvironmentHealthService $health;

	/**
	 * The environment controller over service doubles.
	 *
	 * @return EnvironmentController The controller.
	 */
	private function controller(): EnvironmentController {
		$this->staff  = $this->createMock(EnvironmentStaffGroups::class);
		$this->plans  = $this->createMock(ReleasePlanService::class);
		$this->health = $this->createMock(EnvironmentHealthService::class);
		return new EnvironmentController(
			request: $this->createMock(IRequest::class),
			staff: $this->staff,
			logger: $this->createMock(LoggerInterface::class),
			plans: $this->plans,
			health: $this->health
		);
	}//end controller()

	/**
	 * Staff groups read and save, with refused and failed saves.
	 *
	 * @return void
	 */
	public function testStaffGroups(): void {
		$controller = $this->controller();
		$this->staff->method('groups')->willReturn([]);
		$this->staff->method('save')->willReturnOnConsecutiveCalls(
			['groups' => ['ops'], 'schemas' => 3],
			$this->throwException(new InvalidArgumentException('groups must be a list')),
			$this->throwException(new \RuntimeException('db down'))
		);

		$this->assertSame(['groups' => [], 'administratorsOnly' => true], $controller->getStaffGroups()->getData());
		$this->assertSame(['groups' => ['ops'], 'administratorsOnly' => false, 'schemas' => 3], $controller->setStaffGroups(groups: ['ops'])->getData());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->setStaffGroups(groups: 'x')->getStatus());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->setStaffGroups(groups: [])->getStatus());
	}//end testStaffGroups()

	/**
	 * The release plan read, and its failure.
	 *
	 * @return void
	 */
	public function testReleasePlan(): void {
		$controller = $this->controller();
		$this->plans->method('plan')->willReturnOnConsecutiveCalls(
			['release' => '2', 'planned' => 1, 'total' => 2],
			$this->throwException(new \RuntimeException('down'))
		);

		$this->assertSame(['release' => '2', 'planned' => 1, 'total' => 2], $controller->releasePlan(release: '2')->getData());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->releasePlan(release: '2')->getStatus());
	}//end testReleasePlan()

	/**
	 * Planning a release: created, bad window, refused input, not authorised, failed.
	 *
	 * @return void
	 */
	public function testPlanRelease(): void {
		$controller   = $this->controller();
		$notAuthorized = new class ('no') extends \RuntimeException {
		};
		$this->plans->method('planFor')->willReturnOnConsecutiveCalls(
			['created' => ['w-1'], 'skipped' => []],
			$this->throwException(new InvalidArgumentException('A release and at least one environment are required')),
			$this->throwException(new NotAuthorizedException('no')),
			$this->throwException($notAuthorized)
		);

		$this->assertSame(Http::STATUS_CREATED, $controller->planRelease(release: '2', environments: ['e'], window: [])->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->planRelease(release: '2', environments: ['e'], window: 'x')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->planRelease(release: '', environments: [], window: [])->getStatus());
		$this->assertSame(Http::STATUS_FORBIDDEN, $controller->planRelease(release: '2', environments: ['e'], window: [])->getStatus());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->planRelease(release: '2', environments: ['e'], window: [])->getStatus());
	}//end testPlanRelease()

	/**
	 * Health: found, not found, bad day count, failure.
	 *
	 * @return void
	 */
	public function testHealth(): void {
		$controller = $this->controller();
		$this->health->method('health')->willReturnOnConsecutiveCalls(
			['uptime' => 99.9],
			null,
			$this->throwException(new \RuntimeException('down'))
		);

		$this->assertSame(['uptime' => 99.9], $controller->health(id: 'env-1', days: '7')->getData());
		$this->assertSame(Http::STATUS_NOT_FOUND, $controller->health(id: 'env-1')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->health(id: 'env-1', days: 'many')->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->health(id: 'env-1', days: 0)->getStatus());
		$this->assertSame(Http::STATUS_BAD_REQUEST, $controller->health(id: 'env-1', days: 367)->getStatus());
		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $controller->health(id: 'env-1')->getStatus());
	}//end testHealth()

	/**
	 * The feed controller reports status and sets a feed up for the signed-in admin.
	 *
	 * @return void
	 */
	public function testFeedController(): void {
		$feed = $this->createMock(EnvironmentFeedService::class);
		$feed->method('status')->willReturn(['configured' => false]);
		$feed->method('setUp')->willReturnCallback(
			static fn (string $kind, string $source, string $runAs): array => ['created' => $kind === 'nextcloud', 'runAs' => $runAs]
		);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturnOnConsecutiveCalls($user, $user, null);
		$controller = new EnvironmentFeedController(request: $this->createMock(IRequest::class), feed: $feed, userSession: $session);

		$this->assertSame(['configured' => false], $controller->config()->getData());
		$created = $controller->setUp(kind: ' nextcloud ', source: 's');
		$this->assertSame(Http::STATUS_OK, $created->getStatus());
		$this->assertSame('admin', $created->getData()['runAs']);
		$this->assertSame(Http::STATUS_UNPROCESSABLE_ENTITY, $controller->setUp(kind: 'other')->getStatus());
		$this->assertSame(Http::STATUS_UNAUTHORIZED, $controller->setUp(kind: 'nextcloud')->getStatus());
	}//end testFeedController()
}//end class

