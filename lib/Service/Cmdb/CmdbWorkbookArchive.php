<?php

/**
 * Archive checks and copies for CMDB workbooks.
 *
 * The zip-level work the workbook reader needs before it parses anything: the
 * file must be an xlsx package, its uncompressed size must be within bounds,
 * and an oversized unread sheet is blanked in a temporary copy.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use Throwable;
use ZipArchive;

/**
 * Zip-level checks and temporary copies of an xlsx workbook.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
class CmdbWorkbookArchive {

	/**
	 * What an oversized unread sheet becomes in the copy the reader reads.
	 */
	private const EMPTY_WORKSHEET = '<?xml version="1.0" encoding="UTF-8"?>'
		. '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData/></worksheet>';

	/**
	 * The ZIP local-file-header signature every xlsx package starts with.
	 */
	private const ZIP_SIGNATURE = "PK\x03\x04";

	/**
	 * Refuse a file that does not start with the ZIP signature.
	 *
	 * @param string $path The file.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException NOT_XLSX when the file is not a ZIP package.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertZipSignature(string $path): void {
		$head = false;
		if (is_file($path) === true && is_readable($path) === true) {
			$head = file_get_contents($path, false, null, 0, 4);
		}

		if ($head !== self::ZIP_SIGNATURE) {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The file is not a ZIP package');
		}
	}//end assertZipSignature()

	/**
	 * Refuse a ZIP package that holds no xl/workbook.xml.
	 *
	 * @param string $path The ZIP package.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException NOT_XLSX when the package cannot be opened or holds no workbook.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertWorkbookPart(string $path): void {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The ZIP package cannot be opened');
		}

		$hasWorkbook = ($zip->locateName('xl/workbook.xml') !== false);
		$zip->close();

		if ($hasWorkbook === false) {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The package holds no xl/workbook.xml');
		}
	}//end assertWorkbookPart()

	/**
	 * A copy of the package in which each named part is an empty worksheet; the caller removes it.
	 *
	 * Every entry under one of the names is replaced, so PhpSpreadsheet can
	 * reach at most an empty sheet through it, whichever way it resolves a
	 * target to that name.
	 *
	 * @param string $path The xlsx file.
	 * @param array<int, string> $parts The names of the parts to blank.
	 *
	 * @return string The copy's path, ending in .xlsx.
	 *
	 * @throws CmdbImportException NOT_XLSX when the copy cannot be written.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function blankedCopy(string $path, array $parts): string {
		$copy = $this->temporaryCopy(path: $path);
		$zip = new ZipArchive();
		if ($zip->open($copy) !== true) {
			unlink($copy);
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The ZIP package cannot be opened');
		}

		$this->deleteParts(zip: $zip, parts: $parts);
		foreach (array_unique($parts) as $part) {
			$zip->addFromString($part, self::EMPTY_WORKSHEET);
		}

		if ($zip->close() === false) {
			unlink($copy);
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The workbook cannot be copied for reading');
		}

		return $copy;
	}//end blankedCopy()

	/**
	 * Delete every named part from an open ZIP package.
	 *
	 * @param ZipArchive $zip The open package.
	 * @param array<int, string> $parts The part names to delete.
	 *
	 * @return void
	 */
	private function deleteParts(ZipArchive $zip, array $parts): void {
		for ($index = ($zip->numFiles - 1); $index >= 0; $index--) {
			if (in_array((string)$zip->getNameIndex($index), $parts, true) === true) {
				$zip->deleteIndex($index);
			}
		}
	}//end deleteParts()

	/**
	 * A copy of the file in the temporary directory, removed at the end of the request at the latest.
	 *
	 * The copy holds the upload, so it is also removed when the request dies
	 * (memory or time limit) before read() removes it.
	 *
	 * @param string $path The xlsx file.
	 *
	 * @return string The copy's path, ending in .xlsx.
	 *
	 * @throws CmdbImportException NOT_XLSX when the copy cannot be written.
	 */
	private function temporaryCopy(string $path): string {
		$base = tempnam(sys_get_temp_dir(), 'cmdb-read-');
		if ($base === false) {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The workbook cannot be copied for reading');
		}

		$copy = $base . '.xlsx';
		if (rename($base, $copy) === false) {
			unlink($base);
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The workbook cannot be copied for reading');
		}

		register_shutdown_function(function () use ($copy): void {
			$this->removeCopy(path: $copy);
		});
		if (copy($path, $copy) === false) {
			unlink($copy);
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The workbook cannot be copied for reading');
		}

		return $copy;
	}//end temporaryCopy()

	/**
	 * Remove a copy made by temporaryCopy(), if it is still there.
	 *
	 * Called by read() once the copy is read, and by the shutdown function
	 * when the request dies first; after read(), the latter finds nothing.
	 *
	 * @param string $path The copy's path.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function removeCopy(string $path): void {
		if (is_file($path) === true) {
			unlink($path);
		}
	}//end removeCopy()

	/**
	 * Refuse a package whose parts together unpack to more than the limit, and list the parts beyond the part limit.
	 *
	 * The sizes are the uncompressed sizes the ZIP directory declares; libzip
	 * never inflates a part beyond its declared size. A part beyond the part
	 * limit is refused later, by CmdbPartReferences, unless only sheets the
	 * import does not read refer to it.
	 *
	 * @param string $path The xlsx file.
	 * @param CmdbImportProfile $profile The import profile: its unpacked-bytes limit for all parts together,
	 *                                   and for one part the import parses.
	 *
	 * @return array<string, int> Part name => unpacked size, for every part beyond the part limit.
	 *
	 * @throws CmdbImportException NOT_XLSX when the package cannot be opened, WORKBOOK_TOO_LARGE above the limit.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertUncompressedSize(string $path, CmdbImportProfile $profile): array {
		$limit = $profile->maxUncompressedBytes();
		$sizes = $this->partSizes(path: $path, limit: $limit);
		if (array_sum(array_column($sizes, 'size')) > $limit) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::WORKBOOK_TOO_LARGE,
				message: 'The workbook unpacks to more bytes than the profile allows',
				details: ['maxUncompressedBytes' => $limit]
			);
		}

		return $this->oversizedParts(sizes: $sizes, partLimit: $profile->maxPartBytes());
	}//end assertUncompressedSize()

	/**
	 * The declared name and unpacked size of each part, until their sum passes the limit.
	 *
	 * @param string $path The xlsx file.
	 * @param int $limit The maximum number of unpacked bytes of all parts together.
	 *
	 * @return array<int, array{name: string, size: int}> One entry per part read, in package order.
	 *
	 * @throws CmdbImportException NOT_XLSX when the package or one of its parts cannot be read.
	 */
	private function partSizes(string $path, int $limit): array {
		$zip = new ZipArchive();
		if ($zip->open($path, ZipArchive::RDONLY) !== true) {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'The ZIP package cannot be opened');
		}

		$sizes = [];
		$total = 0;
		for ($index = 0; $index < $zip->numFiles && $total <= $limit; $index++) {
			$stat = $this->statPart(zip: $zip, index: $index);
			$sizes[] = ['name' => (string)$stat['name'], 'size' => (int)$stat['size']];
			$total += (int)$stat['size'];
		}

		$zip->close();
		return $sizes;
	}//end partSizes()

	/**
	 * The directory entry of one part; closes the package and refuses it when the entry cannot be read.
	 *
	 * @param ZipArchive $zip The open package.
	 * @param int $index The part's index.
	 *
	 * @return array<string, mixed> The entry, as ZipArchive::statIndex() returns it.
	 *
	 * @throws CmdbImportException NOT_XLSX when the entry cannot be read.
	 */
	private function statPart(ZipArchive $zip, int $index): array {
		$stat = $zip->statIndex($index);
		if ($stat === false) {
			$zip->close();
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_XLSX, message: 'A part of the ZIP package cannot be read');
		}

		return $stat;
	}//end statPart()

	/**
	 * The parts whose unpacked size is beyond the part limit.
	 *
	 * @param array<int, array{name: string, size: int}> $sizes The parts, as partSizes() lists them.
	 * @param int $partLimit The maximum number of unpacked bytes of one part the import parses.
	 *
	 * @return array<string, int> Part name => unpacked size.
	 */
	private function oversizedParts(array $sizes, int $partLimit): array {
		$oversized = [];
		foreach ($sizes as $part) {
			if ($part['size'] > $partLimit) {
				$oversized[$part['name']] = $part['size'];
			}
		}

		return $oversized;
	}//end oversizedParts()
}//end class
