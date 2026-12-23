<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * The write order of one application's items and the ordering of the unreadable key rows.
 *
 * @spec openspec/specs/cmdb-export-import/spec.md
 */

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\CmdbExportImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(CmdbExportImportService::class)]
class CmdbExportImportItemsTest extends TestCase {
	/**
	 * Call one of the service's private static helpers.
	 *
	 * @param string            $method    The helper name.
	 * @param array<int, mixed> $arguments The arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $arguments): mixed {
		return (new ReflectionMethod(CmdbExportImportService::class, $method))->invokeArgs(null, $arguments);
	}

	/**
	 * A stored object that answers a uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return object
	 */
	private function stored(string $uuid): object {
		$object = $this->createStub(\OCA\OpenRegister\Db\ObjectEntity::class);
		$object->method('getUuid')->willReturn($uuid);

		return $object;
	}

	/**
	 * @return void
	 */
	public function testEveryUsageIsWrittenBeforeAnyModuleAndExtrasFollowTheirSchemaWithoutRestoreByDefault(): void {
		$application = [
			'usage' => $this->stored(uuid: 'u-1'),
			'module' => $this->stored(uuid: 'm-1'),
			'states' => ['usage' => 'live', 'module' => 'archived'],
			'extras' => [
				['schemaKey' => 'module', 'uuid' => 'm-2', 'state' => 'live'],
				['schemaKey' => 'usage', 'uuid' => 'u-2', 'state' => 'live'],
			],
		];

		$items = self::call(method: 'itemsOf', arguments: [$application, true]);

		$this->assertSame(['u-1', 'u-2', 'm-1', 'm-2'], array_column($items, 'uuid'));
		$this->assertSame([true, false, true, false], array_column($items, 'restore'));
	}

	/**
	 * @return void
	 */
	public function testAnApplicationWithoutExtrasYieldsItsUsageAndItsModule(): void {
		$application = [
			'usage' => $this->stored(uuid: 'u-1'),
			'module' => $this->stored(uuid: 'm-1'),
			'states' => ['usage' => 'live', 'module' => 'live'],
		];

		$items = self::call(method: 'itemsOf', arguments: [$application, false]);

		$this->assertSame(['usage', 'module'], array_column($items, 'schemaKey'));
	}

	/**
	 * @return void
	 */
	public function testTheRowNumbersOfEachSheetAreInAscendingOrder(): void {
		$sorted = self::call(method: 'sortedRows', arguments: [['Applications' => [9, 2, 5], 'Modules' => [3, 1]]]);

		$this->assertSame(['Applications' => [2, 5, 9], 'Modules' => [1, 3]], $sorted);
	}
}
