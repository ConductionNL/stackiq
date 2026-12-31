<?php

/**
 * An outside client reads the applications the module schema lets it read (REQ-PLAT-002).
 *
 * The objects API and the Applications page both go through OpenRegister, which applies the
 * module schema's read rules, so a client sees exactly the applications those rules give it.
 * This reads the shipped register.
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
class ModuleReadAuthorizationTest extends TestCase {

	private const REGISTER = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';

	/**
	 * The module schema's read rules.
	 *
	 * @return list<mixed>
	 */
	private function moduleReadRules(): array {
		$json     = (string) file_get_contents(filename: self::REGISTER);
		$register = json_decode(json: $json, associative: true, depth: 512, flags: JSON_THROW_ON_ERROR);
		$rules    = $register['components']['schemas']['module']['authorization']['read'] ?? null;
		$this->assertIsArray(actual: $rules);

		return $rules;
	}

	/**
	 * The rule entry for a group, as the bare group name or as a conditional object.
	 *
	 * @param list<mixed> $rules The read rules
	 * @param string      $group The group to look up
	 *
	 * @return mixed The entry, or null when the group is not listed
	 */
	private function ruleFor(array $rules, string $group): mixed {
		foreach ($rules as $rule) {
			if ($rule === $group || (is_array(value: $rule) === true && ($rule['group'] ?? null) === $group)) {
				return $rule;
			}
		}

		return null;
	}

	/**
	 * A catalogue manager reads every application without a condition.
	 *
	 * @return void
	 */
	public function testTheManagerGroupReadsEveryApplication(): void {
		$this->assertSame('gebruik-beheerder', $this->ruleFor(rules: $this->moduleReadRules(), group: 'gebruik-beheerder'));
	}

	/**
	 * An outside client reads only applications that are published, across organisations.
	 *
	 * @return void
	 */
	public function testAnOutsideClientReadsOnlyPublishedApplications(): void {
		$rule = $this->ruleFor(rules: $this->moduleReadRules(), group: 'public');

		$this->assertIsArray(actual: $rule);
		$this->assertSame(['publicationDate' => ['$lte' => '$now']], $rule['match']);
		$this->assertTrue($rule['crossOrganisation']);
	}

	/**
	 * A supplier reads its own organisation's applications, not another supplier's.
	 *
	 * @return void
	 */
	public function testASupplierReadsOnlyItsOwnOrganisation(): void {
		$rule = $this->ruleFor(rules: $this->moduleReadRules(), group: 'aanbod-beheerder');

		$this->assertIsArray(actual: $rule);
		$this->assertSame(['_organisation' => '$organisation'], $rule['match']);
		$this->assertArrayNotHasKey('crossOrganisation', $rule);
	}

	/**
	 * No read rule opens unpublished applications to an open group.
	 *
	 * @return void
	 */
	public function testNoOpenGroupReadsWithoutACondition(): void {
		foreach ($this->moduleReadRules() as $rule) {
			foreach (['public', 'authenticated', 'everyone', 'guest'] as $open) {
				$this->assertNotSame($open, $rule, 'an open group is listed without a match condition');
			}
		}
	}
}
