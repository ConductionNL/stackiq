<?php

/**
 * Staff plan one release for several environments in one action.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use InvalidArgumentException;
use OCA\Stackiq\Service\Environment\EnvironmentService;
use OCA\Stackiq\Service\Environment\ReportTokens;
use OCA\Stackiq\Tests\Unit\Support\FakeEnvironmentRecords;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../Support/FakeEnvironmentRecords.php';

/**
 * REQ-MSR-005 and REQ-MSR-007.
 */
class ReleasePlanServiceTest extends TestCase {

	/**
	 * Scenario "Noor plans Zuiddrecht's upgrade", through the plan action: the self-hosted environment is skipped.
	 *
	 * @return void
	 */
	public function testNoorPlansZuiddrechtsUpgrade(): void {
		$records = new FakeEnvironmentRecords();
		$records->put('environment', 'env-zuiddrecht', ['host' => 'zuiddrecht.conduction.cloud', 'kind' => 'instance', 'status' => 'active', 'client' => 'client-zuiddrecht']);
		$records->put('environment', 'env-veldhuis', ['host' => 'cloud.veldhuis.nl', 'kind' => 'self-hosted', 'status' => 'active', 'client' => 'client-veldhuis']);
		$service = new EnvironmentService($records, $this->createMock(ReportTokens::class));

		$changes = [['target' => 'nextcloud', 'fromVersion' => '31.0.4', 'toVersion' => '32'], ['target' => 'dossiq', 'fromVersion' => '2.4.1', 'toVersion' => '2.5.0'], ['target' => 'openregister', 'fromVersion' => '3.1.0', 'toVersion' => '3.2.0']];
		$result  = $service->planRelease(plan: [
			'release' => '2026.12',
			'environments' => ['env-zuiddrecht', 'env-veldhuis'],
			'startsAt' => '2026-12-18T20:00:00+01:00',
			'endsAt' => '2026-12-18T22:00:00+01:00',
			'changes' => $changes,
			'downtimeMinutes' => 15,
			'runbookUrl' => 'https://docs.conduction.nl/draaiboek/2026.12',
		]);

		$this->assertCount(1, $result['created']);
		$this->assertSame(['env-veldhuis'], $result['skipped']);
		$window = $records->find('maintenanceWindow', $result['created'][0]);
		$this->assertSame('planned', $window['status']);
		$this->assertSame('env-zuiddrecht', $window['environment']);
		$this->assertSame($changes, $window['changes']);
		$this->assertSame(15, $window['downtimeMinutes']);
		$this->assertSame(['release' => '2026.12', 'planned' => 1, 'total' => 1], $service->releasePlan(release: '2026.12'));
	}//end testNoorPlansZuiddrechtsUpgrade()

	/**
	 * A plan without a release or with an end before its start is refused.
	 *
	 * @return void
	 */
	public function testAnIncompletePlanIsRefused(): void {
		$service = new EnvironmentService(new FakeEnvironmentRecords(), $this->createMock(ReportTokens::class));
		$this->expectException(InvalidArgumentException::class);
		$service->planRelease(plan: ['release' => '2026.12', 'environments' => ['x'], 'startsAt' => '2026-12-18T22:00:00+01:00', 'endsAt' => '2026-12-18T20:00:00+01:00']);
	}//end testAnIncompletePlanIsRefused()
}//end class
