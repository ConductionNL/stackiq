<?php

/**
 * The store that starts a recording on a maintenance window and writes the window back.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\RecipientRecordingStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(RecipientRecordingStore::class)]
#[UsesClass(\OCA\Stackiq\Service\OptionalObjectService::class)]
#[UsesClass(\OCA\Stackiq\Service\RelationReference::class)]
#[UsesClass(\OCA\Stackiq\Service\RecipientRecording::class)]
final class RecipientRecordingStoreTest extends TestCase {

	private function window(array $data): ObjectEntityInterface {
		$window = $this->createMock(ObjectEntityInterface::class);
		$window->method('getObject')->willReturn($data);
		$window->method('getUuid')->willReturn('w-1');
		$window->method('getRegister')->willReturn('r');
		$window->method('getSchema')->willReturn('s');
		$window->method('getOrganisation')->willReturn('org-1');

		return $window;
	}//end window()

	private function store(?ObjectServiceInterface $objectService, ?LoggerInterface $logger=null): RecipientRecordingStore {
		$container = $this->createMock(ContainerInterface::class);
		if ($objectService === null) {
			$container->method('get')->willThrowException(new RuntimeException('no OpenRegister'));
		} else {
			$container->method('get')->willReturn($objectService);
		}

		return new RecipientRecordingStore(container: $container, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
	}//end store()

	public function testStartReadsTheProductFromAnIdOrAnObject(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$store         = $this->store(objectService: $objectService);

		$byId = $store->start(window: $this->window(['module' => 'm-1']));
		self::assertNotNull($byId);
		self::assertSame('m-1', $byId->moduleId);
		self::assertSame($objectService, $byId->objectService);

		$byObject = $store->start(window: $this->window(['module' => ['id' => 'm-2']]));
		self::assertSame('m-2', $byObject?->moduleId);
	}//end testStartReadsTheProductFromAnIdOrAnObject()

	public function testStartIsNullWithoutAProductOrWithoutOpenRegister(): void {
		self::assertNull($this->store(objectService: $this->createMock(ObjectServiceInterface::class))->start(window: $this->window([])));
		self::assertNull($this->store(objectService: null)->start(window: $this->window(['module' => 'm-1'])));
	}//end testStartIsNullWithoutAProductOrWithoutOpenRegister()

	public function testRefusingAForeignWindowLogsAndClearsTheNamedOwners(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$saved         = null;
		$objectService->expects(self::once())->method('saveObject')->willReturnCallback(
			function (array $object) use (&$saved) {
				$saved = $object;
				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('warning');
		$store     = $this->store(objectService: $objectService, logger: $logger);
		$recording = $store->start(window: $this->window(['module' => 'm-1', 'notifyUserIds' => ['anna']]));
		self::assertNotNull($recording);

		$store->refuseForeignWindow(recording: $recording);

		self::assertSame(['module' => 'm-1', 'notifyUserIds' => []], $saved);
	}//end testRefusingAForeignWindowLogsAndClearsTheNamedOwners()

	public function testRefusingAWindowThatNamesNoOwnersWritesNothing(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects(self::never())->method('saveObject');
		$store     = $this->store(objectService: $objectService);
		$recording = $store->start(window: $this->window(['module' => 'm-1']));
		self::assertNotNull($recording);

		$store->refuseForeignWindow(recording: $recording);
	}//end testRefusingAWindowThatNamesNoOwnersWritesNothing()
}//end class
