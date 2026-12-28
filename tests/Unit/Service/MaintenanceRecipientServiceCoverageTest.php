<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\MaintenanceAnnouncerCheck;
use OCA\Stackiq\Service\MaintenanceRecipientService;
use OCA\Stackiq\Service\OwnerUserLookup;
use OCA\Stackiq\Service\RecipientRecordingStore;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\StackiqContactSyncService;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Recording recipients for a window that cannot be read.
 */
#[CoversClass(\OCA\Stackiq\Service\MaintenanceRecipientService::class)]
#[CoversClass(\OCA\Stackiq\Service\OwnerUserLookup::class)]
#[CoversClass(\OCA\Stackiq\Service\RecipientRecordingStore::class)]
#[CoversClass(\OCA\Stackiq\Service\ContactPersonUserResolver::class)]
#[UsesClass(\OCA\Stackiq\Service\OptionalObjectService::class)]
final class MaintenanceRecipientServiceCoverageTest extends TestCase {

	/**
	 * Without OpenRegister nothing is recorded.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceNothingIsRecorded(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new RuntimeException('no OpenRegister'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('MaintenanceRecipientService: ObjectService not resolvable', ['error' => 'no OpenRegister']);

		self::assertNull($this->service(container: $container, logger: $logger)->recordRecipientsFor('w-1', 3, 9));
	}//end testWithoutAnObjectServiceNothingIsRecorded()

	/**
	 * A window that is not found records nothing and saves nothing.
	 *
	 * @return void
	 */
	public function testAMissingWindowRecordsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->with(
			'w-1',
			$this->callback(static fn (mixed $options): bool => $options instanceof ObjectFindOptions && $options->register === 3 && $options->schema === 9)
		)->willReturn(null);
		$objects->expects($this->never())->method('saveObject');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		self::assertNull($this->service(container: $container, logger: $this->createMock(LoggerInterface::class))->recordRecipientsFor('w-1', 3, 9));
	}//end testAMissingWindowRecordsNothing()

	/**
	 * The service over the given container.
	 *
	 * @param ContainerInterface $container The container.
	 * @param LoggerInterface    $logger    The logger.
	 *
	 * @return MaintenanceRecipientService
	 */
	private function service(ContainerInterface $container, LoggerInterface $logger): MaintenanceRecipientService {
		$settings = $this->createMock(ObjectTypeLocatorInterface::class);

		return new MaintenanceRecipientService(
			settingsService: $settings,
			lookup: new OwnerUserLookup(
				settingsService: $settings,
				contacts: $this->createMock(StackiqContactSyncService::class),
				userManager: $this->createMock(IUserManager::class),
			),
			store: new RecipientRecordingStore(container: $container, logger: $logger),
			announcers: $this->createMock(MaintenanceAnnouncerCheck::class),
		);
	}//end service()
}//end class
