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

	/**
	 * The supplier's own window may announce; another organisation's, or a product without a supplier, may not.
	 *
	 * @return void
	 */
	public function testOnlyTheSuppliersOrganisationMayAnnounce(): void {
		$cases = [
			'provider id matches' => ['org-1', 'org-1', true],
			'provider object matches' => ['org-1', ['id' => 'org-1'], true],
			'provider object by uuid matches' => ['org-1', ['uuid' => 'org-1'], true],
			'another organisation' => ['org-2', 'org-1', false],
			'no provider' => ['org-1', null, false],
			'empty provider' => ['org-1', '', false],
		];
		foreach ($cases as $label => [$organisation, $provider, $expected]) {
			self::assertSame($expected, $this->mayAnnounceWith(organisation: $organisation, module: $this->moduleWith(provider: $provider)), $label);
		}
	}//end testOnlyTheSuppliersOrganisationMayAnnounce()

	/**
	 * A window without an organisation, and a product that no longer exists, grant nothing.
	 *
	 * @return void
	 */
	public function testAWindowWithoutAnOrganisationOrOnAGoneProductMayNotAnnounce(): void {
		self::assertFalse($this->mayAnnounceWith(organisation: '', module: $this->moduleWith(provider: 'org-1')));

		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$window = $this->windowOf(organisation: 'org-1');
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new \OCP\AppFramework\Db\DoesNotExistException('gone'));
		$check = new MaintenanceAnnouncerCheck(settingsService: $locator, groupManager: $this->createMock(IGroupManager::class));

		self::assertFalse($check->mayAnnounce($objects, $window, 'mod-1'));
	}//end testAWindowWithoutAnOrganisationOrOnAGoneProductMayNotAnnounce()

	/**
	 * A read that fails for another reason is thrown, not treated as a refusal.
	 *
	 * @return void
	 */
	public function testAFailedReadIsThrown(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willThrowException(new \RuntimeException('db down'));
		$check = new MaintenanceAnnouncerCheck(
			settingsService: $this->createMock(ObjectTypeLocatorInterface::class),
			groupManager: $this->createMock(IGroupManager::class)
		);

		$this->expectException(\RuntimeException::class);
		$check->mayAnnounce($objects, $this->windowOf(organisation: 'org-1'), 'mod-1');
	}//end testAFailedReadIsThrown()

	/**
	 * Whether a window of the organisation may announce on the module.
	 *
	 * @param string                $organisation The window's organisation.
	 * @param ObjectEntityInterface $module       The product found.
	 *
	 * @return boolean
	 */
	private function mayAnnounceWith(string $organisation, ObjectEntityInterface $module): bool {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($module);
		$check = new MaintenanceAnnouncerCheck(
			settingsService: $this->createMock(ObjectTypeLocatorInterface::class),
			groupManager: $this->createMock(IGroupManager::class)
		);

		return $check->mayAnnounce($objects, $this->windowOf(organisation: $organisation), 'mod-1');
	}//end mayAnnounceWith()

	/**
	 * A window of no owner in an organisation.
	 *
	 * @param string $organisation The organisation.
	 *
	 * @return ObjectEntityInterface
	 */
	private function windowOf(string $organisation): ObjectEntityInterface {
		$window = $this->createMock(ObjectEntityInterface::class);
		$window->method('getOwner')->willReturn('');
		$window->method('getOrganisation')->willReturn($organisation);

		return $window;
	}//end windowOf()

	/**
	 * A product with the given provider value.
	 *
	 * @param mixed $provider The provider value.
	 *
	 * @return ObjectEntityInterface
	 */
	private function moduleWith(mixed $provider): ObjectEntityInterface {
		$module = $this->createMock(ObjectEntityInterface::class);
		$module->method('getObject')->willReturn(['provider' => $provider]);

		return $module;
	}//end moduleWith()
}//end class
