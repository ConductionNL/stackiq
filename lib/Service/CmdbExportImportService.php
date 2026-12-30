<?php

/**
 * CMDB export import service.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Turns a TOPdesk CMDB export (xlsx) into stackiq objects for one
 * municipality (openspec/changes/cmdb-export-import). Every application row
 * of the CMDB sheets ("Onbeh Applicaties CMDB", "Beheerde Applicaties
 * CMDB") becomes, or updates, a `module` with its vendor `organization`
 * (type Supplier), a `usage` that links it to the municipality, and a
 * `contactPerson` for its owner, resolved through Nextcloud Contacts. Rows
 * are matched on `externalKey` = `topdesk:<municipality uuid>:<APPID>` (the
 * APPID in lower case), so a
 * second import of a newer export updates the same records.
 *
 * What each column becomes is declarative: the migration packs under
 * `lib/Settings/cmdb-import/`, executed by OpenRegister's
 * `MigrationPack\MappingEngine` (ADR-031). This class is the imperative glue
 * around the file: reading it, splitting a row over four linked objects,
 * resolving contacts, progress and cancel. Every read and write goes through
 * OpenRegister's `ObjectServiceInterface` (ADR-022).
 *
 * Rules stated once and enforced here:
 * - A module matches on `externalKey`, but only when the municipality
 *   uses it or no organisation does yet; a usage on (consumer, module); a
 *   manufacturer on its normalised name, a Municipality of that name before
 *   a Supplier, so a municipality that builds its own applications stays one
 *   organisation; a contact person on (contactsUid, organization). An organisation that was merged away
 *   (status `merged`) or is `Inactive` is never matched by name.
 * - `publicationDate` is set to the import's start on create, unless the
 *   admin chose not to publish (`publish` false), and never written on
 *   update; neither is `depublicationDate`.
 * - Records missing from a newer export are left untouched with
 *   `missingRecords` `keep`. With `archive` (the default) the municipality's
 *   usages and their modules are reconciled after the last row: archived
 *   when the APPID is on the archive sheet, soft-deleted when it is on no
 *   sheet, archived only when the workbook has no archive sheet, the sheet
 *   has no APPID column or an APPID in it has no cached value
 *   (openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation, design D5). A
 *   module or usage matched among archived or soft-deleted objects is
 *   unarchived or restored before it is updated, never duplicated.
 * - Owners become contact persons, never Nextcloud user accounts, and no
 *   report entry or log line carries an owner name or e-mail address.
 * - One import runs per register at a time: every match is find-then-create,
 *   so two interleaved runs would each create the same records.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeImmutable;
use DateTimeZone;
use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Object\ObjectStateRequest;
use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Kernel\Contracts\CmdbExportImportServiceInterface;
use OCA\Stackiq\Kernel\LogSafeMessage;
use OCA\Stackiq\Service\Cmdb\CmdbColumnKinds;
use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\Cmdb\CmdbImportReport;
use OCA\Stackiq\Service\Cmdb\CmdbImportRequest;
use OCA\Stackiq\Service\Cmdb\CmdbImportRow;
use OCA\Stackiq\Service\Cmdb\CmdbImportRun;
use OCA\Stackiq\Service\Cmdb\CmdbMatchSchema;
use OCA\Stackiq\Service\Cmdb\CmdbOwnerIdentity;
use OCA\Stackiq\Service\Cmdb\CmdbOwnerLookup;
use OCA\Stackiq\Service\Cmdb\CmdbRowNormaliser;
use OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader;
use OCA\Stackiq\Service\Cmdb\OpenRegisterInstance;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IL10N;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * Imports a TOPdesk CMDB export for one municipality.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
 *
 * @phpstan-type ArchiveSheet array{sheet: string, present: bool, keyColumnMissing: bool, uncachedRows: array<int, int>, keys: array<string, true>}
 *
 * @phpstan-type ScopeExtra array{schemaKey: string, uuid: string, state: array{archived: bool, deleted: bool}}
 * @phpstan-type ScopeStates array<string, array{archived: bool, deleted: bool}>
 * @phpstan-type ScopeEntry array{key: string, usage: object, module: object, states: ScopeStates, extras?: array<int, ScopeExtra>}
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One import run resolves four linked
 * object kinds per row (supplier, module, owners, usage), each with its own match rule,
 * create-only fields and run cache. Splitting them over several classes would hand the
 * same run state from class to class without making any one rule simpler to read.
 * @SuppressWarnings(PHPMD.TooManyFields) The run caches are one field per matched kind.
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Reader, normaliser, profile, report,
 * contacts, progress and OpenRegister are the import's collaborators by design.
 * @SuppressWarnings(PHPMD.TooManyMethods) Each match rule and each step of a row is its own
 * small method; merging them back would only make the steps longer.
 * @SuppressWarnings(PHPMD.ExcessiveClassLength) Most of the length is docblocks that state
 * the matching rules; the code itself is under the threshold.
 */
class CmdbExportImportService implements CmdbExportImportServiceInterface {
	/**
	 * The ProgressTracker operation type of an import.
	 */
	public const OPERATION_TYPE = 'cmdb_import';

	/**
	 * Operation ids a client may choose; anything else gets a generated id.
	 *
	 * `\z`, not `$`: `$` also matches before a trailing newline, which would
	 * let "cmdb-12345678\n" through as a cache key.
	 */
	public const OPERATION_ID_PATTERN = '/^cmdb-[A-Za-z0-9-]{8,64}\z/';

	/**
	 * OpenRegister's migration-pack mapping engine (not a public contract).
	 */
	public const ENGINE_CLASS = 'OCA\OpenRegister\Service\MigrationPack\MappingEngine';

	/**
	 * OpenRegister's schema mapper (not a public contract).
	 */
	public const SCHEMA_MAPPER_CLASS = 'OCA\OpenRegister\Db\SchemaMapper';

	/**
	 * OpenRegister's archive handler, behind POST and DELETE .../archive (not a public contract).
	 */
	public const ARCHIVE_HANDLER_CLASS = 'OCA\OpenRegister\Service\Object\ArchiveHandler';

	/**
	 * OpenRegister's object mapper, whose restoreObject() empties the trash of one object (not a public contract).
	 */
	public const OBJECT_MAPPER_CLASS = 'OCA\OpenRegister\Db\MagicMapper';

	/**
	 * The start of every archive reason the import writes, so the audit trail says who archived and why.
	 */
	private const REASON_PREFIX = 'cmdb-import: ';

	/**
	 * The search lens that lists the archive alone (OpenRegister's `_archived=true`).
	 *
	 * The state of a stored object is read from the lens that found it, never
	 * from the archive marker of a search result: OpenRegister's list search
	 * does not hydrate that marker (design D9).
	 *
	 * @var array<string, string>
	 */
	private const ARCHIVED_LENS = ['_archived' => 'true'];

	/**
	 * The state of an object found without a lens.
	 *
	 * @var array{archived: bool, deleted: bool}
	 */
	private const STATE_WORKING = ['archived' => false, 'deleted' => false];

	/**
	 * The state of an object found with ARCHIVED_LENS.
	 *
	 * @var array{archived: bool, deleted: bool}
	 */
	private const STATE_ARCHIVED = ['archived' => true, 'deleted' => false];

	/**
	 * The state of an object found in the trash; whether it was archived too is read when it is restored.
	 *
	 * @var array{archived: bool, deleted: bool}
	 */
	private const STATE_DELETED = ['archived' => false, 'deleted' => true];

	/**
	 * The properties every match search and the module key rely on, per schema.
	 *
	 * OpenRegister answers a filter on a property its schema does not declare
	 * with no rows, not an error; without these the import would create a
	 * duplicate of every record instead of matching it. `applicationType` is
	 * not matched on, but it arrives with the same module version (0.3.8) as
	 * the write rule below, so its absence marks an outdated module schema.
	 *
	 * @var array<string, array<int, string>>
	 */
	private const MATCH_PROPERTIES = [
		'module' => ['externalKey', 'externalId', 'externalNumber', 'applicationType'],
		'organization' => ['name', 'type'],
		'usage' => ['consumer', 'module'],
		'contactPerson' => ['contactsUid', 'organization'],
	];

	/**
	 * Wall-clock seconds an import may run, below the default 3600 s lifetime of a Nextcloud lock.
	 */
	public const TIME_LIMIT_SECONDS = 3000;

	/**
	 * The update rule a property must carry, per schema: property => the group that alone may change it.
	 *
	 * Only an admin may change `module.externalKey` outside the import; the
	 * conflict and ownership model relies on that, so a module schema without
	 * the rule (before 0.3.8) is outdated.
	 *
	 * @var array<string, array<string, string>>
	 */
	private const REQUIRED_UPDATE_RULES = [
		'module' => ['externalKey' => 'admin'],
	];

	/**
	 * The most report rows stored with the operation in the distributed cache; the counts are always kept.
	 */
	public const STORED_REPORT_ROWS = 500;

	/**
	 * What the progress entry of a failed run says: a code and a generic message.
	 *
	 * The entry is readable by everyone who may follow the operation, and an
	 * exception message can quote cell values or person data, so it is never stored.
	 */
	public const FAILED_RUN_MESSAGE = 'IMPORT_FAILED: The import stopped unexpectedly. The details are in the Nextcloud log.';

	/**
	 * The URI of the importing admin's address book that new owner contacts go into.
	 */
	public const OWNER_ADDRESS_BOOK_URI = 'stackiq-cmdb-owners';

	/**
	 * The lock an import holds for its register, so imports never interleave.
	 */
	private const LOCK_PREFIX = 'stackiq/cmdb-import/register-';

	/**
	 * Organisation statuses a name never matches: a merge tombstone, and a retired organisation.
	 *
	 * @var array<int, string>
	 */
	private const UNMATCHED_STATUSES = ['merged', 'Inactive'];

	/**
	 * How many row numbers an archive-sheet warning names before it cuts the list.
	 *
	 * @var int
	 */
	private const WARNED_ROWS = 10;

	/**
	 * Page size for loading the organisations a name may match.
	 */
	private const PAGE_SIZE = 500;

	/**
	 * The mapping engine of the current run.
	 *
	 * @var object|null
	 */
	private ?object $engine = null;

	/**
	 * OpenRegister and the register/schema ids of the current run.
	 *
	 * @var array{objectService: ObjectServiceInterface, register: int, module: int, organization: int, usage: int, contactPerson: int}|null
	 */
	private ?array $coordinates = null;

	/**
	 * Manufacturer organisations by normalised name, loaded once per run.
	 *
	 * @var array<string, string>|null
	 */
	private ?array $suppliers = null;

	/**
	 * APPIDs seen in this upload.
	 *
	 * @var array<string, true>
	 */
	private array $seenKeys = [];

	/**
	 * Per APPID match key, the sheet that wins when the APPID is on more than one sheet.
	 *
	 * @var array<string, string>
	 */
	private array $winningSheets = [];

	/**
	 * The CMDB-sheet rows of this run whose key column the reader could not see (a formula without a cached value).
	 *
	 * @var array<string, array<int, int>> Sheet name => row numbers.
	 */
	private array $unreadableKeyRows = [];

	/**
	 * The profile's source sheets this run's workbook does not have.
	 *
	 * Applications an earlier import took from such a sheet are missing from
	 * `winningSheets`, so a run with one is not authoritative for a deletion.
	 *
	 * @var array<int, string>
	 */
	private array $absentSheets = [];

	/**
	 * OpenRegister's archive handler and object mapper, once resolved.
	 *
	 * @var array{handler: object, mapper: object}|null
	 */
	private ?array $archiveServices = null;

	/**
	 * The register's soft-deleted modules and usages, read once per run: schema key => uuid => entity.
	 *
	 * @var array{module: array<string, object>, usage: array<string, object>}|null
	 */
	private ?array $trash = null;

	/**
	 * Contact UIDs by e-mail or display name, per run.
	 *
	 * @var array<string, string|null>
	 */
	private array $contactUids = [];

	/**
	 * Contact person uuids by contactsUid and organisation, per run.
	 *
	 * @var array<string, string>
	 */
	private array $contactPersons = [];

	/**
	 * OpenRegister's contract for running a create that keeps the lifecycle state it carries.
	 */
	public const STATES_KEEPER = 'OCA\OpenRegister\Kernel\Contracts\Core\LifecycleStatesKeeperInterface';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister services.
	 * @param RegisterConfigReaderInterface $settingsService Register and schema ids.
	 * @param StackiqContactSyncService $contactSync Nextcloud Contacts bridge.
	 * @param ProgressTracker $progressTracker Progress and cancel.
	 * @param CmdbImportProfile $profile The import profile and packs.
	 * @param CmdbWorkbookReader $reader The xlsx reader.
	 * @param CmdbRowNormaliser $normaliser Dates and ids to strings.
	 * @param IL10N $l10n Translates report reasons and warnings.
	 * @param LoggerInterface $logger Logger; never handed person data.
	 * @param ILockingProvider $lockingProvider Serialises imports per register.
	 * @param IUserSession $userSession Names the admin who ran an import in its audit log lines.
	 * @param CmdbOwnerIdentity $ownerIdentity Derives an owner's contact UID and cache key.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList) Each collaborator is one concern of the
	 * import (the file, the packs, OpenRegister, Contacts, progress, the lock); grouping them
	 * into a parameter object would only move the same list one class further.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly StackiqContactSyncService $contactSync,
		private readonly ProgressTracker $progressTracker,
		private readonly CmdbImportProfile $profile,
		private readonly CmdbWorkbookReader $reader,
		private readonly CmdbRowNormaliser $normaliser,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
		private readonly ILockingProvider $lockingProvider,
		private readonly IUserSession $userSession,
		private readonly CmdbOwnerIdentity $ownerIdentity,
	) {
	}//end __construct()

	/**
	 * The upload limit in bytes (the profile's `maxFileBytes`).
	 *
	 * @return int
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	#[Override]
	public function maxFileBytes(): int {
		return $this->profile->maxFileBytes();
	}//end maxFileBytes()

	/**
	 * Check that an upload is an xlsx workbook, without parsing it.
	 *
	 * @param string $path The uploaded temporary file.
	 * @param string $fileName The original file name.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException NOT_XLSX.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	#[Override]
	public function assertXlsx(string $path, string $fileName): void {
		$this->reader->assertXlsx(path: $path, fileName: $fileName);
	}//end assertXlsx()

	/**
	 * The accepted `missingRecords` values: the profile's modes (`keep`, `archive`); any other is refused.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-records-missing-from-a-newer-export-shall-be-archived-by-default-or-kept-on-request-req-cmdb-012
	 */
	#[Override]
	public function missingRecordsModes(): array {
		return $this->profile->missingRecordsModes();
	}//end missingRecordsModes()

	/**
	 * Ask a running import to stop between rows.
	 *
	 * @param string $operationId The operation id.
	 *
	 * @return bool False when no running `cmdb_import` operation has this id.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	#[Override]
	public function requestCancel(string $operationId): bool {
		if (preg_match(self::OPERATION_ID_PATTERN, $operationId) !== 1) {
			return false;
		}

		$progress = $this->progressTracker->getProgress(operationId: $operationId);
		if (is_array($progress) === false
			|| ($progress['operation_type'] ?? null) !== self::OPERATION_TYPE
			|| ($progress['status'] ?? null) !== 'running'
		) {
			return false;
		}

		$this->progressTracker->setCancelRequested(operationId: $operationId);
		return true;
	}//end requestCancel()

	/**
	 * Import an export for one municipality.
	 *
	 * Validation that can fail the whole import runs before any object is
	 * written: the packs and the engine, the configuration, the workbook and
	 * the municipality uuid. After that every row is processed in its own
	 * error boundary. The import holds an exclusive lock on its register from
	 * before the file is read until it returns or throws.
	 *
	 * @param string $path The xlsx file, already checked by assertXlsx().
	 * @param array<string, mixed> $options municipalityUuid, municipalityName, updateExisting, publish,
	 *                                      missingRecords (keep or archive, default archive), operationId,
	 *                                      and fileName (the upload's name, for the audit log line).
	 *
	 * @return array<string, mixed> The report (contract.md).
	 *
	 * @throws CmdbImportException MAPPING_UNAVAILABLE, NOT_CONFIGURED, SCHEMA_OUTDATED, IMPORT_IN_PROGRESS,
	 *                             WORKBOOK_TOO_LARGE, READER_UNAVAILABLE, NOT_XLSX, NO_SOURCE_SHEET,
	 *                             MISSING_COLUMN, TOO_MANY_ROWS, MUNICIPALITY_REQUIRED,
	 *                             MUNICIPALITY_INVALID, MUNICIPALITY_AMBIGUOUS or ARCHIVE_UNAVAILABLE.
	 * @throws \Exception         An unexpected OpenRegister error outside a row, such as
	 *                             creating the municipality; rows catch their own.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	#[Override]
	public function import(string $path, array $options): array {
		$this->resetRun();
		$this->keepRunning();
		$startedAt = (new DateTimeImmutable('now', new DateTimeZone('UTC')))->format(DATE_ATOM);
		$this->prepareImport(options: $options);

		$lock = $this->acquireImportLock(register: $this->coordinates['register']);
		try {
			return $this->runImport(request: new CmdbImportRequest(path: $path, options: $options, startedAt: $startedAt));
		} finally {
			$this->lockingProvider->releaseLock($lock, ILockingProvider::LOCK_EXCLUSIVE);
		}
	}//end import()

	/**
	 * Load the profile and resolve OpenRegister's services, before the lock and the file.
	 *
	 * @param array<string, mixed> $options The import options.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException When the mapping, the register or, for an archiving import, the archive
	 *                             services are not available.
	 */
	private function prepareImport(array $options): void {
		$this->profile->load();
		$this->engine = $this->resolveEngine();
		$this->coordinates = $this->resolveCoordinates();
		if (self::missingRecordsFrom(options: $options) === 'archive') {
			// Refused before the lock and the file: an import that cannot reconcile must not half-run.
			$this->archiveServices();
		}
	}//end prepareImport()

	/**
	 * Let the import finish when the browser goes away, within a bounded time.
	 *
	 * A closed tab or a proxy that gives up would otherwise stop PHP after
	 * some rows, with no report and the operation left running. The time
	 * limit is only ever raised to TIME_LIMIT_SECONDS, never lowered, and an
	 * unlimited one (the CLI) stays unlimited.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function keepRunning(): void {
		ignore_user_abort(true);

		$current = (int)ini_get('max_execution_time');
		if ($current > 0 && $current < self::TIME_LIMIT_SECONDS && function_exists('set_time_limit') === true) {
			set_time_limit(self::TIME_LIMIT_SECONDS);
		}
	}//end keepRunning()

	/**
	 * Take the register's import lock, or refuse because another import holds it.
	 *
	 * @param int $register The register id.
	 *
	 * @return string The lock path, to release.
	 *
	 * @throws CmdbImportException IMPORT_IN_PROGRESS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function acquireImportLock(int $register): string {
		$lock = self::LOCK_PREFIX . $register;
		try {
			$this->lockingProvider->acquireLock($lock, ILockingProvider::LOCK_EXCLUSIVE, 'CMDB import');
		} catch (LockedException $e) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::IMPORT_IN_PROGRESS,
				message: 'Another CMDB import is running for this register',
				previous: $e
			);
		}

		return $lock;
	}//end acquireImportLock()

	/**
	 * Read the workbook and import its rows, under the register's lock.
	 *
	 * An import is audited by two info log lines, "import started" and
	 * "import finished", naming the operation, the admin's user id, the
	 * file's base name, the municipality and updateExisting, and at the end
	 * the counts. No owner name or e-mail address is logged.
	 *
	 * @param CmdbImportRequest $request The file, the import options and the ISO start time of the import.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function runImport(CmdbImportRequest $request): array {
		$import = $this->readImport(request: $request);
		$run = $this->newRun(import: $import, request: $request);
		$audit = $this->auditOf(run: $run, request: $request);
		$this->addRunWarnings(run: $run);
		$this->logger->info('CmdbExportImportService: import started', array_merge($audit, ['rows' => count($import['rows'])]));

		$result = $this->importRows(run: $run, rows: $import['rows']);

		$this->logger->info(
			'CmdbExportImportService: import finished',
			array_merge($audit, ['summary' => $result['summary'], 'cancelled' => $result['cancelled']])
		);

		return $result;
	}//end runImport()

	/**
	 * Read the workbook and resolve the municipality, the operation id and the missing-records mode.
	 *
	 * @param CmdbImportRequest $request The file and the import options.
	 *
	 * @return array<string, mixed> The workbook, the municipality, the operation id, the missing-records mode and the rows.
	 */
	private function readImport(CmdbImportRequest $request): array {
		$workbook = $this->reader->read(path: $request->path, profile: $this->profile);
		$municipality = $this->resolveMunicipality(options: $request->options);

		return [
			'workbook' => $workbook,
			'municipality' => $municipality,
			'operationId' => $this->operationIdFrom(options: $request->options),
			'missingRecords' => self::missingRecordsFrom(options: $request->options),
			'rows' => array_values($workbook['rows']),
		];
	}//end readImport()

	/**
	 * Start the run: its report, the workbook's gaps, the progress operation and the winning sheets.
	 *
	 * @param array<string, mixed> $import What readImport() found.
	 * @param CmdbImportRequest $request The import options and the start time.
	 *
	 * @return CmdbImportRun
	 */
	private function newRun(array $import, CmdbImportRequest $request): CmdbImportRun {
		$report = $this->newReport(import: $import);
		$import['archive'] = $this->archiveSheet(workbook: $import['workbook']);
		$this->rememberWorkbookGaps(import: $import);
		$this->startProgress(import: $import);
		$this->winningSheets = $this->winningSheets(rows: $import['rows']);

		return new CmdbImportRun(report: $report, settings: self::runSettings(import: $import, request: $request));
	}//end newRun()

	/**
	 * The run's report, with its municipality and the workbook's import warnings.
	 *
	 * @param array<string, mixed> $import What readImport() found.
	 *
	 * @return CmdbImportReport
	 */
	private function newReport(array $import): CmdbImportReport {
		$report = new CmdbImportReport(operationId: $import['operationId'], rowsRead: count($import['rows']));
		$municipality = $import['municipality'];
		$report->setMunicipality(uuid: $municipality['uuid'], name: $municipality['name'], created: $municipality['created']);
		$report->addImportWarnings(warnings: $this->translateImportWarnings(warnings: $import['workbook']['importWarnings']));

		return $report;
	}//end newReport()

	/**
	 * Remember the rows whose key could not be read and the source sheets the workbook lacks.
	 *
	 * @param array<string, mixed> $import What readImport() found.
	 *
	 * @return void
	 */
	private function rememberWorkbookGaps(array $import): void {
		$workbook = $import['workbook'];
		$this->unreadableKeyRows = $this->unreadableKeyRows(rows: $import['rows'], droppedRows: (array)($workbook['uncachedKeyRows'] ?? []));
		$this->absentSheets = array_values(array_map('strval', (array)($workbook['absentSheets'] ?? [])));
	}//end rememberWorkbookGaps()

	/**
	 * Start the progress operation of the run.
	 *
	 * @param array<string, mixed> $import What readImport() found.
	 *
	 * @return void
	 */
	private function startProgress(array $import): void {
		$this->progressTracker->startOperation(
			operationType: self::OPERATION_TYPE,
			options: ['total_items' => count($import['rows'])],
			operationId: $import['operationId']
		);
		$this->progressTracker->setPhase(phase: 'processing_elements', data: ['total_items' => count($import['rows'])]);
	}//end startProgress()

	/**
	 * The settings of the run: municipality, archive sheet, operation id, modes, publication date, date system.
	 *
	 * @param array<string, mixed> $import What readImport() found, with the archive sheet.
	 * @param CmdbImportRequest $request The import options and the start time.
	 *
	 * @return array<string, mixed>
	 */
	private static function runSettings(array $import, CmdbImportRequest $request): array {
		$publicationDate = null;
		if (self::publishes(options: $request->options) === true) {
			$publicationDate = $request->startedAt;
		}

		return [
			'municipality'    => $import['municipality'],
			'archive'         => $import['archive'],
			'operationId'     => $import['operationId'],
			'missingRecords'  => $import['missingRecords'],
			'updateExisting'  => (($request->options['updateExisting'] ?? true) !== false),
			'publicationDate' => $publicationDate,
			'date1904'        => $import['workbook']['date1904'],
		];
	}//end runSettings()

	/**
	 * Whether the import publishes the modules it creates.
	 *
	 * @param array<string, mixed> $options The import options.
	 *
	 * @return bool
	 */
	private static function publishes(array $options): bool {
		return (($options['publish'] ?? true) !== false);
	}//end publishes()

	/**
	 * What the "import started" and "import finished" log lines name; no owner name or e-mail address.
	 *
	 * @param CmdbImportRun $run The run.
	 * @param CmdbImportRequest $request The import options.
	 *
	 * @return array<string, mixed>
	 */
	private function auditOf(CmdbImportRun $run, CmdbImportRequest $request): array {
		return [
			'operationId' => $run->operationId,
			'uid' => $this->userSession->getUser()?->getUID(),
			'fileName' => basename(str_replace('\\', '/', (string)($request->options['fileName'] ?? ''))),
			'municipality' => $run->municipality['uuid'],
			'municipalityCreated' => $run->municipality['created'],
			'updateExisting' => $run->updateExisting,
			'publish' => self::publishes(options: $request->options),
			'missingRecords' => $run->missingRecords,
		];
	}//end auditOf()

	/**
	 * Import every row, reconcile what left the export, and finish the operation; a failing run fails it.
	 *
	 * @param CmdbImportRun $run The run.
	 * @param array<int, array<string, mixed>> $rows The workbook's rows.
	 *
	 * @return array<string, mixed> The report.
	 *
	 * @throws Throwable When the run itself fails; rows catch their own errors.
	 */
	private function importRows(CmdbImportRun $run, array $rows): array {
		try {
			$this->processRows(run: $run, rows: $rows);
			if ($run->missingRecords === 'archive' && $run->report->isCancelled() === false) {
				$this->reconcile(run: $run, processedItems: count($rows));
			}

			$result = $run->report->toArray();
			$this->finishOperation(report: $run->report->toStoredArray(maxRows: self::STORED_REPORT_ROWS));
			return $result;
		} catch (Throwable $e) {
			$this->failRun(run: $run, e: $e);
			throw $e;
		}
	}//end importRows()

	/**
	 * Import the rows one by one, until the admin cancels the operation.
	 *
	 * @param CmdbImportRun $run The run.
	 * @param array<int, array<string, mixed>> $rows The workbook's rows.
	 *
	 * @return void
	 */
	private function processRows(CmdbImportRun $run, array $rows): void {
		foreach ($rows as $index => $row) {
			if ($this->progressTracker->isCancelRequested(operationId: $run->operationId) === true) {
				$run->report->markCancelled();
				break;
			}

			$this->processRow(row: $row, run: $run);
			$this->progressTracker->updateProgress(processedItems: ($index + 1));
		}
	}//end processRows()

	/**
	 * Log a failing run and fail its operation.
	 *
	 * Rows catch their own errors; this is the run itself failing, so the
	 * operation stops as failed instead of staying running until it expires.
	 *
	 * @param CmdbImportRun $run The run.
	 * @param Throwable $e The failure.
	 *
	 * @return void
	 */
	private function failRun(CmdbImportRun $run, Throwable $e): void {
		$this->logger->error(
			'CmdbExportImportService: import failed',
			['operationId' => $run->operationId, 'exception' => get_class($e), 'error' => self::logSafeMessage(step: 'import', e: $e, values: [])]
		);
		$this->progressTracker->failOperation(message: self::FAILED_RUN_MESSAGE);
	}//end failRun()

	/**
	 * Add the run's own warnings.
	 *
	 * A mapping that fell back to the packs shipped with stackiq, an archive sheet that is missing,
	 * has no key column or has unreadable keys, a CMDB sheet that is missing or has unreadable keys,
	 * and a created municipality.
	 *
	 * @param CmdbImportRun $run The run: its report, municipality (as resolveMunicipality() found it),
	 *                           archive sheet and `missingRecords` mode.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-05-cmdb-export-import/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function addRunWarnings(CmdbImportRun $run): void {
		if ($this->profile->usesShippedFallback() === true) {
			$this->addShippedFallbackWarning(report: $run->report);
		}

		if ($run->missingRecords === 'archive') {
			$this->addArchiveWarnings(run: $run);
		}

		if ($run->municipality['created'] === true) {
			$this->addCreatedMunicipalityWarning(run: $run);
		}
	}//end addRunWarnings()

	/**
	 * Warn that the import used the mapping that ships with stackiq.
	 *
	 * @param CmdbImportReport $report The run's report
	 *
	 * @return void
	 */
	private function addShippedFallbackWarning(CmdbImportReport $report): void {
		$report->addImportWarnings(
			warnings: [
				[
					'sheet' => '',
					'message' => $this->l10n->t('OpenRegister\'s migration pack store is not available, so this import used the mapping that ships with stackiq.'),
				],
			]
		);
	}//end addShippedFallbackWarning()

	/**
	 * Warn about every sheet that keeps an archiving run from deleting: a missing or partly unreadable
	 * archive sheet, a missing source sheet, and source-sheet rows whose APPID has no cached value.
	 *
	 * @param CmdbImportRun $run The run, with missingRecords 'archive'
	 *
	 * @return void
	 */
	private function addArchiveWarnings(CmdbImportRun $run): void {
		$report  = $run->report;
		$archive = $run->archive;
		if ($archive['present'] === false || $archive['uncachedRows'] !== []) {
			$report->addImportWarnings(warnings: [['sheet' => $archive['sheet'], 'message' => $this->archiveSheetWarning(archive: $archive)]]);
		}

		foreach ($this->absentSheets as $sheet) {
			$absent = ['sheet' => $sheet, 'keyColumnMissing' => false, 'uncachedRows' => []];
			$report->addImportWarnings(warnings: [['sheet' => $sheet, 'message' => $this->archiveSheetWarning(archive: $absent)]]);
		}

		foreach ($this->unreadableKeyRows as $sheet => $rowNumbers) {
			$cmdbSheet = ['sheet' => $sheet, 'keyColumnMissing' => false, 'uncachedRows' => $rowNumbers];
			$report->addImportWarnings(warnings: [['sheet' => $sheet, 'message' => $this->archiveSheetWarning(archive: $cmdbSheet)]]);
		}
	}//end addArchiveWarnings()

	/**
	 * Warn that the run created the municipality it was given by name.
	 *
	 * @param CmdbImportRun $run The run, whose municipality was created
	 *
	 * @return void
	 */
	private function addCreatedMunicipalityWarning(CmdbImportRun $run): void {
		$run->report->addImportWarnings(
			warnings: [
				[
					'sheet' => '',
					'message' => $this->l10n->t(
						'No municipality named "%s" was found, so it was created. Check the name if you meant an existing one.',
						[$run->municipality['name']]
					),
				],
			]
		);
	}//end addCreatedMunicipalityWarning()

	/**
	 * The CMDB-sheet rows whose key column is a formula without a cached value, per sheet.
	 *
	 * Such a row reads as empty and is skipped, so its application may be
	 * missing from `winningSheets` although it is on a CMDB sheet. A run with
	 * one is not authoritative for a deletion, as with an archive sheet that
	 * has an unreadable key.
	 *
	 * @param array<int, array{sheet: string, row: int, uncached?: array<int, string>}> $rows The reader rows.
	 * @param array<string, array<int, int>> $droppedRows The rows the reader dropped as empty because their key
	 *                                                    has no cached value (they are not in `$rows`), per sheet.
	 *
	 * @return array<string, array<int, int>> Sheet name => row numbers.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function unreadableKeyRows(array $rows, array $droppedRows): array {
		$key = $this->profile->keyColumn();
		$found = [];
		foreach ($droppedRows as $sheet => $rowNumbers) {
			$found[(string)$sheet] = array_map('intval', array_values((array)$rowNumbers));
		}

		foreach ($rows as $row) {
			if (in_array($key, ($row['uncached'] ?? []), true) === true) {
				$found[$row['sheet']][] = $row['row'];
			}
		}

		return self::sortedRows(found: $found);
	}//end unreadableKeyRows()

	/**
	 * The row numbers per sheet, each sheet's in ascending order.
	 *
	 * @param array<string, array<int, int>> $found The row numbers per sheet.
	 *
	 * @return array<string, array<int, int>>
	 */
	private static function sortedRows(array $found): array {
		foreach ($found as $sheet => $rowNumbers) {
			sort($rowNumbers);
			$found[$sheet] = $rowNumbers;
		}

		return $found;
	}//end sortedRows()

	/**
	 * Process one row in its own error boundary and add its outcome.
	 *
	 * @param array{sheet: string, row: int, cells: array<string, mixed>, uncached?: array<int, string>} $row The reader row.
	 * @param CmdbImportRun $run The run: the consumer, whether matched rows are updated, the publicationDate
	 *                           of a created module (null: unpublished), the date system and the report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function processRow(array $row, CmdbImportRun $run): void {
		$values = $this->normaliseRow(row: $row, date1904: $run->date1904);
		$entry = [
			'sheet' => $row['sheet'],
			'row' => $row['row'],
			'appId' => ($values[$this->profile->keyColumn()] ?? ''),
			'name' => ($values[$this->profile->nameColumn()] ?? ''),
		];
		$current = new CmdbImportRow(run: $run, entry: $entry);
		$current->values = $values;
		$current->warnings = $this->uncachedWarnings(row: $row);
		$current->matchKey = self::matchKey(appId: $entry['appId']);
		if ($this->skipForWinningSheet(row: $current) === true) {
			return;
		}
		$skipReason = $this->skipReason(appId: $entry['appId'], matchKey: $current->matchKey);
		if ($skipReason !== null) {
			$current->report(outcome: CmdbImportReport::SKIPPED, reasons: [$skipReason]);
			return;
		}
		try {
			$this->importRow(row: $current);
		} catch (Throwable $e) {
			$this->failRow(row: $current, e: $e);
		}
	}//end processRow()

	/**
	 * Map, match and save one row's module and usage, and add its outcome.
	 *
	 * @param CmdbImportRow $row The row; its step says where a failure happened.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function importRow(CmdbImportRow $row): void {
		$module = $this->map(target: 'module', row: $row);
		if ($module['missing'] !== []) {
			$reasons = array_map(fn (string $column): string => $this->l10n->t('missing %s', [$column]), $module['missing']);
			$row->report(outcome: CmdbImportReport::SKIPPED, reasons: $reasons);
			return;
		}
		// Claimed only now: a row skipped for a missing value leaves its APPID to a later row.
		$this->seenKeys[$row->matchKey] = true;
		// The module is matched before the supplier is resolved, so a row that
		// ends as a conflict or `exists` creates no Supplier organisation.
		$row->step = 'module';
		$row->externalKey = $this->profile->externalKeyPrefix() . ':' . $row->run->municipalityUuid() . ':' . $row->matchKey;
		$match = $this->matchModule(row: $row);
		if ($match['skipReason'] !== null) {
			$row->moduleUuid = $match['uuid'];
			$row->report(outcome: CmdbImportReport::SKIPPED, reasons: [$match['skipReason']]);
			return;
		}
		$row->step = 'manufacturer';
		$row->providerUuid = $this->resolveManufacturer(row: $row);
		$row->step = 'module';
		$moduleResult = $this->importModule(row: $row, module: ['data' => $module['data'], 'existing' => $match['existing']]);
		$row->moduleUuid = $moduleResult['uuid'];
		$row->step = 'owners';
		$row->owners = $this->resolveOwners(row: $row);
		$row->step = 'usage';
		$usage = $this->map(target: 'usage', row: $row);
		$usageResult = $this->upsertUsage(row: $row, data: $usage['data']);
		$row->usageUuid = $usageResult['uuid'];
		$row->report(outcome: self::rowOutcome(module: $moduleResult['outcome'], usage: $usageResult['outcome']));
	}//end importRow()

	/**
	 * The row's cells plus its sheet's constants, normalised the way the profile says.
	 *
	 * @param array{sheet: string, cells: array<string, mixed>} $row The reader row.
	 * @param bool $date1904 The workbook's date system.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function normaliseRow(array $row, bool $date1904): array {
		$kinds = new CmdbColumnKinds(dateColumns: $this->profile->dateColumns(), idColumns: $this->profile->idColumns());
		$kinds = $kinds->withEmptyValues(emptyValues: $this->profile->emptyValues());
		return $this->normaliser->normalise(
			cells: array_merge($row['cells'], $this->profile->sheetConstants(sheetName: $row['sheet'])),
			kinds: $kinds->withDate1904(date1904: $date1904)
		);
	}//end normaliseRow()

	/**
	 * The profile's id columns, with no date or empty-value columns: what a match key is normalised with.
	 *
	 * @return CmdbColumnKinds
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	private function idColumnKinds(): CmdbColumnKinds {
		return new CmdbColumnKinds(dateColumns: [], idColumns: $this->profile->idColumns());
	}//end idColumnKinds()

	/**
	 * The warning for each formula cell of a row that had no cached value.
	 *
	 * @param array{uncached?: array<int, string>} $row The reader row.
	 *
	 * @return array<int, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function uncachedWarnings(array $row): array {
		$warnings = [];
		foreach (($row['uncached'] ?? []) as $column) {
			$warnings[] = $this->l10n->t('Column "%s": formula without a cached value, read as empty', [(string)$column]);
		}

		return $warnings;
	}//end uncachedWarnings()

	/**
	 * Report a row as failed at a step, and log it without person data.
	 *
	 * The report names the step and the kind of exception, never its message:
	 * OpenRegister messages can quote the object data. The log line keeps the
	 * message for the administrator, with every cell value of the row and
	 * every e-mail address taken out (logSafeMessage()).
	 *
	 * @param CmdbImportRow $row The row: where it is, the step that failed, its warnings so far, the module
	 *                           and usage when saved, and the values that are taken out of the log line.
	 * @param Throwable $e The cause.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function failRow(CmdbImportRow $row, Throwable $e): void {
		$entry = $row->entry;
		$step = $row->step;
		$this->logger->warning(
			'CmdbExportImportService: row failed',
			array_merge(
				['sheet' => $entry['sheet'], 'row' => $entry['row'], 'appId' => $entry['appId']],
				['step' => $step, 'exception' => get_class($e), 'error' => self::logSafeMessage(step: $step, e: $e, values: $row->values)]
			)
		);

		$kind = substr((string)strrchr('\\' . get_class($e), '\\'), 1);
		$row->report(outcome: CmdbImportReport::FAILED, reasons: [$this->l10n->t('step "%1$s" failed (%2$s)', [$step, $kind])]);
	}//end failRow()

	/**
	 * Translate the reader's import-level warnings.
	 *
	 * @param array<int, array{sheet: string, column?: string, message: string}> $warnings The reader warnings.
	 *
	 * @return array<int, array{sheet: string, message: string}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function translateImportWarnings(array $warnings): array {
		$translated = [];
		foreach ($warnings as $warning) {
			$message = $warning['message'];
			if (isset($warning['column']) === true) {
				$message = $this->l10n->t('Optional column "%s" not found', [$warning['column']]);
			}

			$translated[] = ['sheet' => $warning['sheet'], 'message' => $message];
		}

		return $translated;
	}//end translateImportWarnings()

	/**
	 * The row outcome from the module and usage outcomes.
	 *
	 * @param string $module The module outcome.
	 * @param string $usage The usage outcome.
	 *
	 * @return string restored when either was restored from the trash, else unarchived when either was
	 *                unarchived, else created when the module was created, updated when anything was saved,
	 *                else unchanged.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private static function rowOutcome(string $module, string $usage): string {
		$revived = self::revivedOutcome(module: $module, usage: $usage);
		if ($revived !== '') {
			return $revived;
		}

		if ($module === CmdbImportReport::CREATED) {
			return CmdbImportReport::CREATED;
		}

		if ($module !== CmdbImportReport::UNCHANGED || $usage !== CmdbImportReport::UNCHANGED) {
			return CmdbImportReport::UPDATED;
		}

		return CmdbImportReport::UNCHANGED;
	}//end rowOutcome()

	/**
	 * Restored when the module or the usage was restored from the trash, else unarchived when either was
	 * unarchived, else ''.
	 *
	 * @param string $module The module outcome.
	 * @param string $usage The usage outcome.
	 *
	 * @return string
	 */
	private static function revivedOutcome(string $module, string $usage): string {
		foreach ([CmdbImportReport::RESTORED, CmdbImportReport::UNARCHIVED] as $revived) {
			if ($module === $revived || $usage === $revived) {
				return $revived;
			}
		}

		return '';
	}//end revivedOutcome()

	/**
	 * Store the report with the operation and close it, as completed or cancelled.
	 *
	 * @param array<string, mixed> $report The report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function finishOperation(array $report): void {
		if ($report['cancelled'] === true) {
			$this->progressTracker->updateStatistics(statistics: ['report' => $report]);
			$this->progressTracker->cancelOperation();
			return;
		}

		$this->progressTracker->completeOperation(finalStatistics: ['report' => $report]);
		// A cancel that came in after the last check has nothing left to stop.
		$this->progressTracker->clearCancelRequested(operationId: (string)$report['operationId']);
	}//end finishOperation()

	/**
	 * Skip a row whose APPID another sheet wins, with a warning naming the APPID and that sheet.
	 *
	 * @param CmdbImportRow $row The row, with its match key and warnings so far.
	 *
	 * @return bool Whether the row was skipped.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function skipForWinningSheet(CmdbImportRow $row): bool {
		$entry = $row->entry;
		$winner = ($this->winningSheets[$row->matchKey] ?? $entry['sheet']);
		if ($entry['appId'] === '' || $winner === $entry['sheet']) {
			return false;
		}

		$row->warnings[] = $this->l10n->t('APPID %1$s is also on sheet "%2$s", which wins; this row is not imported', [$entry['appId'], $winner]);
		$row->report(outcome: CmdbImportReport::SKIPPED, reasons: [$this->l10n->t('duplicate %s in file', [$this->profile->keyColumn()])]);
		return true;
	}//end skipForWinningSheet()

	/**
	 * Per APPID, the sheet whose row is imported when the APPID is on more than one sheet.
	 *
	 * The profile ranks the sheets ("Beheerde Applicaties CMDB" before
	 * "Onbeh Applicaties CMDB"): an application whose maintenance is arranged
	 * is imported as such, whichever sheet the export lists first.
	 *
	 * @param array<int, array{sheet: string, row: int, cells: array<string, mixed>}> $rows The reader rows.
	 *
	 * @return array<string, string> APPID match key => sheet name.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function winningSheets(array $rows): array {
		$key = $this->profile->keyColumn();
		$winners = [];
		foreach ($rows as $row) {
			$matchKey = $this->rowMatchKey(row: $row, key: $key);
			if ($matchKey === '') {
				continue;
			}

			$current = ($winners[$matchKey] ?? null);
			if ($current === null || $this->profile->sheetRank(sheetName: $row['sheet']) < $this->profile->sheetRank(sheetName: $current)) {
				$winners[$matchKey] = $row['sheet'];
			}
		}

		return $winners;
	}//end winningSheets()

	/**
	 * The normalised match key of a sheet row, or an empty string.
	 *
	 * @param array  $row The sheet row
	 * @param string $key The key column
	 *
	 * @return string The match key
	 */
	private function rowMatchKey(array $row, string $key): string {
		$values = $this->normaliser->normalise(cells: [$key => ($row['cells'][$key] ?? null)], kinds: $this->idColumnKinds());
		return self::matchKey(appId: ($values[$key] ?? ''));
	}//end rowMatchKey()

	/**
	 * Why a row is skipped before mapping, or null when it is imported.
	 *
	 * An APPID an earlier row of the same sheet imported is a duplicate; across
	 * sheets winningSheets() decides. APPIDs compare by their match key, so `APP-1` and
	 * `app-1` are the same application.
	 *
	 * @param string $appId The APPID.
	 * @param string $matchKey The APPID's match key.
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function skipReason(string $appId, string $matchKey): ?string {
		if ($appId === '') {
			return $this->l10n->t('missing %s', [$this->profile->keyColumn()]);
		}

		if (isset($this->seenKeys[$matchKey]) === true) {
			return $this->l10n->t('duplicate %s in file', [$this->profile->keyColumn()]);
		}

		return null;
	}//end skipReason()

	/**
	 * The key an APPID is matched on: lower case, so a change of case in the export is the same application.
	 *
	 * Surrounding whitespace, including a non-breaking space, is already
	 * removed by the normaliser.
	 *
	 * @param string $appId The normalised APPID.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	public static function matchKey(string $appId): string {
		return mb_strtolower($appId);
	}//end matchKey()

	/**
	 * Map a row through a target's pack.
	 *
	 * Errors on required mappings are returned as missing columns. Other
	 * errors drop the field and become a warning naming the column and the
	 * value, except for the owner and manufacturer packs, whose errors are
	 * silent: such a row simply has no owner or no manufacturer.
	 *
	 * @param string $target The pack target.
	 * @param CmdbImportRow $row The row: its normalised values, its sheet row number (for the engine's
	 *                           errors) and its warnings, appended to.
	 *
	 * @return array{data: array<string, mixed>, missing: array<int, string>}
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function map(string $target, CmdbImportRow $row): array {
		$pack = $this->profile->pack(target: $target);
		$result = $this->engine->mapRow($pack, $row->values, $row->entry['row']);

		$required = self::requiredSources(pack: $pack);
		$errors = ($result['errors'] ?? []);
		$missing = self::missingSources(errors: $errors, required: $required);
		if (in_array($target, ['manufacturer', 'businessOwner', 'municipality'], true) === false) {
			array_push($row->warnings, ...$this->columnWarnings(errors: $errors, required: $required));
		}

		// A lookup whose default is null maps a known "no value" (an Applicatiesoort
		// that is not a hosting model) to null; that field is left out, as an empty
		// cell is, so an update never blanks what the field already holds.
		$data = array_filter(($result['data'] ?? []), static fn ($value): bool => $value !== null);
		unset($data['id']);

		return ['data' => $data, 'missing' => array_values(array_unique($missing))];
	}//end map()

	/**
	 * The source columns a pack requires.
	 *
	 * @param array<string, mixed> $pack The profile pack.
	 *
	 * @return array<int, string>
	 */
	private static function requiredSources(array $pack): array {
		$required = [];
		foreach (($pack['fieldMappings'] ?? []) as $mapping) {
			if (($mapping['required'] ?? false) === true) {
				$required[] = (string)($mapping['source'] ?? '');
			}
		}

		return $required;
	}//end requiredSources()

	/**
	 * The required source columns the mapping engine reported an error for, in error order.
	 *
	 * @param array<int, array<string, mixed>> $errors The engine's errors.
	 * @param array<int, string> $required The required source columns.
	 *
	 * @return array<int, string>
	 */
	private static function missingSources(array $errors, array $required): array {
		$missing = [];
		foreach ($errors as $error) {
			$source = (string)($error['source'] ?? '');
			if (in_array($source, $required, true) === true) {
				$missing[] = $source;
			}
		}

		return $missing;
	}//end missingSources()

	/**
	 * A row warning for every engine error on a column the pack does not require, in error order.
	 *
	 * @param array<int, array<string, mixed>> $errors The engine's errors.
	 * @param array<int, string> $required The required source columns.
	 *
	 * @return array<int, string>
	 */
	private function columnWarnings(array $errors, array $required): array {
		$warnings = [];
		foreach ($errors as $error) {
			$source = (string)($error['source'] ?? '');
			if (in_array($source, $required, true) === false) {
				$warnings[] = $this->l10n->t('Column "%1$s": %2$s', [$source, (string)($error['message'] ?? '')]);
			}
		}

		return $warnings;
	}//end columnWarnings()

	/**
	 * Find or create the organisation of the row's manufacturer.
	 *
	 * A name matches one live organisation: a Municipality of that name (the
	 * municipality builds its own applications, and its Vendor is then its
	 * own name), else a Supplier. Only no match creates a Supplier.
	 *
	 * @param CmdbImportRow $row The row.
	 *
	 * @return string|null The organisation uuid, or null when the row names no manufacturer.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function resolveManufacturer(CmdbImportRow $row): ?string {
		$mapped = $this->map(target: 'manufacturer', row: $row);
		$name = trim((string)($mapped['data']['name'] ?? ''));
		if ($mapped['missing'] !== [] || $name === '') {
			return null;
		}

		$key = self::normaliseName(name: $name);
		$known = $this->suppliers()[$key] ?? null;
		if ($known !== null) {
			return $known;
		}

		$data = array_merge($mapped['data'], ['name' => (string)preg_replace('/\s+/u', ' ', $name)]);
		$uuid = $this->suppliers[$key] = $this->save(schemaKey: 'organization', data: $data, uuid: null);

		return $uuid;
	}//end resolveManufacturer()

	/**
	 * Find the row's module by its import key, and decide whether the row stops there.
	 *
	 * A module found by its import key that another organisation uses is a
	 * conflict: it is neither changed nor duplicated, and the row is skipped.
	 * A match the run may not update is skipped as `exists`. Nothing is
	 * written here, so a skipped row leaves no trace in the register. The log
	 * line of a conflict names the module and the APPID's match key, nothing
	 * else.
	 *
	 * @param CmdbImportRow $row The row: the module's import key, the APPID's match key, and the run's
	 *                           consumer and whether a match is updated.
	 *
	 * @return array{existing: array{entity: object, state: array{archived: bool, deleted: bool}}|null, uuid: string|null, skipReason: string|null}
	 *         The stored module with its state, the uuid to report for a skipped row, and why the row is skipped.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function matchModule(CmdbImportRow $row): array {
		$municipalityUuid = $row->run->municipalityUuid();
		$matchKey = $row->matchKey;
		$existing = $this->findInAnyState(schemaKey: 'module', filters: ['externalKey' => $row->externalKey]);
		if ($existing === null) {
			return ['existing' => null, 'uuid' => null, 'skipReason' => null];
		}

		$uuid = (string)$existing['entity']->getUuid();
		if ($this->moduleBelongsTo(moduleUuid: $uuid, municipalityUuid: $municipalityUuid) === false) {
			$this->logger->warning(
				'CmdbExportImportService: import key belongs to a module another organisation uses; row not imported',
				['module' => $uuid, 'municipality' => $municipalityUuid, 'appId' => $matchKey]
			);
			$reason = $this->l10n->t('conflict: the application with this import key is used by another organisation, so it is not changed');
			return ['existing' => $existing, 'uuid' => null, 'skipReason' => $reason];
		}

		if ($row->run->updateExisting === false) {
			return ['existing' => $existing, 'uuid' => $uuid, 'skipReason' => $this->l10n->t('exists')];
		}

		return ['existing' => $existing, 'uuid' => $uuid, 'skipReason' => null];
	}//end matchModule()

	/**
	 * Create or update the row's module, and count it when it was created unpublished.
	 *
	 * @param CmdbImportRow $row The row: the module's import key, the supplier when there is one, and the
	 *                           run's publicationDate (ISO start time of the import for a module that is
	 *                           published when created, or null to create it unpublished) and report.
	 * @param array<string, mixed> $module The mapped module fields as `data`, and as `existing` the module
	 *                                     matchModule() found with its state, or null to create one.
	 *
	 * @return array{uuid: string, outcome: string} The module and the outcome of upsertModule().
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function importModule(CmdbImportRow $row, array $module): array {
		$result = $this->upsertModule(row: $row, module: $module);
		if ($result['outcome'] === CmdbImportReport::CREATED && $row->run->publicationDate === null) {
			$row->run->report->countUnpublished();
		}

		return $result;
	}//end importModule()

	/**
	 * Whether a module found by its import key may be updated for this municipality.
	 *
	 * The import key is a property of the module, so it is only trusted
	 * together with the usages: the module must already have a usage whose
	 * consumer is this municipality, or, before the first import, no usage
	 * at all. A module only another organisation uses is never taken over.
	 * This municipality's usage counts in every state: an archived or
	 * soft-deleted usage still says the module is the municipality's.
	 *
	 * @param string $moduleUuid The module found by its import key.
	 * @param string $municipalityUuid The consumer of this import.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function moduleBelongsTo(string $moduleUuid, string $municipalityUuid): bool {
		if ($this->findInAnyState(schemaKey: 'usage', filters: ['consumer' => $municipalityUuid, 'module' => $moduleUuid]) !== null) {
			return true;
		}

		return $this->findOne(schemaKey: 'usage', filters: ['module' => $moduleUuid]) === null;
	}//end moduleBelongsTo()

	/**
	 * Create the module, or merge the mapped fields onto the one matchModule() found.
	 *
	 * @param CmdbImportRow $row The row: the module's import key, the supplier when there is one, and the
	 *                           run's publicationDate (ISO start time of the import for a module that is
	 *                           published when created, or null to create it unpublished) and report.
	 * @param array<string, mixed> $module The mapped module fields as `data`, and as `existing` the module
	 *                                     matchModule() found with its state, or null to create one.
	 *
	 * @return array{uuid: string, outcome: string} Outcome created, updated or unchanged, or restored or
	 *                                            unarchived when the stored module was revived first.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function upsertModule(CmdbImportRow $row, array $module): array {
		$data = $module['data'];
		$existing = $module['existing'];
		$providerUuid = $row->providerUuid;
		$publicationDate = $row->run->publicationDate;
		$data['externalKey'] = $row->externalKey;
		if ($providerUuid !== null) {
			$data['provider'] = $providerUuid;
		}

		if ($existing === null) {
			$create = array_merge($this->profile->createOnlyDefaults(target: 'module'), $data);
			unset($create['publicationDate']);
			if ($publicationDate !== null) {
				$create['publicationDate'] = $publicationDate;
			}

			return ['uuid' => $this->save(schemaKey: 'module', data: $create, uuid: null), 'outcome' => CmdbImportReport::CREATED];
		}

		$uuid = (string)$existing['entity']->getUuid();
		$revived = $this->revive(found: $existing);
		$merged = $this->merge(target: 'module', stored: $revived['entity']->getObject(), mapped: $data);
		if ($merged === null) {
			return ['uuid' => $uuid, 'outcome' => ($revived['outcome'] ?? CmdbImportReport::UNCHANGED)];
		}

		$this->save(schemaKey: 'module', data: $merged, uuid: $uuid);
		return ['uuid' => $uuid, 'outcome' => ($revived['outcome'] ?? CmdbImportReport::UPDATED)];
	}//end upsertModule()

	/**
	 * Create, update, or leave the usage of the module for the municipality.
	 *
	 * @param CmdbImportRow $row The row: its module, the supplier when there is one, the owner contact
	 *                           persons and the run's consumer.
	 * @param array<string, mixed> $data The mapped usage fields.
	 *
	 * @return array{uuid: string, outcome: string} Outcome created, updated or unchanged, or restored or
	 *                                            unarchived when the stored usage was revived first.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function upsertUsage(CmdbImportRow $row, array $data): array {
		$municipalityUuid = $row->run->municipalityUuid();
		$moduleUuid = (string) $row->moduleUuid;
		$data = $this->withUsageRelations(row: $row, data: $this->withoutEmptyAnnotationParts(data: $data));

		$existing = $this->findInAnyState(schemaKey: 'usage', filters: ['consumer' => $municipalityUuid, 'module' => $moduleUuid]);
		if ($existing === null) {
			return ['uuid' => $this->save(schemaKey: 'usage', data: $data, uuid: null), 'outcome' => CmdbImportReport::CREATED];
		}

		return $this->updateUsage(existing: $existing, data: $data);
	}//end upsertUsage()

	/**
	 * Drop the empty parts the concat mapping leaves in a usage's internalAnnotation.
	 *
	 * @param array<string, mixed> $data The mapped usage fields.
	 *
	 * @return array<string, mixed> The fields, internalAnnotation without empty parts.
	 */
	private function withoutEmptyAnnotationParts(array $data): array {
		$separator = $this->profile->concatSeparator(target: 'usage', field: 'internalAnnotation');
		if ($separator !== null && isset($data['internalAnnotation']) === true && is_string($data['internalAnnotation']) === true) {
			// The concat mapping leaves an empty part for every empty column; drop those.
			$parts = array_filter(
				array_map('trim', explode($separator, $data['internalAnnotation'])),
				fn (string $part): bool => $part !== ''
			);
			$data['internalAnnotation'] = implode($separator, $parts);
		}

		return $data;
	}//end withoutEmptyAnnotationParts()

	/**
	 * Set a usage's consumer, module, supplier and owner contact persons from its row.
	 *
	 * @param CmdbImportRow        $row  The row: its module, the supplier when there is one, the owner contact
	 *                                   persons and the run's consumer.
	 * @param array<string, mixed> $data The mapped usage fields.
	 *
	 * @return array<string, mixed> The fields with the relations set.
	 */
	private function withUsageRelations(CmdbImportRow $row, array $data): array {
		$data['consumer'] = $row->run->municipalityUuid();
		$data['module'] = (string) $row->moduleUuid;
		if ($row->providerUuid !== null) {
			$data['provider'] = $row->providerUuid;
		}

		foreach ($row->owners as $field => $contactPersonUuid) {
			if ($contactPersonUuid !== null) {
				$data[$field] = $contactPersonUuid;
			}
		}

		return $data;
	}//end withUsageRelations()

	/**
	 * Revive a stored usage when needed and merge the mapped fields onto it.
	 *
	 * @param array{entity: object, state: array{archived: bool, deleted: bool}} $existing The stored usage, as findInAnyState() found it.
	 * @param array<string, mixed>                                               $data     The usage fields.
	 *
	 * @return array{uuid: string, outcome: string} Outcome updated or unchanged, or restored or unarchived when
	 *                                            the stored usage was revived first.
	 */
	private function updateUsage(array $existing, array $data): array {
		$uuid = (string)$existing['entity']->getUuid();
		$revived = $this->revive(found: $existing);
		$merged = $this->merge(target: 'usage', stored: $revived['entity']->getObject(), mapped: $data);
		if ($merged === null) {
			return ['uuid' => $uuid, 'outcome' => ($revived['outcome'] ?? CmdbImportReport::UNCHANGED)];
		}

		$this->save(schemaKey: 'usage', data: $merged, uuid: $uuid);
		return ['uuid' => $uuid, 'outcome' => ($revived['outcome'] ?? CmdbImportReport::UPDATED)];
	}//end updateUsage()

	/**
	 * Merge mapped fields onto a stored object.
	 *
	 * Fields the pack does not map stay as they are. Create-only fields are
	 * written only when the stored value is empty; never-written fields are
	 * never touched.
	 *
	 * @param string $target The profile target.
	 * @param array<string, mixed> $stored The stored object data.
	 * @param array<string, mixed> $mapped The mapped fields.
	 *
	 * @return array<string, mixed>|null The merged object, or null when nothing changes.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function merge(string $target, array $stored, array $mapped): ?array {
		$writable = self::withoutKeptFields(mapped: $mapped, kept: $this->keptFields(target: $target, stored: $stored));
		$changes = self::changedFields(stored: $stored, mapped: $writable);
		if ($changes === []) {
			return null;
		}

		$merged = $stored;
		unset($merged['@self']);

		return array_replace($merged, $changes);
	}//end merge()

	/**
	 * The mapped fields without the ones an update leaves as they are.
	 *
	 * @param array<string, mixed> $mapped The mapped fields.
	 * @param array<int, string> $kept The fields an update leaves as they are, from keptFields().
	 *
	 * @return array<string, mixed>
	 */
	private static function withoutKeptFields(array $mapped, array $kept): array {
		foreach (array_keys($mapped) as $field) {
			if (in_array($field, $kept, true) === true) {
				unset($mapped[$field]);
			}
		}

		return $mapped;
	}//end withoutKeptFields()

	/**
	 * The mapped fields whose value differs from the stored one.
	 *
	 * @param array<string, mixed> $stored The stored object data.
	 * @param array<string, mixed> $mapped The mapped fields.
	 *
	 * @return array<string, mixed>
	 */
	private static function changedFields(array $stored, array $mapped): array {
		$changes = [];
		foreach ($mapped as $field => $value) {
			if (self::sameValue(stored: ($stored[$field] ?? null), value: $value) === false) {
				$changes[$field] = $value;
			}
		}

		return $changes;
	}//end changedFields()

	/**
	 * The fields an update leaves as they are: the never-written ones, and the create-only ones that hold a value.
	 *
	 * @param string $target The profile target.
	 * @param array<string, mixed> $stored The stored object data.
	 *
	 * @return array<int, string>
	 */
	private function keptFields(string $target, array $stored): array {
		$createOnly = $this->profile->createOnlyFields(target: $target);
		$kept = $this->profile->neverWrittenOnUpdate(target: $target);
		foreach ($createOnly as $field) {
			if (self::isEmptyValue(value: ($stored[$field] ?? null)) === false) {
				$kept[] = $field;
			}
		}

		return $kept;
	}//end keptFields()

	/**
	 * Resolve the owner of a row (Applicatie Eigenaar) as the usage's business owner.
	 *
	 * No technical owner is read: the functional administrator columns are
	 * not part of the mapping.
	 *
	 * @param CmdbImportRow $row The row: its values, its sheet row number, its warnings (appended to) and
	 *                           the run's municipality, which the contact person belongs to.
	 *
	 * @return array{businessOwner: string|null}
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-6
	 */
	private function resolveOwners(CmdbImportRow $row): array {
		$owners = ['businessOwner' => null];
		$identities = $this->ownerIdentities(row: $row, targets: array_keys($owners));
		if ($identities === []) {
			return $owners;
		}

		if ($this->contactSync->isAvailable() === false) {
			$row->warnings[] = $this->l10n->t('Owners skipped: Nextcloud Contacts is unavailable');
			return $owners;
		}

		return array_replace($owners, $this->resolveOwnerContacts(row: $row, identities: $identities));
	}//end resolveOwners()

	/**
	 * The mapped identity of every owner the row names, by target; an owner without a name or with a
	 * missing required column is left out.
	 *
	 * @param CmdbImportRow $row The row.
	 * @param array<int, string> $targets The owner targets.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function ownerIdentities(CmdbImportRow $row, array $targets): array {
		$identities = [];
		foreach ($targets as $target) {
			$mapped = $this->map(target: $target, row: $row);
			$name = trim((string)($mapped['data']['name'] ?? ''));
			if ($mapped['missing'] === [] && $name !== '') {
				$identities[$target] = $mapped['data'];
			}
		}

		return $identities;
	}//end ownerIdentities()

	/**
	 * The contact person of every owner identity, by target; null for one that could not be resolved.
	 *
	 * @param CmdbImportRow $row The row: its warnings (appended to) and the run's municipality.
	 * @param array<string, array<string, mixed>> $identities The owner identities, by target.
	 *
	 * @return array<string, string|null>
	 */
	private function resolveOwnerContacts(CmdbImportRow $row, array $identities): array {
		$contacts = [];
		foreach ($identities as $target => $identity) {
			$lookup = new CmdbOwnerLookup(column: $this->ownerColumn(target: $target), identity: $identity);
			$contacts[$target] = $this->resolveOwner(row: $row, lookup: $lookup);
		}

		return $contacts;
	}//end resolveOwnerContacts()

	/**
	 * The contact person of one owner, or null after a warning (and a log line on a failure).
	 *
	 * @param CmdbImportRow $row The row: its sheet row number and its warnings (appended to).
	 * @param CmdbOwnerLookup $lookup The owner's column and identity.
	 *
	 * @return string|null
	 */
	private function resolveOwner(CmdbImportRow $row, CmdbOwnerLookup $lookup): ?string {
		try {
			return $this->resolveOwnerContact(row: $row, lookup: $lookup);
		} catch (Throwable $e) {
			$this->logger->warning(
				'CmdbExportImportService: owner could not be resolved',
				['row' => $row->entry['row'], 'column' => $lookup->column, 'exception' => get_class($e)]
			);
			$row->warnings[] = $this->l10n->t('Owner from column "%s" could not be resolved', [$lookup->column]);
			return null;
		}
	}//end resolveOwner()

	/**
	 * The contact person of one owner, found or created; null after a warning when Contacts has no contact.
	 *
	 * @param CmdbImportRow $row The row: its warnings (appended to) and the run's municipality.
	 * @param CmdbOwnerLookup $lookup The owner's column and identity.
	 *
	 * @return string|null
	 */
	private function resolveOwnerContact(CmdbImportRow $row, CmdbOwnerLookup $lookup): ?string {
		$municipalityUuid = $row->run->municipalityUuid();
		$contactsUid = $this->resolveContactUid(identity: $lookup->identity, municipalityUuid: $municipalityUuid);
		if ($contactsUid === null) {
			$row->warnings[] = $this->l10n->t('Owner from column "%s" could not be resolved in Nextcloud Contacts', [$lookup->column]);
			return null;
		}

		return $this->resolveContactPerson(
			contactsUid: $contactsUid,
			municipalityUuid: $municipalityUuid,
			role: trim((string)($lookup->identity['role'] ?? ''))
		);
	}//end resolveOwnerContact()

	/**
	 * Resolve the Nextcloud contact of an owner identity.
	 *
	 * Contacts are matched, and created, only in the importing admin's
	 * dedicated "Stackiq CMDB owners" address book, never in the admin's
	 * other address books. With an employee number, the contact is the one
	 * whose UID derives from that number and the municipality, so two
	 * namesakes stay two contacts and a renamed owner keeps the same one;
	 * the number itself is never stored, and an e-mail address on the row
	 * never matches another contact (a shared mailbox would merge two
	 * owners again): the contact is created with that UID. Without a
	 * number, a contact there with the row's e-mail address is reused, and
	 * without either, a contact whose display name is exactly the owner's
	 * name (case-insensitive), so an owner known by name alone is not
	 * created again on every import; neither ever reuses a contact
	 * identified by an employee number, which belongs to that employee.
	 * A new contact gets its UID from here, so StackiqContactSyncService
	 * does no matching of its own.
	 *
	 * @param array<string, mixed> $identity name, email, employeeNumber and role from the owner pack.
	 * @param string $municipalityUuid The municipality whose employee numbers these are.
	 *
	 * @return string|null The contact UID, or null.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-6
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	private function resolveContactUid(array $identity, string $municipalityUuid): ?string {
		$owner = self::ownerNames(identity: $identity);
		$owner['numberUid'] = $this->ownerIdentity->contactUid(
			employeeNumber: (string)($identity['employeeNumber'] ?? ''),
			municipalityUuid: $municipalityUuid
		);

		$cacheKey = $this->ownerIdentity->cacheKey(contactUid: $owner['numberUid'], email: $owner['email'], displayName: $owner['displayName']);
		if (array_key_exists($cacheKey, $this->contactUids) === false) {
			$this->contactUids[$cacheKey] = $this->ownerContactUid(owner: $owner);
		}

		return $this->contactUids[$cacheKey];
	}//end resolveContactUid()

	/**
	 * An owner identity's name parts, display name, e-mail address and role, trimmed.
	 *
	 * @param array<string, mixed> $identity The owner pack's mapped fields.
	 *
	 * @return array{parts: array{voornaam: string, achternaam: string}, displayName: string, email: string, role: string}
	 */
	private static function ownerNames(array $identity): array {
		$parts = self::splitPersonName(name: (string)$identity['name']);

		return [
			'parts' => $parts,
			'displayName' => trim($parts['voornaam'] . ' ' . $parts['achternaam']),
			'email' => trim((string)($identity['email'] ?? '')),
			'role' => trim((string)($identity['role'] ?? '')),
		];
	}//end ownerNames()

	/**
	 * The owner's existing contact in the owners' address book, or a new one.
	 *
	 * @param array<string, mixed> $owner The owner's names, e-mail address, role and employee-number UID.
	 *
	 * @return string|null Null when Contacts did not create the contact.
	 */
	private function ownerContactUid(array $owner): ?string {
		$uid = $this->existingOwnerContact(numberUid: $owner['numberUid'], email: $owner['email'], displayName: $owner['displayName']);
		if ($uid !== null) {
			return $uid;
		}

		return $this->createOwnerContact(owner: $owner);
	}//end ownerContactUid()

	/**
	 * Create the owner's contact in the owners' address book, with the employee-number UID or a new one.
	 *
	 * @param array<string, mixed> $owner The owner's names, e-mail address, role and employee-number UID.
	 *
	 * @return string|null Null when Contacts did not create the contact.
	 */
	private function createOwnerContact(array $owner): ?string {
		$sync = new NamedAddressBookSync(objectType: 'contactPerson', record: self::ownerRecord(owner: $owner));
		$sync->addressBookUri = self::OWNER_ADDRESS_BOOK_URI;
		$sync->displayName    = $this->l10n->t('Stackiq CMDB owners');
		$sync->fixedUid       = ($owner['numberUid'] ?? $this->ownerIdentity->newContactUid());
		$uid = $this->contactSync->syncToNamedAddressBook(sync: $sync);
		if ($uid === '') {
			return null;
		}

		return $uid;
	}//end createOwnerContact()

	/**
	 * The contact record of a new owner: the name parts, and the e-mail address and role when there are.
	 *
	 * @param array<string, mixed> $owner The owner's names, e-mail address and role.
	 *
	 * @return array<string, string>
	 */
	private static function ownerRecord(array $owner): array {
		$record = ['voornaam' => $owner['parts']['voornaam'], 'achternaam' => $owner['parts']['achternaam']];
		if ($owner['email'] !== '') {
			$record['email'] = $owner['email'];
		}

		if ($owner['role'] !== '') {
			$record['role'] = $owner['role'];
		}

		return $record;
	}//end ownerRecord()

	/**
	 * The contact an owner already has: by the UID from the employee number, else by e-mail address, else by exact name.
	 *
	 * @param string|null $numberUid The UID from the employee number, or null.
	 * @param string $email The e-mail address, or ''.
	 * @param string $displayName The display name.
	 *
	 * @return string|null The contact UID, or null.
	 *
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	private function existingOwnerContact(?string $numberUid, string $email, string $displayName): ?string {
		if ($numberUid !== null) {
			return $this->contactByUid(uid: $numberUid);
		}

		if ($email !== '') {
			return $this->contactByProperty(property: 'EMAIL', key: 'emails', value: $email);
		}

		return $this->contactByProperty(property: 'FN', key: 'name', value: $displayName);
	}//end existingOwnerContact()

	/**
	 * The contact in the owners' address book with exactly this UID.
	 *
	 * Nextcloud indexes the UID property of every card (CardDavBackend
	 * INDEXED_PROPERTIES) and AddressBookImpl::search() matches it with a
	 * LIKE on that index, so a search on ['UID'] finds the card. Should the
	 * search miss it anyway, StackiqContactSyncService::syncToNamedAddressBook()
	 * reuses a card found by getCard('<uid>.vcf') in the same address book. A
	 * card with this UID at a different URI is not found that way: createCard
	 * then throws UidConflict, which is caught and returns null.
	 *
	 * @param string $uid The contact UID.
	 *
	 * @return string|null The contact UID, or null.
	 *
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	private function contactByUid(string $uid): ?string {
		$contacts = $this->contactSync->searchNamedAddressBook(query: $uid, addressBookUri: self::OWNER_ADDRESS_BOOK_URI, properties: ['UID']);
		foreach ($contacts as $contact) {
			if ((string)($contact['uid'] ?? '') === $uid) {
				return $uid;
			}
		}

		return null;
	}//end contactByUid()

	/**
	 * The contact in the owners' address book whose e-mail address or display name is exactly this one, case-insensitive.
	 *
	 * Only the dedicated "Stackiq CMDB owners" address book is searched: a
	 * namesake in another address book of the admin, such as a personal
	 * contact, is never linked to an imported owner. A contact identified by
	 * an employee number is never returned: it is that employee's, and an
	 * owner without a number who shares a name or mailbox is someone else
	 * as far as the import can tell.
	 *
	 * @param string $property The vCard property to search: EMAIL or FN.
	 * @param string $key The key of that value in a search result: emails (every address) or name.
	 * @param string $value The e-mail address or display name.
	 *
	 * @return string|null The contact UID, or null.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-6
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	private function contactByProperty(string $property, string $key, string $value): ?string {
		$needle = mb_strtolower(trim($value));
		$contacts = $this->contactSync->searchNamedAddressBook(query: $value, addressBookUri: self::OWNER_ADDRESS_BOOK_URI, properties: [$property]);
		foreach ($contacts as $contact) {
			$uid = (string)($contact['uid'] ?? '');
			$values = array_map(fn (mixed $candidate): string => mb_strtolower(trim((string)$candidate)), (array)($contact[$key] ?? []));
			if (str_starts_with($uid, CmdbOwnerIdentity::UID_PREFIX) === false && in_array($needle, $values, true) === true) {
				return $uid;
			}
		}

		return null;
	}//end contactByProperty()

	/**
	 * Find or create the contact person of a contact for the municipality.
	 *
	 * The object carries only `contactsUid`, `organization` and `role`: no
	 * e-mail and no username, so neither the contact-person listener nor
	 * OrganizationSyncService::performUserSync() provisions a user for it.
	 *
	 * @param string $contactsUid The Nextcloud contact UID.
	 * @param string $municipalityUuid The organisation.
	 * @param string $role The owner's function, or ''.
	 *
	 * @return string The contact person uuid.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-6
	 */
	private function resolveContactPerson(string $contactsUid, string $municipalityUuid, string $role): string {
		$cacheKey = $contactsUid . '|' . $municipalityUuid;
		if (isset($this->contactPersons[$cacheKey]) === true) {
			return $this->contactPersons[$cacheKey];
		}

		$existing = $this->findOne(schemaKey: 'contactPerson', filters: ['contactsUid' => $contactsUid, 'organization' => $municipalityUuid]);
		$data = ['contactsUid' => $contactsUid, 'organization' => $municipalityUuid];
		if ($role !== '') {
			$data['role'] = $role;
		}

		$uuid = (string)$existing?->getUuid();
		if ($existing === null) {
			$uuid = $this->save(schemaKey: 'contactPerson', data: $data, uuid: null);
		}

		$this->contactPersons[$cacheKey] = $uuid;
		return $uuid;
	}//end resolveContactPerson()

	/**
	 * Resolve the consuming municipality from the options.
	 *
	 * A name matches the one live Municipality with that normalised name.
	 * Several matches are refused rather than guessed: the uuid embedded in
	 * every external key would bind the whole catalogue to the guess. No
	 * match creates the municipality, which the report then warns about.
	 *
	 * @param array<string, mixed> $options municipalityUuid or municipalityName.
	 *
	 * @return array{uuid: string, name: string, created: bool}
	 *
	 * @throws CmdbImportException MUNICIPALITY_REQUIRED, MUNICIPALITY_INVALID or MUNICIPALITY_AMBIGUOUS.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function resolveMunicipality(array $options): array {
		$uuid = trim((string)($options['municipalityUuid'] ?? ''));
		if ($uuid !== '') {
			return $this->municipalityByUuid(uuid: $uuid);
		}

		return $this->municipalityByName(options: $options);
	}//end resolveMunicipality()

	/**
	 * The municipality the import options name: the one existing municipality with that name, or a new one.
	 *
	 * @param array<string, mixed> $options The import options, with `municipalityName`.
	 *
	 * @return array{uuid: string, name: string, created: bool}
	 *
	 * @throws CmdbImportException MUNICIPALITY_REQUIRED without a name, MUNICIPALITY_AMBIGUOUS when several match.
	 */
	private function municipalityByName(array $options): array {
		$mapped = $this->mappedMunicipality(options: $options);
		$name = trim((string)preg_replace('/\s+/u', ' ', (string)($mapped['data']['name'] ?? '')));
		if ($mapped['missing'] !== [] || $name === '') {
			throw new CmdbImportException(errorCode: CmdbImportException::MUNICIPALITY_REQUIRED, message: 'No municipality given');
		}

		$existing = $this->existingMunicipality(name: $name);
		if ($existing !== null) {
			return $existing;
		}

		$data = $mapped['data'];
		$data['name'] = $name;

		return ['uuid' => $this->save(schemaKey: 'organization', data: $data, uuid: null), 'name' => $name, 'created' => true];
	}//end municipalityByName()

	/**
	 * The municipality pack mapped over the name in the import options.
	 *
	 * @param array<string, mixed> $options The import options, with `municipalityName`.
	 *
	 * @return array{data: array<string, mixed>, missing: array<int, string>}
	 */
	private function mappedMunicipality(array $options): array {
		$lookup = new CmdbImportRow(run: null, entry: ['sheet' => '', 'row' => 0, 'appId' => '', 'name' => '']);
		$lookup->values = ['municipalityName' => trim((string)($options['municipalityName'] ?? ''))];

		return $this->map(target: 'municipality', row: $lookup);
	}//end mappedMunicipality()

	/**
	 * The one municipality with this name, or null when there is none.
	 *
	 * @param string $name The municipality name.
	 *
	 * @return array{uuid: string, name: string, created: bool}|null
	 *
	 * @throws CmdbImportException MUNICIPALITY_AMBIGUOUS when several municipalities have the name.
	 */
	private function existingMunicipality(string $name): ?array {
		$matches = $this->municipalitiesNamed(name: $name);
		if (count($matches) > 1) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::MUNICIPALITY_AMBIGUOUS,
				message: 'Several municipalities have this name',
				details: ['matches' => array_column($matches, 'uuid')]
			);
		}

		if ($matches === []) {
			return null;
		}

		return ['uuid' => $matches[0]['uuid'], 'name' => (string)$matches[0]['name'], 'created' => false];
	}//end existingMunicipality()

	/**
	 * The municipalities whose name normalises to the same as this one.
	 *
	 * @param string $name The municipality name.
	 *
	 * @return array<int, array{uuid: string, name: mixed}>
	 */
	private function municipalitiesNamed(string $name): array {
		$key = self::normaliseName(name: $name);

		return array_values(
			array_filter(
				$this->organisationsOfType(type: 'Municipality'),
				static fn (array $organisation): bool => self::normaliseName(name: (string)($organisation['name'] ?? '')) === $key
			)
		);
	}//end municipalitiesNamed()

	/**
	 * Resolve a municipality uuid, which must be an organisation of type Municipality that was not merged away.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return array{uuid: string, name: string, created: bool}
	 *
	 * @throws CmdbImportException MUNICIPALITY_INVALID when the uuid is unknown or not a live municipality.
	 * @throws Throwable           When OpenRegister fails to look it up for another reason.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function municipalityByUuid(string $uuid): array {
		$coordinates = $this->coordinates();
		$organisation = null;
		try {
			$organisation = $coordinates['objectService']->find(
				id: $uuid,
				options: new ObjectFindOptions(
					register: $coordinates['register'],
					schema: $coordinates['organization']
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (DoesNotExistException $e) {
			// OpenRegister throws DoesNotExistException for an unknown uuid.
			$organisation = null;
		} catch (Throwable $e) {
			// Anything else is OpenRegister or the database failing, not a wrong uuid: no 422 for it.
			$this->logger->error('CmdbExportImportService: the municipality could not be looked up', ['exception' => get_class($e)]);
			throw $e;
		}

		$data = [];
		if ($organisation !== null) {
			$data = $organisation->getObject();
		}

		if ($organisation === null || ($data['type'] ?? null) !== 'Municipality') {
			throw new CmdbImportException(
				errorCode: CmdbImportException::MUNICIPALITY_INVALID,
				message: 'The municipality uuid is not an organisation of type Municipality'
			);
		}

		// A merge tombstone points at the organisation that replaced it; data never goes to the tombstone.
		if (($data['status'] ?? null) === 'merged') {
			throw new CmdbImportException(
				errorCode: CmdbImportException::MUNICIPALITY_INVALID,
				message: 'The municipality uuid is an organisation that was merged into another'
			);
		}

		return ['uuid' => (string)$organisation->getUuid(), 'name' => (string)($data['name'] ?? ''), 'created' => false];
	}//end municipalityByUuid()

	/**
	 * The organisations a manufacturer name matches, by normalised name, loaded once per run.
	 *
	 * Municipalities are loaded first, so a name both a Municipality and a
	 * Supplier carry is the Municipality.
	 *
	 * @return array<string, string>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function suppliers(): array {
		if ($this->suppliers === null) {
			$this->suppliers = [];
			$organisations = array_merge($this->organisationsOfType(type: 'Municipality'), $this->organisationsOfType(type: 'Supplier'));
			foreach ($organisations as $organisation) {
				$key = self::normaliseName(name: (string)($organisation['name'] ?? ''));
				if ($key !== '' && isset($this->suppliers[$key]) === false) {
					$this->suppliers[$key] = $organisation['uuid'];
				}
			}
		}

		return $this->suppliers;
	}//end suppliers()

	/**
	 * Every organisation of a type that a name may match, as uuid and name.
	 *
	 * Merge tombstones and inactive organisations are left out: new data
	 * linked to them would never show where the live organisation is used.
	 *
	 * @param string $type Municipality or Supplier.
	 *
	 * @return array<int, array{uuid: string, name: mixed}>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function organisationsOfType(string $type): array {
		$coordinates = $this->coordinates();
		$query = ['@self' => ['register' => $coordinates['register'], 'schema' => $coordinates['organization']], 'type' => $type];
		$found = [];
		foreach ($this->allPages(query: $query, lens: []) as $entity) {
			$data = $entity->getObject();
			// The filter is checked again: a filter OpenRegister cannot apply must not widen the match.
			if (($data['type'] ?? null) === $type
				&& $entity->getUuid() !== null
				&& in_array(($data['status'] ?? null), self::UNMATCHED_STATUSES, true) === false
			) {
				$found[] = ['uuid' => (string)$entity->getUuid(), 'name' => ($data['name'] ?? '')];
			}
		}

		return $found;
	}//end organisationsOfType()

	/**
	 * Every object a search finds, page by page, read unscoped as the import must.
	 *
	 * @param array<string, mixed> $query The search, without `_limit` and `_offset`.
	 * @param array<string, string> $lens The lens added after the paging, [] for working objects.
	 *
	 * @return array<int, object>
	 */
	private function allPages(array $query, array $lens): array {
		$found = [];
		$offset = 0;
		do {
			$page = $this->searchPage(query: $query + ['_limit' => self::PAGE_SIZE, '_offset' => $offset], lens: $lens);
			foreach ($page as $entity) {
				$found[] = $entity;
			}

			$offset += self::PAGE_SIZE;
			$pageCount = count($page);
		} while ($pageCount === self::PAGE_SIZE);

		return $found;
	}//end allPages()

	/**
	 * One page of a search, read unscoped; no objects when OpenRegister answers no list.
	 *
	 * @param array<string, mixed> $query The search, with `_limit` and `_offset`.
	 * @param array<string, string> $lens The lens, [] for working objects.
	 *
	 * @return array<int, object>
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the pure query guard every search in lib/ shares.
	 */
	private function searchPage(array $query, array $lens): array {
		$page = $this->coordinates()['objectService']->searchObjects(
			query: SearchBounds::bounded(query: array_merge($query, $lens)),
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($page) === false) {
			return [];
		}

		return $page;
	}//end searchPage()

	/**
	 * The working object matching every filter, or null.
	 *
	 * @param string $schemaKey The coordinates key of the schema.
	 * @param array<string, string> $filters Field => exact value.
	 *
	 * @return object|null The entity (ObjectEntityInterface).
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function findOne(string $schemaKey, array $filters): ?object {
		return $this->search(schemaKey: $schemaKey, filters: $filters, lens: []);
	}//end findOne()

	/**
	 * The object matching every filter in any state, with that state, or null.
	 *
	 * A working object wins over an archived one, and an archived one over one
	 * in the trash: an object deleted by hand may share its import key with the
	 * one a later import created, and bringing the deleted one back would
	 * duplicate it. The state is the lens that found the object (design D9):
	 * a search without a lens finds only working objects, the archive lens only
	 * archived ones, and the trash is read from OpenRegister's trash listing,
	 * because its list search cannot return a soft-deleted object.
	 *
	 * @param string $schemaKey module or usage.
	 * @param array<string, string> $filters Field => exact value.
	 *
	 * @return array{entity: object, state: array{archived: bool, deleted: bool}}|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function findInAnyState(string $schemaKey, array $filters): ?array {
		$entity = $this->search(schemaKey: $schemaKey, filters: $filters, lens: []);
		if ($entity !== null) {
			return ['entity' => $entity, 'state' => self::STATE_WORKING];
		}

		$entity = $this->search(schemaKey: $schemaKey, filters: $filters, lens: self::ARCHIVED_LENS);
		if ($entity !== null) {
			return ['entity' => $entity, 'state' => self::STATE_ARCHIVED];
		}

		return $this->findInTrash(schemaKey: $schemaKey, filters: $filters);
	}//end findInAnyState()

	/**
	 * The first soft-deleted object of this schema that matches the filters.
	 *
	 * @param string $schemaKey The schema key.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array{entity: object, state: array{archived: bool, deleted: bool}}|null
	 */
	private function findInTrash(string $schemaKey, array $filters): ?array {
		foreach (($this->trash()[$schemaKey] ?? []) as $entity) {
			if (self::matchesFilters(entity: $entity, filters: $filters) === true) {
				return ['entity' => $entity, 'state' => self::STATE_DELETED];
			}
		}

		return null;
	}//end findInTrash()

	/**
	 * The first object a search with one lens returns that matches every filter, or null.
	 *
	 * The filters are checked again on the result: a filter OpenRegister cannot
	 * apply must not turn into a match.
	 *
	 * @param string $schemaKey The coordinates key of the schema.
	 * @param array<string, string> $filters Field => exact value.
	 * @param array<string, string> $lens No lens (working objects) or ARCHIVED_LENS.
	 *
	 * @return object|null The entity (ObjectEntityInterface).
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function search(string $schemaKey, array $filters, array $lens): ?object {
		$coordinates = $this->coordinates();
		$results = $coordinates['objectService']->searchObjects(
			query: array_merge(
				['@self' => ['register' => $coordinates['register'], 'schema' => $coordinates[$schemaKey]], '_limit' => 10],
				$lens,
				$filters
			),
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($results) === false) {
			return null;
		}

		foreach ($results as $entity) {
			if (self::matchesFilters(entity: $entity, filters: $filters) === true) {
				return $entity;
			}
		}

		return null;
	}//end search()

	/**
	 * Whether an object's data has every filter's value.
	 *
	 * @param object $entity The entity (ObjectEntityInterface).
	 * @param array<string, string> $filters Field => exact value.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-10-05-cmdb-export-import/tasks.md#task-5
	 */
	private static function matchesFilters(object $entity, array $filters): bool {
		$data = $entity->getObject();
		foreach ($filters as $field => $value) {
			if (self::relationUuid(value: ($data[$field] ?? null)) !== $value) {
				return false;
			}
		}

		return true;
	}//end matchesFilters()

	/**
	 * Save an object through OpenRegister and return its uuid.
	 *
	 * @param string $schemaKey The coordinates key of the schema.
	 * @param array<string, mixed> $data The object data.
	 * @param string|null $uuid The uuid to update, or null to create.
	 *
	 * @return string The uuid.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function save(string $schemaKey, array $data, ?string $uuid): string {
		$coordinates = $this->coordinates();
		$target = new ObjectFindTarget(register: $coordinates['register'], schema: $coordinates[$schemaKey]);
		$write = static fn (): object => $coordinates['objectService']->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: $target, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
		// A new object keeps the state the export gives it (a supplier is Active,
		// a usage In production), not the lifecycle's initial one.
		if ($uuid === null) {
			return (string)$this->keepingStates(operation: $write)->getUuid();
		}

		return (string)$write()->getUuid();
	}//end save()

	/**
	 * Run a create in OpenRegister's scope in which it keeps the lifecycle state it carries.
	 *
	 * The CMDB import is an administrator's import of what the service desk
	 * records, so OpenRegister lets its creates start in the source's state.
	 * An OpenRegister without that scope runs the create as it is.
	 *
	 * @param callable(): object $operation The create.
	 *
	 * @return object The stored entity.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function keepingStates(callable $operation): object {
		$keeper = $this->statesKeeper();
		if ($keeper === null) {
			return $operation();
		}

		return $keeper->keepingStates($operation);
	}//end keepingStates()

	/**
	 * OpenRegister's states keeper, or null on an OpenRegister without one.
	 *
	 * Resolved with get(): the app container answers has() false for a
	 * service another app registers, although get() finds it.
	 *
	 * @return object|null
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function statesKeeper(): ?object {
		if (interface_exists(self::STATES_KEEPER) === false) {
			return null;
		}

		try {
			$keeper = $this->container->get(self::STATES_KEEPER);
		} catch (Throwable $e) {
			return null;
		}

		if (is_object($keeper) === false || method_exists($keeper, 'keepingStates') === false) {
			return null;
		}

		return $keeper;
	}//end statesKeeper()

	/**
	 * The `missingRecords` mode of an import: the option, or DEFAULT_MISSING_RECORDS.
	 *
	 * @param array<string, mixed> $options The import options.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-records-missing-from-a-newer-export-shall-be-archived-by-default-or-kept-on-request-req-cmdb-012
	 */
	private static function missingRecordsFrom(array $options): string {
		$mode = ($options['missingRecords'] ?? null);
		if (is_string($mode) === false || $mode === '') {
			return self::DEFAULT_MISSING_RECORDS;
		}

		return $mode;
	}//end missingRecordsFrom()

	/**
	 * The archive sheet as the reader found it, with its APPIDs as match keys.
	 *
	 * @param array<string, mixed> $workbook What the reader returned.
	 *
	 * @return ArchiveSheet
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function archiveSheet(array $workbook): array {
		$archive = ($workbook['archive'] ?? []);

		return [
			'sheet' => (string)($archive['sheet'] ?? ($this->profile->archiveSheetName() ?? '')),
			'present' => (($archive['present'] ?? false) === true),
			'keyColumnMissing' => (($archive['keyColumnMissing'] ?? false) === true),
			'uncachedRows' => array_values(array_map('intval', (array)($archive['uncachedRows'] ?? []))),
			'keys' => $this->archiveKeys(appIds: (array)($archive['appIds'] ?? [])),
		];
	}//end archiveSheet()

	/**
	 * The archive sheet's APPIDs as a set of match keys.
	 *
	 * @param array<int, mixed> $appIds The raw APPID cells.
	 *
	 * @return array<string, true>
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function archiveKeys(array $appIds): array {
		$key = $this->profile->keyColumn();
		$keys = [];
		foreach ($appIds as $appId) {
			$values = $this->normaliser->normalise(cells: [$key => $appId], kinds: $this->idColumnKinds());
			$matchKey = self::matchKey(appId: ($values[$key] ?? ''));
			if ($matchKey !== '') {
				$keys[$matchKey] = true;
			}
		}

		return $keys;
	}//end archiveKeys()

	/**
	 * The report warning of an archiving import whose archive sheet is absent or has no key column, or has unreadable keys.
	 *
	 * Also the warning of a CMDB sheet with unreadable keys: it is handed the sheet's name and rows in the archive sheet's shape.
	 *
	 * @param array{sheet: string, keyColumnMissing: bool, uncachedRows: array<int, int>} $archive The archive sheet, or a CMDB sheet.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function archiveSheetWarning(array $archive): string {
		if ($archive['uncachedRows'] !== []) {
			// A long list is cut: the warning counts the rows and names where to look, not every one.
			$count = count($archive['uncachedRows']);
			$rows = implode(', ', array_slice($archive['uncachedRows'], 0, self::WARNED_ROWS));
			if ($count > self::WARNED_ROWS) {
				$rows .= ', …';
			}

			if ($count === 1) {
				return $this->l10n->t(
					'Sheet "%1$s" has an APPID without a cached value in row %2$s, so applications missing from the export are archived, not deleted.',
					[$archive['sheet'], $rows]
				);
			}

			return $this->l10n->t(
				'Sheet "%1$s" has an APPID without a cached value in %2$s rows (%3$s), so applications missing from the export are archived, not deleted.',
				[$archive['sheet'], $count, $rows]
			);
		}

		if ($archive['keyColumnMissing'] === true) {
			return $this->l10n->t(
				'Sheet "%1$s" has no column "%2$s", so applications missing from the export are archived, not deleted.',
				[$archive['sheet'], $this->profile->keyColumn()]
			);
		}

		return $this->l10n->t('Sheet "%s" was not found, so applications missing from the export are archived, not deleted.', [$archive['sheet']]);
	}//end archiveSheetWarning()

	/**
	 * Resolve OpenRegister's archive handler and object mapper, failing closed.
	 *
	 * @return array{handler: object, mapper: object} The handler, with `archiveWith()` and `unarchiveWith()`, and the
	 *                                                mapper, with `restoreObject()` and `findDeletedAcrossAllMagicTables()`.
	 *
	 * @throws CmdbImportException ARCHIVE_UNAVAILABLE.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function archiveServices(): array {
		if ($this->archiveServices !== null) {
			return $this->archiveServices;
		}

		$resolved = $this->resolveArchiveServices();
		if (self::isArchiveHandler(handler: $resolved['handler']) === false || self::isObjectMapper(mapper: $resolved['mapper']) === false) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::ARCHIVE_UNAVAILABLE,
				message: 'OpenRegister ArchiveHandler or MagicMapper is not available',
				previous: $resolved['previous']
			);
		}

		$this->archiveServices = ['handler' => $resolved['handler'], 'mapper' => $resolved['mapper']];
		return $this->archiveServices;
	}//end archiveServices()

	/**
	 * Get OpenRegister's archive handler and object mapper from the container.
	 *
	 * @return array{handler: mixed, mapper: mixed, previous: Throwable|null} Both services, or nulls and the
	 *                                                                        failure when the container could not give them.
	 */
	private function resolveArchiveServices(): array {
		try {
			$handler = $this->container->get(static::ARCHIVE_HANDLER_CLASS);
			$mapper = $this->container->get(static::OBJECT_MAPPER_CLASS);
			return ['handler' => $handler, 'mapper' => $mapper, 'previous' => null];
		} catch (Throwable $e) {
			$this->logger->warning('CmdbExportImportService: OpenRegister archive services could not be resolved', ['exception' => get_class($e)]);
			return ['handler' => null, 'mapper' => null, 'previous' => $e];
		}
	}//end resolveArchiveServices()

	/**
	 * Whether a service is an archive handler, with `archiveWith()` and `unarchiveWith()`.
	 *
	 * @param mixed $handler The service.
	 *
	 * @return bool
	 */
	private static function isArchiveHandler(mixed $handler): bool {
		return is_object($handler) === true && method_exists($handler, 'archiveWith') === true && method_exists($handler, 'unarchiveWith') === true;
	}//end isArchiveHandler()

	/**
	 * Whether a service is an object mapper, with `restoreObject()` and `findDeletedAcrossAllMagicTables()`.
	 *
	 * @param mixed $mapper The service.
	 *
	 * @return bool
	 */
	private static function isObjectMapper(mixed $mapper): bool {
		return is_object($mapper) === true && method_exists($mapper, 'restoreObject') === true
			&& method_exists($mapper, 'findDeletedAcrossAllMagicTables') === true;
	}//end isObjectMapper()

	/**
	 * Whether an object as OpenRegister's mapper reads it by uuid is archived and whether it is in the trash.
	 *
	 * Read from its `@self` metadata. Only for an object the mapper read
	 * itself (the one restoreObject() answers): a list search result carries
	 * no archive marker (design D9).
	 *
	 * @param object $entity The entity (ObjectEntityInterface).
	 *
	 * @return array{archived: bool, deleted: bool}
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private static function objectState(object $entity): array {
		$self = [];
		if ($entity instanceof JsonSerializable) {
			$serialised = $entity->jsonSerialize();
			if (is_array($serialised) === true && is_array($serialised['@self'] ?? null) === true) {
				$self = $serialised['@self'];
			}
		}

		return [
			'archived' => (self::isEmptyValue(value: ($self['archived'] ?? null)) === false),
			'deleted' => (self::isEmptyValue(value: ($self['deleted'] ?? null)) === false),
		];
	}//end objectState()

	/**
	 * Bring a matched module or usage back before it is written: out of the trash, then out of the archive.
	 *
	 * OpenRegister refuses a data write to an archived object, and the
	 * archive handler cannot reach one in the trash, hence the order. The
	 * trash listing does not say whether an object was archived before it was
	 * deleted; the restored object, read by the mapper, does. The update then
	 * starts from that object: the trash listing decodes every string that
	 * parses as JSON, so its copy of the data must not be written back.
	 *
	 * @param array{entity: object, state: array{archived: bool, deleted: bool}} $found The matched entity and its state.
	 *
	 * @return array{outcome: string|null, entity: object} restored, unarchived, or null when it was neither, and the
	 *                                                     entity whose data the update starts from.
	 *
	 * @throws CmdbImportException ARCHIVE_UNAVAILABLE when the archive services are missing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function revive(array $found): array {
		if ($found['state']['deleted'] === false && $found['state']['archived'] === false) {
			return ['outcome' => null, 'entity' => $found['entity']];
		}

		$revived = $this->restoredIfDeleted(found: $found);
		if ($revived['archived'] === true) {
			$this->unarchiveReturned(uuid: (string)$found['entity']->getUuid());
			$revived['outcome'] = ($revived['outcome'] ?? CmdbImportReport::UNARCHIVED);
		}

		return ['outcome' => $revived['outcome'], 'entity' => $revived['entity']];
	}//end revive()

	/**
	 * Take a matched object out of the trash when it is in it.
	 *
	 * @param array{entity: object, state: array{archived: bool, deleted: bool}} $found The matched entity and its state.
	 *
	 * @return array{outcome: string|null, entity: object, archived: bool} restored or null, the entity the update
	 *                                                                     starts from, and whether it is archived.
	 */
	private function restoredIfDeleted(array $found): array {
		$revived = ['outcome' => null, 'entity' => $found['entity'], 'archived' => $found['state']['archived']];
		if ($found['state']['deleted'] === false) {
			return $revived;
		}

		$restored = $this->restore(uuid: (string)$found['entity']->getUuid());
		$revived['outcome'] = CmdbImportReport::RESTORED;
		if (is_object($restored) === true && method_exists($restored, 'getObject') === true) {
			$revived['entity'] = $restored;
			$revived['archived'] = self::objectState(entity: $restored)['archived'];
		}

		return $revived;
	}//end restoredIfDeleted()

	/**
	 * Unarchive an object that is back in the export.
	 *
	 * @param string $uuid The object's uuid.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException ARCHIVE_UNAVAILABLE when the archive services are missing.
	 */
	private function unarchiveReturned(string $uuid): void {
		$this->archiveServices()['handler']->unarchiveWith(
			request: new ObjectStateRequest(identifier: $uuid, reason: self::REASON_PREFIX . 'back in the export', register: null, schema: null)
		);
	}//end unarchiveReturned()

	/**
	 * Take one object out of the trash, and out of this run's copy of the trash.
	 *
	 * @param string $uuid The object.
	 *
	 * @return mixed What MagicMapper::restoreObject() answers: the object as it reads it.
	 *
	 * @throws CmdbImportException ARCHIVE_UNAVAILABLE when the archive services are missing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function restore(string $uuid): mixed {
		$restored = $this->archiveServices()['mapper']->restoreObject(uuid: $uuid);
		if ($this->trash !== null) {
			unset($this->trash['module'][$uuid], $this->trash['usage'][$uuid]);
		}

		return $restored;
	}//end restore()

	/**
	 * The register's soft-deleted modules and usages, read once per run.
	 *
	 * OpenRegister's list search cannot return a soft-deleted object, whatever
	 * `_includeDeleted` says, so the trash is read from the trash listing that
	 * the Deleted page uses (design D9). That listing scans every magic table
	 * of the instance, so it is read once, lazily, and only this register's
	 * modules and usages are kept. Its objects carry no archive or trash
	 * marker; everything in it is deleted. Without the archive services (a
	 * `keep` import on an OpenRegister without them) the trash cannot be read:
	 * nothing in it is matched, and the log says so. A listing that throws is
	 * not cached, so the next row reads it again.
	 *
	 * It is read for `keep` as well: matching is not tied to the mode (REQ-CMDB-016),
	 * and an application a person soft-deleted by hand must be restored, not
	 * created a second time. The listing cannot be narrowed, so the cost is one
	 * scan per run, paid on the first row no working or archived object matches.
	 *
	 * @return array{module: array<string, object>, usage: array<string, object>} Schema key => uuid => entity.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private function trash(): array {
		if ($this->trash !== null) {
			return $this->trash;
		}

		try {
			$services = $this->archiveServices();
		} catch (CmdbImportException $e) {
			$this->logger->warning('CmdbExportImportService: OpenRegister trash is not readable; soft-deleted modules and usages are not matched');
			$this->trash = ['module' => [], 'usage' => []];
			return $this->trash;
		}

		// Cached only once the listing was read: a listing that fails fails its row, and the
		// next row reads it again instead of matching against an empty trash and duplicating.
		$deleted = $services['mapper']->findDeletedAcrossAllMagicTables(limit: null, offset: null, _rbac: false, _multitenancy: false);
		$this->trash = self::registerTrash(deleted: $deleted, coordinates: $this->coordinates());

		return $this->trash;
	}//end trash()

	/**
	 * The modules and usages of this register among the instance's soft-deleted objects.
	 *
	 * @param mixed $deleted What MagicMapper::findDeletedAcrossAllMagicTables() answered.
	 * @param array<string, mixed> $coordinates The register and schema ids, from coordinates().
	 *
	 * @return array{module: array<string, object>, usage: array<string, object>} Schema key => uuid => entity.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-that-returns-to-the-export-shall-be-unarchived-or-restored-never-duplicated-req-cmdb-016
	 */
	private static function registerTrash(mixed $deleted, array $coordinates): array {
		$trash = ['module' => [], 'usage' => []];
		if (is_array($deleted) === false) {
			return $trash;
		}

		foreach ($deleted as $entity) {
			foreach (self::trashSchemaKeys(entity: $entity, coordinates: $coordinates) as $schemaKey) {
				$trash[$schemaKey][(string)$entity->getUuid()] = $entity;
			}
		}

		return $trash;
	}//end registerTrash()

	/**
	 * The schema keys (module, usage) a soft-deleted object of this register belongs to; none for anything else.
	 *
	 * @param mixed $entity One entry of what MagicMapper::findDeletedAcrossAllMagicTables() answered.
	 * @param array<string, mixed> $coordinates The register and schema ids, from coordinates().
	 *
	 * @return array<int, string>
	 */
	private static function trashSchemaKeys(mixed $entity, array $coordinates): array {
		if (self::isRegisterTrash(entity: $entity, coordinates: $coordinates) === false) {
			return [];
		}

		$schemaKeys = [];
		foreach (['module', 'usage'] as $schemaKey) {
			if ((string)$entity->getSchema() === (string)$coordinates[$schemaKey]) {
				$schemaKeys[] = $schemaKey;
			}
		}

		return $schemaKeys;
	}//end trashSchemaKeys()

	/**
	 * Whether a soft-deleted entry is an object of this register with a uuid.
	 *
	 * @param mixed $entity One entry of what MagicMapper::findDeletedAcrossAllMagicTables() answered.
	 * @param array<string, mixed> $coordinates The register and schema ids, from coordinates().
	 *
	 * @return bool
	 */
	private static function isRegisterTrash(mixed $entity, array $coordinates): bool {
		return is_object($entity) === true && (string)$entity->getRegister() === (string)$coordinates['register'] && $entity->getUuid() !== null;
	}//end isRegisterTrash()

	/**
	 * Archive or soft-delete every application of the municipality whose APPID left the CMDB sheets.
	 *
	 * Runs after the last row of an import that was not cancelled, under the
	 * same register lock. The whole scope is loaded before anything is
	 * written, so the paging is not shifted by the writes. Every application
	 * has its own error boundary. A cancel is honoured before the scope is
	 * loaded and before each application: what was archived or deleted so far
	 * stays, and the report says the run was cancelled.
	 *
	 * @param CmdbImportRun $run The run: the consumer, the archive sheet, the operation id (for the archive
	 *                           reason) and the report.
	 * @param int $processedItems The rows already counted as processed.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function reconcile(CmdbImportRun $run, int $processedItems): void {
		$operationId = $run->operationId;
		$report = $run->report;
		// A cancel that came in during the last row stops the import before anything is archived or deleted.
		if ($this->progressTracker->isCancelRequested(operationId: $operationId) === true) {
			$report->markCancelled();
			return;
		}

		$scope = $this->reconciliationScope(municipalityUuid: $run->municipalityUuid());
		$this->progressTracker->setPhase(phase: 'reconciling', data: ['total_items' => ($processedItems + count($scope))]);

		foreach ($scope as $index => $application) {
			if ($this->progressTracker->isCancelRequested(operationId: $operationId) === true) {
				$report->markCancelled();
				return;
			}

			// Every APPID on a CMDB sheet was handled by its row, whatever the row's outcome.
			if (isset($this->winningSheets[$application['key']]) === false) {
				$this->reconcileApplication(application: $application, run: $run);
			}

			$this->progressTracker->updateProgress(processedItems: ($processedItems + $index + 1));
		}
	}//end reconcile()

	/**
	 * The municipality's usages, in every state, each with its module when that module carries this municipality's import key.
	 *
	 * A usage of a hand-made module, or of a module another organisation
	 * imported, is left out: only what this municipality's import created is
	 * reconciled. Working and archived usages are paged with one lens each,
	 * soft-deleted ones come from the trash (design D9); each object keeps the
	 * state its lens or the trash gave it. When an import key occurs more than
	 * once, only the entry the import would match is kept (onePerKey()).
	 *
	 * @param string $municipalityUuid The consumer of this import.
	 *
	 * @return array<int, array{key: string, usage: object, module: object, states: array<string, array{archived: bool, deleted: bool}>}>
	 *         Per application, the APPID's match key, the usage, the module and the state of both by schema key.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function reconciliationScope(string $municipalityUuid): array {
		$owned = $this->ownedUsages(municipalityUuid: $municipalityUuid);

		$prefix = $this->profile->externalKeyPrefix() . ':' . $municipalityUuid . ':';
		$modules = $this->modulesByUuid(uuids: array_values(array_unique(array_column($owned, 'module'))));
		$scope = [];
		foreach ($owned as $usage) {
			$module = ($modules[$usage['module']] ?? null);
			$key = self::importKeyOf(module: $module, prefix: $prefix);
			if ($key !== '') {
				$scope[] = ['key' => $key] + self::scopeObjects(usage: $usage, module: $module);
			}
		}

		return self::onePerKey(scope: $scope);
	}//end reconciliationScope()

	/**
	 * The usages of the municipality, in every state, that relate to a module, each with that module's uuid.
	 *
	 * @param string $municipalityUuid The consumer of this import.
	 *
	 * @return array<int, array{entity: object, state: array{archived: bool, deleted: bool}, module: string}>
	 */
	private function ownedUsages(string $municipalityUuid): array {
		$owned = [];
		foreach ($this->usagesInEveryState(municipalityUuid: $municipalityUuid) as $usage) {
			$data = $usage['entity']->getObject();
			$moduleUuid = self::relationUuid(value: ($data['module'] ?? null));
			// The filter is checked again: a filter OpenRegister cannot apply must not widen the scope.
			if (self::relationUuid(value: ($data['consumer'] ?? null)) === $municipalityUuid && $moduleUuid !== null && $usage['entity']->getUuid() !== null) {
				$owned[] = $usage + ['module' => $moduleUuid];
			}
		}

		return $owned;
	}//end ownedUsages()

	/**
	 * The APPID match key of a module this municipality's import created, or '' for any other module.
	 *
	 * @param array{entity: object, state: array{archived: bool, deleted: bool}}|null $module The module, or null
	 *                                                                                       when it was not found.
	 * @param string                                                                 $prefix The external-key
	 *                                                                                       prefix of this import.
	 *
	 * @return string The key; never '' for a module in scope, as the key follows the prefix.
	 */
	private static function importKeyOf(?array $module, string $prefix): string {
		if ($module === null) {
			return '';
		}

		$externalKey = (string)($module['entity']->getObject()['externalKey'] ?? '');
		if (str_starts_with($externalKey, $prefix) === true && strlen($externalKey) > strlen($prefix)) {
			return substr($externalKey, strlen($prefix));
		}

		return '';
	}//end importKeyOf()

	/**
	 * The usage and module of one application in the reconciliation scope, with the state of both.
	 *
	 * @param array{entity: object, state: array{archived: bool, deleted: bool}} $usage  The owned usage.
	 * @param array{entity: object, state: array{archived: bool, deleted: bool}} $module The usage's module.
	 *
	 * @return array{usage: object, module: object, states: array<string, array{archived: bool, deleted: bool}>}
	 */
	private static function scopeObjects(array $usage, array $module): array {
		return [
			'usage' => $usage['entity'],
			'module' => $module['entity'],
			'states' => ['usage' => $usage['state'], 'module' => $module['state']],
		];
	}//end scopeObjects()

	/**
	 * One application per import key: the entry the import would match, with the other usages of the key as extras.
	 *
	 * The import takes a working module before an archived one, and an archived
	 * one before one in the trash (design D4), so a module deleted by hand next
	 * to the one a later import created is never revived. The reconciliation
	 * follows the same order: the entry with the best module state is the
	 * application, the best usage state breaks a tie, and the first one listed
	 * breaks the rest. The other entries of the key are not dropped: their
	 * usages, and their modules when those are not in the trash, are carried
	 * as `extras` and brought to the same state, so a stray usage of a stale
	 * duplicate does not stay visible. Nothing in the trash is restored for an
	 * extra, and nothing the application itself holds is listed twice.
	 *
	 * @param array<int, ScopeEntry> $scope The entries.
	 *
	 * @return array<int, ScopeEntry>
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function onePerKey(array $scope): array {
		$preferred = [];
		foreach (self::groupedByKey(scope: $scope) as $key => $group) {
			$preferred[$key] = self::mostVisible(entries: $group);
			$preferred[$key]['extras'] = self::extrasOf(application: $preferred[$key], entries: $group);
		}

		return array_values($preferred);
	}//end onePerKey()

	/**
	 * The entries of a scope grouped by their key.
	 *
	 * @param array<int, ScopeEntry> $scope The entries.
	 *
	 * @return array<string, non-empty-list<ScopeEntry>>
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function groupedByKey(array $scope): array {
		$groups = [];
		foreach ($scope as $application) {
			$groups[$application['key']][] = $application;
		}

		return $groups;
	}//end groupedByKey()

	/**
	 * The entry of a key whose module and usage states rank first (the first one on a tie).
	 *
	 * @param non-empty-list<ScopeEntry> $entries The entries of one key.
	 *
	 * @return ScopeEntry
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function mostVisible(array $entries): array {
		$best = $entries[0];
		$bestRank = self::visibilityRank(application: $best);
		foreach ($entries as $application) {
			$rank = self::visibilityRank(application: $application);
			if ($rank < $bestRank) {
				$best = $application;
				$bestRank = $rank;
			}
		}

		return $best;
	}//end mostVisible()

	/**
	 * The visibility rank of an entry: its module state weighs three times its usage state; lower is more visible.
	 *
	 * @param ScopeEntry $application The entry.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function visibilityRank(array $application): int {
		return ((self::stateRank(state: $application['states']['module']) * 3) + self::stateRank(state: $application['states']['usage']));
	}//end visibilityRank()

	/**
	 * The usages and modules of the other entries of a key that the reconciliation brings to the same state.
	 *
	 * A usage or module appears once, and not when the application holds it
	 * itself. One in the trash is left out: it is not visible, and restoring
	 * a stale duplicate is what the preference rule exists to prevent.
	 *
	 * @param ScopeEntry $application The preferred entry of the key.
	 * @param array<int, ScopeEntry> $entries Every entry of the key.
	 *
	 * @return array<int, ScopeExtra> Usages first, then modules.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function extrasOf(array $application, array $entries): array {
		$seen = [(string)$application['usage']->getUuid() => true, (string)$application['module']->getUuid() => true];
		$found = ['usage' => [], 'module' => []];
		foreach ($entries as $entry) {
			foreach (['usage', 'module'] as $schemaKey) {
				$uuid = (string)$entry[$schemaKey]->getUuid();
				if (isset($seen[$uuid]) === false && $entry['states'][$schemaKey]['deleted'] === false) {
					$seen[$uuid] = true;
					$found[$schemaKey][] = ['schemaKey' => $schemaKey, 'uuid' => $uuid, 'state' => $entry['states'][$schemaKey]];
				}
			}
		}

		return array_merge($found['usage'], $found['module']);
	}//end extrasOf()

	/**
	 * How far down the preference order a state is: working 0, archived 1, deleted 2.
	 *
	 * @param array{archived: bool, deleted: bool} $state The state.
	 *
	 * @return int
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function stateRank(array $state): int {
		if ($state['deleted'] === true) {
			return 2;
		}

		if ($state['archived'] === true) {
			return 1;
		}

		return 0;
	}//end stateRank()

	/**
	 * The usages that name this municipality as consumer, in every state, each with that state.
	 *
	 * Working and archived usages are paged with one lens each; soft-deleted
	 * ones come from the trash, which is not filtered by consumer, so the
	 * caller checks the consumer of every usage.
	 *
	 * @param string $municipalityUuid The consumer of this import.
	 *
	 * @return array<int, array{entity: object, state: array{archived: bool, deleted: bool}}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function usagesInEveryState(string $municipalityUuid): array {
		$coordinates = $this->coordinates();
		$query = ['@self' => ['register' => $coordinates['register'], 'schema' => $coordinates['usage']], 'consumer' => $municipalityUuid];
		$usages = [];
		foreach ([[[], self::STATE_WORKING], [self::ARCHIVED_LENS, self::STATE_ARCHIVED]] as [$lens, $state]) {
			foreach ($this->allPages(query: $query, lens: $lens) as $usage) {
				$usages[] = ['entity' => $usage, 'state' => $state];
			}
		}

		foreach ($this->trash()['usage'] as $usage) {
			$usages[] = ['entity' => $usage, 'state' => self::STATE_DELETED];
		}

		return $usages;
	}//end usagesInEveryState()

	/**
	 * The modules with these uuids, in every state, each with its state.
	 *
	 * Per chunk of PAGE_SIZE uuids one search without a lens and one with
	 * the archive lens; the rest is looked up in the trash.
	 *
	 * @param array<int, string> $uuids The module uuids.
	 *
	 * @return array<string, array{entity: object, state: array{archived: bool, deleted: bool}}> Uuid => entity and state.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function modulesByUuid(array $uuids): array {
		$coordinates = $this->coordinates();
		$modules = [];
		foreach (array_chunk($uuids, self::PAGE_SIZE) as $chunk) {
			// The chunks are disjoint, so a uuid found in an earlier chunk is never overwritten.
			$modules += $this->modulesInChunk(chunk: $chunk, coordinates: $coordinates);
		}

		foreach ($uuids as $uuid) {
			$trashed = ($this->trash()['module'][$uuid] ?? null);
			if (isset($modules[$uuid]) === false && $trashed !== null) {
				$modules[$uuid] = ['entity' => $trashed, 'state' => self::STATE_DELETED];
			}
		}

		return $modules;
	}//end modulesByUuid()

	/**
	 * The working and archived modules of one chunk of uuids; a module both lenses return keeps the first state.
	 *
	 * @param array<int, string> $chunk At most PAGE_SIZE module uuids.
	 * @param array<string, mixed> $coordinates The object service and register and schema ids, from coordinates().
	 *
	 * @return array<string, array{entity: object, state: array{archived: bool, deleted: bool}}> Uuid => entity and state.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function modulesInChunk(array $chunk, array $coordinates): array {
		$modules = [];
		$query = ['@self' => ['register' => $coordinates['register'], 'schema' => $coordinates['module']], '_ids' => $chunk, '_limit' => count($chunk)];
		foreach ([[[], self::STATE_WORKING], [self::ARCHIVED_LENS, self::STATE_ARCHIVED]] as [$lens, $state]) {
			foreach ($this->lensResults(coordinates: $coordinates, query: array_merge($query, $lens)) as $entity) {
				$uuid = (string)$entity->getUuid();
				if (in_array($uuid, $chunk, true) === true && isset($modules[$uuid]) === false) {
					$modules[$uuid] = ['entity' => $entity, 'state' => $state];
				}
			}
		}

		return $modules;
	}//end modulesInChunk()

	/**
	 * What one unscoped search finds; nothing when OpenRegister answers no list.
	 *
	 * @param array<string, mixed> $coordinates The object service, from coordinates().
	 * @param array<string, mixed> $query The search, with its lens.
	 *
	 * @return array<int, object>
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the pure query guard every search in lib/ shares.
	 */
	private function lensResults(array $coordinates, array $query): array {
		$results = $coordinates['objectService']->searchObjects(
			query: SearchBounds::bounded(query: $query),
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($results) === false) {
			return [];
		}

		return $results;
	}//end lensResults()

	/**
	 * Archive or soft-delete one application that left the CMDB sheets, usage first, in its own error boundary.
	 *
	 * The writes go in this order: the application's own usage, the other
	 * usages of its key, its module, the other modules. A failure stops the
	 * application there and reports one `failed` row (the step and the
	 * exception class, no list of what was already written). What it leaves:
	 * a failing own usage leaves everything as it was; a failing extra usage
	 * leaves the own usage in the new state, that extra and the module as
	 * they were (so the extra stays visible and the module stays working);
	 * a failing module leaves every usage in the new state and the module
	 * as it was. The next import reconciles the application again.
	 * An application already in the state the export asks for is not reported.
	 *
	 * @param ScopeEntry $application The application.
	 * @param CmdbImportRun $run The run: the archive sheet, the operation id (for the archive reason) and the report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function reconcileApplication(array $application, CmdbImportRun $run): void {
		$moduleData = $application['module']->getObject();
		[
			'target' => $target,
			'reason' => $reason,
			'sheet' => $sheet,
			'onArchiveSheet' => $onArchiveSheet,
		] = $this->reconcileTarget(key: $application['key'], run: $run);
		$row = new CmdbImportRow(
			run: $run,
			entry: [
				'sheet' => $sheet,
				'row' => 0,
				'appId' => (string)($moduleData['externalNumber'] ?? $application['key']),
				'name' => (string)($moduleData['name'] ?? ''),
			]
		);
		$row->moduleUuid = (string)$application['module']->getUuid();
		$row->usageUuid = (string)$application['usage']->getUuid();
		$row->step = 'archive';
		$changed = false;
		try {
			foreach (self::itemsOf(application: $application, restoreDeleted: $onArchiveSheet) as $item) {
				foreach (self::transitions(item: $item, target: $target) as $step) {
					$row->step = $step;
					$this->transition(step: $step, item: $item + ['reason' => $reason]);
					$changed = true;
				}
			}
		} catch (Throwable $e) {
			// The module's stored values are taken out of the log line, as a row's cells are.
			$row->values = array_map('strval', array_filter($moduleData, static fn (mixed $value): bool => is_scalar($value)));
			$this->failRow(row: $row, e: $e);
			return;
		}

		if ($changed === true) {
			$row->report(outcome: $target);
		}
	}//end reconcileApplication()

	/**
	 * Where an application that left the CMDB sheets goes, and the archive reason it gets.
	 *
	 * Listed on the archive sheet: archived, with that sheet as the reason.
	 * Otherwise soft-deleted, but only when the workbook is authoritative for
	 * a deletion: it has the archive sheet and every source sheet, and no sheet
	 * has a row whose key could not be read. In every other case it is archived.
	 *
	 * @param string $key The application key.
	 * @param CmdbImportRun $run The run: the archive sheet and the operation id, for the archive reason.
	 *
	 * @return array{target: string, reason: string, sheet: string, onArchiveSheet: bool}
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function reconcileTarget(string $key, CmdbImportRun $run): array {
		$archive = $run->archive;
		$operationId = $run->operationId;
		if ($archive['present'] === true && isset($archive['keys'][$key]) === true) {
			return self::archiveSheetTarget(archive: $archive, operationId: $operationId);
		}

		return [
			'target' => $this->missingApplicationTarget(archive: $archive),
			'reason' => self::REASON_PREFIX . 'not in the export (' . $operationId . ')',
			'sheet' => '',
			'onArchiveSheet' => false,
		];
	}//end reconcileTarget()

	/**
	 * The target of an application the archive sheet lists: archived, with that sheet as the reason.
	 *
	 * @param array<string, mixed> $archive The run's archive sheet.
	 * @param string $operationId The run's operation id.
	 *
	 * @return array{target: string, reason: string, sheet: string, onArchiveSheet: bool}
	 */
	private static function archiveSheetTarget(array $archive, string $operationId): array {
		return [
			'target' => CmdbImportReport::ARCHIVED,
			'reason' => self::REASON_PREFIX . 'on sheet "' . $archive['sheet'] . '" (' . $operationId . ')',
			'sheet' => $archive['sheet'],
			'onArchiveSheet' => true,
		];
	}//end archiveSheetTarget()

	/**
	 * Deleted when the workbook is authoritative for a deletion, else archived.
	 *
	 * @param array<string, mixed> $archive The run's archive sheet.
	 *
	 * @return string
	 */
	private function missingApplicationTarget(array $archive): string {
		if ($archive['present'] === true && $archive['uncachedRows'] === [] && $this->unreadableKeyRows === [] && $this->absentSheets === []) {
			// A sheet with an unreadable key (the archive sheet or a CMDB sheet), or a source sheet the workbook
			// lacks, may list this application, so the workbook is not authoritative for a deletion.
			return CmdbImportReport::DELETED;
		}

		return CmdbImportReport::ARCHIVED;
	}//end missingApplicationTarget()

	/**
	 * What one application brings to the state the export asks for: its usage and the other usages of its key, then its module and the other modules.
	 *
	 * Own usage, extra usages, own module, extra modules. Usages come before
	 * modules, so a failure leaves usages in the new state and a module at
	 * worst unchanged; it does not leave a module changed under a usage that
	 * still shows. An extra usage that fails does hold back the module.
	 *
	 * Only the application's own objects are restored from the trash, and only
	 * when `restoreDeleted` says so; the extras never are.
	 *
	 * @param ScopeEntry $application The application.
	 * @param bool $restoreDeleted Whether the application's own objects in the trash are restored to be archived.
	 *
	 * @return array<int, array{schemaKey: string, uuid: string, state: array{archived: bool, deleted: bool}, restore: bool}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function itemsOf(array $application, bool $restoreDeleted): array {
		$items = [];
		foreach (['usage', 'module'] as $schemaKey) {
			// Every usage is written before any module, whoever holds it.
			$items[] = [
				'schemaKey' => $schemaKey,
				'uuid' => (string)$application[$schemaKey]->getUuid(),
				'state' => $application['states'][$schemaKey],
				'restore' => $restoreDeleted,
			];
			array_push($items, ...self::extrasForSchema(application: $application, schemaKey: $schemaKey));
		}

		return $items;
	}//end itemsOf()

	/**
	 * The extra objects an application carries for a schema, none of them restored.
	 *
	 * @param array<string, mixed> $application The application with its objects and states.
	 * @param string               $schemaKey   The schema key.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function extrasForSchema(array $application, string $schemaKey): array {
		$extras = [];
		foreach (($application['extras'] ?? []) as $extra) {
			if ($extra['schemaKey'] === $schemaKey) {
				$extras[] = $extra + ['restore' => false];
			}
		}

		return $extras;
	}//end extrasForSchema()

	/**
	 * The steps that bring one module or usage to the state the export asks for (design D5).
	 *
	 * Deleted: soft-delete what is not in the trash yet. Archived: archive
	 * what is working; an object in the trash is restored first only when the
	 * archive sheet lists it, so a workbook without the sheet never takes
	 * anything out of the trash.
	 *
	 * @param array{state: array{archived: bool, deleted: bool}, restore: bool} $item The object's state, and
	 *                                                                               whether an object in the trash is restored to be archived.
	 * @param string $target archived or deleted.
	 *
	 * @return array<int, string> delete, restore and archive, in order; empty when nothing changes.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private static function transitions(array $item, string $target): array {
		$state = $item['state'];
		$restoreDeleted = $item['restore'];
		if ($target === CmdbImportReport::DELETED) {
			return self::deleteTransitions(state: $state);
		}

		if ($state['deleted'] === true) {
			return self::archiveFromTrashTransitions(restoreDeleted: $restoreDeleted);
		}

		if ($state['archived'] === true) {
			return [];
		}

		return ['archive'];
	}//end transitions()

	/**
	 * The steps that soft-delete an object: none when it is in the trash already.
	 *
	 * @param array{archived: bool, deleted: bool} $state The object's state.
	 *
	 * @return array<int, string>
	 */
	private static function deleteTransitions(array $state): array {
		if ($state['deleted'] === true) {
			return [];
		}

		return ['delete'];
	}//end deleteTransitions()

	/**
	 * The steps that archive an object in the trash: restore it first, but only when the archive sheet lists it.
	 *
	 * @param bool $restoreDeleted Whether an object in the trash is restored to be archived.
	 *
	 * @return array<int, string>
	 */
	private static function archiveFromTrashTransitions(bool $restoreDeleted): array {
		if ($restoreDeleted === true) {
			return ['restore', 'archive'];
		}

		return [];
	}//end archiveFromTrashTransitions()

	/**
	 * Run one step through OpenRegister: soft delete, restore from the trash, or archive.
	 *
	 * @param string $step delete, restore or archive.
	 * @param array{schemaKey: string, uuid: string, reason: string} $item The coordinates key of the schema,
	 *                                                                     the object and the archive reason.
	 *
	 * @return void
	 *
	 * @throws RuntimeException When OpenRegister does not delete the object.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-an-application-missing-from-the-cmdb-sheets-shall-be-archived-when-the-archive-sheet-lists-it-and-soft-deleted-when-no-sheet-does-req-cmdb-015
	 */
	private function transition(string $step, array $item): void {
		$uuid = $item['uuid'];
		if ($step === 'delete') {
			$coordinates = $this->coordinates();
			$deleted = $coordinates['objectService']->deleteObject(
				new ObjectDeletion(
					uuid: $uuid,
					target: new ObjectFindTarget(
							register: $coordinates['register'],
							schema: $coordinates[$item['schemaKey']]
						)
				),
				_rbac: false,
				_multitenancy: false
			);
			if ($deleted !== true) {
				throw new RuntimeException('OpenRegister did not delete the object');
			}

			return;
		}

		if ($step === 'restore') {
			$this->restore(uuid: $uuid);
			return;
		}

		$this->archiveServices()['handler']->archiveWith(
			request: new ObjectStateRequest(identifier: $uuid, reason: $item['reason'], register: null, schema: null)
		);
	}//end transition()

	/**
	 * Resolve OpenRegister's mapping engine.
	 *
	 * @return object The engine, with `mapRow(array, array, int): array`.
	 *
	 * @throws CmdbImportException MAPPING_UNAVAILABLE.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-3
	 */
	private function resolveEngine(): object {
		$class = static::ENGINE_CLASS;
		$engine = $this->containerEngine(class: $class);
		if ($engine === null && class_exists($class) === true) {
			$engine = (new OpenRegisterInstance(container: $this->container))->build(class: $class);
		}

		if ($engine !== null && self::isMappingEngine(engine: $engine) === true) {
			return $engine;
		}

		throw new CmdbImportException(errorCode: CmdbImportException::MAPPING_UNAVAILABLE, message: 'OpenRegister MappingEngine is not available');
	}//end resolveEngine()

	/**
	 * The mapping engine the container holds, when it has one with `mapRow`.
	 *
	 * @param string $class The engine class.
	 *
	 * @return object|null
	 */
	private function containerEngine(string $class): ?object {
		try {
			if ($this->container->has($class) === false) {
				return null;
			}

			$engine = $this->container->get($class);
		} catch (Throwable $e) {
			// Fall through to the class check.
			return null;
		}

		if (self::isMappingEngine(engine: $engine) === true) {
			return $engine;
		}

		return null;
	}//end containerEngine()

	/**
	 * Whether a candidate is a mapping engine: an object with `mapRow`.
	 *
	 * @param mixed $engine The candidate.
	 *
	 * @return bool
	 */
	private static function isMappingEngine(mixed $engine): bool {
		return is_object($engine) === true && method_exists($engine, 'mapRow') === true;
	}//end isMappingEngine()

	/**
	 * Resolve OpenRegister and the register and schema ids, failing closed.
	 *
	 * @return array{objectService: ObjectServiceInterface, register: int, module: int, organization: int, usage: int, contactPerson: int}
	 *
	 * @throws CmdbImportException NOT_CONFIGURED when OpenRegister or a schema is not configured,
	 *                             SCHEMA_OUTDATED when a schema lacks a match property.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function resolveCoordinates(): array {
		$objectService = $this->containerObjectService();
		$register = (int)($this->settingsService->getVoorzieningenConfig()['register'] ?? 0);
		$schemas = $this->matchSchemaIds();
		if ($objectService instanceof ObjectServiceInterface === false || $register <= 0 || in_array(0, $schemas, true) === true) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::NOT_CONFIGURED,
				message: 'OpenRegister or the stackiq register and schemas are not configured'
			);
		}

		$this->assertMatchProperties(schemas: $schemas);

		return array_merge(['objectService' => $objectService, 'register' => $register], $schemas);
	}//end resolveCoordinates()

	/**
	 * OpenRegister's object service from the container, or null when it cannot give one.
	 *
	 * @return mixed
	 */
	private function containerObjectService(): mixed {
		try {
			return $this->container->get(ObjectServiceInterface::class);
		} catch (Throwable $e) {
			return null;
		}
	}//end containerObjectService()

	/**
	 * The configured schema id of every schema the import matches on, 0 when one is not configured.
	 *
	 * @return array<string, int> Schema key => schema id.
	 */
	private function matchSchemaIds(): array {
		$schemas = [];
		foreach (array_keys(self::MATCH_PROPERTIES) as $type) {
			$schemas[$type] = (int)($this->settingsService->getSchemaIdForObjectType($type) ?? 0);
		}

		return $schemas;
	}//end matchSchemaIds()

	/**
	 * Refuse the import when a schema does not declare the properties and write rules the import relies on.
	 *
	 * The module properties, and the admin-only update rule on `externalKey`,
	 * arrive with the register fragment (module 0.3.8 and later), which an
	 * installation gets only after its register configuration is imported
	 * again. A missing rule is reported as `<property>.authorization.update`.
	 *
	 * @param array<string, int> $schemas Schema key => schema id.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException NOT_CONFIGURED when the schemas cannot be read,
	 *                             SCHEMA_OUTDATED when one lacks a match property.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	private function assertMatchProperties(array $schemas): void {
		$mapper = $this->schemaMapper();
		foreach (array_keys(self::MATCH_PROPERTIES) as $type) {
			$schema = new CmdbMatchSchema(type: $type, id: $schemas[$type]);
			self::assertDeclares(schema: $schema, properties: $this->declaredProperties(mapper: $mapper, schema: $schema));
		}
	}//end assertMatchProperties()

	/**
	 * OpenRegister's schema mapper, failing closed.
	 *
	 * @return object The mapper, with `find()`.
	 *
	 * @throws CmdbImportException NOT_CONFIGURED when it is not available.
	 */
	private function schemaMapper(): object {
		try {
			$mapper = $this->container->get(static::SCHEMA_MAPPER_CLASS);
		} catch (Throwable $e) {
			$mapper = null;
		}

		if (is_object($mapper) === false || method_exists($mapper, 'find') === false) {
			throw new CmdbImportException(errorCode: CmdbImportException::NOT_CONFIGURED, message: 'OpenRegister SchemaMapper is not available');
		}

		return $mapper;
	}//end schemaMapper()

	/**
	 * The property definitions a schema declares, read unscoped.
	 *
	 * @param object $mapper OpenRegister's schema mapper.
	 * @param CmdbMatchSchema $schema The schema.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws CmdbImportException NOT_CONFIGURED when the schema cannot be read.
	 */
	private function declaredProperties(object $mapper, CmdbMatchSchema $schema): array {
		try {
			$properties = $mapper->find(id: $schema->id, _rbac: false, _multitenancy: false)->getProperties();
		} catch (Throwable $e) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::NOT_CONFIGURED,
				message: 'The ' . $schema->type . ' schema cannot be read: ' . get_class($e),
				previous: $e
			);
		}

		return (array)$properties;
	}//end declaredProperties()

	/**
	 * Refuse a schema that lacks a property the import matches on, or the update rule it relies on.
	 *
	 * @param CmdbMatchSchema $schema The schema.
	 * @param array<string, mixed> $properties The schema's property definitions.
	 *
	 * @return void
	 *
	 * @throws CmdbImportException SCHEMA_OUTDATED when something is missing.
	 */
	private static function assertDeclares(CmdbMatchSchema $schema, array $properties): void {
		$missing = array_values(array_diff(self::MATCH_PROPERTIES[$schema->type], array_keys($properties)));
		array_push($missing, ...self::missingUpdateRules(type: $schema->type, properties: $properties));
		if ($missing !== []) {
			throw new CmdbImportException(
				errorCode: CmdbImportException::SCHEMA_OUTDATED,
				message: 'The ' . $schema->type . ' schema does not declare the properties the import matches on',
				details: ['schema' => $schema->type, 'missing' => $missing]
			);
		}
	}//end assertDeclares()

	/**
	 * The declared properties of a schema that lack the update rule the import relies on.
	 *
	 * A property that is not declared at all is already reported as missing.
	 *
	 * @param string $type The schema key.
	 * @param array<string, mixed> $properties The schema's property definitions.
	 *
	 * @return array<int, string> `<property>.authorization.update` per property without the rule.
	 */
	private static function missingUpdateRules(string $type, array $properties): array {
		$missing = [];
		foreach ((self::REQUIRED_UPDATE_RULES[$type] ?? []) as $property => $group) {
			if (array_key_exists($property, $properties) === true
				&& in_array($group, self::updateRuleGroups(definition: $properties[$property]), true) === false
			) {
				$missing[] = $property . '.authorization.update';
			}
		}

		return $missing;
	}//end missingUpdateRules()

	/**
	 * The groups a property definition's update rule names: a group name, or a rule's `group`.
	 *
	 * @param mixed $definition The property definition, as an array or an object.
	 *
	 * @return array<int, mixed>
	 */
	private static function updateRuleGroups(mixed $definition): array {
		$definition = json_decode((string)json_encode($definition), true);
		$update = ($definition['authorization']['update'] ?? null);
		if (is_array($update) === false) {
			return [];
		}

		$groups = [];
		foreach ($update as $rule) {
			if (is_array($rule) === true) {
				$rule = ($rule['group'] ?? null);
			}

			$groups[] = $rule;
		}

		return $groups;
	}//end updateRuleGroups()

	/**
	 * The coordinates of the current run.
	 *
	 * @return array{objectService: ObjectServiceInterface, register: int, module: int, organization: int, usage: int, contactPerson: int}
	 *
	 * @throws CmdbImportException NOT_CONFIGURED.
	 */
	private function coordinates(): array {
		if ($this->coordinates === null) {
			$this->coordinates = $this->resolveCoordinates();
		}

		return $this->coordinates;
	}//end coordinates()

	/**
	 * The operation id the client chose, or a new one.
	 *
	 * The client's id is replaced when it does not match the pattern, and
	 * also when an operation with that id is still running: reusing it would
	 * overwrite that run's progress and owner, and a cancel would stop both.
	 * An id that is taken drops any cancel request left over from an earlier
	 * run with the same id, so the new run is not stopped before row 1.
	 *
	 * @param array<string, mixed> $options The import options.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	private function operationIdFrom(array $options): string {
		$operationId = $options['operationId'] ?? null;
		if (is_string($operationId) === true
			&& preg_match(self::OPERATION_ID_PATTERN, $operationId) === 1
			&& ($this->progressTracker->getProgress(operationId: $operationId)['status'] ?? null) !== 'running'
		) {
			$this->progressTracker->clearCancelRequested(operationId: $operationId);
			return $operationId;
		}

		return 'cmdb-' . bin2hex(random_bytes(16));
	}//end operationIdFrom()

	/**
	 * Clear the run caches.
	 *
	 * @return void
	 */
	private function resetRun(): void {
		$this->engine = null;
		$this->coordinates = null;
		$this->suppliers = null;
		$this->seenKeys = [];
		$this->winningSheets = [];
		$this->unreadableKeyRows = [];
		$this->absentSheets = [];
		$this->contactUids = [];
		$this->contactPersons = [];
		$this->archiveServices = null;
		$this->trash = null;
	}//end resetRun()

	/**
	 * The source column of an owner target, for warnings.
	 *
	 * @param string $target businessOwner.
	 *
	 * @return string
	 */
	private function ownerColumn(string $target): string {
		foreach (($this->profile->pack(target: $target)['fieldMappings'] ?? []) as $mapping) {
			if (($mapping['target'] ?? null) === 'name') {
				return (string)($mapping['source'] ?? $target);
			}
		}

		return $target;
	}//end ownerColumn()

	/**
	 * An exception message that is safe for the log: no cell value and no e-mail address.
	 *
	 * Only the first line is kept, at most 300 characters. Every value of the
	 * row of three characters or more is replaced by "…", longest first, and
	 * every e-mail address by "<e-mail>". The owner step logs no message at
	 * all, so no contact data can reach the log. Delegates to
	 * Kernel\LogSafeMessage, which the controller uses too.
	 *
	 * @param string $step The step that failed.
	 * @param Throwable $e The exception.
	 * @param array<string, string> $values The normalised row.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public static function logSafeMessage(string $step, Throwable $e, array $values): string {
		return (new LogSafeMessage())->forLog(step: $step, e: $e, values: $values);
	}//end logSafeMessage()

	/**
	 * Split a TOPdesk person name ("Achternaam, Voornaam").
	 *
	 * @param string $name The name.
	 *
	 * @return array{voornaam: string, achternaam: string}
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-6
	 */
	public static function splitPersonName(string $name): array {
		$name = trim((string)preg_replace('/\s+/u', ' ', $name));
		if (str_contains($name, ',') === true) {
			[$last, $first] = array_map('trim', explode(',', $name, 2));
			return ['voornaam' => $first, 'achternaam' => $last];
		}

		return ['voornaam' => '', 'achternaam' => $name];
	}//end splitPersonName()

	/**
	 * Normalise an organisation name for matching: trim, collapse whitespace, lower case.
	 *
	 * @param string $name The name.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
	 */
	public static function normaliseName(string $name): string {
		return mb_strtolower(trim((string)preg_replace('/\s+/u', ' ', $name)));
	}//end normaliseName()

	/**
	 * A relation value (uuid string, or array/object with uuid or id) as a string.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return string|null
	 */
	private static function relationUuid(mixed $value): ?string {
		if (is_scalar($value) === true) {
			return (string)$value;
		}

		if (is_array($value) === true) {
			$uuid = ($value['uuid'] ?? ($value['id'] ?? null));
			if (is_scalar($uuid) === true) {
				return (string)$uuid;
			}
		}

		return null;
	}//end relationUuid()

	/**
	 * Whether a stored value equals a mapped value.
	 *
	 * @param mixed $stored The stored value.
	 * @param mixed $value The mapped value.
	 *
	 * @return bool
	 */
	private static function sameValue(mixed $stored, mixed $value): bool {
		if (is_scalar($value) === true && (is_scalar($stored) === true || is_array($stored) === true)) {
			return self::relationUuid(value: $stored) === (string)$value;
		}

		return $stored === $value;
	}//end sameValue()

	/**
	 * Whether a stored value counts as empty.
	 *
	 * @param mixed $value The stored value.
	 *
	 * @return bool
	 */
	private static function isEmptyValue(mixed $value): bool {
		return $value === null || $value === '' || $value === [];
	}//end isEmptyValue()
}//end class
