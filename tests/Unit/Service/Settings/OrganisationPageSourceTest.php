<?php

/**
 * Unit tests for OrganisationPageSource.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Settings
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

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\OrganisationPageSource;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * The organisation pages read the local schema until organisations resolve to
 * the shared projection, then the projection in the register serving it.
 *
 * @covers \OCA\Stackiq\Service\Settings\OrganisationPageSource
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationPageSourceTest extends TestCase {

	/**
	 * A page source over a locator answering the given shared register.
	 *
	 * @param int|null $sharedRegisterId The shared organisation's register, or null for a local one.
	 * @param int      $lookups          How often the locator may be asked.
	 *
	 * @return OrganisationPageSource
	 */
	private function makeSource(?int $sharedRegisterId, int $lookups=1): OrganisationPageSource {
		$locator = $this->createMock(CatalogueLocator::class);
		$locator->expects($this->exactly($lookups))
			->method('getSharedOrganisationRegisterId')
			->willReturn($sharedRegisterId);

		return new OrganisationPageSource(catalogueLocator: $locator);

	}//end makeSource()

	/**
	 * On an un-migrated instance the pages read what they read before.
	 *
	 * @return void
	 */
	public function testALocalOrganisationReadsTheCatalogueRegisterAndSchema(): void {
		$source = $this->makeSource(sharedRegisterId: null);

		$this->assertSame(expected: '11', actual: $source->register(catalogueRegister: '11'));
		$this->assertSame(expected: 'organization', actual: $source->schema());
		$this->assertSame(
			expected: ['status' => ['Draft', 'Active', 'Inactive']],
			actual: $source->indexFilter()
		);

	}//end testALocalOrganisationReadsTheCatalogueRegisterAndSchema()

	/**
	 * Once organisations are shared, the pages read the projection from the
	 * register serving it, and the index lists without the local status filter.
	 *
	 * @return void
	 */
	public function testASharedOrganisationReadsTheProjectionInItsRegister(): void {
		$source = $this->makeSource(sharedRegisterId: 5);

		$this->assertSame(expected: '5', actual: $source->register(catalogueRegister: '11'));
		$this->assertSame(expected: 'nc-organisation', actual: $source->schema());

		$filter = $source->indexFilter();
		$this->assertInstanceOf(stdClass::class, $filter);
		$this->assertSame(expected: '{}', actual: json_encode($filter));

	}//end testASharedOrganisationReadsTheProjectionInItsRegister()

	/**
	 * Without a catalogue register and without a shared one, there is nothing to read.
	 *
	 * @return void
	 */
	public function testNoRegisterAtAllStaysNull(): void {
		$source = $this->makeSource(sharedRegisterId: null);

		$this->assertNull($source->register(catalogueRegister: null));

	}//end testNoRegisterAtAllStaysNull()

	/**
	 * The merge tombstones stay out of the local index: `merged` is never listed.
	 *
	 * @return void
	 */
	public function testTheLocalIndexLeavesMergeTombstonesOut(): void {
		$this->assertNotContains('merged', OrganisationPageSource::LOCAL_LISTED_STATUSES);

	}//end testTheLocalIndexLeavesMergeTombstonesOut()
}//end class
