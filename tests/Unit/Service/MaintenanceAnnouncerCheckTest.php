<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\MaintenanceAnnouncerCheck;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Who may announce maintenance on a module.
 */
#[CoversClass(\OCA\Stackiq\Service\MaintenanceAnnouncerCheck::class)]
final class MaintenanceAnnouncerCheckTest extends TestCase {

	/**
	 * A window without an owner is no admin's, and a module that is not found grants nothing.
	 *
	 * @return void
	 */
	public function testAnOwnerlessWindowOnAMissingModuleMayNotAnnounce(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('isInGroup');
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(3);
		$locator->method('getSchemaIdForObjectType')->willReturn(9);
		$window = $this->createMock(ObjectEntityInterface::class);
		$window->method('getOwner')->willReturn('');
		$window->method('getOrganisation')->willReturn('org-1');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->with('mod-1')->willReturn(null);

		self::assertFalse((new MaintenanceAnnouncerCheck(settingsService: $locator, groupManager: $groups))->mayAnnounce($objects, $window, 'mod-1'));
	}//end testAnOwnerlessWindowOnAMissingModuleMayNotAnnounce()
}//end class
