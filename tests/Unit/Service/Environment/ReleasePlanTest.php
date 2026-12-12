<?php

/**
 * The release plan is a count over windows.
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

use OCA\Stackiq\Service\Environment\ReleasePlan;
use PHPUnit\Framework\TestCase;

/**
 * REQ-MSR-007.
 */
class ReleasePlanTest extends TestCase {

	/**
	 * Scenario "Twelve of thirty-one planned", with a self-hosted and a retired environment that do not count.
	 *
	 * @return void
	 */
	public function testTwelveOfThirtyOnePlanned(): void {
		$environments = [];
		$windows      = [];
		for ($i = 1; $i <= 31; $i++) {
			$environments[] = ['id' => 'env-' . $i, 'status' => 'active', 'kind' => 'instance'];
			if ($i <= 12) {
				$windows[] = ['environment' => ['id' => 'env-' . $i], 'release' => '2026.12', 'status' => 'planned'];
			}
		}

		$environments[] = ['id' => 'veldhuis', 'status' => 'active', 'kind' => 'self-hosted'];
		$environments[] = ['id' => 'gone', 'status' => 'retired', 'kind' => 'instance'];
		$windows[]      = ['environment' => 'veldhuis', 'release' => '2026.12', 'status' => 'planned'];
		$windows[]      = ['environment' => 'env-13', 'release' => '2026.12', 'status' => 'cancelled'];
		$windows[]      = ['environment' => 'env-1', 'release' => '2026.12', 'status' => 'completed'];

		$this->assertSame(['release' => '2026.12', 'planned' => 12, 'total' => 31], ReleasePlan::count(environments: $environments, windows: $windows, release: '2026.12'));
		$this->assertSame([['release' => '2026.12', 'planned' => 12, 'total' => 31]], ReleasePlan::open(environments: $environments, windows: $windows));
	}//end testTwelveOfThirtyOnePlanned()
}//end class
