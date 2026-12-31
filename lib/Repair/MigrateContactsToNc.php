<?php

/**
 * Repair step that migrates stackiq person/organisation identity into
 * the Nextcloud addressbook.
 *
 * For every existing `contactpersoon` and `organisatie` object in the
 * `voorzieningen` register, this step resolves (or creates) a matching
 * Nextcloud Contact via OCP\Contacts\IManager and writes the resulting
 * `contactsUid` onto the kept relationship/role record. It is idempotent
 * (records already carrying a valid `contactsUid` are skipped) and fail-safe:
 * a source object's identity fields are never cleared until its `contactsUid`
 * has been successfully set, so a partial/failed run loses no data and can be
 * re-run safely.
 *
 * All OCP service calls use POSITIONAL arguments (named args are FATAL on
 * `occ upgrade`).
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Service\Contactpersoon\SystemContactWrites;
use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Idempotent, fail-safe migration of identity to Nextcloud Contacts.
 *
 * @category Repair
 * @package  OCA\Stackiq\Repair
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
class MigrateContactsToNc implements IRepairStep {
	/**
	 * App-config key marking that the migration has fully converged.
	 *
	 * Set after a run in which every readable object was migrated without a
	 * single failure; subsequent runs (this step re-runs on every upgrade as a
	 * post-migration repair step) skip quietly instead of re-scanning.
	 *
	 * @var string
	 */
	private const CONVERGED_CONFIG_KEY = 'contacts_migration_done';

	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param RegisterConfigReaderInterface $settingsService The settings service (register/schema id resolution).
	 * @param StackiqContactSyncServiceInterface $contactSync The contacts bridge.
	 * @param IAppConfig $appConfig The app config (convergence marker).
	 * @param LoggerInterface $logger The logger.
	 *
	 * @spec exclude system-context adoption
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly StackiqContactSyncServiceInterface $contactSync,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Returns the name of this repair step.
	 *
	 * @return string The repair step name.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Migrate Stackiq contacts/organisations to the Nextcloud addressbook';
	}//end getName()

	/**
	 * Run the migration.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		(new SystemContactWrites())->run(fn () => $this->migrate(output: $output));
	}//end run()

	/**
	 * Migrate the contacts.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	private function migrate(IOutput $output): void {
		$output->startProgress(2);

		$registerId = $this->readyRegisterId(output: $output);
		if ($registerId === null) {
			$output->advance(2);
			$output->finishProgress();
			return;
		}

		// Converge: when both types were read successfully and no per-object
		// migration failed, mark the step done so future upgrades skip it.
		if ($this->migrateTypes(output: $output, registerId: $registerId) === true) {
			$this->appConfig->setValueString(AppIdentity::APP_ID, self::CONVERGED_CONFIG_KEY, '1');
			$output->info('Contacts migration converged — future runs will skip.');
		}

		$output->finishProgress();
	}//end migrate()

	/**
	 * The register to migrate, or null when the migration is skipped.
	 *
	 * A converged step skips quietly; every other skip says why.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return integer|null The voorzieningen register id, or null to skip.
	 */
	private function readyRegisterId(IOutput $output): ?int {
		// Converged on a previous run — skip quietly. This step is registered
		// as a post-migration repair step and therefore re-runs on every
		// upgrade; once every object migrated cleanly there is nothing left
		// to do.
		if ($this->appConfig->getValueString(AppIdentity::APP_ID, self::CONVERGED_CONFIG_KEY, '') === '1') {
			return null;
		}

		$skipReason = $this->missingDependency();
		if ($skipReason !== null) {
			$output->info($skipReason);
			return null;
		}

		$registerId = $this->settingsService->getVoorzieningenRegisterId();
		if ($registerId === null) {
			$output->info('Voorzieningen register not configured — skipping contacts migration');
		}

		return $registerId;
	}//end readyRegisterId()

	/**
	 * Why the migration cannot run yet: a missing OpenRegister or Contacts.
	 *
	 * @return string|null The skip message, or null when both are available.
	 */
	private function missingDependency(): ?string {
		// OpenRegister must be present to read the objects.
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			return 'OpenRegister not installed — skipping contacts migration';
		}

		// Nextcloud Contacts must be available to resolve/create UIDs.
		if ($this->contactSync->isAvailable() === false) {
			return 'Nextcloud Contacts not available — skipping contacts migration (will retry on next upgrade)';
		}

		return null;
	}//end missingDependency()

	/**
	 * Migrate both object types and report each.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 * @param integer $registerId The voorzieningen register id.
	 *
	 * @return bool True when both types were read and no object failed.
	 */
	private function migrateTypes(IOutput $output, int $registerId): bool {
		$totalFailed = 0;
		$totalReadFailed = 0;

		foreach (['contactPerson', 'organization'] as $objectType) {
			$stats = $this->migrateType(parts: ['output' => $output, 'registerId' => $registerId, 'objectType' => $objectType]);
			$totalFailed += $stats['failed'];
			$totalReadFailed += $stats['readFailed'];
			$output->info($this->typeSummary(objectType: $objectType, stats: $stats));
			$output->advance(1);
		}

		return $totalFailed === 0 && $totalReadFailed === 0;
	}//end migrateTypes()

	/**
	 * The summary line of one migrated object type.
	 *
	 * @param string $objectType The object type ('contactPerson'|'organization').
	 * @param array{linked:int,created:int,skipped:int,failed:int,readFailed:int} $stats The per-type counters.
	 *
	 * @return string The summary line.
	 */
	private function typeSummary(string $objectType, array $stats): string {
		return sprintf(
			'Contacts migration [%s]: %d linked, %d created, %d already-linked, %d skipped',
			$objectType,
			$stats['linked'],
			$stats['created'],
			$stats['skipped'],
			$stats['failed']
		);
	}//end typeSummary()

	/**
	 * Migrate every object of one type.
	 *
	 * @param array $parts Keyed by output, registerId, objectType: The output for progress reporting; The voorzieningen register id; The
	 *                     object type ('contactPerson'|'organization').
	 *
	 * @return array{linked:int,created:int,skipped:int,failed:int,readFailed:int} The per-type counters.
	 *
	 * @spec exclude system-context adoption
	 */
	private function migrateType(array $parts): array {
		$stats = [
			'linked' => 0,
			'created' => 0,
			'skipped' => 0,
			'failed' => 0,
			'readFailed' => 0,
		];

		$schemaId = $this->settingsService->getSchemaIdForObjectType($parts['objectType']);
		if ($schemaId === null) {
			$parts['output']->warning(sprintf('Schema id for "%s" not configured — skipping', $parts['objectType']));
			return $stats;
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$parts['output']->warning('OpenRegister ObjectService unavailable — skipping');
			return $stats;
		}

		try {
			// Repair steps run user-less; without elevation OpenRegister RBAC
			// denies the read as 'Anonymous'. The guard keeps compatibility
			// with released OR versions that do not ship runAsSystem() yet.
			$readObjects = function () use ($objectService, $parts, $schemaId) {
				return $objectService->setRegister($parts['registerId'])
					->setSchema($schemaId)
					->findAll(config: [], _rbac: false, _multitenancy: false);
			};

			$objects = $this->runElevated(objectService: $objectService, work: $readObjects);
		} catch (\Throwable $e) {
			$parts['output']->warning(sprintf('Could not read "%s" objects: %s', $parts['objectType'], $e->getMessage()));
			$this->logger->error(
				'[MigrateContactsToNc] Failed to read objects',
				['objectType' => $parts['objectType'], 'error' => $e->getMessage()]
			);
			$stats['readFailed'] = 1;
			return $stats;
		}//end try

		foreach ($objects as $object) {
			$this->migrateOne(
				objectService: $objectService,
				object: $object,
				registerId: $parts['registerId'],
				schemaId: $schemaId,
				objectType: $parts['objectType'],
				stats: $stats
			);
		}

		return $stats;
	}//end migrateType()

	/**
	 * Migrate a single object: resolve/create its NC Contact and persist the
	 * `contactsUid` BEFORE any identity field is cleared (fail-safe).
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param mixed $object The OpenRegister object entity.
	 * @param integer $registerId The register id.
	 * @param integer $schemaId The schema id.
	 * @param string $objectType The object type.
	 * @param array<string,int> $stats The per-type counters (mutated by reference).
	 *
	 * @return void
	 *
	 * @spec exclude system-context adoption
	 */
	private function migrateOne(
		object $objectService,
		mixed $object,
		int $registerId,
		int $schemaId,
		string $objectType,
		array &$stats,
	): void {
		try {
			$data = $this->extractData(object: $object);
			$uuid = $this->extractUuid(object: $object, data: $data);

			// Idempotent: already linked to an existing Contact → no-op.
			$existingUid = trim((string)($data['contactsUid'] ?? ''));
			if ($existingUid !== '' && $this->contactSync->findContactByUid($existingUid) !== null) {
				$stats['skipped']++;
				return;
			}

			// Did the Contact already exist, or are we creating a fresh one?
			$alreadyExisted = ($this->contactSync->findContactForRecord($objectType, $data) !== null);

			$contactsUid = $this->contactSync->syncToContacts($objectType, $data);
			if ($contactsUid === null || $contactsUid === '') {
				// Fail-safe: leave the source object and its identity intact.
				$stats['failed']++;
				$this->logger->warning(
					'[MigrateContactsToNc] Could not resolve/create a contact; leaving object intact for re-run',
					['objectType' => $objectType, 'uuid' => $uuid]
				);
				return;
			}

			// Persist the contactsUid onto the kept record. Identity fields are
			// intentionally left in place here — they are only superseded by
			// the reduced schema once OpenRegister re-imports it, and clearing
			// them before the link is set would risk data loss.
			$data['contactsUid'] = $contactsUid;

			$this->persistContactsUid(
				objectService: $objectService,
				write: ['data' => $data, 'place' => ['register' => $registerId, 'schema' => $schemaId, 'uuid' => $uuid]]
			);

			$statKey = 'created';
			if ($alreadyExisted === true) {
				$statKey = 'linked';
			}

			$stats[$statKey]++;
		} catch (\Throwable $e) {
			// Fail-safe per-object: never abort the whole migration, never drop data.
			$stats['failed']++;
			$this->logger->error(
				'[MigrateContactsToNc] Failed to migrate object — left intact for re-run',
				['objectType' => $objectType, 'error' => $e->getMessage()]
			);
		}//end try
	}//end migrateOne()

	/**
	 * Save the object with its contactsUid, elevated because repair steps run user-less.
	 *
	 * Without elevation OpenRegister RBAC denies the write as 'Anonymous'. The
	 * elevation is probed, so released OpenRegister versions without runAsSystem() still work.
	 *
	 * @param object                                          $objectService The OpenRegister ObjectService
	 * @param array{data: array, place: array<string, mixed>} $write         The object data (contactsUid already set)
	 *                                                                       and the register, schema and uuid of the object
	 *
	 * @return void
	 *
	 * @spec exclude system-context adoption
	 */
	private function persistContactsUid(object $objectService, array $write): void {
		$saveObject = function () use ($objectService, $write) {
			$saver = new ObjectSaver();

			return $saver->save(
				objectService: $objectService,
				object: $write['data'],
				target: $saver->target(place: $write['place']),
				checks: ['rbac' => false, 'multitenancy' => false]
			);
		};

		$this->runElevated(objectService: $objectService, work: $saveObject);
	}//end persistContactsUid()

	/**
	 * Run a unit of OpenRegister work with system elevation when available.
	 *
	 * Repair steps run user-less, so without elevation OpenRegister RBAC denies
	 * the read/write as 'Anonymous'. `runAsSystem()` was added to OpenRegister's
	 * ObjectService later than this repair step, so the capability is probed
	 * rather than assumed and the work is executed directly on older installs.
	 *
	 * @param object $objectService The OpenRegister ObjectService handle.
	 * @param callable $work The unit of work to execute.
	 *
	 * @return mixed Whatever the unit of work returns.
	 *
	 * @spec exclude system-context adoption
	 */
	private function runElevated(object $objectService, callable $work): mixed {
		if (method_exists($objectService, 'runAsSystem') === true) {
			return $objectService->runAsSystem($work);
		}

		return $work();
	}//end runElevated()

	/**
	 * Extract the object data array from an OpenRegister entity or array.
	 *
	 * @param mixed $object The OpenRegister object.
	 *
	 * @return array<string, mixed> The object data.
	 */
	private function extractData(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'getObject') === true) {
			return (array)$object->getObject();
		}

		if (is_object($object) === true && method_exists($object, 'jsonSerialize') === true) {
			return (array)$object->jsonSerialize();
		}

		return (array)$object;
	}//end extractData()

	/**
	 * Extract the object UUID from an OpenRegister entity or its data.
	 *
	 * @param mixed $object The OpenRegister object.
	 * @param array<string, mixed> $data The extracted object data.
	 *
	 * @return ?string The UUID, or null when unavailable.
	 */
	private function extractUuid(mixed $object, array $data): ?string {
		return $this->entityUuid(object: $object) ?? $this->dataUuid(data: $data);
	}//end extractUuid()

	/**
	 * The UUID an OpenRegister entity reports, when it reports a non-empty one.
	 *
	 * @param mixed $object The OpenRegister object.
	 *
	 * @return ?string The UUID, or null.
	 */
	private function entityUuid(mixed $object): ?string {
		if (is_object($object) === false || method_exists($object, 'getUuid') === false) {
			return null;
		}

		return $this->nonEmptyId(id: $object->getUuid());
	}//end entityUuid()

	/**
	 * The UUID in the object data: its `id`, else its `@self.id`.
	 *
	 * @param array<string, mixed> $data The extracted object data.
	 *
	 * @return ?string The UUID, or null when neither is set and non-empty.
	 */
	private function dataUuid(array $data): ?string {
		return $this->nonEmptyId(id: $data['id'] ?? null) ?? $this->nonEmptyId(id: $data['@self']['id'] ?? null);
	}//end dataUuid()

	/**
	 * An id as a string, or null when it is null or empty.
	 *
	 * @param mixed $id The id.
	 *
	 * @return ?string The id, or null.
	 */
	private function nonEmptyId(mixed $id): ?string {
		if ($id === null || $id === '') {
			return null;
		}

		return (string)$id;
	}//end nonEmptyId()
}//end class
