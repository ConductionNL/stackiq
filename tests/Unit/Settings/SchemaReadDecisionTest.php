<?php

/**
 * Who reads a usage, connection or organisation record, decided by evaluating the shipped read rules.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/vendor-visibility-rbac/spec.md#requirement-gebruik-koppeling-and-organisatie-schema-level-rbac-reads-must-deny-cross-organisation-access-for-gebruik-beheerder-req-008
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Evaluates `authorization.read` the way the object store does: a rule admits a caller of its group when
 * every field it matches on holds the expected value, with `$organisation` the caller's active organisation
 * and `$now` the time of the read. Every caller also reads as the `public` group.
 */
class SchemaReadDecisionTest extends TestCase {

	private const A = 'org-a';

	private const B = 'org-b';

	/**
	 * The merged register's read rule of a schema.
	 *
	 * @param string $schema The schema key.
	 *
	 * @return array<int, mixed>
	 */
	private function readRule(string $schema): array {
		$path   = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$config = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $config['components']['schemas'][$schema]['authorization']['read'];
	}//end readRule()

	/**
	 * Whether one match field holds for an object.
	 *
	 * @param mixed $expected     The rule's expected value.
	 * @param mixed $actual       The object's value.
	 * @param string $organisation The caller's active organisation.
	 *
	 * @return bool Whether the field matches.
	 */
	private function fieldMatches(mixed $expected, mixed $actual, string $organisation): bool {
		if (is_array($expected) === true) {
			// The only operator the shipped rules use: a date that is not after now.
			return $actual !== null && strtotime((string) $actual) <= time();
		}

		if ($expected === '$organisation') {
			$expected = $organisation;
		}

		return $actual === $expected;
	}//end fieldMatches()

	/**
	 * Whether a gebruik-beheerder of an organisation reads an object of a schema.
	 *
	 * @param string               $schema       The schema key.
	 * @param string               $organisation The caller's active organisation.
	 * @param array<string, mixed> $object       The object's fields, `_organisation` being its owner.
	 *
	 * @return bool Whether the read is admitted.
	 */
	private function reads(string $schema, string $organisation, array $object): bool {
		foreach ($this->readRule(schema: $schema) as $rule) {
			if (is_array($rule) === false || in_array(needle: $rule['group'], haystack: ['gebruik-beheerder', 'public'], strict: true) === false) {
				continue;
			}

			$matches = true;
			foreach ($rule['match'] ?? [] as $field => $expected) {
				if ($this->fieldMatches(expected: $expected, actual: ($object[$field] ?? null), organisation: $organisation) === false) {
					$matches = false;
				}
			}

			if ($matches === true) {
				return true;
			}
		}

		return false;
	}//end reads()

	/**
	 * A koppeling of organisation B is not read by a gebruik-beheerder of A, and one of A is.
	 *
	 * @return void
	 */
	public function testAConnectionOfAnotherOrganisationIsDenied(): void {
		$connection = ['_organisation' => self::B, 'status' => 'Active'];

		$this->assertFalse(condition: $this->reads(schema: 'connection', organisation: self::A, object: $connection));
		$this->assertTrue(condition: $this->reads(schema: 'connection', organisation: self::B, object: $connection));
	}//end testAConnectionOfAnotherOrganisationIsDenied()

	/**
	 * A non-public organisation record of B is not read by a gebruik-beheerder of A.
	 *
	 * @return void
	 */
	public function testANonPublicOrganisationOfAnotherOrganisationIsDenied(): void {
		$organisation = ['_organisation' => self::B, 'status' => 'Inactive', 'type' => 'Municipality', 'registeredBy' => 'Municipality'];

		$this->assertFalse(condition: $this->reads(schema: 'organization', organisation: self::A, object: $organisation));
		$this->assertTrue(condition: $this->reads(schema: 'organization', organisation: self::B, object: $organisation));
	}//end testANonPublicOrganisationOfAnotherOrganisationIsDenied()

	/**
	 * A usage owned by B whose consumer is B is not read by a gebruik-beheerder of A.
	 *
	 * @return void
	 */
	public function testAUsageOfAnotherOrganisationIsDenied(): void {
		$usage = ['_organisation' => self::B, 'consumer' => self::B];

		$this->assertFalse(condition: $this->reads(schema: 'usage', organisation: self::A, object: $usage));
	}//end testAUsageOfAnotherOrganisationIsDenied()

	/**
	 * A gebruik-beheerder reads the connection, organisation and usage records their own organisation owns.
	 *
	 * @return void
	 */
	public function testTheOwnOrganisationsRecordsAreRead(): void {
		$own = ['_organisation' => self::A, 'consumer' => self::B, 'status' => 'Inactive'];

		foreach (['connection', 'organization', 'usage'] as $schema) {
			$this->assertTrue(condition: $this->reads(schema: $schema, organisation: self::A, object: $own), message: $schema);
		}
	}//end testTheOwnOrganisationsRecordsAreRead()

	/**
	 * A usage owned by B whose consumer is A is read by a gebruik-beheerder of A.
	 *
	 * @return void
	 */
	public function testAUsageWhereTheOrganisationIsTheConsumerIsRead(): void {
		$usage = ['_organisation' => self::B, 'consumer' => self::A];

		$this->assertTrue(condition: $this->reads(schema: 'usage', organisation: self::A, object: $usage));
	}//end testAUsageWhereTheOrganisationIsTheConsumerIsRead()
}//end class
