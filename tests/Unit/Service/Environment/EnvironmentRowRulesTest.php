<?php

/**
 * What the guard does to environment writes and their rows.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-006-a-self-hosted-environment-has-no-health-or-back-up-rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\EnvironmentRowRules;
use PHPUnit\Framework\TestCase;

/**
 * REQ-EHB-006, REQ-ESF-002 and the client stamp of design D4.
 */
class EnvironmentRowRulesTest extends TestCase {

	/**
	 * A row gets its client from the environment, whatever the request said.
	 *
	 * @return void
	 */
	public function testTheClientComesFromTheEnvironment(): void {
		$result = EnvironmentRowRules::childPatch(
			schema: 'environmentEvent',
			row: ['client' => 'forged'],
			environment: ['kind' => 'instance', 'status' => 'active', 'client' => 'zuiddrecht']
		);

		$this->assertNull($result['refusal']);
		$this->assertSame(['client' => 'zuiddrecht'], $result['patch']);
	}//end testTheClientComesFromTheEnvironment()

	/**
	 * Rows of a planned or retired environment carry no client, so no portal reads them.
	 *
	 * @return void
	 */
	public function testAPlannedEnvironmentGivesNoClient(): void {
		$result = EnvironmentRowRules::childPatch(schema: 'environmentCheck', row: [], environment: ['kind' => 'platform', 'status' => 'planned', 'client' => null]);
		$this->assertSame([], $result['patch']);

		$result = EnvironmentRowRules::childPatch(schema: 'environmentCheck', row: ['client' => 'x'], environment: ['kind' => 'platform', 'status' => 'retired', 'client' => 'x']);
		$this->assertSame(['client' => null], $result['patch']);
	}//end testAPlannedEnvironmentGivesNoClient()

	/**
	 * Scenario "A back-up run for a self-hosted environment is refused"; an event is not.
	 *
	 * @return void
	 */
	public function testABackupRunForASelfHostedEnvironmentIsRefused(): void {
		$veldhuis = ['kind' => 'self-hosted', 'status' => 'active', 'client' => 'veldhuis'];
		foreach (['backupRun', 'environmentCheck', 'availabilityDay'] as $schema) {
			$this->assertNotNull(EnvironmentRowRules::childPatch(schema: $schema, row: [], environment: $veldhuis)['refusal'], $schema);
		}

		$this->assertNull(EnvironmentRowRules::childPatch(schema: 'environmentEvent', row: [], environment: $veldhuis)['refusal']);
	}//end testABackupRunForASelfHostedEnvironmentIsRefused()

	/**
	 * A row naming no environment is refused; a product window needs none.
	 *
	 * @return void
	 */
	public function testARowWithoutAnEnvironment(): void {
		$this->assertNotNull(EnvironmentRowRules::childPatch(schema: 'environmentEvent', row: [], environment: null)['refusal']);
		$this->assertSame(['refusal' => null, 'patch' => []], EnvironmentRowRules::childPatch(schema: 'maintenanceWindow', row: [], environment: null));
	}//end testARowWithoutAnEnvironment()

	/**
	 * Scenario "A new platform tenant is not shown to anyone": a feed creates it planned and without a client.
	 *
	 * @return void
	 */
	public function testANewFeedEnvironmentIsPlannedWithoutAClient(): void {
		$patch = EnvironmentRowRules::feedPatch(stored: null, written: ['host' => 'nieuw.commonground.nu', 'status' => 'active', 'client' => 'forged', 'reportSource' => 'platform', 'lastReportedAt' => '2026-12-12T09:00:00+01:00']);
		$this->assertSame(['status' => 'planned', 'client' => null, 'clientName' => null], $patch);
	}//end testANewFeedEnvironmentIsPlannedWithoutAClient()

	/**
	 * A feed update keeps what staff own; a staff edit is left alone.
	 *
	 * @return void
	 */
	public function testAFeedNeverWritesWhatStaffOwn(): void {
		$stored = ['client' => 'zuiddrecht', 'status' => 'active', 'hostingParty' => 'Procolix, Ede', 'lastReportedAt' => '2026-12-12T08:00:00+01:00', 'reportSource' => 'instance'];
		$feed   = ['client' => null, 'status' => 'planned', 'hostingParty' => 'Other', 'lastReportedAt' => '2026-12-12T09:00:00+01:00', 'reportSource' => 'instance'];
		$this->assertSame(['client' => 'zuiddrecht', 'status' => 'active', 'hostingParty' => 'Procolix, Ede'], EnvironmentRowRules::feedPatch(stored: $stored, written: $feed));

		$staff = array_merge($stored, ['hostingParty' => 'Other']);
		$this->assertSame([], EnvironmentRowRules::feedPatch(stored: $stored, written: $staff));
	}//end testAFeedNeverWritesWhatStaffOwn()

	/**
	 * A check remembers when it started failing and forgets on a pass.
	 *
	 * @return void
	 */
	public function testFailingSince(): void {
		$first = EnvironmentRowRules::checkPatch(stored: ['state' => 'ok'], written: ['state' => 'failed', 'checkedAt' => '2026-11-26T14:10:00+01:00']);
		$this->assertSame(['failingSince' => '2026-11-26T14:10:00+01:00'], $first);

		$second = EnvironmentRowRules::checkPatch(stored: ['state' => 'failed', 'failingSince' => '2026-11-26T14:10:00+01:00'], written: ['state' => 'failed', 'checkedAt' => '2026-11-26T14:15:00+01:00']);
		$this->assertSame(['failingSince' => '2026-11-26T14:10:00+01:00'], $second);

		$pass = EnvironmentRowRules::checkPatch(stored: ['state' => 'failed', 'failingSince' => '2026-11-26T14:10:00+01:00'], written: ['state' => 'ok', 'failingSince' => '2026-11-26T14:10:00+01:00']);
		$this->assertSame(['failingSince' => null], $pass);
	}//end testFailingSince()
}//end class
