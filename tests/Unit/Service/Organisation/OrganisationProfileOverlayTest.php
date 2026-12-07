<?php

/**
 * Tests for OrganisationProfileOverlay.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Organisation
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Organisation;

use OCA\Stackiq\Service\Organisation\OrganisationProfileOverlay;
use PHPUnit\Framework\TestCase;

/**
 * One organisation read across the shared organisation and its profile.
 *
 * @covers \OCA\Stackiq\Service\Organisation\OrganisationProfileOverlay
 * @uses \OCA\Stackiq\Service\Organisation\OrganisationProfilePlan
 */
class OrganisationProfileOverlayTest extends TestCase {

	/**
	 * The profile's catalogue facts are joined onto the shared organisation; identity stays.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-sees-the-identity-and-the-catalogue-facts-together
	 */
	public function testTheProfileFactsAreJoinedOntoTheOrganisation(): void {
		$joined = (new OrganisationProfileOverlay())->overlay(
			organisations: [['@self' => ['id' => 'org-1'], 'name' => 'Gemeente Duin', 'type' => 'Municipality']],
			profiles: [[
				'@self' => ['id' => 'profile-1'],
				'organization' => 'org-1',
				'status' => 'Active',
				'contactsUid' => 'uid-1',
				'name' => 'Stale copy',
			]]
		);

		self::assertSame(
			expected: [[
				'@self' => ['id' => 'org-1'],
				'name' => 'Gemeente Duin',
				'type' => 'Municipality',
				'contactsUid' => 'uid-1',
				'status' => 'Active',
			]],
			actual: $joined
		);
	}//end testTheProfileFactsAreJoinedOntoTheOrganisation()

	/**
	 * The profile wins for a catalogue fact the organisation record also carries.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-sees-the-identity-and-the-catalogue-facts-together
	 */
	public function testTheProfileIsAuthoritativeForTheCatalogueFacts(): void {
		$joined = (new OrganisationProfileOverlay())->overlay(
			organisations: [['id' => 'org-1', 'status' => 'Concept']],
			profiles: [['organization' => 'org-1', 'status' => 'Active']]
		);

		self::assertSame(expected: 'Active', actual: $joined[0]['status']);
	}//end testTheProfileIsAuthoritativeForTheCatalogueFacts()

	/**
	 * An organisation without a profile is returned unchanged, and the order is kept.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-an-organisation-without-a-profile-reads-as-it-is
	 */
	public function testAnOrganisationWithoutAProfileReadsAsItIs(): void {
		$organisations = [
			['@self' => ['id' => 'org-2'], 'name' => 'Waterschap Polder'],
			['name' => 'No id'],
			['@self' => ['id' => 'org-1'], 'name' => 'Gemeente Duin'],
		];

		$joined = (new OrganisationProfileOverlay())->overlay(
			organisations: $organisations,
			profiles: [
				['organization' => 'org-1', 'website' => 'https://duin.example'],
				['organization' => 'org-1', 'website' => 'https://second.example'],
				['organization' => '', 'website' => 'https://orphan.example'],
				['website' => 'https://no-reference.example'],
			]
		);

		self::assertSame(expected: $organisations[0], actual: $joined[0]);
		self::assertSame(expected: $organisations[1], actual: $joined[1]);
		self::assertSame(expected: 'https://duin.example', actual: $joined[2]['website']);
		self::assertCount(expectedCount: 3, haystack: $joined);
	}//end testAnOrganisationWithoutAProfileReadsAsItIs()

	/**
	 * A joined record splits into the identity half and the catalogue-facts half, without metadata.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-write-goes-to-where-each-property-lives
	 */
	public function testAJoinedRecordSplitsIntoItsTwoHalves(): void {
		$split = (new OrganisationProfileOverlay())->split(
			record: [
				'@self' => ['id' => 'org-1'],
				'name' => 'Gemeente Duin',
				'oin' => '00000001234567890000',
				'contactsUid' => 'uid-2',
				'deelnames' => ['org-2'],
			]
		);

		self::assertSame(
			expected: [
				'identity' => ['name' => 'Gemeente Duin', 'oin' => '00000001234567890000'],
				'own' => ['contactsUid' => 'uid-2', 'deelnames' => ['org-2']],
			],
			actual: $split
		);
	}//end testAJoinedRecordSplitsIntoItsTwoHalves()
}//end class
