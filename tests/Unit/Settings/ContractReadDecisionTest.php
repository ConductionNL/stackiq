<?php

/**
 * Who reads a contract, decided by evaluating the shipped read rule for a caller.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/vendor-visibility-rbac/spec.md#requirement-contracts-must-be-readable-only-by-the-owning-organisation-and-admins-req-006
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Evaluates the catalogContract read rule the way the object store does: a rule admits a caller of its
 * group, and a match on the owning organisation admits only that organisation, unless the rule crosses
 * organisations. The instance admin group is a super user group (SettingsService::setSuperUserGroups).
 */
class ContractReadDecisionTest extends TestCase {

	private const OWNER = 'org-a';

	private const OTHER = 'org-b';

	/**
	 * The shipped read rule of the contract schema.
	 *
	 * @return array<int, mixed>
	 */
	private function readRule(): array {
		$path   = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$config = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $config['components']['schemas']['catalogContract']['authorization']['read'];
	}//end readRule()

	/**
	 * Whether a caller of these groups, acting for an organisation, reads a contract of the given owner.
	 *
	 * @param array<int, string> $groups       The caller's groups.
	 * @param string             $organisation The caller's active organisation.
	 * @param string             $owner        The organisation that owns the contract.
	 *
	 * @return bool Whether the read is admitted.
	 */
	private function reads(array $groups, string $organisation, string $owner): bool {
		if (in_array(needle: 'admin', haystack: $groups, strict: true) === true) {
			return true;
		}

		foreach ($this->readRule() as $rule) {
			$group = $rule;
			if (is_array($rule) === true) {
				$group = ($rule['group'] ?? null);
			}

			if (in_array(needle: $group, haystack: $groups, strict: true) === false) {
				continue;
			}

			if (is_array($rule) === false || ($rule['crossOrganisation'] ?? false) === true) {
				return true;
			}

			if (($rule['match']['_organisation'] ?? null) === '$organisation' && $organisation === $owner) {
				return true;
			}
		}

		return false;
	}//end reads()

	/**
	 * A vendor user of another organisation reads nothing of a municipality's contract.
	 *
	 * @return void
	 */
	public function testAVendorCannotReadAnotherOrganisationsContract(): void {
		$this->assertFalse(condition: $this->reads(groups: ['aanbod-beheerder'], organisation: 'vendor-v', owner: self::OWNER));
		$this->assertTrue(condition: $this->reads(groups: ['aanbod-beheerder'], organisation: self::OWNER, owner: self::OWNER));
	}//end testAVendorCannotReadAnotherOrganisationsContract()

	/**
	 * The owning organisation and an instance admin read the contract.
	 *
	 * @return void
	 */
	public function testTheOwningOrganisationAndAdminsReadTheContract(): void {
		$this->assertTrue(condition: $this->reads(groups: ['gebruik-beheerder'], organisation: self::OWNER, owner: self::OWNER));
		$this->assertTrue(condition: $this->reads(groups: ['admin'], organisation: self::OTHER, owner: self::OWNER));
	}//end testTheOwningOrganisationAndAdminsReadTheContract()

	/**
	 * A civil servant of another organisation does not read the contract, and one of the owner does.
	 *
	 * @return void
	 */
	public function testACivilServantReadsOnlyTheirOwnOrganisationsContract(): void {
		$this->assertFalse(condition: $this->reads(groups: ['ambtenaar'], organisation: self::OTHER, owner: self::OWNER));
		$this->assertTrue(condition: $this->reads(groups: ['ambtenaar'], organisation: self::OWNER, owner: self::OWNER));
	}//end testACivilServantReadsOnlyTheirOwnOrganisationsContract()

	/**
	 * A municipality side role of another organisation does not read the contract.
	 *
	 * @return void
	 */
	public function testAMunicipalitySideRoleCannotReadAnotherOrganisationsContract(): void {
		$roles = ['gebruik-beheerder', 'functioneel-beheerder', 'gebruik-raadpleger', 'vng-raadpleger', 'software-catalog-users', 'organisatie-beheerder'];
		foreach ($roles as $role) {
			$this->assertFalse(condition: $this->reads(groups: [$role], organisation: self::OTHER, owner: self::OWNER), message: $role);
		}

		$this->assertFalse(condition: $this->reads(groups: [], organisation: self::OWNER, owner: self::OWNER), message: 'no group');
		$this->assertFalse(condition: $this->reads(groups: ['public'], organisation: self::OWNER, owner: self::OWNER), message: 'public');
	}//end testAMunicipalitySideRoleCannotReadAnotherOrganisationsContract()

	/**
	 * The catalogue admins read every organisation's contract.
	 *
	 * @return void
	 */
	public function testTheCatalogueAdminsReadAnyContract(): void {
		$this->assertTrue(condition: $this->reads(groups: ['software-catalog-admins'], organisation: self::OTHER, owner: self::OWNER));
		$this->assertTrue(condition: $this->reads(groups: ['software-catalog-admins'], organisation: 'org-c', owner: self::OWNER));
	}//end testTheCatalogueAdminsReadAnyContract()
}//end class
