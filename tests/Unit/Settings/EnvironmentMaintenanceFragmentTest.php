<?php

/**
 * The maintenance window on one client environment, as the app imports the merged register.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md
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
 * Asserts the new fields, the optional product and the public read limited to product windows.
 */
class EnvironmentMaintenanceFragmentTest extends TestCase {

	/**
	 * REQ-MSR-005, 005-b and 006: the window holds release, changes, downtime, runbook, test date and agreement.
	 *
	 * @return void
	 */
	public function testAnEnvironmentWindowHoldsItsPlan(): void {
		$props = MergedRegister::schemas()['maintenanceWindow']['properties'];
		foreach (['environment', 'client', 'release', 'changes', 'downtimeMinutes', 'runbookUrl', 'testedOnTestEnvironmentAt', 'agreement', 'agreedBy', 'agreedAt', 'ticket'] as $field) {
			$this->assertArrayHasKey($field, $props, $field);
		}

		$this->assertSame(['target', 'fromVersion', 'toVersion'], array_keys($props['changes']['items']['properties']));
		$this->assertSame(['not-asked', 'awaiting', 'agreed', 'move-requested'], $props['agreement']['enum']);
		$this->assertSame('date', $props['testedOnTestEnvironmentAt']['format']);
	}//end testAnEnvironmentWindowHoldsItsPlan()

	/**
	 * REQ-MSR-005: the product is required only when the window names no environment.
	 *
	 * @return void
	 */
	public function testTheProductIsRequiredOnlyWithoutAnEnvironment(): void {
		$schema = MergedRegister::schemas()['maintenanceWindow'];
		$this->assertNotContains('module', $schema['required']);
		$this->assertSame(['field' => 'environment', 'op' => 'empty'], $schema['properties']['module']['x-openregister-required-when']);
		$this->assertTrue(version_compare($schema['version'], '0.1.1', '>'), 'maintenanceWindow is ' . $schema['version']);
	}//end testTheProductIsRequiredOnlyWithoutAnEnvironment()

	/**
	 * A window on a client environment is not public; a product window stays public.
	 *
	 * @return void
	 */
	public function testOnlyProductWindowsArePublic(): void {
		$read = MergedRegister::schemas()['maintenanceWindow']['authorization']['read'];
		foreach ($read as $entry) {
			if (($entry['group'] ?? $entry) === 'public') {
				$this->assertSame(['environment' => ['$exists' => false]], $entry['match']);
			}
		}

		$this->assertCount(1, $read);
	}//end testOnlyProductWindowsArePublic()
}//end class
