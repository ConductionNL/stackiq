<?php

/**
 * Tests for OrganisationProfilePlan.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Organisation
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Organisation;

use OCA\Stackiq\Service\Organisation\OrganisationProfilePlan;
use PHPUnit\Framework\TestCase;

/**
 * The profile writes that carry the catalogue's own facts.
 *
 * @covers \OCA\Stackiq\Service\Organisation\OrganisationProfilePlan
 */
class OrganisationProfilePlanTest extends TestCase {

	/**
	 * A local organisation without a profile gets a new one with its own facts, and no identity.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-an-organisation-without-a-profile-gets-one
	 */
	public function testAnOrganisationWithoutAProfileGetsOne(): void {
		$writes = (new OrganisationProfilePlan())->plan(
			organisations: [[
				'@self' => ['id' => 'org-1'],
				'name' => 'Gemeente Duin',
				'type' => 'Municipality',
				'oin' => '00000001234567890000',
				'status' => 'Active',
				'contactsUid' => 'uid-1',
				'deelnames' => ['org-2'],
				'publicationDate' => '2026-01-01T00:00:00+00:00',
				'website' => '',
				'participants' => [],
			]],
			profiles: []
		);

		self::assertSame(
			expected: [[
				'organization' => 'org-1',
				'profile' => null,
				'data' => [
					'organization' => 'org-1',
					'contactsUid' => 'uid-1',
					'deelnames' => ['org-2'],
					'status' => 'Active',
					'publicationDate' => '2026-01-01T00:00:00+00:00',
				],
			]],
			actual: $writes
		);
	}//end testAnOrganisationWithoutAProfileGetsOne()

	/**
	 * A profile keeps the values it holds; only the empty ones are filled.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-profile-value-is-never-overwritten
	 */
	public function testAProfileValueIsNeverOverwritten(): void {
		$writes = (new OrganisationProfilePlan())->plan(
			organisations: [['id' => 'org-1', 'status' => 'Inactive', 'registeredBy' => 'Supplier', 'legacyId' => '42']],
			profiles: [['@self' => ['id' => 'prof-1'], 'organization' => 'org-1', 'status' => 'Active', 'registeredBy' => '']]
		);

		self::assertSame(
			expected: [['organization' => 'org-1', 'profile' => 'prof-1', 'data' => ['registeredBy' => 'Supplier', 'legacyId' => '42']]],
			actual: $writes
		);
	}//end testAProfileValueIsNeverOverwritten()

	/**
	 * A complete profile needs no write, so a second run writes nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-second-run-writes-nothing
	 */
	public function testASecondRunWritesNothing(): void {
		$plan          = new OrganisationProfilePlan();
		$organisations = [['id' => 'org-1', 'status' => 'Active', 'contactsUid' => 'uid-1'], ['id' => 'org-2', 'status' => 'Draft']];

		$profiles = [];
		foreach ($plan->plan(organisations: $organisations, profiles: []) as $index => $write) {
			$profiles[] = ['id' => 'prof-' . $index] + $write['data'];
		}

		self::assertCount(expectedCount: 2, haystack: $profiles);
		self::assertSame(expected: [], actual: $plan->plan(organisations: $organisations, profiles: $profiles));
	}//end testASecondRunWritesNothing()

	/**
	 * Organisations without an id are skipped, and the first profile per organisation counts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function testRowsWithoutAnIdAreSkippedAndTheFirstProfileCounts(): void {
		$writes = (new OrganisationProfilePlan())->plan(
			organisations: [
				['status' => 'Active'],
				['@self' => ['id' => ''], 'status' => 'Active'],
				['id' => 'org-1', 'status' => 'Active', 'website' => 'https://duin.example'],
			],
			profiles: [
				['id' => 'prof-a', 'organization' => 'org-1', 'status' => 'Active'],
				['id' => 'prof-b', 'organization' => 'org-1', 'status' => 'Active', 'website' => 'https://other.example'],
				['id' => 'prof-c', 'organization' => ''],
			]
		);

		self::assertSame(expected: [['organization' => 'org-1', 'profile' => 'prof-a', 'data' => ['website' => 'https://duin.example']]], actual: $writes);
	}//end testRowsWithoutAnIdAreSkippedAndTheFirstProfileCounts()

	/**
	 * The own properties are exactly the profile schema's, besides its organization reference.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-sit-on-a-profile-of-the-shared-organisation-req-sso-102
	 */
	public function testTheOwnPropertiesAreTheProfileSchemas(): void {
		$path     = __DIR__ . '/../../../../lib/Settings/register.d/stackiq-uses-the-shared-organisation.json';
		$fragment = json_decode((string)file_get_contents($path), true);
		$profile  = array_keys($fragment['components']['schemas']['catalogOrganization']['properties']);

		self::assertSame(expected: array_values(array_diff($profile, ['organization'])), actual: OrganisationProfilePlan::OWN_PROPERTIES);
	}//end testTheOwnPropertiesAreTheProfileSchemas()
}//end class
