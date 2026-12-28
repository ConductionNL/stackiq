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
		$blank = $this->partsToBlank(path: $path, profile: $profile);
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
	 * Check the package's size and part sizes, and name the oversized unread parts to blank.
	 *
	 * @param string $path The xlsx file.
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array<int, string> The parts to blank in a copy before the workbook is read; none when all fit.
	 *
	 * @throws CmdbImportException WORKBOOK_TOO_LARGE, READER_UNAVAILABLE or NOT_XLSX.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	private function partsToBlank(string $path, CmdbImportProfile $profile): array {
		$oversized = (new CmdbWorkbookArchive())->assertUncompressedSize(path: $path, profile: $profile);

		if ($this->isAvailable() === false) {
			throw new CmdbImportException(errorCode: CmdbImportException::READER_UNAVAILABLE, message: 'PhpSpreadsheet Xlsx reader is not available');
		}

		$scanner = $this->newReader(sheetNames: null)->getSecurityScannerOrThrow();
		$workbook = ['path' => $path, 'oversized' => $oversized, 'sourceSheets' => $profile->readSheetNames(), 'limit' => $profile->maxPartBytes()];

		return (new CmdbPartReferences())->assertPartSizes(workbook: $workbook, scanner: $scanner);
	}//end partsToBlank()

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

		$headers = $this->readHeaders(path: $path, loaded: $loaded, present: $sheets['present'], profile: $profile);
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
	 * @param string $path The xlsx file.
	 * @param array<int, string> $loaded The source sheets, plus the archive sheet when the workbook has it.
	 * @param array<int, string> $present The source sheets the workbook has.
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array{resolved: array<string, mixed>, archiveColumns: array<string, string>}
	 *
	 * @throws CmdbImportException NO_SOURCE_SHEET or MISSING_COLUMN.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function readHeaders(string $path, array $loaded, array $present, CmdbImportProfile $profile): array {
		$headers = $this->load(path: $path, sheetNames: $loaded, filter: new CmdbReadFilter(lastRow: 1));
		try {
			$resolved = $this->resolveSheets(spreadsheet: $headers, sheetNames: $present, profile: $profile);
			$archiveColumns = [];
			if ($loaded !== $present) {
				// Only the key column of the archive sheet is read; the allowlist does not grow.
				$archiveColumns = $this->resolveColumns(
					worksheet: $headers->getSheetByName((string)$profile->archiveSheetName()),
					referenced: [$profile->keyColumn()]
				);
			}
		} finally {
			$headers->disconnectWorksheets();
		}

		return ['resolved' => $resolved, 'archiveColumns' => $archiveColumns];
	}//end readHeaders()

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

		return [
			'rows' => $source['rows'],
			'archive' => $archive,
			'uncachedKeyRows' => $source['uncachedKeyRows'],
			'date1904' => self::usesDate1904(spreadsheet: $spreadsheet),
		];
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
		$archive = self::absentArchive(sheet: (string)$profile->archiveSheetName());
		if ($parts['archiveColumns'] === []) {
			return $archive;
		}

		$plan = new SheetReadPlan(sheetName: $archive['sheet'], limit: $profile->maxRowsPerSheet());
		$worksheet = $spreadsheet->getSheetByName($archive['sheet']);
		$read = $this->readRows(source: new SheetRowSource(worksheet: $worksheet, columns: $parts['archiveColumns'], plan: $plan));

		return array_merge(
			$archive,
			['present' => true, 'uncachedRows' => $read['unseen'], 'appIds' => array_column(array_column($read['rows'], 'cells'), $profile->keyColumn())]
		);
	}//end readArchiveSheet()

	/**
	 * The archive sheet as the import sees it before it is read: not there, nothing listed.
	 *
	 * @param string $sheet The archive sheet name.
	 *
	 * @return array{sheet: string, present: bool, keyColumnMissing: bool, appIds: array<int, mixed>, uncachedRows: array<int, int>}
	 */
	private static function absentArchive(string $sheet): array {
		return [
			'sheet' => $sheet,
			'present' => false,
			'keyColumnMissing' => false,
			'appIds' => [],
			'uncachedRows' => [],
		];
	}//end absentArchive()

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
		$reader = $this->newReader(sheetNames: null);
		try {
			$available = $reader->listWorksheetNames($path);
		} catch (Throwable $e) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::NOT_XLSX,
				message: 'The workbook cannot be read: ' . get_class($e),
				previous: $e
			);
		}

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
	 * The data rows of the source sheets, in sheet order.
	 *
	 * @param object $spreadsheet The spreadsheet, loaded through the data-pass read filter.
	 * @param array<string, mixed> $parts See readValues(): the profile, the present sheets and their resolved columns.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, uncachedKeyRows: array<string, array<int, int>>} The rows
	 *         (see read()) and, per sheet, the number of each row dropped as empty only because its key is a formula
	 *         without a cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readSourceRows(object $spreadsheet, array $parts): array {
		$profile = $parts['profile'];
		$rows = [];
		$uncachedKeyRows = [];
		foreach ($parts['present'] as $sheetName) {
			$plan = new SheetReadPlan(sheetName: $sheetName, limit: $profile->maxRowsPerSheet(), keyColumn: $profile->keyColumn());
			$columns = $parts['resolved']['columns'][$sheetName];
			$read = $this->readRows(source: new SheetRowSource(worksheet: $spreadsheet->getSheetByName($sheetName), columns: $columns, plan: $plan));
			if ($read['unseen'] !== []) {
				$uncachedKeyRows[(string) $sheetName] = array_values($read['unseen']);
			}

			array_push($rows, ...$read['rows']);
		}

		return ['rows' => $rows, 'uncachedKeyRows' => $uncachedKeyRows];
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
	 * @param object $spreadsheet The workbook, loaded with the header row only.
	 * @param array<int, string> $sheetNames The present source sheets, in profile order.
	 * @param CmdbImportProfile $profile The import profile.
	 *
	 * @return array{columns: array<string, array<string, string>>, warnings: array<int, array{sheet: string, column: string, message: string}>}
	 *         Per sheet, column letter => referenced column name; and the import warnings.
	 *
	 * @throws CmdbImportException MISSING_COLUMN.
	 */
	private function resolveSheets(object $spreadsheet, array $sheetNames, CmdbImportProfile $profile): array {
		$referenced = $profile->referencedColumns();
		$mapped = $this->packSources(profile: $profile);
		$required = $profile->requiredColumns();

		$columnsPerSheet = [];
		$warnings = [];
		foreach ($sheetNames as $sheetName) {
			$worksheet = $spreadsheet->getSheetByName($sheetName);
			$columns = $this->resolveColumns(worksheet: $worksheet, referenced: $referenced);

			foreach ($required as $column) {
				if (in_array($column, $columns, true) === false) {
					throw new CmdbImportException(
						errorCode: CmdbImportException::MISSING_COLUMN,
						message: 'A source sheet lacks a required column',
						details: ['sheet' => $sheetName, 'column' => $column]
					);
				}
			}

			$skip = array_merge($required, $profile->absentColumns(sheetName: $sheetName));
			array_push($warnings, ...self::missingOptionalColumns(sheetName: $sheetName, mapped: $mapped, columns: $columns, skip: $skip));
			$columnsPerSheet[$sheetName] = $columns;
		}

		return ['columns' => $columnsPerSheet, 'warnings' => $warnings];
	}//end resolveSheets()

	/**
	 * Map the header row to the referenced column names.
	 *
	 * @param object $worksheet The worksheet.
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string> Column letter => referenced column name.
	 */
	private function resolveColumns(object $worksheet, array $referenced): array {
		$wanted = self::wantedHeaders(referenced: $referenced);
		$reader = new CmdbCellReader();
		$columns = [];
		$lastColumn = $reader->columnIndex(letters: (string)$worksheet->getHighestDataColumn(1));
		for ($index = 1; $index <= $lastColumn; $index++) {
			$letters = $reader->columnLetters(index: $index);
			$name = self::wantedName(wanted: $wanted, header: $reader->headerAt(worksheet: $worksheet, letters: $letters));
			// The first column with a matching header wins.
			if ($name !== null && in_array($name, $columns, true) === false) {
				$columns[$letters] = $name;
			}
		}

		return $columns;
	}//end resolveColumns()

	/**
	 * The referenced column names keyed by their normalised header.
	 *
	 * @param array<int, string> $referenced The allowlisted column names.
	 *
	 * @return array<string, string>
	 */
	private static function wantedHeaders(array $referenced): array {
		$wanted = [];
		foreach ($referenced as $column) {
			$wanted[self::normaliseHeader(header: $column)] = $column;
		}

		return $wanted;
	}//end wantedHeaders()

	/**
	 * The referenced column name a header stands for, or null for an empty or unwanted header.
	 *
	 * @param array<string, string> $wanted The referenced names keyed by normalised header.
	 * @param string|null $header The header cell's text.
	 *
	 * @return string|null
	 */
	private static function wantedName(array $wanted, ?string $header): ?string {
		if ($header === null) {
			return null;
		}

		return ($wanted[self::normaliseHeader(header: $header)] ?? null);
	}//end wantedName()

	/**
	 * Read the non-empty data rows of one sheet.
	 *
	 * @param SheetRowSource $source The worksheet, its resolved columns and how it is read.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, unseen: array<int, int>}
	 *         The rows (sheet, row, cells and uncached columns each), and the number of each row that read as
	 *         empty only because a formula in it has no cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readRows(SheetRowSource $source): array {
		$rows = [];
		$unseen = [];
		$lastRow = (int)$source->worksheet->getHighestDataRow();
		$cellReader = new CmdbCellReader();
		for ($rowNumber = 2; $rowNumber <= $lastRow; $rowNumber++) {
			$one = $this->readOneRow(source: $source, cellReader: $cellReader, rowNumber: $rowNumber, count: count($rows));
			if ($one['unseen'] === true) {
				$unseen[] = $rowNumber;
			}

			if ($one['row'] !== null) {
				$rows[] = $one['row'];
			}
		}//end for

		return ['rows' => $rows, 'unseen' => $unseen];
	}//end readRows()

	/**
	 * Read one data row: its cells, or that it is empty, and whether it is empty only for an uncached formula.
	 *
	 * @param SheetRowSource $source     The worksheet, its resolved columns and how it is read.
	 * @param CmdbCellReader $cellReader The cell reader shared by the rows of the sheet.
	 * @param int            $rowNumber  The row to read.
	 * @param int            $count      The rows collected so far.
	 *
	 * @return array{row: array<string, mixed>|null, unseen: bool}
	 *         The row (null when it is empty), and whether it reads as empty only because a formula in it has
	 *         no cached value.
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private function readOneRow(SheetRowSource $source, CmdbCellReader $cellReader, int $rowNumber, int $count): array {
		$read = $cellReader->readRow(
			address: new SheetRowAddress(worksheet: $source->worksheet, columns: $source->columns, rowNumber: $rowNumber)
		);
		if ($read['empty'] === true) {
			$unseen = $cellReader->uncachedAt(uncached: $read['uncached'], keyColumn: $source->plan->keyColumn) === true;
			return ['row' => null, 'unseen' => $unseen];
		}

		self::assertRowRoom(count: $count, plan: $source->plan);
		return [
			'row'    => ['sheet' => $source->plan->sheetName, 'row' => $rowNumber, 'cells' => $read['cells'], 'uncached' => $read['uncached']],
			'unseen' => false,
		];
	}//end readOneRow()

	/**
	 * Refuse another row when the sheet already holds the most rows the profile allows.
	 *
	 * @param int $count The rows collected so far.
	 * @param SheetReadPlan $plan The sheet name and the most rows a sheet may hold.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException TOO_MANY_ROWS.
	 */
	private static function assertRowRoom(int $count, SheetReadPlan $plan): void {
		if ($count < $plan->limit) {
			return;
		}

		throw new CmdbImportException(
			errorCode: CmdbImportException::TOO_MANY_ROWS,
			message: 'A source sheet has more rows than the profile allows',
			details: ['sheet' => $plan->sheetName, 'limit' => $plan->limit]
		);
	}//end assertRowRoom()

	/**
	 * One import warning per pack column a sheet lacks, except the ones to skip.
	 *
	 * @param string $sheetName The sheet name.
	 * @param array<int, string> $mapped The sheet-mapped pack sources.
	 * @param array<string, string> $columns The sheet's resolved columns.
	 * @param array<int, string> $skip Required columns and the columns the sheet is known to lack.
	 *
	 * @return array<int, array{sheet: string, column: string, message: string}>
	 */
	private static function missingOptionalColumns(string $sheetName, array $mapped, array $columns, array $skip): array {
		$warnings = [];
		foreach ($mapped as $column) {
			if (in_array($column, $columns, true) === false && in_array($column, $skip, true) === false) {
				$warnings[] = ['sheet' => $sheetName, 'column' => $column, 'message' => sprintf('Optional column "%s" not found', $column)];
			}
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
		$constants = $profile->constantColumns();
		$sources = [];
		foreach ($profile->targets() as $target) {
			if ($target === 'municipality') {
				continue;
			}

			foreach (($profile->pack(target: $target)['fieldMappings'] ?? []) as $mapping) {
				$sources[] = (string)($mapping['source'] ?? '');
			}
		}

		return array_values(
			array_unique(
				array_filter(
					$sources,
					fn (string $source): bool => $source !== '' && in_array($source, $constants, true) === false
				)
			)
		);
	}//end packSources()

}//end class
