<?php

/**
 * The staff summary launchpad reads.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-c-only-staff-read-the-summary
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use DateTimeImmutable;
use OCA\Stackiq\Controller\EnvironmentController;
use OCA\Stackiq\Service\Environment\EnvironmentService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffAccess;
use OCA\Stackiq\Service\Environment\ReportTokens;
use OCA\Stackiq\Tests\Unit\Support\FakeEnvironmentRecords;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FakeEnvironmentRecords.php';

/**
 * REQ-ESF-007, 007-b and 007-c.
 */
class EnvironmentSummaryControllerTest extends TestCase {

	/**
	 * The records.
	 *
	 * @var FakeEnvironmentRecords
	 */
	private FakeEnvironmentRecords $records;

	/**
	 * 31 active hosted environments, 12 with a window of release 2026.12, and a self-hosted one.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->records = new FakeEnvironmentRecords();
		$soon = (new DateTimeImmutable('+2 days'))->setTime(14, 0)->format(DATE_ATOM);
		for ($i = 1; $i <= 31; $i++) {
			$this->records->put('environment', 'env-' . $i, ['host' => 'klant' . $i . '.conduction.cloud', 'kind' => 'instance', 'status' => 'active', 'client' => 'client-' . $i, 'clientName' => 'Klant ' . $i, 'usersTotal' => 10, 'apps' => [['appId' => 'dossiq']]]);
			if ($i <= 12) {
				$this->records->put('maintenanceWindow', 'w-' . $i, ['environment' => 'env-' . $i, 'release' => '2026.12', 'status' => 'planned', 'startsAt' => (new DateTimeImmutable('+20 days'))->format(DATE_ATOM)]);
			}
		}

		$this->records->put('environment', 'env-veldhuis', ['host' => 'cloud.veldhuis.nl', 'kind' => 'self-hosted', 'status' => 'active', 'client' => 'client-veldhuis']);
		$this->records->put('maintenanceWindow', 'w-dossiq', ['environment' => 'env-1', 'title' => 'Installatie Dossiq bij Zuiddrecht', 'release' => '2026.12', 'status' => 'planned', 'startsAt' => $soon]);
		$this->records->put('environmentEvent', 'e-1', ['environment' => 'env-1', 'type' => 'app-installed', 'appId' => 'dossiq', 'occurredAt' => (new DateTimeImmutable('-1 day'))->format(DATE_ATOM)]);
	}//end setUp()

	/**
	 * The controller for a user who is or is not staff.
	 *
	 * @param boolean $staff Whether the user is staff.
	 *
	 * @return EnvironmentController
	 */
	private function controller(bool $staff): EnvironmentController {
		$access = $this->createMock(EnvironmentStaffAccess::class);
		$access->method('isStaff')->willReturn($staff);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(IUser::class));
		return new EnvironmentController($this->createMock(IRequest::class), new EnvironmentService($this->records, $this->createMock(ReportTokens::class)), $access, $session);
	}//end controller()

	/**
	 * Scenario "Noor's dashboard reads the summary": 31 hosted environments (32 with Veldhuis), 2026.12 at 12 of 31.
	 *
	 * @return void
	 */
	public function testNoorsDashboardReadsTheSummary(): void {
		$response = $this->controller(staff: true)->summary();
		$summary  = $response->getData();

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(32, $summary['environments']['total']);
		$this->assertSame(31, $summary['environments']['byKind']['instance']);
		$this->assertSame([['release' => '2026.12', 'planned' => 12, 'total' => 31]], $summary['releasePlan']);
		$this->assertArrayHasKey('uptimePercent', $summary['uptime30d']);
		$this->assertSame(31, $summary['uptime30d']['environmentsStale'], 'no checks and no days yet: every hosted environment counts as stale');
	}//end testNoorsDashboardReadsTheSummary()

	/**
	 * Scenario "An installation shows on its day": the day counts one, the window is under the next 7 days.
	 *
	 * @return void
	 */
	public function testAnInstallationShowsOnItsDay(): void {
		$summary = $this->controller(staff: true)->summary()->getData();

		$this->assertSame(1, $summary['installsPerDay']['total']);
		$this->assertSame(['appId' => 'dossiq', 'count' => 1], $summary['installsPerDay']['topApp']);
		$this->assertCount(7, $summary['installsPerDay']['days']);
		$this->assertSame(['Installatie Dossiq bij Zuiddrecht'], array_column($summary['upcomingWindows'], 'title'));
		$client1 = array_values(array_filter($summary['clients'], static fn (array $client): bool => $client['client'] === 'client-1'))[0];
		$this->assertSame('Installatie Dossiq bij Zuiddrecht', $client1['nextWindow']['title']);
		$this->assertSame(1, $client1['appCount']);
	}//end testAnInstallationShowsOnItsDay()

	/**
	 * Scenario "A user outside the staff groups is refused": 403 and no environment read.
	 *
	 * @return void
	 */
	public function testAUserOutsideTheStaffGroupsIsRefused(): void {
		$controller = $this->controller(staff: false);
		foreach ([$controller->summary(), $controller->releasePlan(release: '2026.12'), $controller->planRelease(), $controller->issueReportToken(id: 'env-1')] as $response) {
			$this->assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
		}

		$this->assertSame([], $this->records->searches, 'the check runs before any read');
	}//end testAUserOutsideTheStaffGroupsIsRefused()
}//end class
