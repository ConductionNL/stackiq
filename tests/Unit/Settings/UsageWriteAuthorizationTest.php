<?php

/**
 * A write to the usage schema needs one of the groups the schema names (REQ-PLAT-002).
 *
 * OpenRegister's objects API applies the schema's authorization rules, so a user in no
 * listed group is refused and no usage is stored. This reads the shipped register.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/platform-properties/spec.md#requirement-catalogue-data-is-read-and-written-through-a-rest-api-req-plat-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Reads the shipped register file, so it needs no Nextcloud.
 *
 * @coversNothing
 */
class UsageWriteAuthorizationTest extends TestCase {

	private const REGISTER = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';

	/**
	 * The usage schema's authorization block.
	 *
	 * @return array<string, mixed>
	 */
	private function usageAuthorization(): array {
		$json     = (string) file_get_contents(filename: self::REGISTER);
		$register = json_decode(json: $json, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		$rules    = $register['components']['schemas']['usage']['authorization'] ?? null;
		$this->assertIsArray(actual: $rules);

		return $rules;
	}

	/**
	 * Whether a user in the given groups may do the action, as the rule list decides it.
	 *
	 * @param array<string, mixed> $rules  The schema's authorization block
	 * @param string               $action        create, update or delete
	 * @param list<string>         $groups        The user's groups
	 *
	 * @return bool True when one of the user's groups is listed for the action
	 */
	private function mayDo(array $rules, string $action, array $groups): bool {
		foreach ($groups as $group) {
			if (in_array(needle: $group, haystack: (array) ($rules[$action] ?? []), strict: true) === true) {
				return true;
			}
		}

		return false;
	}

	/**
	 * A user in no listed group cannot create, update or delete a usage.
	 *
	 * @return void
	 */
	public function testAUserWithoutAWriteGroupIsRefused(): void {
		$rules = $this->usageAuthorization();

		foreach (['create', 'update', 'delete'] as $action) {
			$allowed = $this->mayDo(rules: $rules, action: $action, groups: ['everyone']);
			$this->assertFalse(condition: $allowed, message: $action . ' must refuse a user in no listed group');
			$allowed = $this->mayDo(rules: $rules, action: $action, groups: []);
			$this->assertFalse(condition: $allowed, message: $action . ' must refuse a user in no group');
		}
	}

	/**
	 * A user in a listed group may write, so the refusal above is the rule and not a blanket block.
	 *
	 * @return void
	 */
	public function testAListedGroupMayWrite(): void {
		$rules = $this->usageAuthorization();

		foreach (['create', 'update', 'delete'] as $action) {
			$allowed = $this->mayDo(rules: $rules, action: $action, groups: ['gebruik-beheerder']);
			$this->assertTrue(condition: $allowed, message: $action . ' must allow gebruik-beheerder');
		}
	}

	/**
	 * No write list names an open group such as everyone or guests.
	 *
	 * @return void
	 */
	public function testNoWriteListNamesEveryone(): void {
		$rules = $this->usageAuthorization();

		foreach (['create', 'update', 'delete'] as $action) {
			$this->assertNotEmpty(actual: $rules[$action]);
			foreach (['public', 'authenticated', 'everyone', 'guest'] as $open) {
				$allowed = $this->mayDo(rules: $rules, action: $action, groups: [$open]);
				$this->assertFalse(condition: $allowed, message: $action . ' must not list ' . $open);
			}
		}
	}
}
