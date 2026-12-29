<?php

/**
 * Tests for edges of SbomImportService the import goldens do not reach: the
 * status with an operation's progress, OpenRegister or the schemas not being
 * available, a previous component search that answers a count, and VEX pairs
 * without a component reference.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/sbom-import/spec.md#requirement-moduleversie-records-sbom-import-provenance
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\SbomImportService;
use OCA\Stackiq\Service\SbomParserService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the status and configuration edges of the SBOM import.
 */
#[CoversClass(\OCA\Stackiq\Service\SbomImportService::class)]
#[CoversClass(\OCA\Stackiq\Service\SbomObjectStore::class)]
final class SbomImportServiceEdgesTest extends TestCase {

	/**
	 * The progress tracker.
	 *
	 * @var ProgressTracker&MockObject
	 */
	private ProgressTracker&MockObject $tracker;

	/**
	 * Build the service.
	 *
	 * @param ObjectServiceInterface|null $objectService The object service, or null when the container cannot give one.
	 * @param array                       $config        The voorzieningen configuration.
	 * @param array<string, int|null>     $schemaIds     Schema id by object type.
	 *
	 * @return SbomImportService
	 */
	private function service(
		?ObjectServiceInterface $objectService,
		array $config = ['register' => 3],
		array $schemaIds = ['moduleVersion' => 30, 'sbomComponent' => 31],
	): SbomImportService {
		$container = $this->createMock(ContainerInterface::class);
		if ($objectService === null) {
			$container->method('get')->willThrowException(new RuntimeException('no openregister'));
		} else {
			$container->method('get')->willReturn($objectService);
		}

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn($config);
		$settings->method('getSchemaIdForObjectType')->willReturnCallback(fn (string $type): ?int => ($schemaIds[$type] ?? null));

		$this->tracker = $this->createMock(ProgressTracker::class);

		return new SbomImportService(
			container: $container,
			settingsService: $settings,
			parser: $this->createMock(SbomParserService::class),
			progressTracker: $this->tracker,
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param SbomImportService $service The service.
	 * @param string            $method  The method.
	 * @param array             $args    Named arguments.
	 *
	 * @return mixed
	 */
	private static function call(SbomImportService $service, string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(SbomImportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * The status carries the module version's provenance and the operation's progress.
	 *
	 * @return void
	 */
	public function testTheStatusCarriesProvenanceAndProgress(): void {
		$version = $this->createMock(ObjectEntityInterface::class);
		$version->method('getObject')->willReturn(['sbomFormat' => 'cyclonedx', 'sbomFileName' => 'bom.json', 'sbomLastImportedAt' => '2026-12-07']);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($version);
		$service = $this->service(objectService: $objects);
		$this->tracker->expects($this->once())->method('getProgress')->with('op-1')->willReturn(['processed' => 5]);

		$this->assertSame(
			['sbomLastImportedAt' => '2026-12-07', 'sbomFormat' => 'cyclonedx', 'sbomFileName' => 'bom.json', 'progress' => ['processed' => 5]],
			$service->getStatus(moduleVersieUuid: 'mv-1', operationId: 'op-1')
		);
	}//end testTheStatusCarriesProvenanceAndProgress()

	/**
	 * Without OpenRegister's object service the status refuses.
	 *
	 * @return void
	 */
	public function testWithoutAnObjectServiceTheStatusRefuses(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('ObjectService not available');

		$this->service(objectService: null)->getStatus(moduleVersieUuid: 'mv-1');
	}//end testWithoutAnObjectServiceTheStatusRefuses()

	/**
	 * Without the component schema the status refuses before reading anything.
	 *
	 * @return void
	 */
	public function testWithoutTheComponentSchemaTheStatusRefuses(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$this->expectExceptionMessage('voorzieningen register or moduleVersie/sbomComponent schema not configured');

		$this->service(objectService: $objects, schemaIds: ['moduleVersion' => 30])->getStatus(moduleVersieUuid: 'mv-1');
	}//end testWithoutTheComponentSchemaTheStatusRefuses()

	/**
	 * A previous-component search that does not answer a list deletes nothing.
	 *
	 * @return void
	 */
	public function testACountShapedPreviousSearchDeletesNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturn(4);
		$objects->expects($this->never())->method('deleteObject');

		$this->assertSame(
			[],
			self::call(
				$this->service(objectService: $objects),
				'replacePreviousComponentSet',
				['parts' => ['objectService' => $objects, 'registerId' => 3, 'componentSchemaId' => 31, 'moduleVersieUuid' => 'mv-1']]
			)
		);
	}//end testACountShapedPreviousSearchDeletesNothing()

	/**
	 * A third import soft-deletes only the live set, and never asks for trashed rows.
	 *
	 * @spec openspec/specs/sbom-import/spec.md#scenario-a-prior-replaces-trashed-rows-are-not-reprocessed
	 *
	 * @return void
	 */
	public function testAThirdImportOnlyDeletesTheLiveSet(): void {
		$live = [];
		foreach (['live-2a', 'live-2b'] as $uuid) {
			$object = $this->createMock(ObjectEntityInterface::class);
			$object->method('getUuid')->willReturn($uuid);
			$live[] = $object;
		}

		$captured = null;
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query) use (&$captured, $live): array {
				$captured = $query;
				return $live;
			}
		);
		$deleted = [];
		$objects->method('deleteObjects')->willReturnCallback(
			function (array $uuids) use (&$deleted): array {
				$deleted = array_merge($deleted, $uuids);
				return $uuids;
			}
		);

		$result = self::call(
			$this->service(objectService: $objects),
			'replacePreviousComponentSet',
			['parts' => ['objectService' => $objects, 'registerId' => 3, 'componentSchemaId' => 31, 'moduleVersieUuid' => 'mv-1']]
		);

		$this->assertSame(['live-2a', 'live-2b'], $result);
		$this->assertSame(['live-2a', 'live-2b'], $deleted);
		$this->assertSame('mv-1', $captured['moduleVersion']);
		$this->assertArrayNotHasKey('_deleted', $captured);
		$this->assertArrayNotHasKey('_includeDeleted', $captured);
		$this->assertArrayNotHasKey('deleted', $captured['@self']);
	}//end testAThirdImportOnlyDeletesTheLiveSet()

	/**
	 * VEX pairs without a component reference are dropped; the rest are grouped per reference.
	 *
	 * @return void
	 */
	public function testVexPairsWithoutAComponentAreDropped(): void {
		$this->assertSame(
			['pkg:a' => ['CVE-1', 'CVE-3']],
			self::call(
				$this->service(objectService: null),
				'groupVexCveIdsByBomRef',
				[
					'vexPairs' => [
						['componentBomRef' => 'pkg:a', 'cveId' => 'CVE-1'],
						['componentBomRef' => '', 'cveId' => 'CVE-2'],
						['componentBomRef' => 'pkg:a', 'cveId' => 'CVE-3'],
					],
				]
			)
		);
	}//end testVexPairsWithoutAComponentAreDropped()

	/**
	 * A component without a bom-ref gets no VEX ids, even when the map has an empty key.
	 *
	 * @return void
	 */
	public function testAComponentWithoutBomRefGetsNoVexIds(): void {
		$service = $this->service(objectService: null);

		$bare = self::call($service, 'componentToObjectData', ['component' => ['name' => 'a'], 'moduleVersieUuid' => 'mv-1', 'vexCveIdsByRef' => ['' => ['CVE-9']]]);
		$known = self::call($service, 'componentToObjectData', ['component' => ['name' => 'b', 'bomRef' => 'pkg:b'], 'moduleVersieUuid' => 'mv-1', 'vexCveIdsByRef' => ['pkg:b' => ['CVE-1']]]);

		$this->assertSame([], $bare['vexCveIds']);
		$this->assertSame(['CVE-1'], $known['vexCveIds']);
	}//end testAComponentWithoutBomRefGetsNoVexIds()
}//end class
