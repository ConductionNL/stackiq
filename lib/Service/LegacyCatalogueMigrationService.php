<?php

/**
 * Legacy catalogue migration service
 *
 * Brings over what an organisation registered in the previous Softwarecatalogus: reads its export with the
 * `vng-swc` import profile and previews, per row, whether the supplier, product and version match what stackiq
 * holds or are to be created. The preview writes nothing.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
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

namespace OCA\Stackiq\Service;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Kernel\Contracts\OpenRegisterLookupInterface;
use OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueMatcher;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueOpenRegister;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueRowMapper;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueWriter;
use OCP\IUserSession;

/**
 * The preview of an export from the previous Softwarecatalogus.
 *
 * Only a member of an active organisation who may create usages previews; the check runs before the file is read.
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 */
class LegacyCatalogueMigrationService {

	/**
	 * The decision for a row that names no version.
	 */
	public const NONE = 'none';

	/**
	 * Constructor.
	 *
	 * @param LegacyCatalogueOpenRegister $openRegister The right to create usages, the candidates, the engine and the profile.
	 * @param IUserSession                $userSession  The caller.
	 * @param OpenRegisterLookupInterface $lookup       The caller's active organisation.
	 * @param CmdbWorkbookReader|null     $reader       The workbook reader; null builds one.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function __construct(
		private readonly LegacyCatalogueOpenRegister $openRegister,
		private readonly IUserSession $userSession,
		private readonly OpenRegisterLookupInterface $lookup,
		private ?CmdbWorkbookReader $reader = null,
	) {
	}//end __construct()

	/**
	 * Refuse unless the caller is a member of an active organisation who may create usages. Fails closed.
	 *
	 * @return string The uuid of the caller's active organisation.
	 *
	 * @throws CmdbImportException FORBIDDEN (403).
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function assertMayImport(): string {
		$organisation = null;
		$allowed = false;
		if ($this->userSession->getUser() !== null) {
			$organisation = $this->lookup->activeOrganisationUuid();
			$allowed = ($organisation !== null && $organisation !== '' && $this->openRegister->mayCreateUsages() === true);
		}

		if ($allowed === false) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::FORBIDDEN,
				message: 'Only a member of an active organisation who may create usages may bring over an export'
			);
		}

		return (string)$organisation;
	}//end assertMayImport()

	/**
	 * The largest export the profile accepts, in bytes.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function maxFileBytes(): int {
		return $this->openRegister->profile()->maxFileBytes();
	}//end maxFileBytes()

	/**
	 * Preview an export: per row the match or create decision for supplier, product and version. Writes nothing.
	 *
	 * @param string $path The uploaded file.
	 * @param string $fileName The name the client gave it.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, summary: array<string, mixed>, warnings: array<int, mixed>}
	 *
	 * @throws CmdbImportException FORBIDDEN before the file is read; NOT_XLSX, MISSING_COLUMN and the other read errors.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function preview(string $path, string $fileName): array {
		$this->assertMayImport();
		$read = $this->read(path: $path, fileName: $fileName);

		$preview = $this->previewRows(rows: ($read['rows'] ?? []));
		$preview['warnings'] = array_values(($read['warnings'] ?? []));
		return $preview;
	}//end preview()

	/**
	 * Bring over an export: create or update the organisation's usages, creating unmatched suppliers, products and
	 * versions as concepts, and count what was created, updated and skipped.
	 *
	 * The export is sent again with the rows the user left out in the preview; the preview writes nothing, so the
	 * same file decides the same way. A second run of the same export updates instead of duplicating.
	 *
	 * @param string $path The uploaded file.
	 * @param string $fileName The name the client gave it.
	 * @param array<int, string> $leftOut The previous catalogue ids the user left out.
	 *
	 * @return array{created: int, updated: int, skipped: int, skippedRows: array<int, array<string, mixed>>}
	 *
	 * @throws CmdbImportException FORBIDDEN before the file is read; the read errors as preview().
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-3
	 */
	public function apply(string $path, string $fileName, array $leftOut): array {
		$consumer = $this->assertMayImport();
		$rows = $this->previewRows(rows: ($this->read(path: $path, fileName: $fileName)['rows'] ?? []))['rows'];
		$writer = $this->openRegister->writer();

		$result = ['created' => 0, 'updated' => 0, 'skipped' => 0, 'skippedRows' => []];
		$seen = [];
		foreach ($rows as $row) {
			$reason = self::skipReason(row: $row, leftOut: $leftOut, seen: $seen);
			$seen[$row['legacyId']] = true;
			$outcome = self::written(writer: $writer, subject: ['row' => $row, 'consumer' => $consumer, 'reason' => $reason]);
			$result  = self::tally(result: $result, entry: ['row' => $row, 'outcome' => $outcome]);
		}

		return $result;
	}//end apply()

	/**
	 * What became of a row: written by the writer, or skipped with its reason.
	 *
	 * @param LegacyCatalogueWriter $writer  The writer.
	 * @param array<string, mixed>  $subject `row` (the previewed row), `consumer` (the caller's active organisation)
	 *                                       and `reason` (why the row is not written, or null when it is).
	 *
	 * @return array<string, mixed> `outcome` and, when skipped, `reason`.
	 */
	private static function written(LegacyCatalogueWriter $writer, array $subject): array {
		if ($subject['reason'] !== null) {
			return ['outcome' => 'skipped', 'reason' => $subject['reason']];
		}

		return $writer->write(row: $subject['row'], consumer: $subject['consumer']);
	}//end written()

	/**
	 * The running counts with one row's outcome added; a skipped row is listed with its reason.
	 *
	 * @param array<string, mixed> $result The counts so far.
	 * @param array<string, mixed> $entry  `row` (the previewed row) and `outcome` (what became of it: `outcome` and, when skipped, `reason`).
	 *
	 * @return array<string, mixed>
	 */
	private static function tally(array $result, array $entry): array {
		$row              = $entry['row'];
		$outcome          = $entry['outcome'];
		$counter          = (string) $outcome['outcome'];
		$result[$counter] = ((int) $result[$counter]) + 1;
		if ($counter === 'skipped') {
			$result['skippedRows'][] = ['row' => $row['row'], 'legacyId' => $row['legacyId'], 'reason' => $outcome['reason'], 'errors' => $row['errors']];
		}

		return $result;
	}//end tally()

	/**
	 * Why a row is not written, or null when it is.
	 *
	 * @param array<string, mixed> $row The previewed row.
	 * @param array<int, string> $leftOut The ids the user left out.
	 * @param array<string, bool> $seen The ids of the rows before it.
	 *
	 * @return string|null `mapping` (a required value is empty), `no-id`, `left-out` or `repeated-id`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-3
	 */
	private static function skipReason(array $row, array $leftOut, array $seen): ?string {
		$reasons = [
			'mapping' => $row['skipped'] === true,
			'no-id' => $row['legacyId'] === '',
			'left-out' => in_array($row['legacyId'], $leftOut, true),
			'repeated-id' => isset($seen[$row['legacyId']]),
		];
		foreach ($reasons as $reason => $applies) {
			if ($applies === true) {
				return $reason;
			}
		}

		return null;
	}//end skipReason()

	/**
	 * Read the export with the profile.
	 *
	 * @param string $path The uploaded file.
	 * @param string $fileName The name the client gave it.
	 *
	 * @return array<string, mixed> The reader's `rows` and `warnings`.
	 *
	 * @throws CmdbImportException NOT_XLSX, MISSING_COLUMN and the other read errors.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-3
	 */
	private function read(string $path, string $fileName): array {
		$profile = $this->openRegister->profile();
		$profile->load();
		$reader = $this->reader();
		$reader->assertXlsx(path: $path, fileName: $fileName);
		return $reader->read(path: $path, profile: $profile);
	}//end read()

	/**
	 * The preview of rows as the workbook reader returns them.
	 *
	 * @param array<int, array<string, mixed>> $rows Rows with `sheet`, `row` and `cells`.
	 *
	 * @return array{rows: array<int, array<string, mixed>>, summary: array<string, mixed>}
	 *
	 * @throws CmdbImportException NOT_CONFIGURED or MAPPING_UNAVAILABLE.
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	public function previewRows(array $rows): array {
		$mapper = new LegacyCatalogueRowMapper(profile: $this->openRegister->profile(), engine: $this->openRegister->engine());
		$mapped = array_map(static fn (array $row): array => $mapper->map(row: $row), $rows);

		$matchable = array_values(array_filter($mapped, static fn (array $row): bool => $row['skipped'] === false));
		$candidates = $this->openRegister->candidates()->forRows(rows: array_column($matchable, 'match'));
		$matcher = new LegacyCatalogueMatcher(
			organisations: $candidates['organisations'], modules: $candidates['modules'],
			versions: $candidates['versions']
		);

		$preview = [];
		foreach ($mapped as $row) {
			$preview[] = self::decided(row: $row, matcher: $matcher);
		}

		return ['rows' => $preview, 'summary' => self::summary(rows: $preview)];
	}//end previewRows()

	/**
	 * A mapped row with the matcher's decisions, as the preview answers it.
	 *
	 * @param array<string, mixed> $row The mapped row.
	 * @param LegacyCatalogueMatcher $matcher The matcher.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private static function decided(array $row, LegacyCatalogueMatcher $matcher): array {
		$match     = $row['match'];
		$decisions = self::decisionsOf(row: $row, matcher: $matcher);

		return [
			'sheet' => $row['sheet'],
			'row' => $row['row'],
			'legacyId' => $row['legacyId'],
			'supplier' => array_merge(['name' => $match['supplierName'], 'kvk' => $match['supplierKvk']], $decisions['supplier']),
			'product' => array_merge(['name' => $match['product']], $decisions['product']),
			'version' => array_merge(['number' => $match['version']], $decisions['version']),
			'usage' => $row['records']['usage'],
			'errors' => $row['errors'],
			'skipped' => $row['skipped'],
		];
	}//end decided()

	/**
	 * The matcher's decision per supplier, product and version of a row; none for a skipped row, and none for a missing version.
	 *
	 * @param array<string, mixed> $row The mapped row.
	 * @param LegacyCatalogueMatcher $matcher The matcher.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function decisionsOf(array $row, LegacyCatalogueMatcher $matcher): array {
		$none      = ['decision' => self::NONE, 'id' => null];
		$decisions = ['supplier' => $none, 'product' => $none, 'version' => $none];
		if ($row['skipped'] === false) {
			$decisions = $matcher->decide(row: $row['match']);
		}

		if ($row['match']['version'] === '') {
			$decisions['version'] = $none;
		}

		return $decisions;
	}//end decisionsOf()

	/**
	 * The counts of a preview: rows, skipped rows, and per object the matched and created ones.
	 *
	 * @param array<int, array<string, mixed>> $rows The previewed rows.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private static function summary(array $rows): array {
		$summary = ['rows' => count($rows), 'skipped' => 0];
		foreach (['supplier', 'product', 'version'] as $object) {
			$summary[$object] = [LegacyCatalogueMatcher::MATCHED => 0, LegacyCatalogueMatcher::CREATE => 0];
		}

		foreach ($rows as $row) {
			if ($row['skipped'] === true) {
				$summary['skipped']++;
				continue;
			}

			$summary = self::countDecisions(summary: $summary, row: $row);
		}

		return $summary;
	}//end summary()

	/**
	 * Add the decisions of one previewed row to the summary.
	 *
	 * @param array<string, mixed> $summary The summary so far.
	 * @param array<string, mixed> $row     A previewed row that is not skipped.
	 *
	 * @return array<string, mixed> The summary with the row counted.
	 */
	private static function countDecisions(array $summary, array $row): array {
		foreach (['supplier', 'product', 'version'] as $object) {
			$decision = $row[$object]['decision'];
			if (isset($summary[$object][$decision]) === true) {
				$summary[$object][$decision]++;
			}
		}

		return $summary;
	}//end countDecisions()

	/**
	 * The workbook reader.
	 *
	 * @return CmdbWorkbookReader
	 *
	 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
	 */
	private function reader(): CmdbWorkbookReader {
		if ($this->reader === null) {
			$this->reader = new CmdbWorkbookReader();
		}

		return $this->reader;
	}//end reader()
}//end class
