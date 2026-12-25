<?php

/**
 * OptionalObjectService tests.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\OptionalObjectService;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * OpenRegister's object service when it is there, null when it is not.
 */
class OptionalObjectServiceTest extends TestCase {
	/**
	 * Anything satisfying the contract is returned, without a log line.
	 *
	 * @return void
	 */
	public function testAServiceSatisfyingTheContractIsReturned(): void {
		$objects   = $this->createMock(ObjectServiceInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectServiceInterface::class)->willReturn($objects);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');

		$this->assertSame($objects, (new OptionalObjectService(container: $container, logger: $logger))->resolve(owner: 'Owner'));
	}//end testAServiceSatisfyingTheContractIsReturned()

	/**
	 * Something else from the container is null, without a log line.
	 *
	 * @return void
	 */
	public function testAnotherObjectIsNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');

		$this->assertNull((new OptionalObjectService(container: $container, logger: $logger))->resolve(owner: 'Owner'));
	}//end testAnotherObjectIsNull()

	/**
	 * A container that cannot give the service is null, logged at debug level under the owner's name.
	 *
	 * @return void
	 */
	public function testAFailingContainerIsNullAndLoggedUnderTheOwner(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with('Owner: ObjectService not resolvable', ['error' => 'no OpenRegister']);

		$this->assertNull((new OptionalObjectService(container: $container, logger: $logger))->resolve(owner: 'Owner'));
	}//end testAFailingContainerIsNullAndLoggedUnderTheOwner()
}//end class
