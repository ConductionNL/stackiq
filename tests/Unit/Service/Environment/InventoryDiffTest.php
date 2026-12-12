<?php

/**
 * Inventory changes become environment events.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\InventoryDiff;
use PHPUnit\Framework\TestCase;

/**
 * REQ-CEI-003 scenarios on the pure diff.
 */
class InventoryDiffTest extends TestCase {

	/**
	 * Zuiddrecht's stored inventory.
	 *
	 * @return array<string, mixed>
	 */
	private static function zuiddrecht(): array {
		return [
			'nextcloudVersion' => '31.0.4',
			'apps' => [
				['appId' => 'dossiq', 'name' => 'Dossiq', 'installedVersion' => '2.4.1'],
				['appId' => 'openregister', 'name' => 'OpenRegister', 'installedVersion' => '3.1.0'],
				['appId' => 'filinq', 'name' => 'Filinq', 'installedVersion' => '1.8.1'],
			],
		];
	}//end zuiddrecht()

	/**
	 * Scenario "An update is logged": Filinq 1.8.1 to 1.8.2 on 5 December.
	 *
	 * @return void
	 */
	public function testAnUpdateIsLogged(): void {
		$after = self::zuiddrecht();
		$after['apps'][2]['installedVersion'] = '1.8.2';

		$events = InventoryDiff::events(before: self::zuiddrecht(), after: $after, occurredAt: '2026-12-05T09:00:00+01:00');

		$this->assertCount(1, $events);
		$this->assertSame('app-updated', $events[0]['type']);
		$this->assertSame('filinq', $events[0]['appId']);
		$this->assertSame('1.8.1', $events[0]['fromVersion']);
		$this->assertSame('1.8.2', $events[0]['toVersion']);
		$this->assertSame('2026-12-05T09:00:00+01:00', $events[0]['occurredAt']);
		$this->assertSame('change', $events[0]['tone']);
	}//end testAnUpdateIsLogged()

	/**
	 * Scenario "An unchanged report writes no event".
	 *
	 * @return void
	 */
	public function testAnUnchangedReportWritesNoEvent(): void {
		$this->assertSame([], InventoryDiff::events(before: self::zuiddrecht(), after: self::zuiddrecht(), occurredAt: '2026-12-05T09:00:00+01:00'));
	}//end testAnUnchangedReportWritesNoEvent()

	/**
	 * An install, a removal and a Nextcloud upgrade each write one event.
	 *
	 * @return void
	 */
	public function testInstallRemoveAndUpgrade(): void {
		$after = self::zuiddrecht();
		$after['nextcloudVersion'] = '32.0.1';
		unset($after['apps'][1]);
		$after['apps'][] = ['appId' => 'decidiq', 'name' => 'Decidiq', 'installedVersion' => '1.0.0'];

		$types = array_column(InventoryDiff::events(before: self::zuiddrecht(), after: $after, occurredAt: '2026-12-05T09:00:00+01:00'), 'type');
		sort($types);

		$this->assertSame(['app-installed', 'app-removed', 'nextcloud-updated'], $types);
	}//end testInstallRemoveAndUpgrade()

	/**
	 * The first inventory of an environment is a first sight, not forty installations.
	 *
	 * @return void
	 */
	public function testTheFirstInventoryWritesNoEvent(): void {
		$this->assertSame([], InventoryDiff::events(before: [], after: self::zuiddrecht(), occurredAt: '2026-12-05T09:00:00+01:00'));
	}//end testTheFirstInventoryWritesNoEvent()

	/**
	 * An app keeps its first-seen time; its updated time moves only with its version.
	 *
	 * @return void
	 */
	public function testStampAppsKeepsFirstSeenAndMovesUpdated(): void {
		$before = [['appId' => 'filinq', 'installedVersion' => '1.8.1', 'firstSeenAt' => '2026-01-01T00:00:00+00:00', 'updatedAt' => '2026-02-01T00:00:00+00:00'], ['appId' => 'dossiq', 'installedVersion' => '2.4.1', 'firstSeenAt' => '2026-01-01T00:00:00+00:00', 'updatedAt' => '2026-01-01T00:00:00+00:00']];
		$after  = [['appId' => 'filinq', 'installedVersion' => '1.8.2'], ['appId' => 'dossiq', 'installedVersion' => '2.4.1'], ['appId' => 'pipelinq', 'installedVersion' => '1.5.2']];

		$stamped = InventoryDiff::appsById(apps: InventoryDiff::stampApps(before: $before, after: $after, now: '2026-12-05T09:00:00+00:00'));

		$this->assertSame('2026-01-01T00:00:00+00:00', $stamped['filinq']['firstSeenAt']);
		$this->assertSame('2026-12-05T09:00:00+00:00', $stamped['filinq']['updatedAt']);
		$this->assertSame('2026-01-01T00:00:00+00:00', $stamped['dossiq']['updatedAt']);
		$this->assertSame('2026-12-05T09:00:00+00:00', $stamped['pipelinq']['firstSeenAt']);
	}//end testStampAppsKeepsFirstSeenAndMovesUpdated()
}//end class
