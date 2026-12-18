<?php

/**
 * Unit tests for SbomObjectStore
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\SbomObjectStore;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The OpenRegister access of the SBOM import.
 *
 * @covers \OCA\Stackiq\Service\SbomObjectStore
 */
final class SbomObjectStoreTest extends TestCase {

	/**
	 * The object service is taken from the container by its contract.
	 *
	 * @return void
	 */
	public function testObjectServiceIsResolvedFromTheContainer(): void {
		$service   = $this->createMock(ObjectServiceInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectServiceInterface::class)->willReturn($service);

		self::assertSame($service, (new SbomObjectStore())->objectServiceFrom($container, $this->createMock(LoggerInterface::class)));
	}//end testObjectServiceIsResolvedFromTheContainer()

	/**
	 * A failing container lookup logs an error and yields null.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndYieldsNull(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new Exception('no service'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with(self::anything(), ['exception' => 'no service']);

		self::assertNull((new SbomObjectStore())->objectServiceFrom($container, $logger));
	}//end testAFailingLookupIsLoggedAndYieldsNull()

	/**
	 * Find passes the caller flag to both the RBAC and the multitenancy switch.
	 *
	 * @return void
	 */
	public function testFindAppliesTheCallersRightsOnlyWhenAsked(): void {
		$entity  = $this->createMock(ObjectEntityInterface::class);
		$flags   = [];
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->method('find')->willReturnCallback(
			static function ($id, $options = null, bool $_rbac = true, bool $_multitenancy = true) use ($entity, &$flags) {
				$flags[] = [$id, $_rbac, $_multitenancy];

				return $id === 'present' ? $entity : null;
			}
		);

		$store = new SbomObjectStore();

		self::assertSame($entity, $store->find($service, 'present', 3, 4, true));
		self::assertNull($store->find($service, 'absent', 3, 4, false));
		self::assertSame([['present', true, true], ['absent', false, false]], $flags);
	}//end testFindAppliesTheCallersRightsOnlyWhenAsked()
}//end class
