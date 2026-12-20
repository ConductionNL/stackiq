<?php

/**
 * Tests for mapping one row of the previous catalogue's export into records per target.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue;

use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueRowMapper;
use PHPUnit\Framework\TestCase;

/**
 * LegacyCatalogueRowMapper.
 */
class LegacyCatalogueRowMapperTest extends TestCase {

	/**
	 * A profile with three targets, key column "ID" and "-" meaning empty in "Versie".
	 *
	 * @return CmdbImportProfile
	 */
	private function profile(): CmdbImportProfile {
		$profile = $this->createMock(CmdbImportProfile::class);
		$profile->method('dateColumns')->willReturn([]);
		$profile->method('idColumns')->willReturn([]);
		$profile->method('emptyValues')->willReturn(['Versie' => ['-']]);
		$profile->method('targets')->willReturn(['manufacturer', 'module', 'version']);
		$profile->method('pack')->willReturnCallback(static fn (string $target): array => ['target' => $target]);
		$profile->method('keyColumn')->willReturn('ID');

		return $profile;
	}//end profile()

	/**
	 * An engine that answers per target from a table, and records what it was asked.
	 *
	 * @param array<string, array<string, mixed>> $answers Result per target
	 *
	 * @return object
	 */
	private function engine(array $answers): object {
		return new class($answers) {
			/**
			 * Calls made: target, cells, row.
			 *
			 * @var list<array{0: string, 1: array<string, string>, 2: int}>
			 */
			public array $calls = [];

			/**
			 * Build.
			 *
			 * @param array<string, array<string, mixed>> $answers Result per target
			 */
			public function __construct(private readonly array $answers) {
			}

			/**
			 * Map one row for one pack.
			 *
			 * @param array<string, mixed>  $pack  The pack
			 * @param array<string, string> $cells The normalised cells
			 * @param int                   $row   The row number
			 *
			 * @return array<string, mixed>
			 */
			public function mapRow(array $pack, array $cells, int $row): array {
				$this->calls[] = [$pack['target'], $cells, $row];
				return ($this->answers[$pack['target']] ?? []);
			}
		};
	}//end engine()

	/**
	 * A clean row maps into one record per target, the legacy id and the match keys.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function testACleanRowMapsIntoRecordsAndMatchKeys(): void {
		$engine = $this->engine(
			[
				'manufacturer' => ['data' => ['name' => 'Acme', 'registrationNumber' => '12345678']],
				'module' => ['data' => ['name' => 'Zaaksysteem']],
				'version' => ['data' => ['version' => '2.1']],
			]
		);
		$mapper = new LegacyCatalogueRowMapper(profile: $this->profile(), engine: $engine);

		$mapped = $mapper->map(['sheet' => 'Applicaties', 'row' => 7, 'cells' => ['ID' => ' L-1 ', 'Versie' => '-', 'Naam' => 'Zaaksysteem']]);

		$this->assertSame('Applicaties', $mapped['sheet']);
		$this->assertSame(7, $mapped['row']);
		$this->assertSame('L-1', $mapped['legacyId'], 'the key cell is trimmed');
		$this->assertSame(['manufacturer', 'module', 'version'], array_keys($mapped['records']));
		$this->assertSame(
			['supplierKvk' => '12345678', 'supplierName' => 'Acme', 'product' => 'Zaaksysteem', 'version' => '2.1'],
			$mapped['match']
		);
		$this->assertSame([], $mapped['errors']);
		$this->assertFalse($mapped['skipped']);
		$this->assertCount(3, $engine->calls);
		$this->assertSame('', $engine->calls[0][1]['Versie'], 'an empty marker is normalised before mapping');
		$this->assertSame(7, $engine->calls[0][2]);
	}//end testACleanRowMapsIntoRecordsAndMatchKeys()

	/**
	 * Errors of every target are collected; a missing required source field marks the row skipped.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function testErrorsAreCollectedAndARequiredFieldSkipsTheRow(): void {
		$engine = $this->engine(
			[
				'manufacturer' => ['errors' => [['message' => 'Value too long']]],
				'module' => ['errors' => [['message' => 'Required source field "Naam" is empty'], []]],
			]
		);
		$mapper = new LegacyCatalogueRowMapper(profile: $this->profile(), engine: $engine);

		$mapped = $mapper->map(['cells' => []]);

		$this->assertSame(['Value too long', 'Required source field "Naam" is empty', ''], $mapped['errors']);
		$this->assertTrue($mapped['skipped']);
		$this->assertSame('', $mapped['sheet']);
		$this->assertSame(0, $mapped['row']);
		$this->assertSame('', $mapped['legacyId']);
		$this->assertSame(['manufacturer' => [], 'module' => [], 'version' => []], $mapped['records']);
		$this->assertSame(['supplierKvk' => '', 'supplierName' => '', 'product' => '', 'version' => ''], $mapped['match']);
	}//end testErrorsAreCollectedAndARequiredFieldSkipsTheRow()

	/**
	 * Other errors alone do not skip the row.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function testOtherErrorsDoNotSkipTheRow(): void {
		$engine = $this->engine(['version' => ['errors' => [['message' => 'Required format: a date'], ['message' => 'Unknown status, Required source field later']]]]);
		$mapper = new LegacyCatalogueRowMapper(profile: $this->profile(), engine: $engine);

		$this->assertFalse($mapper->map(['cells' => ['ID' => 'x']])['skipped']);
	}//end testOtherErrorsDoNotSkipTheRow()
}//end class
