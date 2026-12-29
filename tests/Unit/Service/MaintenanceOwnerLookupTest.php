<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\MaintenanceOwnerLookup;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\StackiqContactSyncService;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The owner lookup reads references and reports nobody when a type has no register.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
#[CoversClass(MaintenanceOwnerLookup::class)]
#[UsesClass(\OCA\Stackiq\Service\RelationReference::class)]
#[UsesClass(\OCA\Stackiq\Service\ContactPersonUserResolver::class)]
class MaintenanceOwnerLookupTest extends TestCase {

	/**
	 * Build a lookup whose locator knows no register for any type.
	 *
	 * @return MaintenanceOwnerLookup
	 */
	private function lookup(): MaintenanceOwnerLookup {
		$locator = $this->createMock(originalClassName: ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(null);
		$locator->method('getSchemaIdForObjectType')->willReturn(null);

		return new MaintenanceOwnerLookup(
			settingsService: $locator,
			contacts: $this->createMock(originalClassName: StackiqContactSyncService::class),
			userManager: $this->createMock(originalClassName: IUserManager::class)
		);
	}//end lookup()

	/**
	 * A plain id and an object carrying one both name their id; anything else names none.
	 *
	 * @return void
	 */
	public function testReferenceIdReadsAPlainIdAndNothingElse(): void {
		$lookup = $this->lookup();

		self::assertSame(expected: 'mod-1', actual: $lookup->referenceId(value: 'mod-1'));
		self::assertSame(expected: 'mod-2', actual: $lookup->referenceId(value: ['id' => 'mod-2']));
		self::assertNull(actual: $lookup->referenceId(value: null));
	}//end testReferenceIdReadsAPlainIdAndNothingElse()

	/**
	 * A product with no usage register has nobody to notify, and no contact search is made.
	 *
	 * @return void
	 */
	public function testOwnerUserIdsIsEmptyWithoutAUsageRegister(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('searchObjects');

		self::assertSame(expected: [], actual: $this->lookup()->ownerUserIds(objectService: $objects, moduleId: 'mod-1'));
	}//end testOwnerUserIdsIsEmptyWithoutAUsageRegister()

	/**
	 * No contact ids give no map, and a repeated empty list makes no search either.
	 *
	 * @return void
	 */
	public function testContactUserIdsIsEmptyForNoContacts(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('searchObjects');

		self::assertSame(expected: [], actual: $this->lookup()->contactUserIds(objectService: $objects, contactIds: []));
	}//end testContactUserIdsIsEmptyForNoContacts()
}//end class
