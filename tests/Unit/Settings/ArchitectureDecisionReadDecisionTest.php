<?php

/**
 * The read rules of architectureDecision, evaluated for a caller: a user of
 * another municipality reads no decision of municipality A, whatever group
 * they are in; a user of A reads A's decisions.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/architecture-decision-register/spec.md#requirement-req-adreg-001-an-information-manager-shall-record-an-architecture-decision-with-its-context-options-and-consequences
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Evaluates the shipped read rules the way OpenRegister applies them.
 */
class ArchitectureDecisionReadDecisionTest extends TestCase {

	private const MUNICIPALITY_A = 'org-gemeente-a';

	private const MUNICIPALITY_B = 'org-gemeente-b';

	/**
	 * The read rules of architectureDecision as shipped.
	 *
	 * @return array<int, mixed>
	 */
	private function readRules(): array {
		$path   = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$config = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $config['components']['schemas']['architectureDecision']['authorization']['read'];
	}//end readRules()

	/**
	 * The groups the read rules name.
	 *
	 * @return list<string>
	 */
	private function ruleGroups(): array {
		$groups = [];
		foreach ($this->readRules() as $rule) {
			$groups[] = (string) (is_array($rule) === true ? ($rule['group'] ?? '') : $rule);
		}

		return $groups;
	}//end ruleGroups()

	/**
	 * Whether a caller in $groups, active in $organisation, reads a decision of $owner.
	 *
	 * @param list<string> $groups       The caller's groups.
	 * @param string       $organisation The caller's active organisation.
	 * @param string       $owner        The organisation that recorded the decision.
	 *
	 * @return bool
	 */
	private function reads(array $groups, string $organisation, string $owner): bool {
		foreach ($this->readRules() as $rule) {
			$group = $rule;
			if (is_array($rule) === true) {
				$group = ($rule['group'] ?? null);
			}

			if (in_array(needle: $group, haystack: $groups, strict: true) === false) {
				continue;
			}

			if (is_array($rule) === false || ($rule['crossOrganisation'] ?? false) === true || isset($rule['match']) === false) {
				return true;
			}

			if (($rule['match']['_organisation'] ?? null) === '$organisation' && $organisation === $owner) {
				return true;
			}
		}

		return false;
	}//end reads()

	/**
	 * A user of municipality B, in any group a read rule names, does not read A's decision.
	 *
	 * @return void
	 */
	public function testAnotherMunicipalityDoesNotSeeTheDecision(): void {
		$this->assertNotSame(expected: [], actual: $this->ruleGroups());
		foreach ($this->ruleGroups() as $group) {
			$this->assertFalse(
				condition: $this->reads(groups: [$group], organisation: self::MUNICIPALITY_B, owner: self::MUNICIPALITY_A),
				message: $group
			);
		}

		$this->assertFalse(
			condition: $this->reads(groups: $this->ruleGroups(), organisation: self::MUNICIPALITY_B, owner: self::MUNICIPALITY_A),
			message: 'every group at once'
		);
	}//end testAnotherMunicipalityDoesNotSeeTheDecision()

	/**
	 * A user of municipality A, in any group a read rule names, reads A's decision.
	 *
	 * @return void
	 */
	public function testTheOwningMunicipalityReadsItsDecision(): void {
		foreach ($this->ruleGroups() as $group) {
			$this->assertTrue(
				condition: $this->reads(groups: [$group], organisation: self::MUNICIPALITY_A, owner: self::MUNICIPALITY_A),
				message: $group
			);
		}
	}//end testTheOwningMunicipalityReadsItsDecision()
}//end class
