<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * One legacy row written to OpenRegister: a new supplier keeps its KvK number, a save without a uuid skips the row.
 */
#[CoversClass(\OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueWriter::class)]
#[UsesClass(\OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueCandidates::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class LegacyCatalogueWriterTest extends TestCase {

	/**
	 * The coordinates of the catalogue schemas.
	 *
	 * @var array<string, int>
	 */
	private const COORDINATES = ['register' => 5, 'organization' => 11, 'module' => 12, 'moduleVersion' => 13, 'usage' => 14];

	/**
	 * The saves made: schema id and object.
	 *
	 * @var array<int, array{schema: int, object: array<string, mixed>}>
	 */
	private array $saves = [];

	/**
	 * A new supplier with a KvK number is created with that number as its registration number.
	 *
	 * @return void
	 */
	public function testANewSupplierKeepsItsKvkNumber(): void {
		$result = $this->writer(uuid: 'new')->write(row: self::row(kvk: '87654321'), consumer: 'org-9');

		$this->assertSame(expected: ['outcome' => 'created'], actual: $result);
		$this->assertSame(expected: 11, actual: $this->saves[0]['schema']);
		$this->assertSame(
			expected: ['name' => 'Nieuw B.V.', 'type' => 'Supplier', 'status' => 'Draft', 'registeredBy' => 'Municipality', 'registrationNumber' => '87654321'],
			actual: $this->saves[0]['object']
		);
	}//end testANewSupplierKeepsItsKvkNumber()

	/**
	 * A supplier without a KvK number carries no registration number.
	 *
	 * @return void
	 */
	public function testASupplierWithoutKvkHasNoRegistrationNumber(): void {
		$this->writer(uuid: 'new')->write(row: self::row(kvk: ''), consumer: 'org-9');

		$this->assertArrayNotHasKey(key: 'registrationNumber', array: $this->saves[0]['object']);
	}//end testASupplierWithoutKvkHasNoRegistrationNumber()

	/**
	 * A save OpenRegister answers without a uuid skips the row at the step that saved.
	 *
	 * @return void
	 */
	public function testASaveWithoutAUuidSkipsTheRow(): void {
		$result = $this->writer(uuid: '')->write(row: self::row(kvk: ''), consumer: 'org-9');

		$this->assertSame(expected: ['outcome' => 'skipped', 'reason' => 'supplier-not-saved'], actual: $result);
		$this->assertCount(expectedCount: 1, haystack: $this->saves);
	}//end testASaveWithoutAUuidSkipsTheRow()

	/**
	 * The writer over an object service that finds nothing and answers every save with the given uuid.
	 *
	 * @param string $uuid The uuid every save returns ('' for none).
	 *
	 * @return LegacyCatalogueWriter
	 */
	private function writer(string $uuid): LegacyCatalogueWriter {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('searchObjects')->willReturn([]);
		$service->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use ($uuid): ObjectEntityInterface {
				$this->saves[] = ['schema' => (int)$options->target->schema, 'object' => $object];
				$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
				$entity->method('getUuid')->willReturn($uuid === '' ? '' : $uuid . '-' . count($this->saves));
				return $entity;
			}
		);

		return new LegacyCatalogueWriter(objectService: $service, coordinates: self::COORDINATES);
	}//end writer()

	/**
	 * A legacy row with a new supplier, a new product and no version.
	 *
	 * @param string $kvk The supplier's KvK number.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(string $kvk): array {
		return [
			'legacyId' => 'swc-7',
			'supplier' => ['id' => null, 'name' => 'Nieuw B.V.', 'kvk' => $kvk],
			'product'  => ['id' => null, 'name' => 'Nieuw Product'],
			'version'  => ['id' => null, 'number' => ''],
			'usage'    => ['status' => 'In production'],
		];
	}//end row()
}//end class
