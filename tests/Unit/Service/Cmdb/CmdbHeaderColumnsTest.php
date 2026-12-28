<?php

/**
 * Cmdb header columns test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbHeaderColumns;
use OCA\Stackiq\Exception\CmdbImportException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The header row matched to the referenced columns, and the required-column check.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
#[CoversClass(CmdbHeaderColumns::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\CmdbCellReader::class)]
final class CmdbHeaderColumnsTest extends TestCase {
	/**
	 * A fake worksheet whose cells are given as coordinate => [type, value, cached].
	 *
	 * @param array<string, array{0: string, 1: mixed, 2?: mixed}> $cells   The cells.
	 * @param int                                                   $lastRow The last data row.
	 * @param string                                                $lastCol The last data column.
	 *
	 * @return object
	 */
	private function worksheet(array $cells, int $lastRow=1, string $lastCol='A'): object {
		return new class($cells, $lastRow, $lastCol) {
			public function __construct(private readonly array $cells, private readonly int $lastRow, private readonly string $lastCol) {
			}

			public function getHighestDataRow(): int {
				return $this->lastRow;
			}

			public function getHighestDataColumn(int $row): string {
				return $this->lastCol;
			}

			public function cellExists(string $coordinate): bool {
				return isset($this->cells[$coordinate]);
			}

			public function getCell(string $coordinate): object {
				[$type, $value, $cached] = $this->cells[$coordinate] + [2 => null];

				return new class($type, $value, $cached) {
					public function __construct(private readonly string $type, private readonly mixed $value, private readonly mixed $cached) {
					}

					public function getDataType(): string {
						return $this->type;
					}

					public function getValue(): mixed {
						return $this->value;
					}

					public function getOldCalculatedValue(): mixed {
						return $this->cached;
					}
				};
			}
		};
	}

	public function testHeadersMatchTheReferencedColumnsRegardlessOfCaseAndDecoration(): void {
		$sheet = $this->worksheet(['A1' => ['s', 'App ID'], 'B1' => ['s', ' Eigenaar : '], 'C1' => ['s', 'Other']], lastCol: 'C');

		$columns = (new CmdbHeaderColumns())->resolve(worksheet: $sheet, referenced: ['app id', 'eigenaar']);

		$this->assertSame(['A' => 'app id', 'B' => 'eigenaar'], $columns);
	}

	public function testTheFirstColumnWithAMatchingHeaderWins(): void {
		$sheet = $this->worksheet(['A1' => ['s', 'Naam'], 'B1' => ['s', 'naam']], lastCol: 'B');

		$this->assertSame(['A' => 'naam'], (new CmdbHeaderColumns())->resolve(worksheet: $sheet, referenced: ['naam']));
	}

	public function testAnEmptyHeaderCellMatchesNothing(): void {
		$sheet = $this->worksheet(['B1' => ['s', 'naam']], lastCol: 'B');

		$this->assertSame(['B' => 'naam'], (new CmdbHeaderColumns())->resolve(worksheet: $sheet, referenced: ['naam']));
	}

	public function testNormaliseTrimsCollapsesAndDropsTrailingMarkers(): void {
		$columns = new CmdbHeaderColumns();

		$this->assertSame('applicatie eigenaar (persoon)', $columns->normalise(header: ' Applicatie  Eigenaar (Persoon): '));
		$this->assertSame('vendor', $columns->normalise(header: 'Vendor⚡'));
	}

	public function testALackingRequiredColumnIsRefusedWithItsSheetAndName(): void {
		$sheet = ['name' => 'Apps', 'columns' => ['A' => 'app id']];

		(new CmdbHeaderColumns())->assertRequired(sheet: $sheet, required: ['app id']);

		try {
			(new CmdbHeaderColumns())->assertRequired(sheet: $sheet, required: ['app id', 'naam']);
			$this->fail('The missing column should have been refused.');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::MISSING_COLUMN, $e->getErrorCode());
			$this->assertSame(['sheet' => 'Apps', 'column' => 'naam'], $e->getDetails());
		}
	}
}//end class
