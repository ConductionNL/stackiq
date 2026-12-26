<?php

/**
 * Register shape for who may write a usage through the objects API.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * The usage schema names the groups that may create, update and delete, so OpenRegister refuses everyone else.
 *
 * Scenario "A write without rights is refused" of platform-properties.
 *
 * @coversNothing
 */
class UsageWriteAuthorizationShapeTest extends TestCase {

	/**
	 * Create, update and delete are closed lists of named groups, never open to every user.
	 *
	 * @return void
	 */
	public function testEveryWriteActionOfTheUsageSchemaIsRestrictedToNamedGroups(): void {
		$register      = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json'), true);
		$authorization = $register['components']['schemas']['usage']['authorization'];

		foreach (['create', 'update', 'delete'] as $action) {
			self::assertArrayHasKey($action, $authorization, $action);
			self::assertNotEmpty($authorization[$action], $action);
			foreach ($authorization[$action] as $group) {
				self::assertIsString($group, $action);
				self::assertNotContains($group, ['public', 'everyone', 'authenticated', '*', ''], $action);
			}
		}

	}//end testEveryWriteActionOfTheUsageSchemaIsRestrictedToNamedGroups()

	/**
	 * A user in none of the write groups, such as a plain signed-in user, is not on any write list.
	 *
	 * @return void
	 */
	public function testAUserWithoutAWriteGroupIsOnNoWriteList(): void {
		$register      = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json'), true);
		$authorization = $register['components']['schemas']['usage']['authorization'];
		$userGroups    = ['users'];

		foreach (['create', 'update', 'delete'] as $action) {
			self::assertSame([], array_values(array_intersect($authorization[$action], $userGroups)), $action);
		}

	}//end testAUserWithoutAWriteGroupIsOnNoWriteList()
}//end class
