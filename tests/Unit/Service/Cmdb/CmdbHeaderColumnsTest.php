<?php

/**
 * Tests for CmdbHeaderColumns.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbCellReader;
use OCA\Stackiq\Service\Cmdb\CmdbColumnMatcher;
use OCA\Stackiq\Service\Cmdb\CmdbHeaderColumns;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The columns of a sheet come from its header row: the first matching header wins,
 * unwanted and empty headers are dropped, and a missing required column is refused.
 */
#[CoversClass(CmdbHeaderColumns::class)]
#[UsesClass(CmdbCellReader::class)]
#[UsesClass(CmdbColumnMatcher::class)]
#[UsesClass(CmdbImportException::class)]
class CmdbHeaderColumnsTest extends TestCase {
	/**
	 * A fake worksheet whose header row is given as column letter => header text.
	 *
	 * @param array<string, string> $headers The header cells.
	 *
	 * @return object
	 */
	private function worksheet(array $headers): object {
		return new class($headers) {
			public function __construct(private readonly array $headers) {
			}

			public function getHighestDataColumn(int $row): string {
				return (string)array_key_last($this->headers);
			}

			public function cellExists(string $coordinate): bool {
				return isset($this->headers[rtrim($coordinate, '1')]);
			}

			public function getCell(string $coordinate): object {
				return new class($this->headers[rtrim($coordinate, '1')]) {
					public function __construct(private readonly string $value) {
					}

					public function getDataType(): string {
						return 's';
					}

					public function getValue(): string {
						return $this->value;
					}
				};
			}
		};
	}

	public function testResolveColumnsKeepsTheFirstMatchingHeader(): void {
		$sheet = $this->worksheet(['A' => 'Vendor⚡', 'B' => 'Name', 'C' => ' name ', 'D' => 'Notes']);

		$columns = (new CmdbHeaderColumns())->resolveColumns(worksheet: $sheet, referenced: ['vendor', 'Name']);

		$this->assertSame(['A' => 'vendor', 'B' => 'Name'], $columns);
	}

	public function testResolveColumnsDropsHeadersThatAreNotReferenced(): void {
		$sheet = $this->worksheet(['A' => 'Notes', 'B' => 'Other']);

		$this->assertSame([], (new CmdbHeaderColumns())->resolveColumns(worksheet: $sheet, referenced: ['vendor']));
	}

	public function testWorksheetsByNameKeepsTheGivenOrder(): void {
		$workbook = new class {
			public function getSheetByName(string $name): string {
				return 'sheet:' . $name;
			}
		};

		$result = CmdbHeaderColumns::worksheetsByName(spreadsheet: $workbook, sheetNames: ['Two', 'One']);

		$this->assertSame(['Two' => 'sheet:Two', 'One' => 'sheet:One'], $result);
		$this->assertSame(['Two', 'One'], array_keys($result));
	}

	public function testRefuseMissingRequiredNamesTheFirstMissingColumn(): void {
		try {
			CmdbHeaderColumns::refuseMissingRequired(sheetName: 'Applications', missing: ['vendor', 'owner']);
			$this->fail('A missing required column must be refused.');
		} catch (CmdbImportException $exception) {
			$this->assertSame(CmdbImportException::MISSING_COLUMN, $exception->getErrorCode());
			$this->assertSame(['sheet' => 'Applications', 'column' => 'vendor'], $exception->getDetails());
		}
	}

	public function testRefuseMissingRequiredPassesWhenNothingIsMissing(): void {
		CmdbHeaderColumns::refuseMissingRequired(sheetName: 'Applications', missing: []);

		$this->addToAssertionCount(1);
	}
}
