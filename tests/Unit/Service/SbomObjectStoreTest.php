<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\SbomObjectStore;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The OpenRegister calls behind the SBOM import.
 */
#[CoversClass(\OCA\Stackiq\Service\SbomObjectStore::class)]
final class SbomObjectStoreTest extends TestCase {

	/**
	 * The object service comes from the container, or null with an error logged.
	 *
	 * @return void
	 */
	public function testObjectServiceFrom(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$ok = $this->createMock(ContainerInterface::class);
		$ok->method('get')->willReturn($service);
		self::assertSame($service, (new SbomObjectStore())->objectServiceFrom($ok, $this->createMock(LoggerInterface::class)));

		$failing = $this->createMock(ContainerInterface::class);
		$failing->method('get')->willThrowException(new Exception('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error');
		self::assertNull((new SbomObjectStore())->objectServiceFrom($failing, $logger));
	}//end testObjectServiceFrom()

	/**
	 * Find reads in the target's register and schema, and passes the caller flag on as the RBAC and multitenancy switch.
	 *
	 * @return void
	 */
	public function testFindPassesTheCallerFlag(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects(self::once())->method('find')->with(
			self::identicalTo('uuid-1'),
			self::callback(static fn (mixed $options): bool => $options instanceof ObjectFindOptions && $options->register === 3 && $options->schema === 4),
			self::identicalTo(true),
			self::identicalTo(true)
		)->willReturn(null);

		self::assertNull((new SbomObjectStore())->find($service, 'uuid-1', ['register' => 3, 'schema' => 4], true));
	}//end testFindPassesTheCallerFlag()

	/**
	 * A batch is saved without RBAC or multitenancy.
	 *
	 * @return void
	 */
	public function testSaveBatch(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects(self::once())->method('saveObjects')->with(
			self::identicalTo([['a' => 1]]),
			self::anything(),
			self::identicalTo(false),
			self::identicalTo(false)
		);

		(new SbomObjectStore())->saveBatch($service, [['a' => 1]], ['register' => 3, 'schema' => 4]);
	}//end testSaveBatch()

	/**
	 * The provenance of an import is stamped on the module version.
	 *
	 * @return void
	 */
	public function testRecordProvenance(): void {
		$moduleVersion = new class () {
			/**
			 * The version's data.
			 *
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['name' => '1.0'];
			}

			/**
			 * The version's uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'mv-1';
			}
		};
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects(self::once())->method('saveObject')->with(
			self::callback(
				static fn (array $data): bool => $data['name'] === '1.0'
					&& $data['sbomFormat'] === 'cyclonedx'
					&& $data['sbomFileName'] === 'sbom.json'
					&& is_string($data['sbomLastImportedAt']) === true
			),
			self::anything(),
			self::identicalTo(false),
			self::identicalTo(false)
		);

		(new SbomObjectStore())->recordProvenance(
			$service,
			['register' => 3, 'schema' => 4],
			$moduleVersion,
			['format' => 'cyclonedx', 'fileName' => 'sbom.json']
		);
	}//end testRecordProvenance()
}//end class
