<?php

/**
 * Unit tests for LegacyCatalogueRowMapper.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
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
 * A legacy catalogue row maps through every pack into records, match values and errors.
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 */
final class LegacyCatalogueRowMapperTest extends TestCase {

	/**
	 * A profile with four targets, a date column, an id column and an empty marker.
	 *
	 * @return CmdbImportProfile
	 */
	private function profile(): CmdbImportProfile {
		$profile = $this->createMock(CmdbImportProfile::class);
		$profile->method('dateColumns')->willReturn(['Datum']);
		$profile->method('idColumns')->willReturn(['ID']);
		$profile->method('emptyValues')->willReturn(['Leverancier' => ['-']]);
		$profile->method('targets')->willReturn(['manufacturer', 'module', 'version', 'usage']);
		$profile->method('pack')->willReturnCallback(static fn (string $target): array => ['pack' => $target]);
		$profile->method('keyColumn')->willReturn('ID');

		return $profile;
	}//end profile()

	/**
	 * An engine that records its calls and answers per pack.
	 *
	 * @param array<string, array<string, mixed>> $answers The result per target.
	 *
	 * @return object
	 */
	private function engine(array $answers): object {
		return new class($answers) {
			/** @var array<int, array<int, mixed>> */
			public array $calls = [];

			/**
			 * @param array<string, array<string, mixed>> $answers The result per target.
			 */
			public function __construct(private readonly array $answers) {
			}

			public function mapRow(array $pack, array $cells, int $row): array {
				$this->calls[] = [$pack, $cells, $row];
				return ($this->answers[$pack['pack']] ?? []);
			}
		};
	}//end engine()

	/**
	 * A row maps into records per target and the values the matcher reads; the cells are normalised first.
	 *
	 * @return void
	 */
	public function testMapsARowThroughEveryPack(): void {
		$engine = $this->engine(
			[
				'manufacturer' => ['data' => ['registrationNumber' => '12345678', 'name' => 'Acme']],
				'module' => ['data' => ['name' => 'Zaaksysteem']],
				'version' => ['data' => ['version' => '2.1']],
				'usage' => ['data' => ['status' => 'in gebruik']],
			]
		);
		$mapper = new LegacyCatalogueRowMapper(profile: $this->profile(), engine: $engine);

		$mapped = $mapper->map(
			row: ['sheet' => 'Applicaties', 'row' => 7, 'cells' => ['ID' => 42.0, 'Datum' => '45000', 'Leverancier' => '-']]
		);

		$this->assertSame('Applicaties', $mapped['sheet']);
		$this->assertSame(7, $mapped['row']);
		$this->assertSame('42', $mapped['legacyId']);
		$this->assertSame(['status' => 'in gebruik'], $mapped['records']['usage']);
		$this->assertSame(
			['supplierKvk' => '12345678', 'supplierName' => 'Acme', 'product' => 'Zaaksysteem', 'version' => '2.1'],
			$mapped['match']
		);
		$this->assertSame([], $mapped['errors']);
		$this->assertFalse($mapped['skipped']);

		$this->assertCount(4, $engine->calls);
		$this->assertSame(['pack' => 'manufacturer'], $engine->calls[0][0]);
		$this->assertSame(['ID' => '42', 'Datum' => '2023-03-15', 'Leverancier' => ''], $engine->calls[0][1]);
		$this->assertSame(7, $engine->calls[0][2]);
	}//end testMapsARowThroughEveryPack()

	/**
	 * A failed required field skips the row; other mapping errors are kept but do not skip it.
	 *
	 * @return void
	 */
	public function testRequiredFieldErrorSkipsTheRow(): void {
		$engine = $this->engine(
			[
				'module' => ['data' => [], 'errors' => [['message' => 'Required source field "Naam" is empty']]],
				'version' => ['errors' => [['message' => 'Value "x" is not a date']]],
			]
		);
		$mapper = new LegacyCatalogueRowMapper(profile: $this->profile(), engine: $engine);

		$mapped = $mapper->map(row: ['cells' => ['ID' => ' L-1 ']]);

		$this->assertSame(['Required source field "Naam" is empty', 'Value "x" is not a date'], $mapped['errors']);
		$this->assertTrue($mapped['skipped']);
		$this->assertSame('', $mapped['sheet']);
		$this->assertSame(0, $mapped['row']);
		$this->assertSame('L-1', $mapped['legacyId']);
		$this->assertSame([], $mapped['records']['version']);
		$this->assertSame(['supplierKvk' => '', 'supplierName' => '', 'product' => '', 'version' => ''], $mapped['match']);
	}//end testRequiredFieldErrorSkipsTheRow()

	/**
	 * Errors that are not about a required field keep the row.
	 *
	 * @return void
	 */
	public function testOtherErrorsKeepTheRow(): void {
		$engine = $this->engine(['usage' => ['errors' => [['message' => 'Unknown status'], []]]]);
		$mapper = new LegacyCatalogueRowMapper(profile: $this->profile(), engine: $engine);

		$mapped = $mapper->map(row: ['row' => 3, 'cells' => []]);

		$this->assertSame(['Unknown status', ''], $mapped['errors']);
		$this->assertFalse($mapped['skipped']);
		$this->assertSame('', $mapped['legacyId']);
	}//end testOtherErrorsKeepTheRow()
}//end class
