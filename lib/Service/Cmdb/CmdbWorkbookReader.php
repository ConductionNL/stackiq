<?php

/**
 * CMDB workbook reader.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the CMDB sheets of a TOPdesk CMDB export (design D3):
 *
 * 1. Before PhpSpreadsheet is touched: the name ends in `.xlsx`, the file
 *    starts with the ZIP signature and the package holds `xl/workbook.xml`.
 *    Anything else is `NOT_XLSX` (400). Macro-enabled `.xlsm`, legacy `.xls`
 *    and CSV never reach the parser.
 * 2. PhpSpreadsheet's Xlsx reader, shipped by OpenRegister, in read-data-only
 *    mode, loading only the profile's sheets. It is checked with
 *    `class_exists`; without it the import answers `READER_UNAVAILABLE` (503).
 * 3. Row 1 holds the headers. Headers are matched by normalised name (trim,
 *    collapse whitespace, drop a trailing `:` or `⚡`, lower case) to the
 *    columns the profile and the packs reference. Every other column is never
 *    copied out of the reader, so personnel numbers, phone numbers and group
 *    mailboxes stay out of memory.
 * 4. A cell yields its stored value; a formula cell yields the value Excel
 *    cached (`getOldCalculatedValue()`). Formulas are never evaluated, and no
 *    HTTP client is involved, so external connections, Power Query packages
 *    and hyperlinks stay inert. A formula without a cached value yields an
 *    empty cell and its column is listed in the row's `uncached`, so the
 *    import can warn; a cached number 0 is what Excel stores for a reference
 *    to an empty cell, so it yields an empty cell too.
 * 5. Rows whose kept cells are all empty are dropped; more non-empty rows than
 *    the profile allows stops the import with `TOO_MANY_ROWS` (422).
 * 6. What PhpSpreadsheet can be made to hold is bounded before it parses
 *    anything. PhpSpreadsheet builds the whole shared-strings table, and the
 *    whole XML tree of every sheet it loads, before a read filter runs, so
 *    the filter alone does not bound memory. The reader therefore refuses
 *    with `WORKBOOK_TOO_LARGE` (413) a package that unpacks to more than the
 *    profile's `maxUncompressedBytes`, a part it may parse that unpacks to
 *    more than `maxPartBytes` (a larger sheet it does not load is blanked in
 *    a copy the reader reads instead, CmdbPartReferences), a shared-strings
 *    table with more entries than
 *    `maxSharedStrings` (each rich-text run counted as an entry, also in a
 *    cell's inline string), and cells that reference more shared-string
 *    text than `maxReferencedStringBytes` (CmdbWorkbookBounds, streamed
 *    without building the table). A source sheet whose last used row lies
 *    beyond twice the row limit is `TOO_MANY_ROWS`. A read filter then materialises only the
 *    header row and the resolved columns of the rows up to that bound
 *    (CmdbReadFilter), which bounds the cell objects, not the parse.
 * 7. The archive sheet ("Gearchiveerde Applicaties"), when the workbook has
 *    it, counts as a read sheet for every bound above, and only its key
 *    column is resolved and read (openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation).
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use Throwable;
use ZipArchive;

/**
 * Reads the allowlisted columns of the profile's source sheets.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The file checks before parsing and the
 * header resolution are each a chain of small guards; together they pass the threshold.
 */
class CmdbWorkbookReader {
	/**
	 * PhpSpreadsheet's Xlsx reader, shipped in OpenRegister's vendor directory.
	 */
	public const READER_CLASS = 'PhpOffice\PhpSpreadsheet\Reader\Xlsx';

	/**
	 * Check that an upload is an xlsx workbook, without parsing it.
	 *
	 * @param string $path The uploaded temporary file.
	 * @param string $fileName The original file name.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException NOT_XLSX when the name, signature or package is wrong.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertXlsx(string $path, string $fileName): void {
		if (strtolower((string)pathinfo($fileName, PATHINFO_EXTENSION)) !== 'xlsx') {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The file name does not end in .xlsx');
		}

		(new CmdbWorkbookArchive())->assertZipSignature(path: $path);
		(new CmdbWorkbookArchive())->assertWorkbookPart(path: $path);
	}//end assertXlsx()

	/**
	 * Whether PhpSpreadsheet's Xlsx reader can be loaded.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function isAvailable(): bool {
		return class_exists(static::READER_CLASS) === true;
	}//end isAvailable()

	/**
	 * Read the source sheets of an xlsx workbook.
	 *
	 * What the workbook can make PhpSpreadsheet hold is bounded before any
	 * part is parsed: the unpacked size of the package (the profile's
	 * `maxUncompressedBytes`) and of each part (`maxPartBytes`), the number of
	 * shared strings (`maxSharedStrings`), the shared-string text the cells
	 * reference (`maxReferencedStringBytes`), then the last used row of every
	 * source sheet.
	 * The sheets are then read twice through a read filter: once for the
	 * header row, once for the resolved columns of the data rows, so no other
	 * cell is ever materialised.
	 * The archive sheet, when the workbook has it, is read under the same
	 * bounds as a source sheet, for its key column only. A row whose key is a
	 * formula without a cached value is read as empty, as on a source sheet,
	 * and its row number is listed in `archive.uncachedRows`: the sheet then
	 * lists an application the reader could not see, so a caller must not
	 * treat the sheet as complete.
	 * The `appIds` are the raw key-column values as read, in sheet order:
	 * not trimmed, not normalised and not de-duplicated, and an empty cell
	 * is an empty entry. Matching them to the stored applications, and any
	 * normalisation that needs, is the consumer's job.
	 * The referenced-string budget (`maxReferencedStringBytes`) is divided
	 * over every sheet in the profile's `readSheetNames()`, so the archive
	 * sheet always counts as one of them, also in a workbook that has no
	 * archive sheet: each sheet's share is limit / sheet count (limit / 3 for
	 * the Topdesk profile). This is deliberate: the bound does not depend on
	 * what the workbook contains.
	 *
	 * @param string $path The xlsx file, already checked by assertXlsx().
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array<string, mixed> `rows` (list of {sheet, row, cells, uncached}), `importWarnings`
	 *                              (list of {sheet, message}), `date1904` (bool), `archive`
	 *                              ({sheet, present, keyColumnMissing, appIds, uncachedRows}) and `uncachedKeyRows`
	 *                              (source sheet => numbers of the rows dropped as empty because their key is a
	 *                              formula without a cached value; a row with other content is in `rows`, its
	 *                              `uncached` lists the key) and `absentSheets` (the profile's source sheets the
	 *                              workbook does not have, in profile order).
	 *
	 * @throws CmdbImportException WORKBOOK_TOO_LARGE, READER_UNAVAILABLE, NOT_XLSX, NO_SOURCE_SHEET,
	 *                             MISSING_COLUMN or TOO_MANY_ROWS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	public function read(string $path, CmdbImportProfile $profile): array {
		$blank = $this->blankedParts(path: $path, profile: $profile);
		if ($blank === []) {
			return $this->readBounded(path: $path, profile: $profile);
		}

		$copy = (new CmdbWorkbookArchive())->blankedCopy(path: $path, parts: $blank);
		try {
			return $this->readBounded(path: $copy, profile: $profile);
		} finally {
			(new CmdbWorkbookArchive())->removeCopy(path: $copy);
		}
	}//end read()

	/**
	 * Check the workbook's sizes and name the unread sheets whose part is too large to load.
	 *
	 * @param string $path The xlsx file, already checked by assertXlsx().
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array<int, mixed> The parts to blank in a copy of the workbook; empty when none is too large.
	 *
	 * @throws CmdbImportException WORKBOOK_TOO_LARGE or READER_UNAVAILABLE.
	 */
	private function blankedParts(string $path, CmdbImportProfile $profile): array {
		$oversized = (new CmdbWorkbookArchive())->assertUncompressedSize(path: $path, profile: $profile);
		$this->assertAvailable();
		$scanner = $this->newReader(sheetNames: null)->getSecurityScannerOrThrow();
		$workbook = [
			'path'         => $path,
			'oversized'    => $oversized,
			'sourceSheets' => $profile->readSheetNames(),
			'limit'        => $profile->maxPartBytes(),
		];

		return (new CmdbPartReferences())->assertPartSizes(workbook: $workbook, scanner: $scanner);
	}//end blankedParts()

	/**
	 * Refuse a read when PhpSpreadsheet's Xlsx reader is not installed.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException READER_UNAVAILABLE.
	 */
	private function assertAvailable(): void {
		if ($this->isAvailable() === false) {
			throw new CmdbImportException(errorCode: CmdbImportException::READER_UNAVAILABLE, message: 'PhpSpreadsheet Xlsx reader is not available');
		}
	}//end assertAvailable()

	/**
	 * Read the source sheets of a package whose part sizes have been checked.
	 *
	 * @param string $path The xlsx file, or its copy with the oversized unread sheets blanked.
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array<string, mixed> See read().
	 *
	 * @throws CmdbImportException WORKBOOK_TOO_LARGE, NOT_XLSX, NO_SOURCE_SHEET, MISSING_COLUMN or TOO_MANY_ROWS.
	 */
	private function readBounded(string $path, CmdbImportProfile $profile): array {
		$this->assertStringBounds(path: $path, profile: $profile);
		$sheets = $this->sourceSheets(path: $path, profile: $profile);
		$loaded = self::loadedSheets(sheets: $sheets, profile: $profile);
		$limit = $profile->maxRowsPerSheet();
		$this->assertRowSpan(path: $path, sheetNames: $loaded, lastRow: self::lastReadableRow(limit: $limit), limit: $limit);

		$headers = $this->readHeaders(path: $path, parts: ['loaded' => $loaded, 'present' => $sheets['present'], 'profile' => $profile]);
		$values = $this->readValues(parts: ['path' => $path, 'present' => $sheets['present'], 'profile' => $profile] + $headers);
		// A sheet without the key column is not read; the import reports it as missing its key column.
		$values['archive']['keyColumnMissing'] = ($loaded !== $sheets['present'] && $headers['archiveColumns'] === []);
		$values['importWarnings'] = $headers['resolved']['warnings'];
		$values['absentSheets'] = $sheets['absent'];

		return $values;
	}//end readBounded()

	/**
	 * The source sheets the workbook has, plus the archive sheet when it has that too.
	 *
	 * @param array{present: array<int, string>, available: array<int, string>} $sheets See sourceSheets().
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array<int, string>
	 */
	private static function loadedSheets(array $sheets, CmdbImportProfile $profile): array {
		$loaded = $sheets['present'];
		$archiveSheet = $profile->archiveSheetName();
		if ($archiveSheet !== null && in_array($archiveSheet, $sheets['available'], true) === true) {
			$loaded[] = $archiveSheet;
		}

		return $loaded;
	}//end loadedSheets()

	/**
	 * Refuse a package whose shared strings exceed the profile's limits.
	 *
	 * @param string $path The xlsx file.
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException WORKBOOK_TOO_LARGE.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function assertStringBounds(string $path, CmdbImportProfile $profile): void {
		$scanner = $this->newReader(sheetNames: null)->getSecurityScannerOrThrow();
		$bounds = new CmdbWorkbookBounds();
		$bounds->assertSharedStringCount(path: $path, limit: $profile->maxSharedStrings(), scanner: $scanner);
		$bounds->assertReferencedStringBytes(
			path: $path,
			limit: $profile->maxReferencedStringBytes(),
			sheetCount: count($profile->readSheetNames()),
			scanner: $scanner
		);
	}//end assertStringBounds()

	/**
	 * Read the header row of every loaded sheet and resolve the columns to read.
	 *
	 * @param string               $path  The xlsx file.
	 * @param array<string, mixed> $parts `loaded`: the source sheets plus the archive sheet when the workbook has it;
	 *                                    `present`: the source sheets the workbook has; `profile`: the import profile.
	 *
	 * @return array{resolved: array<string, mixed>, archiveColumns: array<string, string>}
	 *
	 * @throws CmdbImportException NO_SOURCE_SHEET or MISSING_COLUMN.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function readHeaders(string $path, array $parts): array {
		$headers = $this->load(path: $path, sheetNames: $parts['loaded'], filter: new CmdbReadFilter(lastRow: 1));
		try {
			$resolved = $this->resolveSheets(spreadsheet: $headers, parts: $parts);
			$archiveColumns = $this->archiveKeyColumns(headers: $headers, parts: $parts);
		} finally {
			$headers->disconnectWorksheets();
		}

		return ['resolved' => $resolved, 'archiveColumns' => $archiveColumns];
	}//end readHeaders()

	/**
	 * The archive sheet's key column, when the workbook has the archive sheet; none otherwise.
	 *
	 * Only the key column of the archive sheet is read; the allowlist does not grow.
	 *
	 * @param object               $headers The workbook, loaded with the header row only.
	 * @param array<string, mixed> $parts   `loaded` and `present` sheets, and the import `profile`.
	 *
	 * @return array<string, string> Column letter => referenced column name.
	 */
	private function archiveKeyColumns(object $headers, array $parts): array {
		$profile = $parts['profile'];
		if ($parts['loaded'] === $parts['present']) {
			return [];
		}

		return $this->resolveColumns(worksheet: $headers->getSheetByName((string)$profile->archiveSheetName()), referenced: [$profile->keyColumn()]);
	}//end archiveKeyColumns()

	/**
	 * Read the resolved columns of the source sheets, and the archive sheet's key column.
	 *
	 * @param array<string, mixed> $parts The path, present sheets, resolved columns, archiveColumns and import profile.
	 *
	 * @return array{rows: array<int, mixed>, archive: array<string, mixed>, uncachedKeyRows: array<string, array<int, int>>, date1904: bool}
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function readValues(array $parts): array {
		['loaded' => $loaded, 'letters' => $letters] = self::valueColumns(parts: $parts);
		$lastRow = self::lastReadableRow(limit: $parts['profile']->maxRowsPerSheet());
		$spreadsheet = $this->load(path: $parts['path'], sheetNames: $loaded, filter: new CmdbReadFilter(lastRow: $lastRow, columns: $letters));
		try {
			return $this->readLoadedValues(spreadsheet: $spreadsheet, parts: $parts);
		} finally {
			$spreadsheet->disconnectWorksheets();
		}
	}//end readValues()

	/**
	 * The sheets the data pass loads and, per sheet, the column letters it reads.
	 *
	 * @param array<string, mixed> $parts See readValues().
	 *
	 * @return array{loaded: array<int, string>, letters: array<string, array<int, string>>}
	 */
	private static function valueColumns(array $parts): array {
		$letters = array_map(static fn (array $columns): array => array_keys($columns), $parts['resolved']['columns']);
		$loaded = $parts['present'];
		if ($parts['archiveColumns'] !== []) {
			$archiveSheet = (string)$parts['profile']->archiveSheetName();
			$letters[$archiveSheet] = array_keys($parts['archiveColumns']);
			$loaded[] = $archiveSheet;
		}

		return ['loaded' => $loaded, 'letters' => $letters];
	}//end valueColumns()

	/**
	 * Read the source rows and the archive sheet's key column from the loaded workbook.
	 *
	 * @param object $spreadsheet The workbook, loaded with the columns valueColumns() names.
	 * @param array<string, mixed> $parts See readValues().
	 *
	 * @return array{rows: array<int, mixed>, archive: array<string, mixed>, uncachedKeyRows: array<string, array<int, int>>, date1904: bool}
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readLoadedValues(object $spreadsheet, array $parts): array {
		$source = $this->readSourceRows(spreadsheet: $spreadsheet, parts: $parts);
		$archive = $this->readArchiveSheet(spreadsheet: $spreadsheet, parts: $parts);

		$date1904 = self::usesDate1904(spreadsheet: $spreadsheet);

		return ['rows' => $source['rows'], 'archive' => $archive, 'uncachedKeyRows' => $source['uncachedKeyRows'], 'date1904' => $date1904];
	}//end readLoadedValues()

	/**
	 * Read the archive sheet's key column; the sheet is only read when it has columns.
	 *
	 * @param object               $spreadsheet The loaded workbook.
	 * @param array<string, mixed> $parts       See readValues(): the profile and the resolved archive columns.
	 *
	 * @return array<string, mixed> The sheet, whether it was present and its app ids and uncached rows.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readArchiveSheet(object $spreadsheet, array $parts): array {
		$profile = $parts['profile'];
		$sheet = (string)$profile->archiveSheetName();
		if ($parts['archiveColumns'] === []) {
			return self::archiveAnswer(sheet: $sheet);
		}

		$plan = new SheetReadPlan(sheetName: $sheet, limit: $profile->maxRowsPerSheet(), columns: $parts['archiveColumns']);
		$read = $this->readRows(worksheet: $spreadsheet->getSheetByName($sheet), plan: $plan);
		$appIds = array_column(array_column($read['rows'], 'cells'), $profile->keyColumn());

		return self::archiveAnswer(sheet: $sheet, found: ['appIds' => $appIds, 'uncachedRows' => $read['unseen']]);
	}//end readArchiveSheet()

	/**
	 * The archive sheet's answer: absent when nothing was read from it, else its app ids and uncached rows.
	 *
	 * @param string               $sheet The archive sheet name.
	 * @param array<string, mixed> $found The app ids and uncached rows read; empty when the sheet was not read.
	 *
	 * @return array<string, mixed>
	 */
	private static function archiveAnswer(string $sheet, array $found=[]): array {
		return [
			'sheet' => $sheet,
			'present' => $found !== [],
			'keyColumnMissing' => false,
			'appIds' => ($found['appIds'] ?? []),
			'uncachedRows' => ($found['uncachedRows'] ?? []),
		];
	}//end archiveAnswer()

	/**
	 * The profile's source sheets that the workbook has, the ones it lacks, and every sheet it has.
	 *
	 * A workbook with only some of the source sheets is read; the import must not take it as the whole CMDB.
	 *
	 * @param string $path The xlsx file.
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array{present: array<int, string>, absent: array<int, string>, available: array<int, string>}
	 *
	 * @throws CmdbImportException NOT_XLSX when the sheet list cannot be read, NO_SOURCE_SHEET when no source sheet is there.
	 */
	private function sourceSheets(string $path, CmdbImportProfile $profile): array {
		$available = $this->listSheetNames(path: $path);
		$expected = $profile->sheetNames();
		$present = array_values(array_intersect($expected, $available));
		if ($present === []) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::NO_SOURCE_SHEET,
				message: 'The workbook holds none of the source sheets',
				details: ['expected' => $expected]
			);
		}

		return ['present' => $present, 'absent' => array_values(array_diff($expected, $available)), 'available' => $available];
	}//end sourceSheets()

	/**
	 * Every sheet name the workbook has.
	 *
	 * @param string $path The xlsx file.
	 *
	 * @return array<int, string>
	 *
	 * @throws CmdbImportException NOT_XLSX when the sheet list cannot be read.
	 */
	private function listSheetNames(string $path): array {
		try {
			return $this->newReader(sheetNames: null)->listWorksheetNames($path);
		} catch (Throwable $e) {
			throw self::notReadable(error: $e);
		}
	}//end listSheetNames()

	/**
	 * The refusal for a workbook the reader cannot read.
	 *
	 * @param Throwable $error What the reader threw.
	 *
	 * @return CmdbImportException NOT_XLSX naming the kind of error.
	 */
	private static function notReadable(Throwable $error): CmdbImportException {
		return new CmdbImportException(
			errorCode: CmdbImportException::NOT_XLSX,
			message: 'The workbook cannot be read: ' . get_class($error),
			previous: $error
		);
	}//end notReadable()

	/**
	 * The data rows of the source sheets, in sheet order, and the rows each sheet dropped as empty.
	 *
	 * @param object               $spreadsheet The spreadsheet, loaded through the data-pass read filter.
	 * @param array<string, mixed> $parts       See readValues(): the profile, the present sheets and their resolved columns.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, uncachedKeyRows: array<string, array<int, int>>}
	 *         The rows (see read()) and, per sheet, the number of each row dropped as empty only because its key
	 *         is a formula without a cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readSourceRows(object $spreadsheet, array $parts): array {
		$profile = $parts['profile'];
		$found = ['rows' => [], 'uncachedKeyRows' => []];
		foreach ($parts['present'] as $sheetName) {
			$columns = $parts['resolved']['columns'][$sheetName];
			$plan = new SheetReadPlan(sheetName: $sheetName, limit: $profile->maxRowsPerSheet(), keyColumn: $profile->keyColumn(), columns: $columns);
			$read = $this->readRows(worksheet: $spreadsheet->getSheetByName($sheetName), plan: $plan);
			array_push($found['rows'], ...$read['rows']);
			if ($read['unseen'] !== []) {
				$found['uncachedKeyRows'][(string) $sheetName] = $read['unseen'];
			}
		}

		return $found;
	}//end readSourceRows()

	/**
	 * Whether the workbook uses the 1904 date system.
	 *
	 * @param object $spreadsheet The spreadsheet.
	 *
	 * @return bool
	 */
	private static function usesDate1904(object $spreadsheet): bool {
		if (method_exists($spreadsheet, 'getExcelCalendar') === false) {
			return false;
		}

		return ((int)$spreadsheet->getExcelCalendar() === 1904);
	}//end usesDate1904()

	/**
	 * The last row number the data pass reads.
	 *
	 * Twice the row limit plus the header row: a sheet may carry empty rows
	 * between its data rows (formatted rows, formulas whose cached value is 0),
	 * but not more of them than it has room for data rows.
	 *
	 * @param int $limit The profile's maximum number of non-empty rows.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public static function lastReadableRow(int $limit): int {
		return ((2 * max(0, $limit)) + 1);
	}//end lastReadableRow()

	/**
	 * Refuse a source sheet whose last used row lies beyond the rows that are read.
	 *
	 * PhpSpreadsheet's worksheet info streams the sheet and counts no cell
	 * objects, so this runs before a sheet is loaded.
	 *
	 * @param string $path The xlsx file.
	 * @param array<int, string> $sheetNames The present source sheets.
	 * @param int $lastRow The last row number that is read.
	 * @param int $limit The profile's maximum number of non-empty rows, for the details.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException NOT_XLSX when the sheets cannot be listed, TOO_MANY_ROWS beyond the last row.
	 */
	private function assertRowSpan(string $path, array $sheetNames, int $lastRow, int $limit): void {
		try {
			$info = $this->newReader(sheetNames: null)->listWorksheetInfo($path);
		} catch (Throwable $e) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::NOT_XLSX,
				message: 'The workbook cannot be read: ' . get_class($e),
				previous: $e
			);
		}

		foreach ($info as $sheet) {
			$name = (string)($sheet['worksheetName'] ?? '');
			if (in_array($name, $sheetNames, true) === true && (int)($sheet['totalRows'] ?? 0) > $lastRow) {
				throw new CmdbImportException(
					errorCode: CmdbImportException::TOO_MANY_ROWS,
					message: 'A source sheet has more rows than the profile allows',
					details: ['sheet' => $name, 'limit' => $limit]
				);
			}
		}
	}//end assertRowSpan()

	/**
	 * A PhpSpreadsheet Xlsx reader in read-data-only mode.
	 *
	 * @param array<int, string>|null $sheetNames The sheets to load, or null for none set.
	 *
	 * @return object
	 */
	private function newReader(?array $sheetNames): object {
		$readerClass = static::READER_CLASS;
		$reader = new $readerClass();
		$reader->setReadDataOnly(true);
		$reader->setReadEmptyCells(false);
		if ($sheetNames !== null) {
			$reader->setLoadSheetsOnly($sheetNames);
		}

		return $reader;
	}//end newReader()

	/**
	 * Load the source sheets through a read filter.
	 *
	 * @param string $path The xlsx file.
	 * @param array<int, string> $sheetNames The present source sheets.
	 * @param CmdbReadFilter $filter Which cells are read.
	 *
	 * @return object The PhpSpreadsheet workbook.
	 *
	 * @throws CmdbImportException NOT_XLSX when the workbook cannot be loaded.
	 */
	private function load(string $path, array $sheetNames, CmdbReadFilter $filter): object {
		$reader = $this->newReader(sheetNames: $sheetNames);
		$reader->setReadFilter($filter);

		try {
			return $reader->load($path);
		} catch (Throwable $e) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::NOT_XLSX,
				message: 'The workbook cannot be loaded: ' . get_class($e),
				previous: $e
			);
		}
	}//end load()

	/**
	 * Normalise a header or column name for matching.
	 *
	 * @param string $header The raw header.
	 *
	 * @return string The normalised name.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public static function normaliseHeader(string $header): string {
		$header = (string)preg_replace('/\s+/u', ' ', trim($header));
		$header = (string)preg_replace('/\s*(?::|⚡)+$/u', '', $header);

		return mb_strtolower(trim($header));
	}//end normaliseHeader()

	/**
	 * Resolve the columns of every present source sheet from its header row.
	 *
	 * Every sheet is resolved before a single data row is read, so a missing
	 * required column stops the import first.
	 *
	 * @param object               $spreadsheet The workbook, loaded with the header row only.
	 * @param array<string, mixed> $parts       `present`: the present source sheets, in profile order; `profile`: the import profile.
	 *
	 * @return array{columns: array<string, array<string, string>>, warnings: array<int, array{sheet: string, column: string, message: string}>}
	 *         Per sheet, column letter => referenced column name; and the import warnings.
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 */
	private function resolveSheets(object $spreadsheet, array $parts): array {
		$profile = $parts['profile'];
		$mapped = $this->packSources(profile: $profile);
		$required = $profile->requiredColumns();
		$found = ['columns' => [], 'warnings' => []];
		foreach ($parts['present'] as $sheetName) {
			$columns = $this->resolveColumns(worksheet: $spreadsheet->getSheetByName($sheetName), referenced: $profile->referencedColumns());
			self::assertRequired(sheetName: $sheetName, absent: array_diff($required, $columns));
			$skip = array_merge($required, $profile->absentColumns(sheetName: $sheetName));
			array_push($found['warnings'], ...self::missingOptionalColumns(sheetName: $sheetName, absent: array_diff($mapped, $columns, $skip)));
			$found['columns'][$sheetName] = $columns;
		}

		return $found;
	}//end resolveSheets()

	/**
	 * Refuse a sheet that lacks a required column.
	 *
	 * @param string            $sheetName The sheet name.
	 * @param array<int,string> $absent    The required columns the sheet lacks, in profile order.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException MISSING_COLUMN naming the first required column that is absent.
	 */
	private static function assertRequired(string $sheetName, array $absent): void {
		if ($absent !== []) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::MISSING_COLUMN,
				message: 'A source sheet lacks a required column',
				details: ['sheet' => $sheetName, 'column' => reset($absent)]
			);
		}
	}//end assertRequired()

	/**
	 * Map the header row to the referenced column names.
	 *
	 * @param object $worksheet The worksheet.
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string> Column letter => referenced column name.
	 */
	private function resolveColumns(object $worksheet, array $referenced): array {
		$wanted = [];
		foreach ($referenced as $column) {
			$wanted[self::normaliseHeader(header: $column)] = $column;
		}

		$columns = [];
		foreach ($this->headers(worksheet: $worksheet) as $letters => $header) {
			$name = $wanted[self::normaliseHeader(header: $header)] ?? null;
			// The first column with a matching header wins.
			if ($name !== null && in_array($name, $columns, true) === false) {
				$columns[$letters] = $name;
			}
		}

		return $columns;
	}//end resolveColumns()

	/**
	 * The header of every column of the first row that has one.
	 *
	 * @param object $worksheet The worksheet.
	 *
	 * @return array<string, string> Column letter => header text.
	 */
	private function headers(object $worksheet): array {
		$cells = new CmdbCellReader();
		$headers = [];
		$lastColumn = $cells->columnIndex(letters: (string)$worksheet->getHighestDataColumn(1));
		for ($index = 1; $index <= $lastColumn; $index++) {
			$letters = $cells->columnLetters(index: $index);
			$header = $cells->headerAt(worksheet: $worksheet, letters: $letters);
			if ($header !== null) {
				$headers[$letters] = $header;
			}
		}

		return $headers;
	}//end headers()

	/**
	 * Read the non-empty data rows of one sheet.
	 *
	 * @param object        $worksheet The worksheet.
	 * @param SheetReadPlan $plan      The sheet name, the row limit, the kept columns and, for a source sheet, the key column.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, unseen: array<int, int>}
	 *         The rows (see read()), and the number of each row that read as empty only because a formula in it has no cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readRows(object $worksheet, SheetReadPlan $plan): array {
		$collector = new SheetRowCollector(plan: $plan);
		$lastRow = (int)$worksheet->getHighestDataRow();
		for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
			$collector->collect(address: new SheetRowAddress(worksheet: $worksheet, columns: $plan->columns, rowNumber: $rowNumber));
		}

		return ['rows' => $collector->rows(), 'unseen' => $collector->unseen()];
	}//end readRows()

	/**
	 * One import warning per pack column a sheet lacks.
	 *
	 * @param string            $sheetName The sheet name.
	 * @param array<int,string> $absent    The sheet-mapped pack sources the sheet lacks, less the required ones and the ones it is known to lack.
	 *
	 * @return array<int, array{sheet: string, column: string, message: string}>
	 */
	private static function missingOptionalColumns(string $sheetName, array $absent): array {
		$warnings = [];
		foreach ($absent as $column) {
			$warnings[] = ['sheet' => $sheetName, 'column' => $column, 'message' => sprintf('Optional column "%s" not found', $column)];
		}

		return $warnings;
	}//end missingOptionalColumns()

	/**
	 * The sources of every sheet-mapped pack field.
	 *
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-1
	 */
	private function packSources(CmdbImportProfile $profile): array {
		$sources = [];
		foreach ($profile->targets() as $target) {
			if ($target !== 'municipality') {
				array_push($sources, ...$this->targetSources(profile: $profile, target: $target));
			}
		}

		$constants = $profile->constantColumns();
		$named = array_filter($sources, fn (string $source): bool => $source !== '' && in_array($source, $constants, true) === false);

		return array_values(array_unique($named));
	}//end packSources()

	/**
	 * The source of every field mapping of one pack target; an unnamed source is an empty string.
	 *
	 * @param CmdbImportProfile $profile The import profile.
	 * @param string            $target  The pack target.
	 *
	 * @return array<int, string>
	 */
	private function targetSources(CmdbImportProfile $profile, string $target): array {
		$sources = [];
		foreach (($profile->pack(target: $target)['fieldMappings'] ?? []) as $mapping) {
			$sources[] = (string)($mapping['source'] ?? '');
		}

		return $sources;
	}//end targetSources()

}//end class
