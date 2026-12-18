<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ContractApprovalService;
use OCA\Stackiq\Service\ContractRecordStore;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Projecting an outcome when OpenRegister disappears between the read and the write.
 *
 * @covers \OCA\Stackiq\Service\ContractApprovalService
 */
#[UsesClass(ContractRecordStore::class)]
final class ContractApprovalServiceCoverageTest extends TestCase {

	/**
	 * The contract is read, then the object service is gone: the write is skipped without an error.
	 *
	 * @return void
	 */
	public function testAnOutcomeIsNotWrittenWithoutAnObjectServiceAtWriteTime(): void {
		$contract = $this->createMock(ObjectEntityInterface::class);
		$contract->method('getObject')->willReturn(['approvalState' => 'pending']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willReturn($contract);
		$objects->expects($this->never())->method('saveObject');

		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->exactly(2))->method('get')->willReturnOnConsecutiveCalls(
			$objects,
			$this->throwException(new RuntimeException('OpenRegister went away'))
		);
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(11);
		$locator->method('getSchemaIdForObjectType')->willReturn(12);

		$service = new ContractApprovalService(
			$container,
			$locator,
			$this->createMock(IEventDispatcher::class),
			$this->createMock(LoggerInterface::class)
		);

		self::assertTrue($service->projectOutcome('c-1', 'approved'));
	}//end testAnOutcomeIsNotWrittenWithoutAnObjectServiceAtWriteTime()
}//end class
