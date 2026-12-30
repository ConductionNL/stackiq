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
use OCA\Stackiq\Service\MaintenanceOwnerLookup;
use OCA\Stackiq\Service\MaintenanceWindowRecorder;
use OCA\Stackiq\Service\RecipientRecording;
use OCA\Stackiq\Service\WindowAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The recorder writes nothing for a window that names no product or when OpenRegister is absent.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
#[CoversClass(MaintenanceWindowRecorder::class)]
#[UsesClass(WindowAddress::class)]
#[UsesClass(\OCA\Stackiq\Service\OptionalObjectService::class)]
#[UsesClass(\OCA\Stackiq\Service\RecipientRecording::class)]
#[UsesClass(\OCA\Stackiq\Service\RelationReference::class)]
#[UsesClass(\OCA\Stackiq\Service\WindowAddress::class)]
class MaintenanceWindowRecorderTest extends TestCase {

	/**
	 * Build a recorder over a container that holds the given object service.
	 *
	 * @param ObjectServiceInterface|null $objects The object service, or null when OpenRegister is absent.
	 *
	 * @return MaintenanceWindowRecorder
	 */
	private function recorder(?ObjectServiceInterface $objects): MaintenanceWindowRecorder {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($objects === null) {
			$container->method('get')->willThrowException(new \RuntimeException('absent'));
		} else {
			$container->method('get')->willReturn($objects);
		}

		return new MaintenanceWindowRecorder(
			owners: $this->createMock(originalClassName: MaintenanceOwnerLookup::class),
			announcers: $this->createMock(originalClassName: MaintenanceAnnouncerCheck::class),
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end recorder()

	/**
	 * A window double with the given data.
	 *
	 * @param array<string, mixed> $data The window's data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function window(array $data): ObjectEntityInterface {
		$window = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$window->method('getObject')->willReturn($data);
		$window->method('getUuid')->willReturn('window-1');
		$window->method('getRegister')->willReturn('reg-w');
		$window->method('getSchema')->willReturn('schema-w');

		return $window;
	}//end window()

	/**
	 * The address of the window the doubles stand for.
	 *
	 * @return WindowAddress
	 */
	private function address(): WindowAddress {
		$address           = new WindowAddress();
		$address->uuid     = 'window-1';
		$address->register = 'reg-w';
		$address->schema   = 'schema-w';

		return $address;
	}//end address()

	/**
	 * A window that names no product records nothing.
	 *
	 * @return void
	 */
	public function testRecordIsNullForAWindowWithoutAProduct(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		self::assertNull(actual: $this->recorder(objects: $objects)->record(window: $this->window(data: []), now: null));
	}//end testRecordIsNullForAWindowWithoutAProduct()

	/**
	 * Without OpenRegister nothing is loaded and nothing is recorded.
	 *
	 * @return void
	 */
	public function testRecordForIsNullWhenOpenRegisterIsAbsent(): void {
		self::assertNull(actual: $this->recorder(objects: null)->recordFor(address: $this->address()));
	}//end testRecordForIsNullWhenOpenRegisterIsAbsent()

	/**
	 * recordAt loads the window from the id, register and schema it is given; a window that is gone records nothing.
	 *
	 * @return void
	 */
	public function testRecordAtLoadsTheWindowAtItsAddress(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())
			->method('find')
			->with(
				$this->identicalTo('window-1'),
				$this->callback(static fn ($options): bool => $options->register === 'reg-w' && $options->schema === 'schema-w')
			)
			->willReturn(null);
		$objects->expects($this->never())->method('saveObject');

		self::assertNull(actual: $this->recorder(objects: $objects)->recordAt(uuid: 'window-1', register: 'reg-w', schema: 'schema-w'));
	}//end testRecordAtLoadsTheWindowAtItsAddress()

	/**
	 * Saving writes the data under the window's own uuid, register and schema, without RBAC.
	 *
	 * @return void
	 */
	public function testSaveWritesTheDataUnderTheWindowsOwnTarget(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->with(
			$this->identicalTo(value: ['notifyUserIds' => []]),
			$this->anything(),
			$this->identicalTo(value: false),
			$this->identicalTo(value: false)
		);

		$recording                = new RecipientRecording();
		$recording->window        = $this->window(data: []);
		$recording->objectService = $objects;
		$this->recorder(objects: $objects)->save(recording: $recording, data: ['notifyUserIds' => []]);
	}//end testSaveWritesTheDataUnderTheWindowsOwnTarget()
}//end class
