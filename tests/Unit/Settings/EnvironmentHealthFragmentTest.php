<?php

/**
 * The health, availability and back-up schemas, as the app imports the merged register.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Tests\Unit\Support\MergedRegister;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/MergedRegister.php';

/**
 * Asserts the three row schemas, the client stamp on each and the back-up policy on the environment.
 */
class EnvironmentHealthFragmentTest extends TestCase {

	/**
	 * REQ-EHB-001: one check per environment and service with state, text, latency and time.
	 *
	 * @return void
	 */
	public function testACheckHasItsServiceStateAndTime(): void {
		$props = MergedRegister::schemas()['environmentCheck']['properties'];
		$this->assertSame(['workplace', 'sign-in', 'mail', 'backup', 'test-environment', 'certificate'], $props['service']['enum']);
		$this->assertSame(['ok', 'warning', 'failed', 'unknown'], $props['state']['enum']);
		foreach (['text', 'latencyMs', 'checkedAt', 'expectedIntervalMinutes'] as $field) {
			$this->assertArrayHasKey($field, $props, $field);
		}
	}//end testACheckHasItsServiceStateAndTime()

	/**
	 * REQ-EHB-003: a day holds its percentage, its minutes down and its incidents.
	 *
	 * @return void
	 */
	public function testADayHoldsItsAvailability(): void {
		$props = MergedRegister::schemas()['availabilityDay']['properties'];
		$this->assertSame('number', $props['uptimePercent']['type']);
		$this->assertSame('date', $props['date']['format']);
		$this->assertSame(['startedAt', 'minutes', 'text', 'withinAgreement'], array_keys($props['incidents']['items']['properties']));
		$this->assertSame(['probe', 'platform'], $props['basis']['enum']);
	}//end testADayHoldsItsAvailability()

	/**
	 * REQ-EHB-005 and 005-b: the policy on the environment, the runs as rows.
	 *
	 * @return void
	 */
	public function testThePolicyIsOnTheEnvironmentAndRunsAreRows(): void {
		$schemas = MergedRegister::schemas();
		foreach (['backupSchedule', 'backupRetention', 'backupLocation', 'backupEncrypted', 'restoreTargetHours'] as $field) {
			$this->assertArrayHasKey($field, $schemas['environment']['properties'], $field);
		}

		$run = $schemas['backupRun']['properties'];
		$this->assertSame(['daily', 'database', 'offsite-copy', 'restore-test'], $run['kind']['enum']);
		$this->assertSame(['succeeded', 'failed', 'running'], $run['result']['enum']);
	}//end testThePolicyIsOnTheEnvironmentAndRunsAreRows()

	/**
	 * Every row carries the client stamped from its environment, and is closed to anyone but staff.
	 *
	 * @return void
	 */
	public function testEveryRowCarriesTheClientAndIsClosed(): void {
		$register = MergedRegister::register()['components']['registers']['stackiq']['schemas'];
		foreach (['environmentCheck', 'availabilityDay', 'backupRun'] as $slug) {
			$schema = MergedRegister::schemas()[$slug];
			$this->assertContains($slug, $register);
			$this->assertContains('environment', $schema['required'], $slug);
			$this->assertTrue($schema['properties']['client']['hideOnForm'], $slug);
			$this->assertSame(['admin'], $schema['authorization']['update'], $slug);
		}
	}//end testEveryRowCarriesTheClientAndIsClosed()
}//end class
