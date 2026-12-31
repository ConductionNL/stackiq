<?php

/**
 * Organization Synchronization Service
 *
 * This file contains the service class for synchronizing organizations and contact persons
 * between Stackiq objects and OpenRegister entities.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IAppConfig;
use OCP\IDBConnection;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for synchronizing organizations and contact persons.
 *
 * This service provides comprehensive synchronization between Stackiq objects
 * and OpenRegister entities, ensuring data consistency and proper user management.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 *
 * @spec openspec/specs/organization-sync/spec.md#requirement-the-system-shall-process-individual-organisationcontact-records-and-ensure-their-openregister-entity-req-002
 */
class OrganizationSyncService implements OrganizationSyncServiceInterface {

	/**
	 * App config key prefix under which an administrator's link is recorded, per organisatie uuid.
	 */
	private const LINK_KEY_PREFIX = 'linked_organisation_';

	/**
	 * Lower-cased organisation statuses that count as active (English enum
	 * value and the pre-rename Dutch one).
	 */
	private const ACTIVE_STATUSES = ['active', 'actief'];

	/**
	 * Why the contact and user steps link nothing on the current contactPerson table.
	 */
	private const NO_CONTACT_COLUMNS = 'the contact person table has no e-mail or username column';

	/**
	 * The totals of a manual sync before the first round, without its start time.
	 */
	private const EMPTY_MANUAL_SYNC_TOTALS = [
		'totalRounds' => 0,
		'organizationsProcessed' => 0,
		'contactPersonsProcessed' => 0,
		'entitiesCreated' => 0,
		'entitiesUpdated' => 0,
		'usersCreated' => 0,
		'usersUpdated' => 0,
		'totalExecutionTime' => 0,
		'timeoutReached' => false,
		'roundsCompleted' => [],
		'errors' => [],
	];

	/**
	 * Which results of a sync round each running total adds up: org or contact.
	 */
	private const SYNC_ROUND_TOTAL_SOURCES = [
		'organizationsProcessed' => 'org',
		'contactPersonsProcessed' => 'contact',
		'entitiesCreated' => 'org',
		'entitiesUpdated' => 'org',
		'usersCreated' => 'contact',
		'usersUpdated' => 'contact',
	];

	/**
	 * OrganisatieService instance
	 *
	 * @var OrganisatieService The service for organization operations
	 */
	private OrganisatieService $organisationService;

	/**
	 * ContactpersoonService instance
	 *
	 * @var ContactpersoonService The service for contact person operations
	 */
	private ContactpersoonService $contactPersonService;

	/**
	 * SymfonyEmailService instance
	 *
	 * @var SymfonyEmailService The service for sending emails
	 */
	private SymfonyEmailService $emailService;

	/**
	 * Configuration service instance
	 *
	 * @var IAppConfig The Nextcloud app configuration service
	 */
	private IAppConfig $config;

	/**
	 * Settings service instance
	 *
	 * @var RegisterConfigReaderInterface The settings service for configuration
	 */
	private RegisterConfigReaderInterface $settingsService;

	/**
	 * Logger instance
	 *
	 * @var LoggerInterface The logger for sync operations
	 */
	private LoggerInterface $logger;

	/**
	 * Container instance for lazy service resolution.
	 *
	 * @var ContainerInterface
	 */
	private ContainerInterface $container;

	/**
	 * Constructor for OrganizationSyncService
	 *
	 * @param OrganisatieService $organisationService The organization service.
	 * @param ContactpersoonService $contactPersonService The contact person service.
	 * @param SymfonyEmailService $emailService The email service.
	 * @param IAppConfig $config The configuration service.
	 * @param LoggerInterface $logger The logger instance.
	 * @param RegisterConfigReaderInterface $settingsService The settings service.
	 * @param IDBConnection $db The database connection.
	 * @param ContactPersonHandler $contactpersonHandler The contact person handler.
	 * @param ContainerInterface $container The DI container.
	 * @param ObjectServiceInterface $objectService OpenRegister object access (ADR-084 contract).
	 * @param OrganisationMapper $organisationMapper Resolves the acting organisation for sync writes.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
	 *
	 * Eleven collaborators, one over the threshold. Suppressed rather than
	 * shaved because the two cheap-looking reductions both make it worse:
	 * `$container` is not dead weight — it resolves `IUserManager` and
	 * `IGroupManager` lazily — so replacing it with those two takes the count
	 * to twelve, and folding any pair behind a parameter object hides a
	 * dependency the composition root has to state anyway
	 * (`tests/Unit/AppInfo/CompositionRootArgumentsTest.php` checks it does).
	 * The real remedy is splitting this 2,700-line service, which is a
	 * refactor, not a quality-gate change. Same annotation, same reasoning as
	 * ContactpersonenController::__construct().
	 */
	public function __construct(
		OrganisatieService $organisationService,
		ContactpersoonService $contactPersonService,
		SymfonyEmailService $emailService,
		IAppConfig $config,
		LoggerInterface $logger,
		RegisterConfigReaderInterface $settingsService,
		private IDBConnection $db,
		private readonly ContactPersonHandler $contactpersonHandler,
		ContainerInterface $container,
		private readonly ObjectServiceInterface $objectService,
		private readonly OrganisationMapper $organisationMapper,
	) {
		$this->organisationService = $organisationService;
		$this->contactPersonService = $contactPersonService;
		$this->emailService = $emailService;
		$this->config = $config;
		$this->logger = $logger;
		$this->settingsService = $settingsService;
		$this->container = $container;

	}//end __construct()

	/**
	 * Centralised sync error handler.
	 *
	 * Records the error against the per-operation stats array and emits a
	 * uniformly-structured log line. Extracted from the half-dozen ad-hoc
	 * catch blocks scattered through `performOrganizationsSync()`,
	 * `performContactSync()`, and `performFullSync()` per
	 * `openspec/changes/method-decomposition/tasks.md` task 7.1.
	 *
	 * @param string $operation Short operation label (e.g. "OrganizationSync").
	 * @param string $identifier Object identifier (UUID / username) the
	 *                           failure was tied to.
	 * @param \Throwable $exception The caught throwable.
	 * @param array $stats Stats array (by reference) — receives an
	 *                     entry in `errors[]`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7-1
	 */
	private function handleSyncError(
		string $operation,
		string $identifier,
		\Throwable $exception,
		array &$stats,
	): void {
		$error = $identifier . ': ' . $exception->getMessage();
		if (isset($stats['errors']) === true && is_array($stats['errors']) === true) {
			$stats['errors'][] = $error;
		}

		$this->logger->error($operation . ': failed to process ' . $identifier, ['error' => $exception->getMessage()]);
	}//end handleSyncError()

	/**
	 * Builds the per-run stats accumulator shared by the organisation /
	 * contactpersoon sync flows.
	 *
	 * Extracted from {@see performOrganizationsSync()} as part of task 7.1.
	 *
	 * @param int $batchSize Configured batch size.
	 * @param int $maxExecutionSeconds Configured time budget.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	private function buildInitialSyncStats(int $batchSize, int $maxExecutionSeconds): array {
		return [
			'organizationsProcessed' => 0,
			'entitiesCreated' => 0,
			'entitiesUpdated' => 0,
			'errors' => [],
			'batchSize' => $batchSize,
			'maxExecutionSeconds' => $maxExecutionSeconds,
			'timeoutReached' => false,
			'totalRemaining' => 0,
			'startTime' => date('Y-m-d H:i:s'),
			'endTime' => null,
			'duration' => null,
		];
	}//end buildInitialSyncStats()

	/**
	 * Validates the voorzieningen register + organisatie_schema id pair as
	 * positive integers suitable for table-name interpolation.
	 *
	 * Returns a `[null, null]` pair (with the appropriate warning log) when
	 * either side is unset or non-positive — caller is expected to short-circuit
	 * the sync. Extracted from {@see performOrganizationsSync()} as part of
	 * task 7.1.
	 *
	 * @param mixed $register Raw register id from voorzieningen config.
	 * @param mixed $organizationSchema Raw schema id from voorzieningen config.
	 *
	 * @return array{0: int|null, 1: int|null}
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	private function validateOrgSyncConfig($register, $organizationSchema): array {
		if (empty($register) === true || empty($organizationSchema) === true) {
			$this->logger->warning('OrganizationSync: voorzieningen config missing register or organisatie_schema');
			return [null, null];
		}

		$registerIdOrg = (int)$register;
		$schemaIdOrg = (int)$organizationSchema;
		if ($registerIdOrg <= 0 || $schemaIdOrg <= 0) {
			$this->logger->warning(
				'OrganizationSync: register or organisatie_schema is not a valid positive integer',
				[
					'register' => $register,
					'organizationSchema' => $organizationSchema,
				]
			);
			return [null, null];
		}

		return [$registerIdOrg, $schemaIdOrg];
	}//end validateOrgSyncConfig()

	/**
	 * Perform synchronization of organizations.
	 *
	 * @param int $batchSize The batch size for processing.
	 * @param int $maxExecutionSeconds The maximum execution time in seconds.
	 *
	 * Once organisations are OpenRegister's shared organisation, every one of them
	 * is an OpenRegister organisation already: the batch has nothing to create, and
	 * its query of this app's organisation table would name a table the shared
	 * projection does not have.
	 *
	 * @return array The sync statistics.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function performOrganizationsSync(int $batchSize = 50, int $maxExecutionSeconds = 45): array {
		// Check configuration.
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$register = ($voorzieningenConfig['register'] ?? '');
		$organizationSchema = ($voorzieningenConfig['organisatie_schema'] ?? '');

		$startTime = time();
		$stats = $this->buildInitialSyncStats(batchSize: $batchSize, maxExecutionSeconds: $maxExecutionSeconds);

		[$registerIdOrg, $schemaIdOrg] = $this->validateOrgSyncConfig(
			register: $register,
			organizationSchema: $organizationSchema
		);
		if ($registerIdOrg === null || $schemaIdOrg === null || $this->organisationsAreShared() === true) {
			return $stats;
		}

		// Build table name dynamically from config (environment-agnostic).
		// Objects live in per-schema MagicMapper tables, NOT in openregister_objects.
		$magicTableName = 'openregister_table_' . $registerIdOrg . '_' . $schemaIdOrg;

		// Count total remaining orgs without entities for progress logging.
		$totalRemaining = $this->countOrganisationsWithoutEntity(table: $magicTableName);

		$stats['totalRemaining'] = $totalRemaining;

		if ($totalRemaining === 0) {
			$this->logger->debug('OrganizationSync: all active orgs have entities, nothing to do');
			return $stats;
		}

		$this->logger->info('OrganizationSync: ' . $totalRemaining . ' active orgs without entity, processing batch of ' . $batchSize);

		// Query active orgs that don't have an OpenRegister organisation entity yet.
		$rows = $this->organisationsWithoutEntity(table: $magicTableName, batchSize: $batchSize);

		// No resolution guard here any more. $objectService is a promoted,
		// readonly, non-nullable ObjectServiceInterface, so it cannot be
		// unresolved by the time this runs. The old check asked
		// `instanceof ObjectService` — the CONCRETE class — against a property
		// typed as the interface, so any implementation other than that one
		// class made it return $stats and log "could not resolve", silently
		// skipping the whole batch rather than syncing it.

		$this->syncOrganisationRows(
			run: [
				'rows' => $rows,
				'register' => $register,
				'organizationSchema' => $organizationSchema,
				'startTime' => $startTime,
				'maxExecutionSeconds' => $maxExecutionSeconds,
			],
			stats: $stats
		);

		$stats['endTime'] = date('Y-m-d H:i:s');
		$stats['duration'] = (time() - $startTime);

		$this->logger->info(
			'OrganizationSync: batch complete',
			[
				'processed' => $stats['organizationsProcessed'],
				'created' => $stats['entitiesCreated'],
				'remaining' => ($totalRemaining - $stats['organizationsProcessed']),
				'duration' => $stats['duration'] . 's',
			]
		);

		return $stats;
	}//end performOrganizationsSync()

	/**
	 * Make an organisation entity for each row, until the time limit is reached.
	 *
	 * @param array $run   The run: the `rows` to sync (each with its `uuid`), `register` and `organizationSchema`
	 *                     (the configured ids), `startTime` (a timestamp) and `maxExecutionSeconds` (the longest it may run).
	 * @param array $stats The sync statistics, updated in place.
	 *
	 * @return void
	 */
	private function syncOrganisationRows(array $run, array &$stats): void {
		foreach ($run['rows'] as $row) {
			if ($this->timeLimitReached(run: $run, stats: $stats) === true) {
				break;
			}

			try {
				$options = new ObjectFindOptions(register: $run['register'], schema: $run['organizationSchema']);
				$object  = $this->objectService->find(id: $row['uuid'], options: $options, _rbac: false, _multitenancy: false);

				$this->ensureOrganisationEntityPublic(organisationObject: $object, stats: $stats, sendEmails: false);
				$stats['organizationsProcessed']++;
			} catch (\Exception $e) {
				$this->handleSyncError(operation: 'OrganizationSync', identifier: (string)$row['uuid'], exception: $e, stats: $stats);
			}
		}//end foreach
	}//end syncOrganisationRows()

	/**
	 * Whether the organisation sync has used its time; when it has, the stats and the log say so.
	 *
	 * @param array $run   The run, with its `startTime` and `maxExecutionSeconds`.
	 * @param array $stats The sync statistics, updated in place.
	 *
	 * @return bool True when the sync must stop.
	 */
	private function timeLimitReached(array $run, array &$stats): bool {
		$elapsed = (time() - $run['startTime']);
		if ($elapsed < $run['maxExecutionSeconds']) {
			return false;
		}

		$stats['timeoutReached'] = true;
		$this->logger->info('OrganizationSync: time limit reached', ['processed' => $stats['organizationsProcessed'], 'elapsed' => $elapsed]);
		return true;
	}//end timeLimitReached()

	/**
	 * How many active organisations in the table have no OpenRegister organisation entity yet.
	 *
	 * @param string $table The per-schema organisation table.
	 *
	 * @return int The number of organisations still to sync.
	 */
	private function countOrganisationsWithoutEntity(string $table): int {
		$countQb = $this->db->getQueryBuilder();
		return (int)$countQb->select($countQb->createFunction('COUNT(*) as cnt'))
			->from($table, 'o')
			->leftJoin('o', 'openregister_organisations', 'org', 'o._uuid = org.uuid')
			->where('org.uuid IS NULL')
			->andWhere('o._deleted IS NULL')
			->andWhere($this->activeStatusCondition(qb: $countQb))
			->executeQuery()->fetchOne();
	}//end countOrganisationsWithoutEntity()

	/**
	 * The next batch of active organisations that have no OpenRegister organisation entity yet, oldest first.
	 *
	 * @param string $table     The per-schema organisation table.
	 * @param int    $batchSize The most rows to return.
	 *
	 * @return array The rows, each with its `uuid` and `status`.
	 */
	private function organisationsWithoutEntity(string $table, int $batchSize): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('o._uuid as uuid', 'o.status')
			->from($table, 'o')
			->leftJoin('o', 'openregister_organisations', 'org', 'o._uuid = org.uuid')
			->where('org.uuid IS NULL')
			->andWhere('o._deleted IS NULL')
			->andWhere($this->activeStatusCondition(qb: $qb))
			->orderBy('o._updated', 'ASC')
			->setMaxResults($batchSize);

		return $qb->executeQuery()->fetchAll();
	}//end organisationsWithoutEntity()

	/**
	 * The condition "this organisation is active", for the batch queries.
	 *
	 * The organization schema stores the English enum value `Active`; rows
	 * written before the rename still carry `actief`. Matching only `actief`
	 * made the scheduled sync find no organisation at all, so no register
	 * organisation ever got its OpenRegister organisation.
	 *
	 * @param IQueryBuilder $qb The query the condition goes into.
	 *
	 * @return IQueryFunction The condition.
	 *
	 * @spec openspec/changes/archive/2026-11-25-connections-derived-dependencies/tasks.md#task-4-suggested-connections-panel
	 */
	private function activeStatusCondition(IQueryBuilder $qb): IQueryFunction {
		$statuses = $qb->createNamedParameter(self::ACTIVE_STATUSES, IQueryBuilder::PARAM_STR_ARRAY);
		return $qb->createFunction('LOWER(o.status) IN (' . (string) $statuses . ')');

	}//end activeStatusCondition()

	/**
	 * Perform synchronization of contact persons.
	 *
	 * @param int $batchSize The batch size for processing.
	 * @param int $maxExecutionSeconds The maximum execution time in seconds.
	 *
	 * @return array The sync statistics; `skipped` says why nothing was linked when the table has no e-mail or username column.
	 *
	 * @throws \OCP\DB\Exception When the contact query fails for any other reason.
	 *
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	public function performContactSync(int $batchSize = 100, int $maxExecutionSeconds = 30): array {
		// Check configuration.
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$register = ($voorzieningenConfig['register'] ?? '');
		$contactSchema = ($voorzieningenConfig['contactpersoon_schema'] ?? '');

		$startTime = time();
		$stats = $this->initialContactStats(batchSize: $batchSize, maxExecutionSeconds: $maxExecutionSeconds);

		$contactTableName = $this->contactTableName(register: $register, contactSchema: $contactSchema);
		if ($contactTableName === null) {
			return $stats;
		}

		$qb = $this->contactsWithAnAccountQuery(table: $contactTableName, batchSize: $batchSize);
		$contacts = $this->contactRowsOrNull(qb: $qb, step: 'ContactSync', table: $contactTableName);
		if ($contacts === null) {
			$stats['skipped'] = self::NO_CONTACT_COLUMNS;
			return $stats;
		}

		$stats['totalRemaining'] = count($contacts);

		if (empty($contacts) === true) {
			$this->logger->debug('ContactSync: no contacts to sync');
			return $stats;
		}

		$this->logger->info('ContactSync: processing ' . count($contacts) . ' contacts with existing NC accounts');

		// Same as above: the promoted readonly ObjectServiceInterface cannot be
		// unresolved, and the old `instanceof ObjectService` check against the
		// concrete class made this skip every contact instead.

		foreach ($contacts as $contact) {
			if ((time() - $startTime) >= $maxExecutionSeconds) {
				$stats['timeoutReached'] = true;
				$this->logger->info('ContactSync: time limit reached', ['processed' => $stats['contactPersonsProcessed']]);
				break;
			}

			try {
				$this->linkContactToAccount(contact: $contact, target: ['register' => $register, 'schema' => $contactSchema]);

				$stats['contactPersonsProcessed']++;
			} catch (\Exception $e) {
				$this->handleSyncError(operation: 'ContactSync', identifier: (string)$contact['uuid'], exception: $e, stats: $stats);
			}//end try
		}//end foreach

		$stats['endTime'] = date('Y-m-d H:i:s');
		$stats['duration'] = (time() - $startTime);
		return $stats;
	}//end performContactSync()

	/**
	 * The contact sync statistics before anything was processed.
	 *
	 * @param int $batchSize           The batch size for processing.
	 * @param int $maxExecutionSeconds The maximum execution time in seconds.
	 *
	 * @return array The zeroed statistics.
	 */
	private function initialContactStats(int $batchSize, int $maxExecutionSeconds): array {
		return [
			'contactPersonsProcessed' => 0,
			'errors' => [],
			'batchSize' => $batchSize,
			'maxExecutionSeconds' => $maxExecutionSeconds,
			'timeoutReached' => false,
			'totalRemaining' => 0,
			'startTime' => date('Y-m-d H:i:s'),
			'endTime' => null,
			'duration' => null,
		];
	}//end initialContactStats()

	/**
	 * The per-schema table that holds the contact persons, or null when the configuration cannot name one.
	 *
	 * @param mixed $register      The configured register id.
	 * @param mixed $contactSchema The configured contact person schema id.
	 *
	 * @return string|null The table name, null (after a warning) when either id is missing or not a positive integer.
	 */
	private function contactTableName(mixed $register, mixed $contactSchema): ?string {
		if (empty($register) === true || empty($contactSchema) === true) {
			$this->logger->warning('ContactSync: voorzieningen config missing register or contactpersoon_schema');
			return null;
		}

		// Cast config values to integers before using in a table name to prevent injection.
		$registerIdContact = (int)$register;
		$schemaIdContact = (int)$contactSchema;
		if ($registerIdContact <= 0 || $schemaIdContact <= 0) {
			$context = ['register' => $register, 'contactSchema' => $contactSchema];
			$this->logger->warning('ContactSync: register or contactpersoon_schema is not a valid positive integer', $context);
			return null;
		}

		// Query per-schema magic table directly (NOT the empty openregister_objects blob table).
		return 'openregister_table_' . $registerIdContact . '_' . $schemaIdContact;
	}//end contactTableName()

	/**
	 * Write a contact person's Nextcloud username onto its object.
	 *
	 * @param array                            $contact The contact row, with its `uuid` and `uid`.
	 * @param array{register: mixed, schema: mixed} $target  The configured register and contact person schema ids.
	 *
	 * @return void
	 */
	private function linkContactToAccount(array $contact, array $target): void {
		$options       = new ObjectFindOptions(register: $target['register'], schema: $target['schema']);
		$contactEntity = $this->objectService->find(id: $contact['uuid'], options: $options, _rbac: false);
		$contactEntityObject = $contactEntity->getObject();
		$contactEntityObject['username'] = $contact['uid'];

		// Keep organisatie in the object so it is never temporarily absent from the
		// persisted record. The schema validation warning for a UUID-string value is
		// benign compared to a data-corruption window where the field is missing.
		//
		// The full PAYLOAD is what is sent. `setObject()` is not on the
		// published ObjectEntityInterface (ADR-084) and the mutated entity
		// was never read back; `saveObject()` is PUT-semantic, so
		// $contactEntityObject already carries every unchanged field.
		$saveTarget = new ObjectFindTarget(register: $target['register'], schema: $target['schema']);
		$save       = new ObjectSaveOptions(target: $saveTarget, uuid: $contactEntity->getUuid());
		$this->objectService->saveObject(object: $contactEntityObject, options: $save, _rbac: false, _multitenancy: false);
	}//end linkContactToAccount()

	/**
	 * Contacts without a username that DO have a matching Nextcloud account (by e-mail).
	 *
	 * @param string $table     The contact table
	 * @param int    $batchSize The most rows to read
	 *
	 * @return IQueryBuilder The prepared query
	 *
	 * @spec openspec/specs/organization-sync/spec.md
	 */
	private function contactsWithAnAccountQuery(string $table, int $batchSize): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('o._uuid as uuid', 'o.e_mailadres as email', 'o.organization', 'a.uid')
			->from($table, 'o')
			->innerJoin('o', 'accounts_data', 'a', 'o.e_mailadres = a.value')
			->where(
				$qb->createFunction(
					'(o.username IS NULL OR o.username = ' . (string) $qb->createNamedParameter('') . ')'
				)
			)
			->andWhere($qb->createFunction('o.organization IS NOT NULL'))
			->orderBy('o._updated', 'ASC')
			->setMaxResults($batchSize);

		return $qb;
	}//end contactsWithAnAccountQuery()

	/**
	 * The rows of a contact-table query, or null when the table lacks its columns.
	 *
	 * The contactPerson schema no longer carries an e-mail address or a
	 * username (contacts live in Nextcloud Contacts, by contactsUid), so the
	 * contact and user steps, which read those columns, have nothing to link.
	 * Throwing would end the scheduled sync before it records the run.
	 *
	 * @param IQueryBuilder $qb    The prepared query
	 * @param string        $step  The step name for the log
	 * @param string        $table The contact table
	 *
	 * @return array|null The rows, or null when a column the query reads does not exist
	 *
	 * @throws \OCP\DB\Exception When the query fails for any other reason.
	 *
	 * @spec openspec/specs/organization-sync/spec.md
	 */
	private function contactRowsOrNull(IQueryBuilder $qb, string $step, string $table): ?array {
		try {
			return $qb->executeQuery()->fetchAll();
		} catch (\OCP\DB\Exception $e) {
			if ($e->getReason() !== \OCP\DB\Exception::REASON_INVALID_FIELD_NAME) {
				throw $e;
			}
		}

		$this->logger->info($step . ': skipped, ' . self::NO_CONTACT_COLUMNS, ['app' => 'stackiq', 'table' => $table]);
		return null;
	}//end contactRowsOrNull()

	/**
	 * Perform synchronization of users.
	 *
	 * @return array The sync statistics; `skipped` says why nothing was linked when the table has no username column.
	 *
	 * @throws \OCP\DB\Exception When the user query fails for any other reason.
	 *
	 * @spec openspec/specs/organization-sync/spec.md
	 */
	public function performUserSync(): array {
		$contactTableName = $this->userSyncTable();
		if ($contactTableName === null) {
			return [];
		}

		$jsonContainsCheck = $this->usernameMissingCheck();

		// Find contacts with a username whose username is NOT in their org's users array.
		$qb = $this->db->getQueryBuilder();
		$qb->select('o._uuid as uuid', 'o.username', 'o.organization', 'oo.users')
			->from($contactTableName, 'o')
			->leftJoin('o', 'openregister_organisations', 'oo', 'oo.uuid = o.organization')
			->where($qb->createFunction('o.username IS NOT NULL'))
			->andWhere($qb->createFunction('o.username <> ' . (string) $qb->createNamedParameter('')))
			->andWhere($qb->createFunction('o.organization IS NOT NULL'))
			->andWhere($qb->createFunction($jsonContainsCheck));

		$users = $this->contactRowsOrNull(qb: $qb, step: 'UserSync', table: $contactTableName);
		if ($users === null) {
			return ['skipped' => self::NO_CONTACT_COLUMNS];
		}

		if (empty($users) === false) {
			$this->logger->info('UserSync: adding ' . count($users) . ' users to their org entities');
		}

		foreach ($users as $user) {
			try {
				$this->organisationService->addUsersToOrganization($user['organization'], [$user['username']]);
			} catch (\Exception $e) {
				$this->logger->error(
					'UserSync: failed to add user ' . $user['username'] . ' to org ' . $user['organization'],
					[
						'error' => $e->getMessage(),
					]
				);
			}
		}

		return [];
	}//end performUserSync()

	/**
	 * The per-schema contact table for the user sync, or null when the configuration cannot name one.
	 *
	 * @return string|null The table name, null after a logged warning.
	 *
	 * @spec openspec/specs/organization-sync/spec.md
	 */
	private function userSyncTable(): ?string {
		$config = $this->settingsService->getVoorzieningenConfig();
		[$register, $contactSchema] = [($config['register'] ?? ''), ($config['contactpersoon_schema'] ?? '')];

		if (empty($register) === true || empty($contactSchema) === true) {
			$this->logger->warning('UserSync: voorzieningen config missing register or contactpersoon_schema');
			return null;
		}

		$ids = $this->userSyncIds(register: $register, contactSchema: $contactSchema);
		if ($ids === null) {
			return null;
		}

		// Query per-schema magic table directly (NOT the empty openregister_objects blob table).
		return 'openregister_table_' . $ids[0] . '_' . $ids[1];
	}//end userSyncTable()

	/**
	 * The configured register and contact schema as positive integers, or null after a logged warning.
	 *
	 * @param mixed $register      The configured register.
	 * @param mixed $contactSchema The configured contact person schema.
	 *
	 * @return array{0: int, 1: int}|null The register id and the schema id.
	 */
	private function userSyncIds(mixed $register, mixed $contactSchema): ?array {
		// Cast to int and validate before using in a table name to prevent injection.
		[$registerId, $schemaId] = [(int)$register, (int)$contactSchema];
		if ($registerId <= 0 || $schemaId <= 0) {
			$this->logger->warning(
				'UserSync: register or contactpersoon_schema is not a valid positive integer',
				['register' => $register, 'contactSchema' => $contactSchema]
			);
			return null;
		}

		return [$registerId, $schemaId];
	}//end userSyncIds()

	/**
	 * The platform-specific condition that holds when a contact's username is not in its organisation's users.
	 *
	 * @return string The SQL fragment.
	 *
	 * @psalm-suppress UndefinedClass
	 * @spec           openspec/specs/organization-sync/spec.md
	 */
	private function usernameMissingCheck(): string {
		$platform = $this->db->getDatabasePlatform();
		if ($platform instanceof \Doctrine\DBAL\Platforms\PostgreSQLPlatform) {
			return 'NOT (oo.users::jsonb @> to_jsonb(o.username::text))';
		}

		return "JSON_CONTAINS(oo.users, CONCAT('\"', o.username, '\"')) = 0";
	}//end usernameMissingCheck()

	/**
	 * Performs comprehensive organization and contact person synchronization
	 *
	 * This method synchronizes organisatie objects that have been updated within
	 * the specified time window with organisation entities.
	 *
	 * @param int $minutesBack Number of minutes to look back for changes (0 = all objects)
	 *
	 * @return array Synchronization results and statistics
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function performFullSync(int $minutesBack = 10): array {
		$run = $this->startFullSync(minutesBack: $minutesBack);

		try {
			return $this->runFullSync(run: $run);
		} catch (\Exception $e) {
			return $this->failFullSync(run: $run, exception: $e);
		}//end try

	}//end performFullSync()

	/**
	 * Log the start of a full sync and set up its statistics.
	 *
	 * @param int $minutesBack Number of minutes to look back for changes (0 = all objects)
	 *
	 * @return FullSyncRun The run
	 */
	private function startFullSync(int $minutesBack): FullSyncRun {
		$this->logger->info(
			'OrganizationSyncService: Starting comprehensive organization synchronization',
			[
				'minutesBack' => $minutesBack,
				'syncMode' => self::fullSyncModeOf(minutesBack: $minutesBack),
			]
		);

		$run = new FullSyncRun();
		$run->minutesBack = $minutesBack;
		$run->stats = self::newFullSyncStats();
		return $run;
	}//end startFullSync()

	/**
	 * The sync mode of a time window.
	 *
	 * @param int $minutesBack Number of minutes to look back (0 = all objects)
	 *
	 * @return string 'full' for a window of 0, 'incremental' otherwise
	 */
	private static function fullSyncModeOf(int $minutesBack): string {
		if ($minutesBack === 0) {
			return 'full';
		}

		return 'incremental';
	}//end fullSyncModeOf()

	/**
	 * The statistics of a full sync that starts now.
	 *
	 * @return array<string, mixed> The statistics
	 */
	private static function newFullSyncStats(): array {
		return [
			'organizationsProcessed' => 0,
			'entitiesCreated' => 0,
			'entitiesUpdated' => 0,
			'contactPersonsProcessed' => 0,
			'usersCreated' => 0,
			'usersUpdated' => 0,
			'errors' => [],
			'startTime' => date('Y-m-d H:i:s'),
			'endTime' => null,
			'duration' => null,
		];
	}//end newFullSyncStats()

	/**
	 * Sync every organisatie object of the window with its organisation entity.
	 *
	 * @param FullSyncRun $run The run
	 *
	 * @return array Synchronization results and statistics
	 */
	private function runFullSync(FullSyncRun $run): array {
		// Check configuration.
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$run->register = ($voorzieningenConfig['register'] ?? '');
		$run->organizationSchema = ($voorzieningenConfig['organisatie_schema'] ?? '');
		$run->contactSchema = ($voorzieningenConfig['contactpersoon_schema'] ?? '');
		if (empty($run->register) === true || empty($run->organizationSchema) === true) {
			return $this->refuseUnconfiguredFullSync(run: $run);
		}

		// Process each organisatie object.
		foreach ($this->fullSyncObjects(run: $run) as $organisationObject) {
			$this->syncOrganisationObject(run: $run, organisationObject: $organisationObject);
		}

		return $this->completeFullSync(run: $run);
	}//end runFullSync()

	/**
	 * Record that the sync is not configured.
	 *
	 * @param FullSyncRun $run The run
	 *
	 * @return array The statistics, with the error
	 */
	private function refuseUnconfiguredFullSync(FullSyncRun $run): array {
		$error = 'Missing configuration: register or organization schema not configured';
		$this->logger->error('OrganizationSyncService: ' . $error);
		$run->stats['errors'][] = $error;
		return $run->stats;
	}//end refuseUnconfiguredFullSync()

	/**
	 * Get organisatie objects based on time window.
	 *
	 * @param FullSyncRun $run The run, with the register and organisatie schema
	 *
	 * @return array The organisatie objects
	 */
	private function fullSyncObjects(FullSyncRun $run): array {
		$organisationObjects = $this->getOrganisationObjectsByTimeWindow(
			parts: ['register' => $run->register, 'organizationSchema' => $run->organizationSchema, 'minutesBack' => $run->minutesBack]
		);
		$this->logFullSyncObjects(run: $run, organisationObjects: $organisationObjects);
		return $organisationObjects;
	}//end fullSyncObjects()

	/**
	 * Log the organisatie objects found for the window.
	 *
	 * @param FullSyncRun $run                 The run
	 * @param array       $organisationObjects The organisatie objects
	 *
	 * @return void
	 */
	private function logFullSyncObjects(FullSyncRun $run, array $organisationObjects): void {
		$this->logger->info(
			'OrganizationSyncService: Found organisatie objects',
			[
				'count' => count($organisationObjects),
				'minutesBack' => $run->minutesBack,
				'syncMode' => self::fullSyncModeOf(minutesBack: $run->minutesBack),
			]
		);
	}//end logFullSyncObjects()

	/**
	 * Sync one organisatie object, recording a failure and going on with the next.
	 *
	 * @param FullSyncRun $run                The run
	 * @param object      $organisationObject The organisatie object
	 *
	 * @return void
	 */
	private function syncOrganisationObject(FullSyncRun $run, object $organisationObject): void {
		try {
			$this->processOrganisationObject(
				parts: ['organisationObject' => $organisationObject, 'register' => $run->register, 'contactSchema' => $run->contactSchema],
				stats: $run->stats
			);
			$run->stats['organizationsProcessed']++;
		} catch (\Exception $e) {
			$run->stats['errors'][] = $this->logFailedOrganisationObject(organisationObject: $organisationObject, exception: $e);
		}
	}//end syncOrganisationObject()

	/**
	 * Log that an organisatie object could not be processed.
	 *
	 * @param object     $organisationObject The organisatie object
	 * @param \Exception $exception          What failed
	 *
	 * @return string The error recorded in the statistics
	 */
	private function logFailedOrganisationObject(object $organisationObject, \Exception $exception): string {
		$error = 'Failed to process organisatie object ' . $organisationObject->getId() . ': ' . $exception->getMessage();
		$this->logger->error(
			'OrganizationSyncService: ' . $error,
			[
				'exception' => $exception,
				'objectId' => $organisationObject->getId(),
			]
		);
		return $error;
	}//end logFailedOrganisationObject()

	/**
	 * Record the end time and duration of a full sync, and log its statistics.
	 *
	 * @param FullSyncRun $run The run
	 *
	 * @return array Synchronization results and statistics
	 */
	private function completeFullSync(FullSyncRun $run): array {
		$run->stats['endTime'] = date('Y-m-d H:i:s');
		$startTime = new \DateTime($run->stats['startTime']);
		$endTime = new \DateTime($run->stats['endTime']);
		$run->stats['duration'] = $endTime->diff($startTime)->format('%H:%I:%S');

		$this->logger->info('OrganizationSyncService: Completed comprehensive synchronization', $run->stats);

		return $run->stats;
	}//end completeFullSync()

	/**
	 * Record that the sync failed.
	 *
	 * @param FullSyncRun $run       The run
	 * @param \Exception  $exception What failed
	 *
	 * @return array The statistics, with the error and the end time
	 */
	private function failFullSync(FullSyncRun $run, \Exception $exception): array {
		$error = 'Synchronization failed: ' . $exception->getMessage();
		$this->logger->error('OrganizationSyncService: ' . $error, ['exception' => $exception]);
		$run->stats['errors'][] = $error;
		$run->stats['endTime'] = date('Y-m-d H:i:s');
		return $run->stats;
	}//end failFullSync()

	/**
	 * Gets organisatie objects filtered by time window
	 *
	 * @param array $parts Keyed by register, organizationSchema, minutesBack: The register ID; The organization schema ID; Number of
	 *                     minutes to look back (0 = all objects).
	 *
	 * @return array Array of organisatie objects
	 */
	private function getOrganisationObjectsByTimeWindow(array $parts): array {
		try {
			// A sync tick may genuinely need "all objects" (minutesBack <= 0):
			// bounded at a documented safe ceiling rather than left unbounded.
			$query = array_merge($this->organisationTimeWindowQuery(parts: $parts), ['_limit' => 5000]);

			// Use searchObjects method for filtering.
			$objects = $this->objectService->searchObjects(query: $query, _rbac: false, _multitenancy: false);

			$this->logger->debug(
				'OrganizationSyncService: Retrieved organisatie objects with searchObjects',
				[
					'register' => $parts['register'],
					'schema' => $parts['organizationSchema'],
					'minutesBack' => $parts['minutesBack'],
					'count' => count($objects),
				]
			);

			return $objects;
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to retrieve organisatie objects with searchObjects',
				[
					'register' => $parts['register'],
					'schema' => $parts['organizationSchema'],
					'minutesBack' => $parts['minutesBack'],
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			return [];
		}//end try

	}//end getOrganisatieObjectsByTimeWindow()

	/**
	 * Builds the search query for the organisatie objects, limited to the time window when there is one.
	 *
	 * @param array $parts Keyed by register, organizationSchema, minutesBack: The register ID; The organization schema ID; Number of
	 *                     minutes to look back (0 = all objects).
	 *
	 * @return array The search query.
	 */
	private function organisationTimeWindowQuery(array $parts): array {
		// Build base query for register and schema.
		$query = [
			'@self' => [
				'register' => (int)$parts['register'],
				'schema' => (int)$parts['organizationSchema'],
			],
		];

		$message = 'OrganizationSyncService: Using searchObjects for all objects';
		if ($parts['minutesBack'] > 0) {
			// Filter objects that were updated within the time window.
			$query['@self']['updated'] = ['gte' => $this->cutoffTimeString(minutesBack: (int)$parts['minutesBack'])];
			$message = 'OrganizationSyncService: Using searchObjects with time-based filtering';
		}

		$this->logger->debug($message, $this->timeWindowLogContext(parts: $parts, query: $query));

		return $query;
	}//end organisationTimeWindowQuery()

	/**
	 * The moment a number of minutes ago, as an ISO 8601 date-time with offset.
	 *
	 * @param int $minutesBack Number of minutes to look back.
	 *
	 * @return string The cutoff time.
	 */
	private function cutoffTimeString(int $minutesBack): string {
		$cutoffTime = new \DateTime();
		$cutoffTime->sub(new \DateInterval('PT' . $minutesBack . 'M'));

		return $cutoffTime->format('Y-m-d\TH:i:sP');
	}//end cutoffTimeString()

	/**
	 * The log context of an organisatie search query, with the time window when it has one.
	 *
	 * @param array $parts The register, organizationSchema and minutesBack.
	 * @param array $query The search query.
	 *
	 * @return array The log context.
	 */
	private function timeWindowLogContext(array $parts, array $query): array {
		$context = [
			'register' => $parts['register'],
			'schema' => $parts['organizationSchema'],
		];

		$cutoff = ($query['@self']['updated']['gte'] ?? null);
		if ($cutoff !== null) {
			$context['minutesBack']     = $parts['minutesBack'];
			$context['cutoffTime']      = $cutoff;
			$context['currentTime']     = (new \DateTime())->format('Y-m-d\TH:i:sP');
			$context['timeWindowStart'] = $cutoff;
		}

		$context['query'] = $query;

		return $context;
	}//end timeWindowLogContext()

	/**
	 * Processes a single organisatie object
	 *
	 * @param array $parts Keyed by organisationObject, register, contactSchema: The organisatie object to process; The register ID; The
	 *                     contact schema ID.
	 * @param array $stats Statistics array (passed by reference)
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function processOrganisationObject(array $parts, array &$stats): void {
		$objectData = $parts['organisationObject']->getObject();
		$organisationId = ($objectData['id'] ?? $parts['organisationObject']->getId());

		$this->logger->debug(
			'OrganizationSyncService: Processing organisatie object',
			[
				'organisatieId' => $organisationId,
				'name' => ($objectData['name'] ?? 'Unknown'),
			]
		);

		// Step 1: Ensure organisation entity exists.
		$organisationEntity = $this->ensureOrganisationEntity(
			organisationObject: $parts['organisationObject'], run: ['stats' => &$stats, 'sendEmails' => true]
		);
		if ($organisationEntity === null) {
			$this->logger->warning('OrganizationSyncService: Could not ensure organisation entity', ['organisatieId' => $organisationId]);
			return;
		}

		// Step 2: Get all contact persons for this organisation.
		$contactPersons = $this->getContactPersonsForOrganisation(
			parts: ['organisationId' => $organisationId, 'register' => $parts['register'], 'contactSchema' => $parts['contactSchema']]
		);
		$this->logger->debug(
			'OrganizationSyncService: Found contact persons',
			[
				'organisatieId' => $organisationId,
				'contactCount' => count($contactPersons),
			]
		);

		// Step 3: Process each contact person to ensure they have user accounts.
		$usernames = [];
		foreach ($contactPersons as $contactPerson) {
			$username = $this->processContactPerson(contactPerson: $contactPerson, stats: $stats);
			if (empty($username) === false) {
				$usernames[] = $username;
			}
		}

		// Step 4: Update organisation entity with all usernames.
		$this->updateOrganisationEntityUsers(parts: ['organisationEntity' => $organisationEntity, 'usernames' => $usernames], stats: $stats);

	}//end processOrganisatieObject()

	/**
	 * Public wrapper for ensureOrganisationEntity.
	 *
	 * Used by ContactpersoonService for backup entity creation when org entity is missing.
	 *
	 * @param object $organisationObject The organisatie object.
	 * @param array $stats Statistics array (passed by reference).
	 * @param bool $sendEmails Whether to send registration/activation emails.
	 *
	 * @return object|null The organisation entity or null on failure.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $sendEmails is a simple notification toggle
	 * @spec                                        openspec/specs/organization-sync/spec.md
	 */
	public function ensureOrganisationEntityPublic(object $organisationObject, array &$stats, bool $sendEmails = true): ?object {
		return $this->ensureOrganisationEntity(organisationObject: $organisationObject, run: ['stats' => &$stats, 'sendEmails' => $sendEmails]);

	}//end ensureOrganisationEntityPublic()

	/**
	 * Ensures organisation entity exists for organisatie object.
	 *
	 * @param object $organisationObject The organisatie object.
	 * @param array  $run                The sync run: `stats` (held by reference) and `sendEmails`,
	 *                                   whether to send registration and activation e-mails.
	 *
	 * @return object|null The organisation entity or null on failure.
	 */
	private function ensureOrganisationEntity(object $organisationObject, array $run): ?object {
		try {
			// Get the full object data - the passed object might not have all fields populated.
			$run['organisationId'] = $organisationObject->getUuid();
			$organisationObject = $this->fullOrganisationObject(organisationObject: $organisationObject);
			$run = $this->organisationEntityRun(organisationObject: $organisationObject, run: $run);

			return $this->findOrCreateOrganisationEntity(run: $run);
		} catch (\Exception $e) {
			$this->logEnsureOrganisationEntityFailure(organisationObject: $organisationObject, exception: $e);
			return null;
		}//end try

	}//end ensureOrganisationEntity()

	/**
	 * Add the organisatie object, its data and the configured register and schema to the ensure run.
	 *
	 * The data carries the profile's catalogue facts on a shared organisation, so the
	 * entity's active flag, the mails and a new entity follow the profile's `status`.
	 *
	 * @param object $organisationObject The complete organisatie object.
	 * @param array  $run                The ensure run, with the organisatie id.
	 *
	 * @return array The ensure run
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function organisationEntityRun(object $organisationObject, array $run): array {
		$run['organisationObject'] = $organisationObject;
		$run['objectData'] = $this->organisationDataWithProfile(organisationObject: $organisationObject);
		$this->logEnsuringOrganisationEntity(run: $run);

		// Get configuration for object updates.
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$run['register'] = ($voorzieningenConfig['register'] ?? '');
		$run['organizationSchema'] = ($voorzieningenConfig['organisatie_schema'] ?? '');
		return $run;
	}//end organisationEntityRun()

	/**
	 * The organisation profile reader, or null when it cannot be resolved.
	 *
	 * @return OrganisationProfileReader|null The reader.
	 */
	private function profileReader(): ?OrganisationProfileReader {
		try {
			$reader = $this->container->get(OrganisationProfileReader::class);
		} catch (\Throwable $e) {
			return null;
		}

		if ($reader instanceof OrganisationProfileReader === false) {
			return null;
		}

		return $reader;
	}//end profileReader()

	/**
	 * Whether organisations resolve to OpenRegister's shared organisation.
	 *
	 * @return bool True once the organisation lookup answers the shared projection.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function organisationsAreShared(): bool {
		return $this->profileReader()?->profileTarget() !== null;
	}//end organisationsAreShared()

	/**
	 * An organisation's data with its profile's catalogue facts joined on.
	 *
	 * While organisations are this app's own the data comes back as it is. Once
	 * they resolve to OpenRegister's shared organisation, `status`, the contact
	 * persons and the other catalogue facts live on the organisation's profile:
	 * read off the organisation alone, the status was missing and the entity was
	 * treated as active by default.
	 *
	 * @param object $organisationObject The organisation object.
	 *
	 * @return array<string, mixed> The organisation's data.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function organisationDataWithProfile(object $organisationObject): array {
		$data   = $organisationObject->getObject();
		$reader = $this->profileReader();
		if ($reader === null) {
			return $data;
		}

		return $reader->joinObject(uuid: (string) $organisationObject->getUuid(), data: $data);
	}//end organisationDataWithProfile()

	/**
	 * Log the organisatie whose organisation entity is ensured.
	 *
	 * @param array $run The ensure run, with the organisatie id and data.
	 *
	 * @return void
	 */
	private function logEnsuringOrganisationEntity(array $run): void {
		$this->logger->debug(
			'Ensuring organisation entity',
			[
				'app' => 'stackiq',
				'organisatieId' => $run['organisationId'],
				'name' => ($run['objectData']['name'] ?? 'Unknown'),
				'status' => ($run['objectData']['status'] ?? 'Unknown'),
			]
		);
	}//end logEnsuringOrganisationEntity()

	/**
	 * Refresh the organisation entity with the organisatie's uuid, or create it when there is none.
	 *
	 * @param array $run The ensure run (see ensureOrganisationEntity).
	 *
	 * @return object|null The organisation entity, or null when it is refused
	 */
	private function findOrCreateOrganisationEntity(array $run): ?object {
		// Try to find existing organisation entity.
		try {
			$organisationEntity = $this->organisationMapper->findByUuid($run['organisationId']);
			return $this->refreshBoundOrganisationEntity(organisationEntity: $organisationEntity, run: $run);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			if ($this->slugIsTaken(run: $run) === true) {
				return null;
			}

			return $this->createOrganisationEntity(run: $run);
		}

	}//end findOrCreateOrganisationEntity()

	/**
	 * Refresh an organisation entity that belongs to the organisatie, or refuse one that does not.
	 *
	 * @param object $organisationEntity The organisation with the organisatie's uuid.
	 * @param array  $run                The ensure run (see ensureOrganisationEntity).
	 *
	 * @return object|null The refreshed entity, or null when it does not belong to the organisatie
	 */
	private function refreshBoundOrganisationEntity(object $organisationEntity, array $run): ?object {
		if ($this->isBoundOrganisation(organisationEntity: $organisationEntity, run: $run) === false) {
			$this->refuseUuidConflict(run: $run);
			return null;
		}

		return $this->refreshOrganisationEntity(organisationEntity: $organisationEntity, run: $run);
	}//end refreshBoundOrganisationEntity()

	/**
	 * Log why the organisation entity could not be ensured.
	 *
	 * @param object     $organisationObject The organisatie object.
	 * @param \Exception $exception          What failed.
	 *
	 * @return void
	 */
	private function logEnsureOrganisationEntityFailure(object $organisationObject, \Exception $exception): void {
		$this->logger->error(
			'💥 ENSURE ORGANISATION ENTITY EXCEPTION',
			[
				'app' => 'stackiq',
				'organisatieId' => $organisationObject->getId(),
				'exception' => $exception->getMessage(),
				'file' => $exception->getFile(),
				'line' => $exception->getLine(),
				'trace' => $exception->getTraceAsString(),
			]
		);
	}//end logEnsureOrganisationEntityFailure()

	/**
	 * The organisatie object as stored, or the one given when it cannot be fetched.
	 *
	 * @param object $organisationObject The organisatie object as passed in.
	 *
	 * @return object The complete organisatie object
	 */
	private function fullOrganisationObject(object $organisationObject): object {
		$organisationId = $organisationObject->getUuid();
		try {
			$fullObject = $this->objectService->find(
				id: $organisationId,
				options: new ObjectFindOptions(
					register: $organisationObject->getRegister(),
					schema: $organisationObject->getSchema()
				),
				_rbac: false,
				_multitenancy: false
			);
			if (empty($fullObject) === false) {
				return $fullObject;
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				'Could not fetch full organisation object, using provided object',
				[
					'organisatieId' => $organisationId,
					'error' => $e->getMessage(),
				]
			);
		}//end try

		return $organisationObject;
	}//end fullOrganisationObject()

	/**
	 * Whether this organisation belongs to the organisatie that carries its uuid.
	 *
	 * The sync makes an organisation after the organisatie, so one that is older
	 * only belongs to it when an administrator linked the two. The organisatie's
	 * stored organisation cannot answer this: OpenRegister stamps a new object
	 * with the default or active organisation, which may be the very one asked about.
	 *
	 * @param object $organisationEntity The organisation with the organisatie's uuid.
	 * @param array  $run                The ensure run (see ensureOrganisationEntity).
	 *
	 * A recorded link only counts for the organisatie object that existed when it was
	 * made, so an organisatie re-created later with the same uuid is not bound by it.
	 *
	 * @return bool False when the organisatie's creation date is unknown.
	 */
	private function isBoundOrganisation(object $organisationEntity, array $run): bool {
		$entityCreated = $organisationEntity->getCreated();
		$objectCreated = $run['organisationObject']->getCreated();
		if ($objectCreated instanceof \DateTimeInterface === false) {
			return false;
		}

		if (self::createdSince(entityCreated: $entityCreated, objectCreated: $objectCreated) === true) {
			return true;
		}

		return $this->linkedSince(run: $run, objectCreated: $objectCreated);
	}//end isBoundOrganisation()

	/**
	 * Whether the organisation was made at or after the organisatie.
	 *
	 * @param mixed              $entityCreated When the organisation was made, when known.
	 * @param \DateTimeInterface $objectCreated When the organisatie was made.
	 *
	 * @return bool False when the organisation's creation date is unknown.
	 */
	private static function createdSince(mixed $entityCreated, \DateTimeInterface $objectCreated): bool {
		return $entityCreated instanceof \DateTimeInterface
			&& $entityCreated->getTimestamp() >= $objectCreated->getTimestamp();
	}//end createdSince()

	/**
	 * Whether an administrator linked the organisatie's organisation at or after the organisatie was made.
	 *
	 * @param array              $run           The ensure run, with the organisatie id.
	 * @param \DateTimeInterface $objectCreated When the organisatie was made.
	 *
	 * @return bool False when no link is recorded, or its time cannot be read.
	 */
	private function linkedSince(array $run, \DateTimeInterface $objectCreated): bool {
		$linked   = $this->config->getValueString('stackiq', self::LINK_KEY_PREFIX . $run['organisationId'], '', lazy: true);
		$linkedAt = strtotime($linked);

		return $linked !== '' && $linkedAt !== false && $linkedAt >= $objectCreated->getTimestamp();
	}//end linkedSince()

	/**
	 * Log and count an organisatie left unlinked because it carries the uuid of an
	 * organisation that is not its own.
	 *
	 * @param array $run The ensure run (see ensureOrganisationEntity).
	 *
	 * @return void
	 */
	private function refuseUuidConflict(array $run): void {
		$this->logger->warning(
			'OrganizationSyncService: an organisatie carries the uuid of an older organisation; nothing is bound, for an administrator to review',
			['app' => 'stackiq', 'organisatieId' => $run['organisationId']]
		);
		$run['stats']['organisationIdConflicts'][] = $run['organisationId'];
	}//end refuseUuidConflict()

	/**
	 * Bring an existing organisation entity's active flag in line with the object's status,
	 * mail an organisation that became active, and make the entity the object's owner.
	 *
	 * @param object $organisationEntity The existing organisation entity.
	 * @param array  $run                The ensure run (see ensureOrganisationEntity).
	 *
	 * @return object The organisation entity
	 */
	private function refreshOrganisationEntity(object $organisationEntity, array $run): object {
		$organisationId = $run['organisationId'];

		// Entity exists - update it if needed.
		$status = strtolower(($run['objectData']['status'] ?? 'actief'));
		$shouldBeActive = in_array($status, ['actief', 'active']) === true;

		$this->logger->debug(
			'Existing entity found',
			[
				'app' => 'stackiq',
				'organisatieId' => $organisationId,
				'entityId' => $organisationEntity->getId(),
				'shouldBeActive' => $shouldBeActive,
				'needsUpdate' => $organisationEntity->getActive() !== $shouldBeActive,
			]
		);

		if ($organisationEntity->getActive() !== $shouldBeActive) {
			$this->logger->debug(
				'Updating entity status',
				[
					'app' => 'stackiq',
					'organisatieId' => $organisationId,
					'oldActive' => $organisationEntity->getActive(),
					'newActive' => $shouldBeActive,
				]
			);

			$wasActive = $organisationEntity->getActive();
			$organisationEntity->setActive($shouldBeActive);
			$this->organisationMapper->save($organisationEntity);
			$run['stats']['entitiesUpdated']++;

			// Send activation email if organization became active.
			if ($run['sendEmails'] !== false && $shouldBeActive === true && $wasActive === false) {
				$this->mailOrganisation(kind: 'activation', run: $run);
			}
		}//end if

		// Update organisatie object owner to organisation entity UUID.
		$this->makeEntityOwner(organisationEntity: $organisationEntity, run: $run);

		return $organisationEntity;
	}//end refreshOrganisationEntity()

	/**
	 * Link an organisatie to an existing OpenRegister organisation, as an administrator decides.
	 *
	 * The organisation takes the organisatie's uuid, which is what links the two,
	 * and becomes the organisatie object's owner. The link is recorded so the sync
	 * keeps the two together although the organisation is older. Refused for the
	 * reasons checkOrganisationLink() gives.
	 *
	 * With both uuids the same it confirms an organisatie the sync refused for
	 * carrying the uuid of an older organisation.
	 *
	 * @param string $organisatieUuid The organisatie object's uuid.
	 * @param string $entityUuid      The OpenRegister organisation's uuid.
	 *
	 * @return string linked, or the refusal checkOrganisationLink() gives.
	 *
	 * @spec openspec/specs/organisatie-service/spec.md
	 */
	#[Override]
	public function linkOrganisationEntity(string $organisatieUuid, string $entityUuid): string {
		$run     = $this->linkRun(organisatieUuid: $organisatieUuid);
		$outcome = $this->linkRefusal(run: $run, uuids: [$organisatieUuid, $entityUuid]);
		if ($outcome !== null) {
			return $outcome;
		}

		$entity = $this->adoptEntity(organisatieUuid: $organisatieUuid, entityUuid: $entityUuid);
		$this->makeEntityOwner(organisationEntity: $entity, run: $run);
		$this->logger->info(
			'OrganizationSyncService: an administrator linked an organisatie to an OpenRegister organisation',
			['app' => 'stackiq', 'organisatieId' => $organisatieUuid, 'previousOrganisationUuid' => $entityUuid]
		);

		return 'linked';
	}//end linkOrganisationEntity()

	/**
	 * Stamp the link and give the organisation entity the organisatie uuid.
	 *
	 * @param string $organisatieUuid The organisatie uuid.
	 * @param string $entityUuid      The OpenRegister organisation entity uuid.
	 *
	 * @return object The saved entity.
	 */
	private function adoptEntity(string $organisatieUuid, string $entityUuid): object {
		$this->config->setValueString('stackiq', self::LINK_KEY_PREFIX . $organisatieUuid, date(DATE_ATOM), lazy: true);
		$entity = $this->organisationMapper->findByUuid($entityUuid);
		$entity->setUuid($organisatieUuid);
		$this->organisationMapper->save($entity);

		return $entity;
	}//end adoptEntity()

	/**
	 * Why an organisatie may not be linked to an OpenRegister organisation, or null when it may.
	 *
	 * Refused when the organisatie is unknown or already has an organisation, when
	 * the organisation is unknown, is OpenRegister's default organisation, or is
	 * already another organisatie's, and when OpenRegister cannot say which
	 * organisation is its default. Nothing is written.
	 *
	 * @param string $organisatieUuid The organisatie object's uuid.
	 * @param string $entityUuid      The OpenRegister organisation's uuid.
	 *
	 * @return string|null no-organisatie, already-linked, no-organisation, default-unknown,
	 *                     default-organisation, organisation-in-use, or null.
	 *
	 * @spec openspec/specs/organisatie-service/spec.md
	 */
	#[Override]
	public function checkOrganisationLink(string $organisatieUuid, string $entityUuid): ?string {
		return $this->linkRefusal(
			run: $this->linkRun(organisatieUuid: $organisatieUuid),
			uuids: [$organisatieUuid, $entityUuid]
		);
	}//end checkOrganisationLink()

	/**
	 * The register, organisatie schema and organisatie object a link works on.
	 *
	 * @param string $organisatieUuid The organisatie object's uuid.
	 *
	 * @return array The run: organisationId, register, organizationSchema and organisationObject (null when unknown).
	 */
	private function linkRun(string $organisatieUuid): array {
		$config = $this->settingsService->getVoorzieningenConfig();
		$run    = [
			'organisationId'     => $organisatieUuid,
			'register'           => (string) ($config['register'] ?? ''),
			'organizationSchema' => (string) ($config['organisatie_schema'] ?? ''),
		];
		$run['organisationObject'] = $this->findOrganisatie(run: $run, uuid: $organisatieUuid);
		return $run;
	}//end linkRun()

	/**
	 * Why a link may not be made, or null when it may.
	 *
	 * @param array                       $run   The link run (see linkRun()).
	 * @param array{0: string, 1: string} $uuids The organisatie uuid and the organisation uuid.
	 *
	 * @return string|null The refusal, or null.
	 */
	private function linkRefusal(array $run, array $uuids): ?string {
		[$organisatieUuid, $entityUuid] = $uuids;
		if ($run['organisationObject'] === null) {
			return 'no-organisatie';
		}

		if ($this->organisatieHasOrganisation(run: $run, entityUuid: $entityUuid) === true) {
			return 'already-linked';
		}

		return $this->organisationRefusal(run: $run, entityUuid: $entityUuid);
	}//end linkRefusal()

	/**
	 * Whether the organisatie already has its organisation.
	 *
	 * An organisation with the organisatie's uuid that does not belong to it can
	 * still be confirmed, by naming that same uuid as the organisation to link.
	 *
	 * @param array  $run        The link run (see linkRun()).
	 * @param string $entityUuid The OpenRegister organisation's uuid.
	 *
	 * @return bool
	 */
	private function organisatieHasOrganisation(array $run, string $entityUuid): bool {
		try {
			$holder = $this->organisationMapper->findByUuid($run['organisationId']);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return false;
		}

		return $entityUuid !== $run['organisationId'] || $this->isBoundOrganisation(organisationEntity: $holder, run: $run) === true;
	}//end organisatieHasOrganisation()

	/**
	 * Why this OpenRegister organisation may not take an organisatie's uuid, or null when it may.
	 *
	 * @param array  $run        The link run (see linkRun()).
	 * @param string $entityUuid The OpenRegister organisation's uuid.
	 *
	 * @return string|null no-organisation, default-unknown, default-organisation, organisation-in-use, or null.
	 */
	private function organisationRefusal(array $run, string $entityUuid): ?string {
		if ($this->organisationExists(uuid: $entityUuid) === false) {
			return 'no-organisation';
		}

		return $this->defaultOrganisationRefusal(entityUuid: $entityUuid)
			?? $this->organisationInUseRefusal(run: $run, entityUuid: $entityUuid);
	}//end organisationRefusal()

	/**
	 * Why an OpenRegister organisation may not be linked because another organisatie uses it, or null.
	 *
	 * @param array  $run        The link run (see linkRun()).
	 * @param string $entityUuid The OpenRegister organisation's uuid.
	 *
	 * @return string|null organisation-in-use, or null.
	 */
	private function organisationInUseRefusal(array $run, string $entityUuid): ?string {
		if ($entityUuid !== $run['organisationId'] && $this->findOrganisatie(run: $run, uuid: $entityUuid) !== null) {
			return 'organisation-in-use';
		}

		return null;
	}//end organisationInUseRefusal()

	/**
	 * Why an OpenRegister organisation may not be linked because of the default organisation, or null.
	 *
	 * @param string $entityUuid The OpenRegister organisation's uuid.
	 *
	 * @return string|null default-unknown when no default is set, default-organisation when it is the default, or null.
	 */
	private function defaultOrganisationRefusal(string $entityUuid): ?string {
		$defaultUuid = $this->container->get('OCA\OpenRegister\Service\OrganisationService')->getDefaultOrganisationUuid();
		if ($defaultUuid === null || $defaultUuid === '') {
			return 'default-unknown';
		}

		if ($defaultUuid === $entityUuid) {
			return 'default-organisation';
		}

		return null;
	}//end defaultOrganisationRefusal()

	/**
	 * Whether an OpenRegister organisation has this uuid.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return bool
	 */
	private function organisationExists(string $uuid): bool {
		try {
			$this->organisationMapper->findByUuid($uuid);
			return true;
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return false;
		}
	}//end organisationExists()

	/**
	 * The organisatie object with this uuid, or null.
	 *
	 * @param array  $run  The register and organisatie schema.
	 * @param string $uuid The uuid.
	 *
	 * @return object|null
	 */
	private function findOrganisatie(array $run, string $uuid): ?object {
		try {
			return $this->objectService->find(
				id: $uuid,
				options: new ObjectFindOptions(register: $run['register'], schema: $run['organizationSchema']),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return null;
		}
	}//end findOrganisatie()

	/**
	 * Whether another OpenRegister organisation already has the slug of the name
	 * OpenRegister would receive for this organisatie (OrganisationSlug::nameFor()).
	 *
	 * Such an organisation is never taken over on a name match: the organisatie is
	 * left without an entity, logged and counted, for an administrator to link
	 * explicitly (occ stackiq:organisation:link).
	 *
	 * @param array $run The ensure run (see ensureOrganisationEntity).
	 *
	 * @return bool True when the slug is taken and nothing may be created.
	 */
	private function slugIsTaken(array $run): bool {
		$slug = (new OrganisationSlug())->fromObjectData(objectData: $run['objectData']);
		try {
			$existing = $this->organisationMapper->findBySlug($slug);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			return false;
		}

		$this->refuseSlugConflict(run: $run, existingUuid: $existing->getUuid());
		return true;
	}//end slugIsTaken()

	/**
	 * Log and count an organisatie left unlinked because its slug is taken.
	 *
	 * @param array       $run          The ensure run (see ensureOrganisationEntity).
	 * @param string|null $existingUuid The uuid of the organisation holding the slug, when known.
	 *
	 * @return void
	 */
	private function refuseSlugConflict(array $run, ?string $existingUuid): void {
		$this->logger->warning(
			'OrganizationSyncService: an organisation with this name already exists; the organisatie is left unlinked for an administrator',
			[
				'app' => 'stackiq',
				'organisatieId' => $run['organisationId'],
				'existingOrganisationUuid' => $existingUuid,
			]
		);
		$run['stats']['slugConflicts'][] = $run['organisationId'];
	}//end refuseSlugConflict()

	/**
	 * Create the organisation entity, mail the new organisation and make the entity the object's owner.
	 *
	 * @param array $run The ensure run (see ensureOrganisationEntity).
	 *
	 * @return object|null The new entity, or what creation returned when it failed
	 */
	private function createOrganisationEntity(array $run): ?object {
		$this->logCreatingOrganisationEntity(run: $run);

		try {
			$organisationEntity = $this->organisationService->createOrganisationInOpenRegister($run['objectData']);
		} catch (\RuntimeException $e) {
			return $this->refuseCreationSlugConflict(exception: $e, run: $run);
		}

		if (empty($organisationEntity) === true) {
			$this->logOrganisationEntityCreationFailed(run: $run);
			return $organisationEntity;
		}

		return $this->completeNewOrganisationEntity(organisationEntity: $organisationEntity, run: $run);
	}//end createOrganisationEntity()

	/**
	 * Log the organisation entity about to be created.
	 *
	 * @param array $run The ensure run (see ensureOrganisationEntity).
	 *
	 * @return void
	 */
	private function logCreatingOrganisationEntity(array $run): void {
		$this->logger->debug(
			'Creating new organisation entity',
			[
				'app' => 'stackiq',
				'organisatieId' => $run['organisationId'],
				'name' => ($run['objectData']['name'] ?? 'Unknown'),
			]
		);
	}//end logCreatingOrganisationEntity()

	/**
	 * Refuse a creation that failed on a taken slug; any other failure is thrown on.
	 *
	 * @param \RuntimeException $exception Why the creation failed.
	 * @param array             $run       The ensure run (see ensureOrganisationEntity).
	 *
	 * @return null Always null: no entity was created
	 *
	 * @throws \RuntimeException When the creation failed for another reason than a taken slug.
	 */
	private function refuseCreationSlugConflict(\RuntimeException $exception, array $run): null {
		if (is_a($exception, OrganisationSlug::CONFLICT_EXCEPTION) === false) {
			throw $exception;
		}

		$this->refuseSlugConflict(run: $run, existingUuid: null);
		return null;
	}//end refuseCreationSlugConflict()

	/**
	 * Log that creating the organisation entity returned nothing.
	 *
	 * @param array $run The ensure run (see ensureOrganisationEntity).
	 *
	 * @return void
	 */
	private function logOrganisationEntityCreationFailed(array $run): void {
		$this->logger->error('❌ ORGANISATION ENTITY CREATION FAILED', ['app' => 'stackiq', 'organisatieId' => $run['organisationId']]);
	}//end logOrganisationEntityCreationFailed()

	/**
	 * Count a new organisation entity, mail the new organisation and make the entity the object's owner.
	 *
	 * @param object $organisationEntity The new entity.
	 * @param array  $run                The ensure run (see ensureOrganisationEntity).
	 *
	 * @return object The new entity
	 */
	private function completeNewOrganisationEntity(object $organisationEntity, array $run): object {
		$run['stats']['entitiesCreated']++;
		$this->logNewOrganisationEntity(organisationEntity: $organisationEntity, run: $run);

		// Send registration email for new organization (skip for backfill).
		if (empty($run['sendEmails']) === false) {
			$this->mailOrganisation(kind: 'registration', run: $run);
		}

		// Update organisatie object owner to organisation entity UUID.
		$this->makeEntityOwner(organisationEntity: $organisationEntity, run: $run);

		return $organisationEntity;
	}//end completeNewOrganisationEntity()

	/**
	 * Log a new organisation entity.
	 *
	 * @param object $organisationEntity The new entity.
	 * @param array  $run                The ensure run (see ensureOrganisationEntity).
	 *
	 * @return void
	 */
	private function logNewOrganisationEntity(object $organisationEntity, array $run): void {
		$this->logger->debug(
			'New organisation entity created',
			[
				'app' => 'stackiq',
				'organisatieId' => $run['organisationId'],
				'entityId' => $organisationEntity->getId(),
				'active' => $organisationEntity->getActive(),
				'name' => $organisationEntity->getName(),
			]
		);
	}//end logNewOrganisationEntity()

	/**
	 * Send an organisation its registration or activation e-mail and log whether it went out.
	 *
	 * @param string $kind 'registration' or 'activation'.
	 * @param array  $run  The ensure run (see ensureOrganisationEntity).
	 *
	 * @return void
	 */
	private function mailOrganisation(string $kind, array $run): void {
		$context = ['organisatieId' => $run['organisationId']];
		$this->logger->info('[FLOW] Sending organization ' . $kind . ' email', $context);
		$emailSent = match ($kind) {
			'activation' => $this->sendOrganizationActivationEmail(organizationData: $run['objectData']),
			default => $this->sendOrganizationRegistrationEmail(organizationData: $run['objectData']),
		};

		if (empty($emailSent) === false) {
			$this->logger->info('📧 Organization ' . $kind . ' email sent successfully', $context);
			return;
		}

		$this->logger->info('📧 Organization ' . $kind . ' email not sent (disabled or not configured)', $context);
	}//end mailOrganisation()

	/**
	 * Make the organisation entity the owner and organisation of the run's organisatie object.
	 *
	 * @param object $organisationEntity The organisation entity.
	 * @param array  $run                The ensure run (see ensureOrganisationEntity).
	 *
	 * @return void
	 */
	private function makeEntityOwner(object $organisationEntity, array $run): void {
		$this->updateOrganisationObjectOwner(parts: [
			'organisationObject' => $run['organisationObject'],
			'organisationEntity' => $organisationEntity,
			'register'           => $run['register'],
			'organizationSchema' => $run['organizationSchema'],
		]);
	}//end makeEntityOwner()

	/**
	 * Safely sends organization registration email with error handling
	 *
	 * @param array $organizationData The organization data.
	 *
	 * @return bool True if email was sent successfully, false otherwise.
	 */
	private function sendOrganizationRegistrationEmail(array $organizationData): bool {
		try {
			return $this->emailService->sendOrganizationRegistrationEmail($organizationData);
		} catch (\Exception $e) {
			$this->logger->warning(
				'OrganizationSyncService: Organization registration email failed',
				[
					'organizationId' => ($organizationData['id'] ?? 'unknown'),
					'organizationName' => ($organizationData['name'] ?? 'unknown'),
					'error' => $e->getMessage(),
				]
			);
			return false;
		}

	}//end sendOrganizationRegistrationEmail()

	/**
	 * Safely sends organization activation email with error handling
	 *
	 * @param array $organizationData The organization data.
	 *
	 * @return bool True if email was sent successfully, false otherwise.
	 */
	private function sendOrganizationActivationEmail(array $organizationData): bool {
		try {
			return $this->emailService->sendOrganizationActivationEmail($organizationData);
		} catch (\Exception $e) {
			$this->logger->warning(
				'OrganizationSyncService: Organization activation email failed',
				[
					'organizationId' => ($organizationData['id'] ?? 'unknown'),
					'organizationName' => ($organizationData['name'] ?? 'unknown'),
					'error' => $e->getMessage(),
				]
			);
			return false;
		}

	}//end sendOrganizationActivationEmail()

	/**
	 * Gets all contact persons for a specific organisation
	 *
	 * @param array $parts Keyed by organisationId, register, contactSchema: The organisation ID; The register ID; The contact schema ID.
	 *
	 * @return array Array of contact person objects
	 */
	private function getContactPersonsForOrganisation(array $parts): array {
		if (empty($parts['contactSchema']) === true) {
			$this->logger->debug('OrganizationSyncService: No contact schema configured, skipping contact person lookup');
			return [];
		}

		try {
			// Use searchObjects for more efficient filtering on-demand.
			$query = [
				'@self' => [
					'register' => (int)$parts['register'],
					'schema' => (int)$parts['contactSchema'],
				],
				'organization' => $parts['organisationId'],
				'_limit' => 500,
			];

			$contactPersons = $this->objectService->searchObjects(query: $query, _rbac: false, _multitenancy: false);

			$this->logger->debug(
				'OrganizationSyncService: Retrieved contact persons on-demand',
				[
					'organisatieId' => $parts['organisationId'],
					'register' => $parts['register'],
					'schema' => $parts['contactSchema'],
					'count' => count($contactPersons),
				]
			);

			return $contactPersons;
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to get contact persons',
				[
					'organisatieId' => $parts['organisationId'],
					'register' => $parts['register'],
					'schema' => $parts['contactSchema'],
					'exception' => $e,
				]
			);
			return [];
		}//end try

	}//end getContactPersonsForOrganisation()

	/**
	 * Processes a contact person to ensure they have a user account
	 *
	 * @param object $contactPerson The contact person object
	 * @param array $stats Statistics array (passed by reference)
	 *
	 * @return string|null The username if successful, null otherwise
	 */
	private function processContactPerson(object $contactPerson, array &$stats): ?string {
		try {
			return $this->ensureContactAccount(contactPerson: $contactPerson, stats: $stats);
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to process contact person',
				[
					'contactId' => $contactPerson->getId(),
					'exception' => $e,
				]
			);
			return null;
		}//end try

	}//end processContactPerson()

	/**
	 * Make sure a contact person with an e-mail has a user account, and count what was done.
	 *
	 * @param object $contactPerson The contact person object
	 * @param array  $stats         Statistics array (passed by reference)
	 *
	 * @return string|null The username, or null when the contact person has no e-mail
	 */
	private function ensureContactAccount(object $contactPerson, array &$stats): ?string {
		$account = $this->contactAccountOf(contactPerson: $contactPerson);
		if ($account === null) {
			return null;
		}

		// Check if user already exists.
		$userManager = $this->container->get('OCP\IUserManager');
		if ($userManager->get($account->username) === null) {
			$this->createContactAccount(account: $account, stats: $stats);
		}

		// Contact exists without a stored username — record the resolved username for future syncs.
		if ($account->hasStoredUsername === false) {
			$this->countResolvedUsername(account: $account, stats: $stats);
		}

		return $account->username;
	}//end ensureContactAccount()

	/**
	 * The account of a contact person: its e-mail and its username.
	 *
	 * @param object $contactPerson The contact person object
	 *
	 * @return ContactAccount|null The account, or null when the contact person has no e-mail
	 */
	private function contactAccountOf(object $contactPerson): ?ContactAccount {
		$contactData = $contactPerson->getObject();
		// Schema uses 'e-mailadres' but some data may use 'email'.
		if (empty($contactData['email'] ?? $contactData['e-mailadres'] ?? '') === true) {
			$this->logContactWithoutEmail(contactPerson: $contactPerson);
			return null;
		}

		return self::newContactAccount(contactPerson: $contactPerson, contactData: $contactData);
	}//end contactAccountOf()

	/**
	 * The account of a contact person with an e-mail.
	 *
	 * @param object $contactPerson The contact person object
	 * @param array  $contactData   Its data
	 *
	 * @return ContactAccount The account
	 */
	private static function newContactAccount(object $contactPerson, array $contactData): ContactAccount {
		$existingUsername = ($contactData['username'] ?? '');

		$account = new ContactAccount();
		$account->contactPerson = $contactPerson;
		$account->email = ($contactData['email'] ?? $contactData['e-mailadres'] ?? '');
		// Use the stored username when available, otherwise fall back to email as username.
		$account->hasStoredUsername = empty($existingUsername) === false;
		$account->username = $account->email;
		if ($account->hasStoredUsername === true) {
			$account->username = $existingUsername;
		}

		return $account;
	}//end newContactAccount()

	/**
	 * Log that a contact person has no e-mail and gets no account.
	 *
	 * @param object $contactPerson The contact person object
	 *
	 * @return void
	 */
	private function logContactWithoutEmail(object $contactPerson): void {
		$this->logger->debug('OrganizationSyncService: Contact person has no email, skipping', ['contactId' => $contactPerson->getId()]);
	}//end logContactWithoutEmail()

	/**
	 * Create the user account of a contact person, counting it when it was made.
	 *
	 * @param ContactAccount $account The account to create
	 * @param array          $stats   Statistics array (passed by reference)
	 *
	 * @return void
	 */
	private function createContactAccount(ContactAccount $account, array &$stats): void {
		$this->logger->info(
			'OrganizationSyncService: Creating user account for contact person',
			[
				'contactId' => $account->contactPerson->getId(),
				'email' => $account->email,
				'username' => $account->username,
			]
		);

		$success = $this->contactPersonService->processContactpersoon($account->contactPerson, false);
		if (empty($success) === false) {
			$stats['usersCreated']++;
		}

		$this->logContactAccountCreation(account: $account, success: empty($success) === false);
	}//end createContactAccount()

	/**
	 * Log whether the user account of a contact person was created.
	 *
	 * @param ContactAccount $account The account
	 * @param bool           $success Whether it was created
	 *
	 * @return void
	 */
	private function logContactAccountCreation(ContactAccount $account, bool $success): void {
		$context = [
			'contactId' => $account->contactPerson->getId(),
			'username' => $account->username,
		];
		if ($success === true) {
			$this->logger->info('OrganizationSyncService: Successfully created user account', $context);
			return;
		}

		$this->logger->error('OrganizationSyncService: Failed to create user account', $context);
	}//end logContactAccountCreation()

	/**
	 * Count the username resolved for a contact person that stored none.
	 *
	 * @param ContactAccount $account The account
	 * @param array          $stats   Statistics array (passed by reference)
	 *
	 * @return void
	 */
	private function countResolvedUsername(ContactAccount $account, array &$stats): void {
		$this->logger->debug(
			'OrganizationSyncService: Updating contact person with username',
			[
				'contactId' => $account->contactPerson->getId(),
				'username' => $account->username,
			]
		);
		$stats['usersUpdated']++;
	}//end countResolvedUsername()

	/**
	 * Updates organisation entity with all usernames
	 *
	 * @param array $parts Keyed by organisationEntity, usernames: The organisation entity; Array of usernames to add.
	 * @param array $stats Statistics array (passed by reference)
	 *
	 * @return void
	 */
	private function updateOrganisationEntityUsers(array $parts, array &$stats): void {
		try {
			$organisationUuid = $parts['organisationEntity']->getUuid();
			// OpenRegister is not on the analysis path, so the getUsers() call has no
			// resolvable return type and sort() below cannot be checked without
			// this. It is a list of usernames.
			// phpcs:ignore Squiz.Commenting.InlineComment.DocBlock -- PHPStan only reads @var from a /** */ block.
			/** @var array<string> $currentUsers */
			$currentUsers = ($parts['organisationEntity']->getUsers() ?? []);

			// Add admin users to ensure they're always included.
			$adminUsers = $this->getAdminUsers();
			$allUsernames = array_unique(array_merge($parts['usernames'], $adminUsers));

			$currentUsersSet = array_unique($currentUsers);
			sort($currentUsersSet);
			sort($allUsernames);

			if ($currentUsersSet === $allUsernames) {
				$this->logger->debug(
					'OrganizationSyncService: Organisation entity users unchanged',
					[
						'organisationUuid' => $organisationUuid,
						'userCount' => count($allUsernames),
					]
				);
				return;
			}

			$this->saveOrganisationEntityUsers(entity: $parts['organisationEntity'], users: ['current' => $currentUsers, 'new' => $allUsernames]);
			$stats['entitiesUpdated']++;
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to update organisation entity users',
				[
					'organisationUuid' => $parts['organisationEntity']->getUuid(),
					'exception' => $e,
				]
			);
		}//end try

	}//end updateOrganisationEntityUsers()

	/**
	 * Saves a changed user list on the organisation entity and logs what was added and removed.
	 *
	 * @param object                       $entity The organisation entity.
	 * @param array{current: array, new: array} $users  The usernames it had, and the usernames it gets.
	 *
	 * @return void
	 */
	private function saveOrganisationEntityUsers(object $entity, array $users): void {
		[$currentUsers, $newUsers] = [$users['current'], $users['new']];
		$organisationUuid = $entity->getUuid();
		$change = ['addedUsers' => array_diff($newUsers, $currentUsers), 'removedUsers' => array_diff($currentUsers, $newUsers)];
		$counts = ['organisationUuid' => $organisationUuid, 'currentUsers' => count($currentUsers), 'newUsers' => count($newUsers)];
		$this->logger->info('OrganizationSyncService: Updating organisation entity users', $counts + $change);

		$entity->setUsers($newUsers);
		$this->organisationMapper->save($entity);

		$done = ['organisationUuid' => $organisationUuid, 'totalUsers' => count($newUsers)];
		$this->logger->info('OrganizationSyncService: Successfully updated organisation entity users', $done);
	}//end saveOrganisationEntityUsers()

	/**
	 * Gets admin users that should always be included in organizations
	 *
	 * @return array Array of admin usernames
	 */
	private function getAdminUsers(): array {
		try {
			$groupManager = $this->container->get('OCP\IGroupManager');
			$adminGroup = $groupManager->get('admin');

			if (empty($adminGroup) === false) {
				$adminUsers = $adminGroup->getUsers();
				$adminUsernames = [];
				foreach ($adminUsers as $user) {
					$adminUsernames[] = $user->getUID();
				}

				return $adminUsernames;
			}

			return [];
		} catch (\Exception $e) {
			$this->logger->error('OrganizationSyncService: Failed to get admin users', ['exception' => $e]);
			return [];
		}//end try

	}//end getAdminUsers()

	/**
	 * Performs a quick sync status check with prediction of objects to be processed
	 *
	 * @param int $minutesBack Number of minutes to look back for prediction (default: 10 for scheduled sync)
	 *
	 * @return array Status information about sync requirements including processing predictions
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	public function getSyncStatus(int $minutesBack = 10): array {
		try {
			// Check configuration.
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			return $this->syncStatusFor(voorzieningenConfig: $voorzieningenConfig, minutesBack: $minutesBack);
		} catch (\Exception $e) {
			return [
				'configured' => false,
				'message' => 'Error checking sync status: ' . $e->getMessage(),
			];
		}//end try

	}//end getSyncStatus()

	/**
	 * Builds the sync status for a configuration, or reports it as not configured
	 *
	 * @param array $voorzieningenConfig The voorzieningen configuration
	 * @param int   $minutesBack         Number of minutes to look back for prediction
	 *
	 * @return array Status information about sync requirements
	 */
	private function syncStatusFor(array $voorzieningenConfig, int $minutesBack): array {
		$register = ($voorzieningenConfig['register'] ?? '');
		$organizationSchema = ($voorzieningenConfig['organisatie_schema'] ?? '');

		if (empty($register) === true || empty($organizationSchema) === true) {
			return [
				'configured' => false,
				'message' => 'Sync not configured: missing register or organization schema',
			];
		}

		return $this->predictSyncStatus(voorzieningenConfig: $voorzieningenConfig, minutesBack: $minutesBack);

	}//end syncStatusFor()

	/**
	 * Predicts the objects the next sync processes and reports them with the sync configuration
	 *
	 * @param array $voorzieningenConfig The voorzieningen configuration, with register and organisation schema
	 * @param int   $minutesBack         Number of minutes to look back for prediction
	 *
	 * @return array Status information about sync requirements including processing predictions
	 */
	private function predictSyncStatus(array $voorzieningenConfig, int $minutesBack): array {
		// Get total counts (all objects), then the objects to be processed in next sync.
		$allOrganisationObjects = $this->configuredOrganisationObjects(voorzieningenConfig: $voorzieningenConfig, minutesBack: 0);
		$objectsToProcess = $this->configuredOrganisationObjects(voorzieningenConfig: $voorzieningenConfig, minutesBack: $minutesBack);

		$status = [
			'configured' => true,
			'syncMode' => $this->syncModeFor(minutesBack: $minutesBack),
			'timeWindow' => $minutesBack,

			// Total counts.
			'totalOrganizationObjects' => count($allOrganisationObjects),
			'totalOrganizationEntities' => $this->countOrganisationEntities(),

			// Processing predictions.
			'organizationsToProcess' => count($objectsToProcess),
			'contactPersonsToProcess' => $this->predictContactPersonsToProcess(voorzieningenConfig: $voorzieningenConfig, objects: $objectsToProcess),
		];

		return $this->completeSyncStatus(status: $status, voorzieningenConfig: $voorzieningenConfig);

	}//end predictSyncStatus()

	/**
	 * Adds the efficiency metrics, configuration and status messages to a predicted sync status
	 *
	 * @param array $status              The status with its counts and predictions
	 * @param array $voorzieningenConfig The voorzieningen configuration
	 *
	 * @return array The complete sync status
	 */
	private function completeSyncStatus(array $status, array $voorzieningenConfig): array {
		$totalObjects = $status['totalOrganizationObjects'];
		$objectsToProcess = $status['organizationsToProcess'];

		return $status + [
			// Efficiency metrics.
			'efficiencyImprovement' => ((string) $this->efficiencyImprovement(totalObjects: $totalObjects, objectsToProcess: $objectsToProcess)) . '%',
			'processingReduction' => ($totalObjects - $objectsToProcess),

			// Configuration.
			'contactSchemaConfigured' => empty($voorzieningenConfig['contactpersoon_schema'] ?? '') === false,
			'lastSyncTime' => $this->config->getValueString('stackiq', 'last_sync_time', 'Never'),

			// Email configuration status.
			'emailStatus' => $this->getEmailConfigurationStatus(),

			// Status messages.
			'message' => $this->syncReadyMessage(status: $status),
			'nextScheduledSync' => $this->nextScheduledSyncFor(minutesBack: $status['timeWindow']),
		];

	}//end completeSyncStatus()

	/**
	 * Gets the organisation objects of the configured register and schema in a time window
	 *
	 * @param array $voorzieningenConfig The voorzieningen configuration, with register and organisation schema
	 * @param int   $minutesBack         Number of minutes to look back (0 for all objects)
	 *
	 * @return array The organisation objects
	 */
	private function configuredOrganisationObjects(array $voorzieningenConfig, int $minutesBack): array {
		return $this->getOrganisationObjectsByTimeWindow(parts: [
			'register'           => $voorzieningenConfig['register'],
			'organizationSchema' => $voorzieningenConfig['organisatie_schema'],
			'minutesBack'        => $minutesBack,
		]);

	}//end configuredOrganisationObjects()

	/**
	 * Counts the organisation entities, or 0 when they cannot be read
	 *
	 * @return int The number of organisation entities
	 */
	private function countOrganisationEntities(): int {
		try {
			$entities = $this->organisationMapper->findAllWithUserCount();
			return count($entities);
		} catch (\Exception $e) {
			// Ignore errors in count.
			return 0;
		}

	}//end countOrganisationEntities()

	/**
	 * Predicts the contact persons to be processed for the given organisation objects
	 *
	 * @param array $voorzieningenConfig The voorzieningen configuration
	 * @param array $objects             The organisation objects of the next sync
	 *
	 * @return int The predicted number of contact persons
	 */
	private function predictContactPersonsToProcess(array $voorzieningenConfig, array $objects): int {
		$contactSchema = ($voorzieningenConfig['contactpersoon_schema'] ?? '');
		if (empty($contactSchema) === true) {
			return 0;
		}

		$predictedContactPersonsToProcess = 0;
		foreach ($objects as $orgObject) {
			$predictedContactPersonsToProcess += $this->countContactPersonsOf(voorzieningenConfig: $voorzieningenConfig, orgObject: $orgObject);
		}

		return $predictedContactPersonsToProcess;

	}//end predictContactPersonsToProcess()

	/**
	 * Counts the contact persons of one organisation object
	 *
	 * @param array $voorzieningenConfig The voorzieningen configuration, with register and contact schema
	 * @param mixed $orgObject           The organisation object
	 *
	 * @return int The number of contact persons
	 */
	private function countContactPersonsOf(array $voorzieningenConfig, $orgObject): int {
		$objectData = $orgObject->getObject();
		$contactPersons = $this->getContactPersonsForOrganisation(parts: [
			'organisationId' => ($objectData['id'] ?? $orgObject->getId()),
			'register'       => $voorzieningenConfig['register'],
			'contactSchema'  => $voorzieningenConfig['contactpersoon_schema'],
		]);
		return count($contactPersons);

	}//end countContactPersonsOf()

	/**
	 * Calculates the share of objects the window saves, in percent with one decimal
	 *
	 * @param int $totalObjects     The number of all organisation objects
	 * @param int $objectsToProcess The number of organisation objects in the window
	 *
	 * @return int|float The efficiency improvement (0 when there are no objects)
	 */
	private function efficiencyImprovement(int $totalObjects, int $objectsToProcess): int|float {
		if ($totalObjects > 0) {
			$ratio = (float) $objectsToProcess / (float) $totalObjects;
			return round(((1.0 - $ratio) * 100.0), 1);
		}

		return 0;

	}//end efficiencyImprovement()

	/**
	 * Names the sync mode of a time window
	 *
	 * @param int $minutesBack Number of minutes to look back
	 *
	 * @return string 'full' for a window of 0, 'incremental' otherwise
	 */
	private function syncModeFor(int $minutesBack): string {
		if ($minutesBack === 0) {
			return 'full';
		}

		return 'incremental';

	}//end syncModeFor()

	/**
	 * Describes what the next sync is ready to process
	 *
	 * @param array $status The status with its processing predictions
	 *
	 * @return string The status message
	 */
	private function syncReadyMessage(array $status): string {
		if ($status['organizationsToProcess'] > 0) {
			$orgCount = $this->formatNumber(number: $status['organizationsToProcess']);
			$contactCount = $this->formatNumber(number: $status['contactPersonsToProcess']);
			// phpcs:ignore Generic.Files.LineLength.TooLong
			return "Ready to process {$orgCount} organizations and {$contactCount} contact persons";
		}

		return 'No organizations to process in the current time window';

	}//end syncReadyMessage()

	/**
	 * Describes the objects the next scheduled sync processes
	 *
	 * @param int $minutesBack Number of minutes to look back
	 *
	 * @return string The next scheduled sync description
	 */
	private function nextScheduledSyncFor(int $minutesBack): string {
		if ($minutesBack > 0) {
			return "Will process organizations modified in the last {$minutesBack} minutes (incremental sync)";
		}

		return 'Will process all organizations (full sync)';

	}//end nextScheduledSyncFor()

	/**
	 * Gets email configuration status for sync reporting
	 *
	 * @return array Email configuration status
	 */
	private function getEmailConfigurationStatus(): array {
		try {
			return $this->emailService->isEmailSystemConfigured();
		} catch (\Exception $e) {
			$this->logger->warning('OrganizationSyncService: Failed to check email configuration status', ['error' => $e->getMessage()]);
			return [
				'configured' => false, 'reason' => 'Error checking email configuration: ' . $e->getMessage(),
				'hasCredentials' => false, 'hasTemplates' => false,
			];
		}

	}//end getEmailConfigurationStatus()

	/**
	 * Format numbers for better readability
	 *
	 * @param int $number The number to format
	 *
	 * @return string Formatted number
	 */
	private function formatNumber(int $number): string {
		if ($number >= 1000) {
			return number_format(($number / 1000), 1) . 'k';
		}

		return (string)$number;
	}//end formatNumber()

	/**
	 * Records the last sync time, and the record of the run when one is given
	 *
	 * @param array<string, mixed>|null $result The run's record (SyncProgress::lastResult()), or null.
	 *
	 * @return void
	 * @spec   openspec/specs/organization-sync/spec.md
	 * @spec   openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-002-the-organisation-sync-shall-report-its-progress-and-keep-the-result-of-its-last-run
	 */
	public function recordSyncTime(?array $result = null): void {
		$this->config->setValueString('stackiq', 'last_sync_time', date('Y-m-d H:i:s'));
		if ($result !== null) {
			$this->recordSyncResult(result: $result);
		}

	}//end recordSyncTime()

	/**
	 * Keep the record of the last run in app config `last_sync_result`, next to `last_sync_time`.
	 *
	 * @param array<string, mixed> $result The run's record.
	 *
	 * @return void
	 * @spec   openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-002-the-organisation-sync-shall-report-its-progress-and-keep-the-result-of-its-last-run
	 */
	private function recordSyncResult(array $result): void {
		$this->config->setValueArray('stackiq', 'last_sync_result', $result);

	}//end recordSyncResult()

	/**
	 * Process a specific organization object (called from event listener)
	 *
	 * This method processes a single organization object, creating or updating
	 * the corresponding organization entity as needed.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $organizationObject The organization object to process
	 *
	 * @return array Processing results
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	#[Override]
	public function processSpecificOrganization($organizationObject): array {
		$startTime = microtime(true);
		$stats = [
			'organizationsProcessed' => 0,
			'entitiesCreated' => 0,
			'entitiesUpdated' => 0,
			'contactPersonsProcessed' => 0,
			'usersCreated' => 0,
			'errors' => [],
			'startTime' => date('Y-m-d H:i:s'),
		];

		try {
			$objectData = $organizationObject->getObject();
			$organizationUuid = $organizationObject->getUuid();

			$this->logOrganizationStarted(organizationObject: $organizationObject);

			// Process organization entity.
			$this->logger->info(
				'[FLOW] Step 1: Creating/updating organisation entity',
				[
					'organizationId' => $organizationUuid,
					'action' => 'ensure_organisation_entity',
				]
			);

			$organisationEntity = $this->ensureOrganisationEntity(organisationObject: $organizationObject, run: ['stats' => &$stats, 'sendEmails' => true]);

			if (empty($organisationEntity) === false) {
				$this->processEntityContacts(
					parts: ['object' => $organizationObject, 'entity' => $organisationEntity],
					stats: $stats
				);
			}//end if

			if (empty($organisationEntity) === true) {
				$this->logger->error(
					'❌ ORGANISATION ENTITY FAILED',
					['app' => 'stackiq', 'organizationUuid' => $organizationUuid, 'error' => 'Failed to create/update organisation entity']
				);
				$stats['errors'][] = 'Failed to create/update organisation entity';
			}

			$this->logOrganizationCompleted(run: ['organizationUuid' => $organizationUuid, 'startTime' => $startTime], stats: $stats);

			return $stats;
		} catch (\Exception $e) {
			$stats['errors'][] = $e->getMessage();
			$this->logOrganizationException(organizationObject: $organizationObject, exception: $e);

			return $stats;
		}//end try

	}//end processSpecificOrganization()

	/**
	 * Stamps the end time and duration on the stats and logs the completion.
	 *
	 * @param array $run   Keyed by organizationUuid (the organisation UUID) and startTime (the microtime at which
	 *                     processing started).
	 * @param array $stats The statistics array to finish.
	 *
	 * @return void
	 */
	private function logOrganizationCompleted(array $run, array &$stats): void {
		$organizationUuid = $run['organizationUuid'];
		$stats['endTime'] = date('Y-m-d H:i:s');
		$stats['duration'] = round((microtime(true) - $run['startTime']), 3);

		$this->logger->info(
			'🏁 ORGANIZATION PROCESSING COMPLETED',
			[
				'app' => 'stackiq',
				'organizationId' => $organizationUuid,
				'stats' => $stats,
				'processingTime' => (string) $stats['duration'] . 's',
			]
		);
	}//end logOrganizationCompleted()

	/**
	 * Logs the start of processing one organisation.
	 *
	 * @param object $organizationObject The organisation object.
	 *
	 * @return void
	 */
	private function logOrganizationStarted(object $organizationObject): void {
		$objectData       = $organizationObject->getObject();
		$organizationUuid = $organizationObject->getUuid();

		$this->logger->info(
			'🏢 ORGANIZATION PROCESSING STARTED',
			[
				'app' => 'stackiq', 'trigger' => 'ObjectCreatedEvent', 'organizationId' => $organizationUuid,
				'organizationName' => ($objectData['name'] ?? 'Unknown'),
				'organizationStatus' => ($objectData['status'] ?? 'Unknown'),
				'timestamp' => date('Y-m-d H:i:s'), 'microtime' => microtime(true),
			]
		);

	}//end logOrganizationStarted()

	/**
	 * Logs an exception raised while processing one organisation.
	 *
	 * @param object     $organizationObject The organisation object.
	 * @param \Exception $exception          The exception.
	 *
	 * @return void
	 */
	private function logOrganizationException(object $organizationObject, \Exception $exception): void {
		$this->logger->error(
			'💥 ORGANIZATION PROCESSING EXCEPTION',
			[
				'app' => 'stackiq',
				'organizationId' => $organizationObject->getUuid(),
				'exception' => $exception->getMessage(),
				'file' => $exception->getFile(),
				'line' => $exception->getLine(),
				'trace' => $exception->getTraceAsString(),
			]
		);

	}//end logOrganizationException()

	/**
	 * Processes the contact persons of an organisation whose entity was created or updated.
	 *
	 * @param array $parts Keyed by object, entity: The organisation object and its OpenRegister entity.
	 * @param array $stats The statistics array to update.
	 *
	 * @return void
	 */
	private function processEntityContacts(array $parts, array &$stats): void {
		$organizationUuid = $parts['object']->getUuid();

		$stats['organizationsProcessed']++;
		$this->logEntityReady(parts: $parts, stats: $stats);

		// Step 1.5: Process nested contact persons (from registration form data).
		$this->logger->info(
			'[FLOW] Step 1.5: Processing nested contactpersonen from organization data',
			['organizationId' => $organizationUuid, 'action' => 'process_nested_contactpersonen']
		);

		$this->processNestedContactPersons(parts: $parts, stats: $stats);

		// Step 2: Find and process related contactpersonen objects (separate objects, not nested).
		$this->logger->info(
			'[FLOW] Step 2: Finding related contactpersoon objects',
			['organizationId' => $organizationUuid, 'action' => 'process_related_contactpersonen']
		);

		$this->processRelatedContactPersons(organizationUuid: $organizationUuid, stats: $stats);
	}//end processEntityContacts()

	/**
	 * Logs that the OpenRegister entity of an organisation was created or updated.
	 *
	 * @param array $parts Keyed by object, entity: The organisation object and its OpenRegister entity.
	 * @param array $stats The statistics so far.
	 *
	 * @return void
	 */
	private function logEntityReady(array $parts, array $stats): void {
		$organisationEntity = $parts['entity'];
		$this->logger->info(
			'✅ ORGANISATION ENTITY CREATED/UPDATED',
			[
				'app' => 'stackiq', 'organizationUuid' => $parts['object']->getUuid(), 'entityId' => $organisationEntity->getId(),
				'entityActive' => $organisationEntity->getActive(),
				'entitiesCreated' => $stats['entitiesCreated'], 'entitiesUpdated' => $stats['entitiesUpdated'],
			]
		);
	}//end logEntityReady()

	/**
	 * Process nested contact persons within an organization object
	 *
	 * An inline contact person was never written as a contact person object, so it
	 * passed no contact person check; one that names an existing account outside the
	 * organisation is skipped.
	 *
	 * @param array $parts Keyed by object, entity: The organization object; The OpenRegister organisation of the
	 *                     organisatie.
	 * @param array $stats The statistics array to update.
	 *
	 * @return void
	 */
	private function processNestedContactPersons(array $parts, array &$stats): void {
		try {
			$objectData = $parts['object']->getObject();
			$organizationUuid = $parts['object']->getUuid();

			// Check if organization has nested contact persons.
			$contactPersons = ($objectData['contactpersonen'] ?? $objectData['contactPersons'] ?? []);

			if (empty($contactPersons) === true) {
				$this->logger->info('[FLOW] No nested contact persons found in organization', ['organizationId' => $organizationUuid]);
				return;
			}

			$this->logger->info(
				'👥 PROCESSING NESTED CONTACT PERSONS',
				[
					'app' => 'stackiq',
					'organizationId' => $organizationUuid,
					'contactCount' => count($contactPersons),
				]
			);

			$target = $this->contactPersonTarget(organizationUuid: $organizationUuid);
			if ($target === null) {
				return;
			}

			$this->processNestedEntries(
				run: ['organizationUuid' => $organizationUuid, 'target' => $target, 'entity' => $parts['entity'], 'contactPersons' => $contactPersons],
				stats: $stats
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'[FLOW] Failed to process nested contact persons',
				[
					'organizationId' => $parts['object']->getUuid(),
					'exception' => $e->getMessage(),
				]
			);
			$stats['errors'][] = 'Failed to process nested contact persons: ' . $e->getMessage();
		}//end try

	}//end processNestedContactPersons()

	/**
	 * Reads the register and schema contact persons are created in.
	 *
	 * @param string $organizationUuid The organisation being processed, for the log.
	 *
	 * @return array|null The `register` and `contactSchema`, or null when either is not configured.
	 */
	private function contactPersonTarget(string $organizationUuid): ?array {
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$register            = ($voorzieningenConfig['register'] ?? '');
		$contactSchema       = ($voorzieningenConfig['contactpersoon_schema'] ?? '');

		if (empty($register) === true || empty($contactSchema) === true) {
			$context = ['organizationId' => $organizationUuid, 'register' => $register, 'contactSchema' => $contactSchema];
			$this->logger->warning('[FLOW] Contact person processing skipped - configuration missing', $context);
			return null;
		}

		return ['register' => $register, 'contactSchema' => $contactSchema];
	}//end contactPersonTarget()

	/**
	 * Processes each nested contact person of an organisation.
	 *
	 * @param array $run   The `organizationUuid`, `target` (register and schema), `entity` and the nested `contactPersons`.
	 * @param array $stats The sync stats, updated in place.
	 *
	 * @return void
	 */
	private function processNestedEntries(array $run, array &$stats): void {
		foreach ($run['contactPersons'] as $index => $contactData) {
			$this->processNestedEntry(
				contactData: $contactData,
				run: [
					'index' => $index,
					'organizationUuid' => $run['organizationUuid'],
					'register' => $run['target']['register'],
					'contactSchema' => $run['target']['contactSchema'],
					'entity' => $run['entity'],
					'stats' => &$stats,
				]
			);
		}
	}//end processNestedEntries()

	/**
	 * Processes one nested contact person entry; a failure is logged and counted, not thrown.
	 *
	 * @param mixed $contactData The entry: contact data or the UUID of a contact person.
	 * @param array $run         Keyed by index (the entry's index, for logging), organizationUuid, register,
	 *                           contactSchema, entity, stats (by reference).
	 *
	 * @return void
	 */
	private function processNestedEntry(mixed $contactData, array $run): void {
		$index = $run['index'];
		try {
			$this->createNestedEntry(contactData: $contactData, run: $run);
		} catch (\Exception $e) {
			$this->logger->error(
				'[FLOW] Failed to process nested contact person',
				['organizationId' => $run['organizationUuid'], 'contactIndex' => $index, 'exception' => $e->getMessage()]
			);
			$run['stats']['errors'][] = "Contact person {$index}: " . $e->getMessage();
		}//end try
	}//end processNestedEntry()

	/**
	 * Creates or updates the contact person object of one nested entry, unless the entry is skipped.
	 *
	 * @param mixed $contactData The entry: contact data or the UUID of a contact person.
	 * @param array $run         Keyed by index (the entry's index, for logging), organizationUuid, register,
	 *                           contactSchema, entity, stats (by reference).
	 *
	 * @return void
	 */
	private function createNestedEntry(mixed $contactData, array $run): void {
		$contactData = $this->resolveNestedContact(contactData: $contactData, run: $run);
		if ($contactData === null) {
			return;
		}

		$email = ($contactData['email'] ?? $contactData['e-mailadres'] ?? 'unknown');
		$this->logger->info(
			'[FLOW] Processing nested contact person',
			['organizationId' => $run['organizationUuid'], 'contactIndex' => $run['index'], 'contactEmail' => $email]
		);

		// Create contact person object in OpenRegister if it doesn't exist.
		$create = ['organizationUuid' => $run['organizationUuid'], 'register' => $run['register'], 'contactSchema' => $run['contactSchema']];
		$create['stats'] = &$run['stats'];
		$this->createOrUpdateContactPersonObject(contactData: $contactData, run: $create);
	}//end createNestedEntry()

	/**
	 * Resolves one nested contact person entry to its data, or null when it must be skipped.
	 *
	 * A UUID string is fetched from OpenRegister; an inline entry that names an account outside
	 * the organisation is skipped.
	 *
	 * @param mixed $contactData The entry: contact data or the UUID of a contact person.
	 * @param array $run         Keyed by index (the entry's index, for logging), organizationUuid, register,
	 *                           contactSchema, entity.
	 *
	 * @return mixed The contact data, or null when the entry is skipped.
	 */
	private function resolveNestedContact(mixed $contactData, array $run): mixed {
		// Handle UUID references - if contactData is a string (UUID), fetch the actual object.
		if (is_string($contactData) === true) {
			return $this->fetchNestedContact(contactUuid: $contactData, run: $run);
		}

		if (is_array($contactData) === true
			&& $this->namesAccountOutside(contactData: $contactData, organisationEntity: $run['entity']) === true
		) {
			$this->logger->warning(
				'[FLOW] Nested contact person names an account outside the organisation, skipped',
				['organizationId' => $run['organizationUuid'], 'contactIndex' => $run['index']]
			);
			return null;
		}

		return $contactData;
	}//end resolveNestedContact()

	/**
	 * Fetches the data of a nested contact person given by its UUID, or null when it is not found.
	 *
	 * @param string $contactUuid The UUID of the contact person.
	 * @param array  $run         Keyed by index (the entry's index, for logging), organizationUuid, register,
	 *                            contactSchema.
	 *
	 * @return array|null The contact data with its id, or null when the contact person is not found.
	 */
	private function fetchNestedContact(string $contactUuid, array $run): ?array {
		$this->logger->info(
			'[FLOW] Contact person is a UUID reference, fetching object',
			['organizationId' => $run['organizationUuid'], 'contactIndex' => $run['index'], 'contactUuid' => $contactUuid]
		);

		$options = new ObjectFindOptions(register: $run['register'], schema: $run['contactSchema']);
		$contactObject = $this->objectService->find(id: $contactUuid, options: $options, _rbac: false, _multitenancy: false);
		if ($contactObject === null) {
			$this->logger->warning('[FLOW] Contact person not found by UUID', ['organizationId' => $run['organizationUuid'], 'contactUuid' => $contactUuid]);
			return null;
		}

		// Read it through the published contract. `find()` returns
		// an ObjectEntityInterface or null — never a bare array —
		// so the `is_array()` arm this replaces could not fire, and
		// the `instanceof Db\ObjectEntity` narrowing was reaching
		// past the contract at a concrete class this app must not
		// depend on (ADR-022/ADR-084).
		$contactData = $contactObject->getObject();

		// Add the UUID if not present.
		$contactData['id'] = ($contactData['id'] ?? $contactObject->getUuid());

		return $contactData;
	}//end fetchNestedContact()

	/**
	 * Whether this contact data names an existing account that is not a member of the organisation.
	 *
	 * @param array  $contactData        The inline contact person data.
	 * @param object $organisationEntity The OpenRegister organisation.
	 *
	 * @return bool
	 */
	private function namesAccountOutside(array $contactData, object $organisationEntity): bool {
		$userManager = $this->container->get('OCP\IUserManager');
		foreach (['email', 'e-mailadres', 'username'] as $key) {
			$uid = self::accountNamed(userManager: $userManager, name: ($contactData[$key] ?? ''));
			if ($uid !== null && self::isOutsider(organisationEntity: $organisationEntity, uid: $uid) === true) {
				return true;
			}
		}

		return false;
	}//end namesAccountOutside()

	/**
	 * The account a contact field names.
	 *
	 * @param object $userManager The Nextcloud user manager.
	 * @param mixed  $name        The field's value.
	 *
	 * @return string|null The account's uid, or null when the value is not a name or no account has it.
	 */
	private static function accountNamed(object $userManager, mixed $name): ?string {
		if (is_string($name) === false || trim($name) === '') {
			return null;
		}

		return $userManager->get(trim($name))?->getUID();
	}//end accountNamed()

	/**
	 * Whether an account is not a member of the organisation.
	 *
	 * @param object $organisationEntity The OpenRegister organisation.
	 * @param string $uid                The account's uid.
	 *
	 * @return bool True when the organisation cannot tell its members, or does not count the account among them.
	 */
	private static function isOutsider(object $organisationEntity, string $uid): bool {
		return method_exists($organisationEntity, 'hasUser') === false || $organisationEntity->hasUser($uid) !== true;
	}//end isOutsider()

	/**
	 * Process related contactpersoon objects that have this organization in their organisation property
	 *
	 * @param string $organizationUuid The organization UUID.
	 * @param array  $stats            The statistics array to update.
	 *
	 * @return void
	 */
	private function processRelatedContactPersons(string $organizationUuid, array &$stats): void {
		try {
			$this->processRelatedContactPersonsOf(organizationUuid: $organizationUuid, stats: $stats);
		} catch (\Exception $e) {
			$stats['errors'][] = $this->logRelatedContactPersonsFailure(organizationUuid: $organizationUuid, exception: $e);
		}//end try

	}//end processRelatedContactPersons()

	/**
	 * Find the related contactpersoon objects of an organisation and process each.
	 *
	 * @param string $organizationUuid The organization UUID.
	 * @param array  $stats            The statistics array to update.
	 *
	 * @return void
	 */
	private function processRelatedContactPersonsOf(string $organizationUuid, array &$stats): void {
		$run = $this->relatedContactPersonsRun(organizationUuid: $organizationUuid);
		if ($run === null) {
			return;
		}

		$relatedContacts = $this->findRelatedContacts(run: $run);
		if (empty($relatedContacts) === true) {
			return;
		}

		$this->logProcessingRelatedContactPersons(run: $run, relatedContacts: $relatedContacts);
		$run['stats'] = &$stats;
		foreach ($relatedContacts as $contactObject) {
			$this->processRelatedContact(contactObject: $contactObject, run: $run);
		}
	}//end processRelatedContactPersonsOf()

	/**
	 * The related contact run of an organisation: its uuid and the configured register and contact schema.
	 *
	 * @param string $organizationUuid The organization UUID.
	 *
	 * @return array|null The run, or null when the register or contact schema is not configured.
	 */
	private function relatedContactPersonsRun(string $organizationUuid): ?array {
		$this->logFindingRelatedContactPersons(organizationUuid: $organizationUuid);

		// Get configuration.
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$run = [
			'organizationUuid' => $organizationUuid,
			'register' => ($voorzieningenConfig['register'] ?? ''),
			'contactSchema' => ($voorzieningenConfig['contactpersoon_schema'] ?? ''),
		];
		if (empty($run['register']) === true || empty($run['contactSchema']) === true) {
			$this->logRelatedContactPersonsUnconfigured(run: $run);
			return null;
		}

		return $run;
	}//end relatedContactPersonsRun()

	/**
	 * Log that the related contact persons of an organisation are looked up.
	 *
	 * @param string $organizationUuid The organization UUID.
	 *
	 * @return void
	 */
	private function logFindingRelatedContactPersons(string $organizationUuid): void {
		$this->logger->debug('Finding related contact persons', ['app' => 'stackiq', 'organizationId' => $organizationUuid]);
	}//end logFindingRelatedContactPersons()

	/**
	 * Log that related contact processing is skipped for a missing configuration.
	 *
	 * @param array $run The related contact run.
	 *
	 * @return void
	 */
	private function logRelatedContactPersonsUnconfigured(array $run): void {
		$this->logger->warning(
			'[FLOW] Related contact processing skipped - configuration missing',
			[
				'organizationId' => $run['organizationUuid'],
				'register' => $run['register'],
				'contactSchema' => $run['contactSchema'],
			]
		);
	}//end logRelatedContactPersonsUnconfigured()

	/**
	 * Log the related contact persons about to be processed.
	 *
	 * @param array $run             The related contact run.
	 * @param array $relatedContacts The related contactpersoon objects.
	 *
	 * @return void
	 */
	private function logProcessingRelatedContactPersons(array $run, array $relatedContacts): void {
		$this->logger->info(
			'👥 PROCESSING RELATED CONTACT PERSONS',
			[
				'app' => 'stackiq',
				'organizationId' => $run['organizationUuid'],
				'contactCount' => count($relatedContacts),
			]
		);
	}//end logProcessingRelatedContactPersons()

	/**
	 * Log that processing the related contact persons failed.
	 *
	 * @param string     $organizationUuid The organization UUID.
	 * @param \Exception $exception        What failed.
	 *
	 * @return string The error recorded in the statistics
	 */
	private function logRelatedContactPersonsFailure(string $organizationUuid, \Exception $exception): string {
		$this->logger->error(
			'[FLOW] Failed to process related contact persons',
			[
				'organizationId' => $organizationUuid,
				'exception' => $exception->getMessage(),
				'file' => $exception->getFile(),
				'line' => $exception->getLine(),
			]
		);
		return 'Failed to process related contact persons: ' . $exception->getMessage();
	}//end logRelatedContactPersonsFailure()

	/**
	 * Find the contactpersoon objects of an organisation: by their organization field, then by
	 * their organisation field, then from the organisation's own contactpersonen array.
	 *
	 * @param array $run The sync run: `organizationUuid`, `register` and `contactSchema`.
	 *
	 * @return array The related contact objects, empty when none are found
	 */
	private function findRelatedContacts(array $run): array {
		$organizationUuid = $run['organizationUuid'];

		// Search for contactpersoon objects with this organization reference.
		// Try both 'organization' and 'organisation' field names.
		$query = [
			'@self' => [
				'register' => (int)$run['register'],
				'schema' => (int)$run['contactSchema'],
			],
			'organization' => $organizationUuid,
			'_limit' => 500,
		];

		$this->logger->info(
			'[FLOW] Searching for related contact persons with organisatie field',
			[
				'organizationId' => $organizationUuid,
				'register' => $run['register'],
				'contactSchema' => $run['contactSchema'],
				'query' => $query,
			]
		);

		$relatedContacts = $this->objectService->searchObjects($query);

		// If not found, try with 'organisation' field.
		if (empty($relatedContacts) === true) {
			$query['organisation'] = $organizationUuid;
			unset($query['organization']);

			$this->logger->info('[FLOW] Retrying search with organisation field', ['organizationId' => $organizationUuid, 'query' => $query]);

			$relatedContacts = $this->objectService->searchObjects($query);
		}

		if (empty($relatedContacts) === false) {
			return $relatedContacts;
		}

		// Fallback: fetch contacts by UUID from the org's contactpersonen array.
		// This handles the case where contacts were linked via inversedBy (org → contact).
		// but the contact's own organisatie field was never set.
		$this->logger->info(
			'[FLOW] No contacts found by organisatie field, checking org contactpersonen array',
			['organizationId' => $organizationUuid]
		);

		$relatedContacts = $this->contactsFromOrganisationList(run: $run);
		if (empty($relatedContacts) === true) {
			$this->logger->info(
				'[FLOW] No related contact persons found (including contactpersonen fallback)',
				['organizationId' => $organizationUuid]
			);
		}

		return $relatedContacts;
	}//end findRelatedContacts()

	/**
	 * The contact objects listed in the organisation's raw contactpersonen array.
	 *
	 * @param array $run The sync run: `organizationUuid`, `register` and `contactSchema`.
	 *
	 * @return array The contact objects that could be fetched
	 */
	private function contactsFromOrganisationList(array $run): array {
		$organizationUuid = $run['organizationUuid'];
		$contacts = [];

		// Re-fetch the org object without _extend to get raw UUIDs.
		try {
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$rawOrgObject = $this->objectService->find(
				id: $organizationUuid,
				options: new ObjectFindOptions(
					register: $voorzieningenConfig['register'] ?? '',
					schema: $voorzieningenConfig['organisatie_schema'] ?? ''
				),
				_rbac: false,
				_multitenancy: false
			);

			$rawOrgData = [];
			if ($rawOrgObject !== null) {
				$rawOrgData = $rawOrgObject->getObject();
			}

			$contactUuids = ($rawOrgData['contactpersonen'] ?? []);

			$this->logger->info(
				'[FLOW] Raw org contactpersonen array',
				[
					'organizationId' => $organizationUuid,
					'contactpersonen' => $contactUuids,
					'count' => count($contactUuids),
				]
			);

			foreach ($contactUuids as $contactUuid) {
				if (is_string($contactUuid) === false || empty($contactUuid) === true) {
					continue;
				}

				$contactObj = $this->fetchListedContact(contactUuid: $contactUuid, run: $run);
				if ($contactObj !== null) {
					$contacts[] = $contactObj;
				}
			}
		} catch (\Exception $orgEx) {
			$this->logger->warning(
				'[FLOW] Could not re-fetch org for contactpersonen fallback',
				[
					'organizationId' => $organizationUuid,
					'exception' => $orgEx->getMessage(),
				]
			);
		}//end try

		return $contacts;
	}//end contactsFromOrganisationList()

	/**
	 * Fetch one contact listed in an organisation's contactpersonen array.
	 *
	 * @param string $contactUuid The contact uuid.
	 * @param array  $run         The sync run: `organizationUuid`, `register` and `contactSchema`.
	 *
	 * @return object|null The contact object, or null when it cannot be fetched
	 */
	private function fetchListedContact(string $contactUuid, array $run): ?object {
		try {
			return $this->objectService->find(
				id: $contactUuid,
				options: new ObjectFindOptions(register: $run['register'], schema: $run['contactSchema']),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Exception $fetchEx) {
			$this->logger->warning(
				'[FLOW] Could not fetch contact from contactpersonen array',
				[
					'organizationId' => $run['organizationUuid'],
					'contactUuid' => $contactUuid,
					'exception' => $fetchEx->getMessage(),
				]
			);
			return null;
		}//end try
	}//end fetchListedContact()

	/**
	 * Process one related contact: complete it, give it its organisation, then sync it.
	 *
	 * @param object $contactObject The contact object.
	 * @param array  $run           The sync run: `organizationUuid`, `register`, `contactSchema` and,
	 *                              held by reference, `stats`.
	 *
	 * @return void
	 */
	private function processRelatedContact(object $contactObject, array $run): void {
		$organizationUuid = $run['organizationUuid'];
		try {
			$contactUuid = $contactObject->getUuid();
			$contactObject = $this->completeRelatedContact(contactObject: $contactObject, run: $run);
			$contactData = $contactObject->getObject();
			$email = ($contactData['email'] ?? $contactData['e-mailadres'] ?? '');

			$this->ensureContactOrganization(contactObject: $contactObject, link: ['organizationUuid' => $organizationUuid, 'contactUuid' => $contactUuid]);

			if ($email === false || $email === '') {
				$email = 'unknown';
			}

			$this->logger->info(
				'[FLOW] Processing related contact person',
				[
					'organizationId' => $organizationUuid,
					'contactId' => $contactUuid,
					'contactEmail' => $email,
				]
			);

			// Process the contact person through processSpecificContactPerson.
			$contactStats = $this->processSpecificContactPerson(contactObject: $contactObject);

			$this->mergeContactStats(stats: $run['stats'], contactStats: $contactStats);
		} catch (\Exception $e) {
			$this->logger->error(
				'[FLOW] Failed to process related contact person',
				[
					'organizationId' => $organizationUuid,
					'contactId' => $contactObject->getUuid(),
					'exception' => $e->getMessage(),
				]
			);
			$run['stats']['errors'][] = "Related contact {$contactObject->getUuid()}: " . $e->getMessage();
		}//end try
	}//end processRelatedContact()

	/**
	 * Sets the organisation on a related contact that lacks it, and saves the contact.
	 *
	 * The field can be missing when contacts were linked via inversedBy from the
	 * organisation side.
	 *
	 * @param object                                               $contactObject The related contact.
	 * @param array{organizationUuid: string, contactUuid: string} $link          The organisation's uuid, and the contact's uuid
	 *                                                                            before it was completed (for the log).
	 *
	 * @return void
	 */
	private function ensureContactOrganization(object $contactObject, array $link): void {
		$contactData = $contactObject->getObject();
		if (empty($contactData['organization']) === false) {
			return;
		}

		$contactData['organization'] = $link['organizationUuid'];
		$contactObject->setObject($contactData);
		// Published contract instead of OpenRegister's Db layer; see
		// ContactpersonenController for the reasoning.
		$target  = new ObjectFindTarget(register: $contactObject->getRegister(), schema: $contactObject->getSchema());
		$options = new ObjectSaveOptions(target: $target, uuid: $contactObject->getUuid(), policy: new SavePolicy(silent: true, validation: false));
		$this->objectService->saveObject(object: $contactData, options: $options);
		$context = ['contactId' => $link['contactUuid'], 'organizationUuid' => $link['organizationUuid']];
		$this->logger->info('[FLOW] Set missing organisatie field on related contact', $context);
	}//end ensureContactOrganization()

	/**
	 * Adds one contact person's results to the run's stats.
	 *
	 * @param array $stats        The run's stats, updated in place.
	 * @param array $contactStats The contact person's stats.
	 *
	 * @return void
	 */
	private function mergeContactStats(array &$stats, array $contactStats): void {
		$stats['contactPersonsProcessed'] += ($contactStats['contactPersonsProcessed'] ?? 0);
		$stats['usersCreated'] += ($contactStats['usersCreated'] ?? 0);
		$stats['usersUpdated'] += ($contactStats['usersUpdated'] ?? 0);
		if (empty($contactStats['errors']) === false) {
			$stats['errors'] = array_merge($stats['errors'], $contactStats['errors']);
		}
	}//end mergeContactStats()

	/**
	 * A related contact with its full data: one without an email is fetched again by uuid.
	 *
	 * @param object $contactObject The contact object as found.
	 * @param array  $run           The sync run: `organizationUuid`, `register` and `contactSchema`.
	 *
	 * @return object The re-fetched contact, or the one given when it is complete or cannot be fetched
	 */
	private function completeRelatedContact(object $contactObject, array $run): object {
		$contactUuid = $contactObject->getUuid();
		$contactData = $contactObject->getObject();

		// Check if contact data is complete (has email).
		$email = ($contactData['email'] ?? $contactData['e-mailadres'] ?? '');
		if (empty($email) === false || empty($contactUuid) === true) {
			return $contactObject;
		}

		// Re-fetch the full contact object if email is missing.
		$this->logger->info(
			'[FLOW] Contact data incomplete, re-fetching full object',
			[
				'organizationId' => $run['organizationUuid'],
				'contactId' => $contactUuid,
			]
		);

		try {
			$fullContactObject = $this->objectService->find(
				id: $contactUuid,
				options: new ObjectFindOptions(register: $run['register'], schema: $run['contactSchema']),
				_rbac: false,
				_multitenancy: false
			);
			if ($fullContactObject !== null) {
				return $fullContactObject;
			}
		} catch (\Exception $e) {
			$this->logger->warning(
				'[FLOW] Failed to re-fetch contact object',
				[
					'organizationId' => $run['organizationUuid'],
					'contactId' => $contactUuid,
					'exception' => $e->getMessage(),
				]
			);
		}//end try

		return $contactObject;
	}//end completeRelatedContact()

	/**
	 * Create or update a contact person object and its user account.
	 *
	 * @param array $contactData The contact person data.
	 * @param array $run         The sync run: `organizationUuid`, `register`, `contactSchema` and, held by
	 *                           reference so every step updates the caller's counters, `stats`.
	 *
	 * @return void
	 */
	private function createOrUpdateContactPersonObject(array $contactData, array $run): void {
		try {
			$email = ($contactData['email'] ?? $contactData['e-mailadres'] ?? '');
			if (empty($email) === true) {
				$this->logger->warning(
					'[FLOW] Contact person has no email, skipping',
					[
						'organizationId' => $run['organizationUuid'],
						'contactData' => array_keys($contactData),
					]
				);
				return;
			}

			$run['email'] = $email;

			// Check if contact already exists (has id from cascading or previous creation).
			$existingContactId = ($contactData['id'] ?? $contactData['uuid'] ?? null);
			$contactObject     = $this->findExistingContactPerson(contactId: $existingContactId, run: $run);
			if ($contactObject === null) {
				$contactObject = $this->createContactPersonObject(contactData: $contactData, run: $run);
			}

			$run['contact']     = $contactObject;
			$run['wasExisting'] = empty($existingContactId) === false;
			$this->completeContactPerson(run: $run);
		} catch (\Exception $e) {
			$this->logger->error(
				'[FLOW] Failed to create/update contact person object',
				[
					'organizationId' => $run['organizationUuid'],
					'email' => ($contactData['email'] ?? $contactData['e-mailadres'] ?? 'unknown'),
					'exception' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);
			$run['stats']['errors'][] = 'Contact person creation failed: ' . $e->getMessage();
		}//end try

	}//end createOrUpdateContactPersonObject()

	/**
	 * Fetch the contact person a contact id points at, if there is one.
	 *
	 * @param mixed $contactId The id or uuid from the contact data, or null.
	 * @param array $run       The sync run (see createOrUpdateContactPersonObject()).
	 *
	 * @return object|null The contact object, or null when there is no id or the fetch fails.
	 */
	private function findExistingContactPerson(mixed $contactId, array $run): ?object {
		if (empty($contactId) === true) {
			return null;
		}

		// Contact already exists - fetch it instead of trying to re-create.
		$this->logger->info(
			'📧 FETCHING EXISTING CONTACT PERSON',
			[
				'app' => 'stackiq',
				'organizationId' => $run['organizationUuid'],
				'contactId' => $contactId,
				'email' => $run['email'],
			]
		);

		try {
			return $this->objectService->find(
				id: $contactId,
				options: new ObjectFindOptions(register: $run['register'], schema: $run['contactSchema']),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Exception $e) {
			$this->logger->warning(
				'[FLOW] Could not fetch existing contact, will create new',
				[
					'organizationId' => $run['organizationUuid'],
					'contactId' => $contactId,
					'exception' => $e->getMessage(),
				]
			);
		}

		return null;

	}//end findExistingContactPerson()

	/**
	 * Create a contact person object, keeping its link to the organisation.
	 *
	 * The organisation field is left out of the create (the schema expects an
	 * object, the field stores a uuid) and written back afterwards; the
	 * organisation link itself is handled by inversedBy.
	 *
	 * @param array $contactData The contact person data.
	 * @param array $run         The sync run (see createOrUpdateContactPersonObject()).
	 *
	 * @return object The created contact object.
	 */
	private function createContactPersonObject(array $contactData, array $run): object {
		$this->logger->info(
			'📧 CREATING NEW CONTACT PERSON OBJECT',
			[
				'app' => 'stackiq',
				'organizationId' => $run['organizationUuid'],
				'email' => $run['email'],
				'name' => ($contactData['voornaam'] ?? '') . ' ' . ($contactData['achternaam'] ?? ''),
			]
		);

		$savedOrganisation = $contactData['organization'] ?? null;
		unset($contactData['organization']);
		unset($contactData['id']);
		unset($contactData['uuid']);

		$contactObject = $this->objectService->saveObject(
			object: $contactData,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $run['register'], schema: $run['contactSchema'])),
			_rbac: false,
			_multitenancy: false
		);

		if ($savedOrganisation !== null) {
			$restoredData = $contactObject->getObject();
			$restoredData['organization'] = $savedOrganisation;
			$this->persistContactObject(
				contactObject: $contactObject,
				object: array_merge(
					$restoredData,
					['@self' => ['organisation' => $contactObject->getOrganisation()]]
				)
			);
		}

		return $contactObject;

	}//end createContactPersonObject()

	/**
	 * Count a ready contact person, make sure it names its organisation and
	 * give it a user account when it has none.
	 *
	 * @param array $run The sync run (see createOrUpdateContactPersonObject()) with the `contact` object and `wasExisting`.
	 *
	 * @return void
	 */
	private function completeContactPerson(array $run): void {
		$contactObject = $run['contact'];
		$run['stats']['contactPersonsProcessed']++;

		$run['contactData'] = $this->ensureContactOrganisation(run: $run);

		$this->logger->info(
			'✅ CONTACT PERSON OBJECT READY',
			[
				'app' => 'stackiq',
				'organizationId' => $run['organizationUuid'],
				'contactId' => $contactObject->getUuid(),
				'email' => $run['email'],
				'wasExisting' => $run['wasExisting'],
			]
		);

		// Create user account if username is missing AND organization is active.
		if (empty($run['contactData']['username']) === true) {
			$this->provisionContactUser(run: $run);
		}

	}//end completeContactPerson()

	/**
	 * Set the organisation field on a contact person that lacks it.
	 *
	 * @param array $run The sync run with the `contact` object.
	 *
	 * @return array The contact object data, with the organisation set when it was missing.
	 */
	private function ensureContactOrganisation(array $run): array {
		$contactObject     = $run['contact'];
		$contactObjectData = $contactObject->getObject();
		if (empty($contactObjectData['organization']) === true && empty($run['organizationUuid']) === false) {
			$contactObjectData['organization'] = $run['organizationUuid'];
			$this->persistContactObject(
				contactObject: $contactObject,
				object: array_merge(
					$contactObjectData,
					['@self' => ['organisation' => $run['organizationUuid']]]
				)
			);
			$this->logger->info(
				'[FLOW] Set missing organisatie field on contact person',
				[
					'contactId' => $contactObject->getUuid(),
					'organizationUuid' => $run['organizationUuid'],
				]
			);
		}

		return $contactObjectData;

	}//end ensureContactOrganisation()

	/**
	 * Create a user account for a contact person when its organisation is active.
	 *
	 * @param array $run The sync run with the `contact` object and its `contactData`.
	 *
	 * @return void
	 */
	private function provisionContactUser(array $run): void {
		$contactObject      = $run['contact'];
		$organisationEntity = $this->findOrganisationEntityForContact(contactObject: $contactObject, organizationUuid: $run['organizationUuid']);

		try {
			if ($this->organisationIsActive(organisationEntity: $organisationEntity) === true) {
				$this->createUserForContact(run: $run);
			}

			if ($this->organisationIsActive(organisationEntity: $organisationEntity) === false) {
				$this->logSkippedUserCreation(organisationEntity: $organisationEntity, run: $run);
			}
		} catch (\Exception $e) {
			// Organization not found in entity table = not active.
			$this->logger->info(
				'Skipping user creation - organization not found in entity table (not active)',
				[
					'contactId' => $contactObject->getUuid(),
					'organizationId' => $run['organizationUuid'],
					'reason' => 'Organization not found in entity table',
					'email' => $run['email'],
				]
			);
		}//end try

	}//end provisionContactUser()

	/**
	 * Whether a contact person's organisation entity exists and is active.
	 *
	 * @param mixed $organisationEntity The organisation entity, or null when there is none.
	 *
	 * @return bool
	 */
	private function organisationIsActive(mixed $organisationEntity): bool {
		return $organisationEntity !== null && $organisationEntity->getActive() === true;
	}//end organisationIsActive()

	/**
	 * The organisation entity of a contact person's organisation, created from
	 * the organisation object when the entity is missing.
	 *
	 * @param object $contactObject    The contact object.
	 * @param string $organizationUuid The organisation uuid.
	 *
	 * @return mixed The organisation entity, or null when it is missing and cannot be created.
	 */
	private function findOrganisationEntityForContact(object $contactObject, string $organizationUuid): mixed {
		try {
			return $this->organisationMapper->findByUuid($organizationUuid);
		} catch (\OCP\AppFramework\Db\DoesNotExistException $e) {
			$this->logger->info(
				'Organisation entity missing for ' . $organizationUuid . ', creating backup entity',
				[
					'app' => 'stackiq',
					'contactId' => $contactObject->getUuid(),
				]
			);
		}

		return $this->createBackupOrganisationEntity(organizationUuid: $organizationUuid);

	}//end findOrganisationEntityForContact()

	/**
	 * Create the organisation entity for an organisation object that has none,
	 * so user creation can proceed.
	 *
	 * @param string $organizationUuid The organisation uuid.
	 *
	 * @return object|null The organisation entity, or null when the object is missing or creation fails.
	 */
	private function createBackupOrganisationEntity(string $organizationUuid): ?object {
		try {
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$orgObject = $this->objectService->find(
				id: $organizationUuid,
				options: new ObjectFindOptions(
					register: $voorzieningenConfig['register'] ?? '',
					schema: $voorzieningenConfig['organisatie_schema'] ?? ''
				)
			);
			if (empty($orgObject) === false) {
				$backupStats = [
					'entitiesCreated' => 0,
					'entitiesUpdated' => 0,
				];
				return $this->ensureOrganisationEntity(organisationObject: $orgObject, run: ['stats' => &$backupStats, 'sendEmails' => true]);
			}
		} catch (\Exception $backupEx) {
			$this->logger->error(
				'Backup org entity creation failed',
				[
					'app' => 'stackiq',
					'organizationId' => $organizationUuid,
					'error' => $backupEx->getMessage(),
				]
			);
		}//end try

		return null;

	}//end createBackupOrganisationEntity()

	/**
	 * Create the user account of a contact person and link it to the contact
	 * and the organisation.
	 *
	 * @param array $run The sync run with the `contact` object and its `contactData`.
	 *
	 * @return void
	 */
	private function createUserForContact(array $run): void {
		$contactObject = $run['contact'];

		// Determine if this is the first contact for the organization.
		$isFirstContact = $this->contactpersonHandler->isFirstContactForOrganization($contactObject, $run['contactData']);

		$this->logger->info(
			'Creating user account for contact person (org is active)',
			[
				'app' => 'stackiq',
				'contactId' => $contactObject->getUuid(),
				'organizationId' => $run['organizationUuid'],
				'email' => $run['email'],
				'isFirstContact' => $isFirstContact,
			]
		);

		$user = $this->contactpersonHandler->createUserAccount($contactObject, $isFirstContact);
		if (empty($user) === false) {
			$run['stats']['usersCreated']++;
			$this->linkCreatedUser(user: $user, run: $run);
		}

		if (empty($user) === true) {
			$this->logger->error(
				'User account creation failed',
				[
					'app' => 'stackiq',
					'contactId' => $contactObject->getUuid(),
					'email' => $run['email'],
				]
			);
			$run['stats']['errors'][] = "Failed to create user account for {$run['email']}";
		}

	}//end createUserForContact()

	/**
	 * Store a new user's uid on its contact person, add the user to the
	 * organisation and make the user the contact's owner.
	 *
	 * @param object $user The created user.
	 * @param array  $run  The sync run with the `contact` object.
	 *
	 * @return void
	 */
	private function linkCreatedUser(object $user, array $run): void {
		$contactObject = $run['contact'];

		// Read the contact again: createUserAccount() changes the entity in
		// place, and the data read before it would overwrite those changes.
		$contactObjectData = $contactObject->getObject();
		$contactObjectData['username'] = $user->getUID();
		$this->saveContactUsername(contactObject: $contactObject, contactObjectData: $contactObjectData);

		$this->contactpersonHandler->addUserToOrganizationEntity(
			$contactObject,
			$user->getUID(),
			$run['organizationUuid']
		);

		$this->updateContactPersonObjectOwner(
			contactObject: $contactObject,
			owner: [
				'userUID' => $user->getUID(),
				'register' => $run['register'],
				'contactSchema' => $run['contactSchema'],
				'organizationUuidOverride' => $run['organizationUuid'],
			]
		);

		$this->logger->info('User account created', ['app' => 'stackiq', 'contactId' => $contactObject->getUuid(), 'username' => $user->getUID()]);

	}//end linkCreatedUser()

	/**
	 * Save a contact person with its new username, without validation or
	 * events, so the organisation field (a uuid where the schema expects an
	 * object) is kept and no update cascade re-enters the sync.
	 *
	 * @param object $contactObject     The contact object.
	 * @param array  $contactObjectData The contact data with `username` set.
	 *
	 * @return void
	 */
	private function saveContactUsername(object $contactObject, array $contactObjectData): void {
		$this->logger->debug(
			'Saving contact with username via direct mapper update',
			[
				'app' => 'stackiq',
				'contactId' => $contactObject->getUuid(),
				'username' => $contactObjectData['username'],
				'hasOrganisatie' => isset($contactObjectData['organization']) === true,
			]
		);

		try {
			$this->persistContactObject(
				contactObject: $contactObject,
				object: array_merge(
					$contactObjectData,
					['@self' => ['organisation' => $contactObject->getOrganisation()]]
				)
			);
			$this->logger->info(
				'Contact saved with username',
				[
					'app' => 'stackiq',
					'contactId' => $contactObject->getUuid(),
					'username' => $contactObjectData['username'],
				]
			);
		} catch (\Exception $saveEx) {
			$this->logger->warning(
				'Failed to save username to contact object (user was created)',
				[
					'app' => 'stackiq',
					'contactId' => $contactObject->getUuid(),
					'username' => $contactObjectData['username'],
					'error' => $saveEx->getMessage(),
				]
			);
		}//end try

	}//end saveContactUsername()

	/**
	 * Log why no user account was created for a contact person.
	 *
	 * @param mixed $organisationEntity The organisation entity, or null when there is none.
	 * @param array $run                The sync run with the `contact` object.
	 *
	 * @return void
	 */
	private function logSkippedUserCreation(mixed $organisationEntity, array $run): void {
		$this->logger->info(
			'Skipping user creation - organization not active or not found in entity table',
			[
				'contactId' => $run['contact']->getUuid(), 'organizationId' => $run['organizationUuid'],
				'organizationFound' => $organisationEntity !== null,
				'organizationActive' => $this->organisationActiveValue(organisationEntity: $organisationEntity),
				'email' => $run['email'],
			]
		);

	}//end logSkippedUserCreation()

	/**
	 * Save a contact person object as it is, without validation and without events.
	 *
	 * @param object $contactObject The contact object, for its register, schema and uuid.
	 * @param array  $object        The object data to save.
	 *
	 * @return void
	 */
	private function persistContactObject(object $contactObject, array $object): void {
		// Published contract instead of OpenRegister's Db layer: the payload is
		// passed explicitly, as `setObject()` is not on ObjectEntityInterface (ADR-084).
		$this->objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
						register: $contactObject->getRegister(),
						schema: $contactObject->getSchema()
					),
				uuid: $contactObject->getUuid(),
				policy: new SavePolicy(silent: true, validation: false)
			)
		);

	}//end persistContactObject()

	/**
	 * Store the new username on the contact person object (RBAC bypass).
	 *
	 * The user already exists, so a failing save (event listeners may fail) is only logged.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $save          Keyed by payload (the contact person's data, with the username set and the
	 *                              organisation left out), user (the created user), register and schema (of the
	 *                              contact persons).
	 *
	 * @return void
	 */
	private function saveUsernameToContact(object $contactObject, array $save): void {
		$target  = new ObjectFindTarget(register: $save['register'], schema: $save['schema']);
		$options = new ObjectSaveOptions(target: $target, uuid: $contactObject->getUuid());
		try {
			// The PAYLOAD is sent: saveObject() is PUT-semantic, so it carries every unchanged field (ADR-084).
			$this->objectService->saveObject(object: $save['payload'], options: $options, _rbac: false, _multitenancy: false);
		} catch (\Exception $saveEx) {
			$this->logger->warning(
				'[EVENT] Failed to save username to contact object (user was created)',
				['contactId' => $contactObject->getUuid(), 'username' => $save['user']->getUID(), 'error' => $saveEx->getMessage()]
			);
		}

	}//end saveUsernameToContact()

	/**
	 * Process a specific contact person object (called from event listener)
	 *
	 * This method processes a single contact person object, creating user accounts
	 * and updating the contact person object as needed.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $contactObject The contact person object to process
	 *
	 * @return array Processing results
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	public function processSpecificContactPerson($contactObject): array {
		$stats = [
			'contactPersonsProcessed' => 0,
			'usersCreated' => 0,
			'usersUpdated' => 0,
			'errors' => [],
			'startTime' => date('Y-m-d H:i:s'),
		];

		try {
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$register = ($voorzieningenConfig['register'] ?? '');
			$contactSchema = ($voorzieningenConfig['contactpersoon_schema'] ?? '');

			$this->logger->info(
				'[EVENT] OrganizationSyncService: Processing specific contact person',
				[
					'contactId' => $contactObject->getUuid(),
					'trigger' => 'event_listener',
				]
			);

			/*
			 * @var array<string, mixed> $contactEntityObject
			 */

			$contactEntityObject = $contactObject->getObject();

			// Skip if no organization reference.
			$organizationUuid = $contactEntityObject['organization'] ?? null;
			if (empty($organizationUuid) === true) {
				$this->logger->warning(
					'[EVENT] OrganizationSyncService: Contact person has no organization reference',
					[
						'contactId' => $contactObject->getUuid(),
					]
				);
				return $stats;
			}

			// Create user account if username is missing AND organization is active.
			if (empty($contactEntityObject['username']) === true) {
				$this->createAccountWhenActive(
					contactObject: $contactObject,
					context: ['payload' => $contactEntityObject, 'register' => $register, 'schema' => $contactSchema]
						+ ['organizationUuid' => $organizationUuid, 'stats' => &$stats]
				);
			}

			$stats['contactPersonsProcessed']++;
			$this->logContactCompleted(contactObject: $contactObject, stats: $stats);

			return $stats;
		} catch (\Exception $e) {
			$stats['errors'][] = $e->getMessage();
			$this->logger->error(
				'[EVENT] OrganizationSyncService: Failed to process specific contact person',
				[
					'contactId' => $contactObject->getUuid(),
					'exception' => $e->getMessage(),
				]
			);

			return $stats;
		}//end try

	}//end processSpecificContactPerson()

	/**
	 * Creates the user account of a contact person when its organisation is active, else logs why not.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $context       Keyed by payload (the contact person data), register, schema, organizationUuid,
	 *                              stats (by reference).
	 *
	 * @return void
	 */
	private function createAccountWhenActive(object $contactObject, array $context): void {
		$organizationUuid   = $context['organizationUuid'];
		$organisationEntity = $this->findOrganisationEntityForContact(contactObject: $contactObject, organizationUuid: $organizationUuid);

		try {
			if ($this->organisationIsActive(organisationEntity: $organisationEntity) === true) {
				$this->createAccountForActiveContact(contactObject: $contactObject, context: $context);
			}

			if ($this->organisationIsActive(organisationEntity: $organisationEntity) === false) {
				$this->logUserCreationSkipped(contactObject: $contactObject, skipped: ['entity' => $organisationEntity, 'payload' => $context['payload']]);
			}
		} catch (\Exception $e) {
			$this->logUserCreationFailed(contactObject: $contactObject, failure: ['organizationUuid' => $organizationUuid, 'error' => $e]);
		}
	}//end createAccountWhenActive()

	/**
	 * Logs that creating the user account of a contact person failed.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $failure       Keyed by organizationUuid (the contact person's organisation) and error (the
	 *                              exception).
	 *
	 * @return void
	 */
	private function logUserCreationFailed(object $contactObject, array $failure): void {
		$this->logger->error(
			'[EVENT] User creation failed for contact',
			[
				'contactId' => $contactObject->getUuid(),
				'organizationId' => $failure['organizationUuid'],
				'error' => $failure['error']->getMessage(),
			]
		);
	}//end logUserCreationFailed()

	/**
	 * Stamps the end time and duration on the stats of a contact person run and logs the completion.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $stats         The statistics array to finish.
	 *
	 * @return void
	 */
	private function logContactCompleted(object $contactObject, array &$stats): void {
		$stats['endTime'] = date('Y-m-d H:i:s');
		$endTs = (new \DateTime($stats['endTime']))->getTimestamp();
		$startTs = (new \DateTime($stats['startTime']))->getTimestamp();
		$stats['duration'] = ($endTs - $startTs);

		$this->logger->info(
			'[EVENT] OrganizationSyncService: Specific contact person processing completed',
			[
				'contactId' => $contactObject->getUuid(),
				'stats' => $stats,
			]
		);
	}//end logContactCompleted()

	/**
	 * Creates the user account of a contact person of an active organisation and links it.
	 *
	 * The account is saved on the contact, added to the organisation entity and made its owner.
	 * A null user (no email) is logged and skipped.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $context       Keyed by payload (the contact person data), register, schema, organizationUuid,
	 *                              stats (by reference).
	 *
	 * @return void
	 */
	private function createAccountForActiveContact(object $contactObject, array $context): void {
		$payload        = $context['payload'];
		$isFirstContact = $this->announceAccountCreation(contactObject: $contactObject, context: $context);

		$user = $this->contactpersonHandler->createUserAccount($contactObject, $isFirstContact);
		// A null user means creation failed (can happen without an email).
		if ($user === null) {
			$this->logAccountNotCreated(contactObject: $contactObject);
			return;
		}

		$payload['username'] = $user->getUID();

		// Drop the organisation field for the save: it is stored as a UUID string but the schema expects an object.
		unset($payload['organization']);

		// The context carries the contact persons' register and schema, all the save reads of it.
		$save = ['payload' => $payload, 'user' => $user, 'register' => $context['register'], 'schema' => $context['schema']];
		$this->saveUsernameToContact(contactObject: $contactObject, save: $save);
		$this->linkAccountToOrganisation(contactObject: $contactObject, context: ['userUid' => $user->getUID()] + $context);

		$context['stats']['usersCreated']++;
	}//end createAccountForActiveContact()

	/**
	 * Whether the contact person is its organisation's first, after logging that its account is being created.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $context       Keyed by payload (the contact person data) and organizationUuid (the contact
	 *                              person's organisation).
	 *
	 * @return bool True for the organisation's first contact person.
	 */
	private function announceAccountCreation(object $contactObject, array $context): bool {
		$payload        = $context['payload'];
		$isFirstContact = $this->contactpersonHandler->isFirstContactForOrganization($contactObject, $payload);

		$this->logger->info(
			'[EVENT] OrganizationSyncService: Creating user account for contact person (org is active)',
			[
				'contactId' => $contactObject->getUuid(),
				'organizationId' => $context['organizationUuid'],
				'orgActive' => true,
				'email' => ($payload['email'] ?? $payload['e-mailadres'] ?? 'unknown'),
				'isFirstContact' => $isFirstContact,
			]
		);

		return $isFirstContact;
	}//end announceAccountCreation()

	/**
	 * Logs that no user account came back for a contact person (likely no email).
	 *
	 * @param object $contactObject The contact person object.
	 *
	 * @return void
	 */
	private function logAccountNotCreated(object $contactObject): void {
		$this->logger->debug(
			'[EVENT] Skipping contact - user account creation failed (likely no email)',
			[
				'app' => 'stackiq',
				'contactId' => $contactObject->getUuid(),
			]
		);
	}//end logAccountNotCreated()

	/**
	 * Adds a contact person's new user to its organisation entity and makes the user the contact's owner.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $context       Keyed by userUid (the new user's UID), register, schema, organizationUuid.
	 *
	 * @return void
	 */
	private function linkAccountToOrganisation(object $contactObject, array $context): void {
		$userUid          = $context['userUid'];
		$organizationUuid = $context['organizationUuid'];
		$this->contactpersonHandler->addUserToOrganizationEntity($contactObject, $userUid, $organizationUuid);

		$owner = ['userUID' => $userUid, 'register' => $context['register'], 'contactSchema' => $context['schema']];
		$owner['organizationUuidOverride'] = $organizationUuid;
		$this->updateContactPersonObjectOwner(contactObject: $contactObject, owner: $owner);
	}//end linkAccountToOrganisation()

	/**
	 * Logs why no user account was created for a contact person.
	 *
	 * @param object $contactObject The contact person object.
	 * @param array  $skipped       Keyed by entity (the organisation entity, null when not found) and payload (the
	 *                              contact person data).
	 *
	 * @return void
	 */
	private function logUserCreationSkipped(object $contactObject, array $skipped): void {
		$organisationEntity = $skipped['entity'];
		$payload            = $skipped['payload'];
		$this->logger->info(
			'[EVENT] OrganizationSyncService: Skipping user creation - org not active or entity not found',
			[
				'contactId' => $contactObject->getUuid(),
				'organizationId' => ($payload['organization'] ?? null),
				'orgFound' => $organisationEntity !== null,
				'orgActive' => $this->organisationActiveValue(organisationEntity: $organisationEntity),
				'email' => ($payload['email'] ?? $payload['e-mailadres'] ?? 'unknown'),
			]
		);
	}//end logUserCreationSkipped()

	/**
	 * The organisation entity's active flag as stored, false when there is no entity.
	 *
	 * @param mixed $organisationEntity The organisation entity, or null when there is none.
	 *
	 * @return mixed The active flag.
	 */
	private function organisationActiveValue(mixed $organisationEntity): mixed {
		if ($organisationEntity === null) {
			return false;
		}

		return $organisationEntity->getActive();
	}//end organisationActiveValue()

	/**
	 * The totals of a manual sync before the first round.
	 *
	 * @return array The empty totals, stamped with the start time.
	 */
	private function emptyManualSyncResults(): array {
		return array_merge(self::EMPTY_MANUAL_SYNC_TOTALS, ['startTime' => date('Y-m-d H:i:s')]);
	}//end emptyManualSyncResults()

	/**
	 * Adds one sync round to the running totals and to the list of completed rounds.
	 *
	 * @param array $allResults  The running totals of the manual sync.
	 * @param array $roundResult The round, duration, org results and contact results of this round.
	 *
	 * @return array The totals with this round added.
	 */
	private function accumulateSyncRound(array $allResults, array $roundResult): array {
		foreach (self::SYNC_ROUND_TOTAL_SOURCES as $total => $source) {
			$allResults[$total] += ($roundResult[$source][$total] ?? 0);
		}

		$allResults['roundsCompleted'][] = $this->syncRoundSummary(roundResult: $roundResult);

		return $allResults;
	}//end accumulateSyncRound()

	/**
	 * The summary of one sync round for the list of completed rounds.
	 *
	 * @param array $roundResult The round, duration, org results and contact results of this round.
	 *
	 * @return array The round summary.
	 */
	private function syncRoundSummary(array $roundResult): array {
		return [
			'round' => $roundResult['round'],
			'organizationsProcessed' => $roundResult['org']['organizationsProcessed'],
			'contactPersonsProcessed' => $roundResult['contact']['contactPersonsProcessed'],
			'duration' => $roundResult['duration'],
			'orgTimeoutReached' => $roundResult['org']['timeoutReached'] ?? false,
			'contactTimeoutReached' => $roundResult['contact']['timeoutReached'] ?? false,
		];
	}//end syncRoundSummary()

	/**
	 * Performs optimized manual synchronization for large datasets
	 *
	 * This method processes organizations in multiple batches to handle large numbers
	 * (800+) efficiently while staying under timeout limits.
	 *
	 * @param int $maxRounds Maximum number of batch rounds to execute (default: 10)
	 * @param int $batchSize Number of items to process per batch (default: 100)
	 *
	 * @return array Comprehensive synchronization results
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	#[Override]
	public function performOptimizedManualSync(int $maxRounds = 10, int $batchSize = 100): array {
		$totalStartTime = time();
		$allResults = $this->emptyManualSyncResults();

		$this->logger->info(
			'[MANUAL] OrganizationSyncService: Starting optimized manual sync',
			[
				'maxRounds' => $maxRounds,
				'batchSize' => $batchSize,
				'trigger' => 'manual',
			]
		);

		$progress = $this->startProgress(trigger: 'manual');

		for ($round = 1; $round <= $maxRounds; $round++) {
			$roundStartTime = time();

			// Process organizations batch.
			$progress->phase(phase: 'processing_organizations', statistics: $allResults);
			$orgResults = $this->performOrganizationsSync(batchSize: $batchSize, maxExecutionSeconds: 45);

			// Process contacts batch.
			$progress->phase(phase: 'processing_contacts', statistics: $allResults);
			$contactResults = $this->performContactSync(batchSize: $batchSize, maxExecutionSeconds: 15);

			// Accumulate results.
			$allResults = $this->accumulateSyncRound(
				allResults: $allResults,
				roundResult: [
					'round' => $round,
					'duration' => (time() - $roundStartTime),
					'org' => $orgResults,
					'contact' => $contactResults,
				]
			);

			// If no items were processed in this round, we're done.
			if ($orgResults['organizationsProcessed'] === 0 && $contactResults['contactPersonsProcessed'] === 0) {
				$this->logger->info(
					'[MANUAL] OrganizationSyncService: No more items to process, stopping',
					[
						'round' => $round,
						'totalProcessed' => ($allResults['organizationsProcessed'] + $allResults['contactPersonsProcessed']),
					]
				);
				break;
			}

			$allResults['totalRounds'] = $round;

			// No sleep between rounds — this runs in an HTTP worker;
			// blocking the worker for up to 10 s degrades concurrency.
		}//end for

		// Final user sync.
		$progress->phase(phase: 'processing_users', statistics: $allResults);
		$this->performUserSync();
		$this->recordSyncTime(result: $progress->lastResult(results: $allResults));
		$progress->complete(results: $allResults);

		$allResults['totalExecutionTime'] = (time() - $totalStartTime);
		$allResults['endTime'] = date('Y-m-d H:i:s');

		$this->logger->info('[MANUAL] OrganizationSyncService: Optimized manual sync completed', $allResults);

		return $allResults;
	}//end performOptimizedManualSync()

	/**
	 * Performs scheduled synchronization with comprehensive logging
	 *
	 * This method is designed to be called by the background job and includes
	 * all necessary logging, error handling, and status tracking.
	 * Uses default full sync (0 minutes) to process all organizations.
	 *
	 * @param int $minutesBack Number of minutes to look back for changes (default: 0 = full sync)
	 *
	 * @return array Synchronization results with detailed logging information
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	#[Override]
	public function performScheduledSync(int $minutesBack = 0): array {
		$syncModeValue = 'incremental';
		if ($minutesBack === 0) {
			$syncModeValue = 'full';
		}

		$this->logger->info(
			'[CRONJOB] OrganizationSyncService: Starting scheduled synchronization',
			[
				'minutesBack' => $minutesBack,
				'syncMode' => $syncModeValue,
				'trigger' => 'cronjob',
			]
		);

		$progress = $this->startProgress(trigger: 'scheduled');

		try {
			$syncResults = $this->runScheduledSyncPhases(progress: $progress);
			$this->logScheduledSyncSummary(syncResults: $syncResults);

			return $syncResults;
		} catch (\Exception $e) {
			return $this->scheduledSyncFailure(exception: $e, progress: $progress);
		}//end try

	}//end performScheduledSync()

	/**
	 * Run the three phases of a scheduled sync and record the run as complete.
	 *
	 * Uses smaller batches than a manual sync so it finishes within the time limits.
	 *
	 * @param SyncProgress $progress The progress of this run.
	 *
	 * @return array The merged organisation and contact results.
	 */
	private function runScheduledSyncPhases(SyncProgress $progress): array {
		// Conservative batch size for organizations, 30 seconds at most.
		$progress->phase(phase: 'processing_organizations');
		$syncResults = $this->performOrganizationsSync(batchSize: 25, maxExecutionSeconds: 30);

		// Larger batch size for contacts (faster processing), 15 seconds at most.
		$progress->phase(phase: 'processing_contacts', statistics: $syncResults);
		$contactResults = $this->performContactSync(batchSize: 50, maxExecutionSeconds: 15);
		$syncResults = array_merge($contactResults, $syncResults);

		$progress->phase(phase: 'processing_users', statistics: $syncResults);
		$this->performUserSync();
		// Record the sync time and the record of this run.
		$this->recordSyncTime(result: $progress->lastResult(results: $syncResults));
		$progress->complete(results: $syncResults);

		return $syncResults;
	}//end runScheduledSyncPhases()

	/**
	 * Log the outcome of a scheduled sync, with a warning when it had errors.
	 *
	 * @param array $syncResults The results of the run.
	 *
	 * @return void
	 */
	private function logScheduledSyncSummary(array $syncResults): void {
		$summary = [];
		foreach (['organizationsProcessed', 'entitiesCreated', 'entitiesUpdated', 'contactPersonsProcessed'] as $key) {
			$summary[$key] = $syncResults[$key] ?? 0;
		}

		$summary += ['errorCount' => count($syncResults['errors'] ?? []), 'duration' => $syncResults['duration'] ?? 0];
		$this->logger->info('[CRONJOB] OrganizationSyncService: Scheduled synchronization completed', $summary);

		// Log errors if any occurred.
		if (empty($syncResults['errors']) === false) {
			$this->logger->warning('OrganizationSyncService: Scheduled synchronization completed with errors', ['errors' => $syncResults['errors']]);
		}
	}//end logScheduledSyncSummary()

	/**
	 * Log a failed scheduled sync, record the failure and return its empty result.
	 *
	 * @param \Exception   $exception The failure.
	 * @param SyncProgress $progress  The progress of this run.
	 *
	 * @return array The zeroed results, carrying the failure as their only error.
	 */
	private function scheduledSyncFailure(\Exception $exception, SyncProgress $progress): array {
		$where = ['exception' => $exception->getMessage(), 'file' => $exception->getFile(), 'line' => $exception->getLine()];
		$this->logger->error('[CRONJOB] OrganizationSyncService: Scheduled synchronization failed', $where + ['trace' => $exception->getTraceAsString()]);

		$failed  = ['organizationsProcessed' => 0, 'entitiesCreated' => 0, 'entitiesUpdated' => 0, 'contactPersonsProcessed' => 0];
		$failed += ['usersCreated' => 0, 'usersUpdated' => 0, 'errors' => ['Scheduled synchronization failed: ' . $exception->getMessage()]];
		$failed += ['startTime' => date('Y-m-d H:i:s'), 'endTime' => date('Y-m-d H:i:s'), 'duration' => '00:00:00'];
		$this->recordSyncResult(result: $progress->lastResult(results: $failed));
		$progress->fail(message: $exception->getMessage());

		return $failed;
	}//end scheduledSyncFailure()

	/**
	 * Performs manual synchronization with API-specific logging
	 *
	 * This method is designed to be called by the API controller and includes
	 * all necessary logging, error handling, and response formatting.
	 * Uses full sync (minutesBack = 0) for manual triggers by default.
	 *
	 * @param int $minutesBack Number of minutes to look back for changes (default: 0 for full sync)
	 *
	 * @return array Synchronization results formatted for API response
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	#[Override]
	public function performManualSync(int $minutesBack = 0): array {
		$syncModeValue = 'incremental';
		if ($minutesBack === 0) {
			$syncModeValue = 'full';
		}

		$this->logger->info(
			'OrganizationSyncService: Manual organization synchronization started via API',
			[
				'minutesBack' => $minutesBack,
				'syncMode' => $syncModeValue,
			]
		);

		$progress = $this->startProgress(trigger: 'manual');

		try {
			$progress->phase(phase: 'processing_organizations');
			$syncResults = $this->performOrganizationsSync();

			$progress->phase(phase: 'processing_contacts', statistics: $syncResults);
			$syncResults = array_merge($this->performContactSync(), $syncResults);

			$progress->phase(phase: 'processing_users', statistics: $syncResults);
			$this->performUserSync();

			// Record the sync time for consistency with scheduled sync.
			$this->recordSyncTime(result: $progress->lastResult(results: $syncResults));
			$progress->complete(results: $syncResults);

			$this->logger->info(
				'OrganizationSyncService: Manual organization synchronization completed via API',
				[
					'organizationsProcessed' => $syncResults['organizationsProcessed'],
					'entitiesCreated' => $syncResults['entitiesCreated'],
					'entitiesUpdated' => $syncResults['entitiesUpdated'],
					'usersCreated' => ($syncResults['usersCreated'] ?? 0),
					'errorCount' => count($syncResults['errors']),
				]
			);

			return [
				'success' => true,
				'results' => $syncResults,
				'message' => 'Synchronization completed successfully',
			];
		} catch (\Exception $e) {
			$progress->fail(message: $e->getMessage());
			$this->logger->error(
				'OrganizationSyncService: Manual organization synchronization failed via API',
				[
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);

			return [
				'success' => false,
				'message' => 'Synchronization failed: ' . $e->getMessage(),
				'trace' => $e->getTraceAsString(),
			];
		}//end try

	}//end performManualSync()

	/**
	 * Gets synchronization status with error handling
	 *
	 * This method provides status information with proper error handling
	 * for API responses.
	 *
	 * @param int $minutesBack The number of minutes to look back.
	 *
	 * @return array Status information with error handling.
	 * @spec   openspec/specs/organization-sync/spec.md
	 */
	#[Override]
	public function getSyncStatusWithErrorHandling(int $minutesBack = 10): array {
		try {
			$status = $this->getSyncStatus(minutesBack: $minutesBack);
			return $status;
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to get sync status',
				[
					'minutesBack' => $minutesBack,
					'exception' => $e->getMessage(),
				]
			);

			$syncModeValue = 'incremental';
			if ($minutesBack === 0) {
				$syncModeValue = 'full';
			}

			return [
				'configured' => false,
				'syncMode' => $syncModeValue,
				'timeWindow' => $minutesBack,
				'message' => 'Error getting sync status: ' . $e->getMessage(),
			];
		}//end try

	}//end getSyncStatusWithErrorHandling()

	/**
	 * Save the organisatie object after it was made to own itself.
	 *
	 * A system write, with validation, RBAC and multitenancy off: the cron job
	 * runs as the anonymous user, and RBAC refused it ("User 'Anonymous' does
	 * not have permission to 'update' objects in schema 'Organization'").
	 *
	 * @param object $organisationObject The organisatie object, owner already set.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-connections-derived-dependencies/tasks.md#task-4-suggested-connections-panel
	 */
	private function saveOwnedOrganisationObject(object $organisationObject): void {
		$this->objectService->saveObject(
			object: array_merge($organisationObject->getObject(), ['@self' => ['organisation' => $organisationObject->getOrganisation()]]),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $organisationObject->getRegister(), schema: $organisationObject->getSchema()),
				uuid: $organisationObject->getUuid(),
				policy: new SavePolicy(silent: true, validation: false)
			),
			_rbac: false,
			_multitenancy: false
		);

	}//end saveOwnedOrganisationObject()

	/**
	 * Whether the object's owner and organisation already name the organisation entity.
	 *
	 * @param array  $object     The serialised organisatie object
	 * @param string|null $entityUuid The organisation entity UUID
	 *
	 * @return bool True when no update is needed
	 */
	private function isOwnedByItself(array $object, ?string $entityUuid): bool {
		$selfMetadata = ($object['@self'] ?? []);
		$ownerAlreadySet = ($selfMetadata['owner'] ?? null) === $entityUuid;
		$organisationAlreadySet = ($object['organisation'] ?? null) === $entityUuid;

		return $ownerAlreadySet !== false && $organisationAlreadySet === true;
	}//end isOwnedByItself()

	/**
	 * The object with owner and organisation set to the organisation entity, so it owns itself.
	 *
	 * @param array  $object     The serialised organisatie object
	 * @param string|null $entityUuid The organisation entity UUID
	 *
	 * @return array The updated object, with owner and organisation in @self and on the object
	 */
	private function withOwnerSet(array $object, ?string $entityUuid): array {
		$selfMetadata = ($object['@self'] ?? []);
		$selfMetadata['owner'] = $entityUuid;
		$selfMetadata['organisation'] = $entityUuid;
		$object['organisation'] = $entityUuid;
		$object['@self'] = $selfMetadata;

		return $object;
	}//end withOwnerSet()

	/**
	 * Updates the organisatie object's @self metadata to set owner to the organisation entity UUID
	 *
	 * @param array $parts Keyed by organisationObject, organisationEntity, register, organizationSchema: The organisatie object to
	 *                     update; The organisation entity; The register ID; The organization schema ID.
	 *
	 * @return void
	 */
	private function updateOrganisationObjectOwner(array $parts): void {
		try {
			$organisationId = $parts['organisationObject']->getUuid();
			$organisationEntityUuid = $parts['organisationEntity']->getUuid();

			$this->logger->info(
				'OrganizationSyncService: Updating organisatie object owner and organisation',
				[
					'organisatieId' => $organisationId,
					'organisationEntityUuid' => $organisationEntityUuid,
					'register' => $parts['register'],
					'schema' => $parts['organizationSchema'],
				]
			);

			// Get the current object data.
			$currentObject = $parts['organisationObject']->jsonSerialize();

			if ($this->isOwnedByItself(object: $currentObject, entityUuid: $organisationEntityUuid) === true) {
				$this->logger->debug(
					'OrganizationSyncService: Owner and organisation already set correctly, skipping update',
					[
						'organisatieId' => $organisationId,
						'organisationEntityUuid' => $organisationEntityUuid,
					]
				);
				return;
			}

			$currentObject = $this->withOwnerSet(object: $currentObject, entityUuid: $organisationEntityUuid);
			$selfMetadata = $currentObject['@self'];
			$parts['organisationObject']->setObject($currentObject);

			// Also update the entity's owner and organisation fields directly.
			// These are separate from the object data and control multi-tenancy.
			$parts['organisationObject']->setOwner($organisationEntityUuid);
			$parts['organisationObject']->setOrganisation($organisationEntityUuid);

			$this->saveOwnedOrganisationObject(organisationObject: $parts['organisationObject']);

			$this->logger->info(
				'OrganizationSyncService: Successfully updated organisatie object owner and organisation',
				[
					'organisatieId' => $organisationId,
					'organisationEntityUuid' => $organisationEntityUuid,
					'ownerSet' => $selfMetadata['owner'],
					'organisationSet' => $currentObject['organisation'],
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to update organisatie object owner and organisation',
				[
					'organisatieId' => $parts['organisationObject']->getUuid(),
					'organisationEntityUuid' => $parts['organisationEntity']->getUuid(),
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try

	}//end updateOrganisatieObjectOwner()

	/**
	 * Make a user the owner of a contactpersoon object and set its organisation.
	 *
	 * @param object $contactObject The contactpersoon object to update.
	 * @param array  $owner         `userUID` (the new owner), `register` and `contactSchema` (logged) and the
	 *                              optional `organizationUuidOverride` (used before the object's own organisation).
	 *
	 * @return void
	 */
	private function updateContactPersonObjectOwner(object $contactObject, array $owner): void {
		try {
			$owner['contactId'] = $contactObject->getUuid();
			$owner['organizationUuidOverride'] = ($owner['organizationUuidOverride'] ?? null);

			$this->logger->info(
				'OrganizationSyncService: Updating contactpersoon object owner',
				[
					'contactId' => $owner['contactId'],
					'userUID' => $owner['userUID'],
					'register' => $owner['register'],
					'schema' => $owner['contactSchema'],
					'organizationUuidOverride' => $owner['organizationUuidOverride'],
				]
			);

			$selfMetadata = $this->stageContactOwner(contactObject: $contactObject, owner: $owner);

			// Save directly, bypassing validation, so the metadata is persisted.
			$this->persistContactObject(
				contactObject: $contactObject,
				object: array_merge(
					$contactObject->getObject(),
					['@self' => ['organisation' => $contactObject->getOrganisation()]]
				)
			);

			$this->logger->info(
				'OrganizationSyncService: Successfully updated contactpersoon object owner and organisation',
				[
					'contactId' => $owner['contactId'],
					'userUID' => $owner['userUID'],
					'ownerSet' => $selfMetadata['owner'],
					'organisationSet' => ($selfMetadata['organisation'] ?? 'not set'),
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'OrganizationSyncService: Failed to update contactpersoon object owner',
				[
					'contactId' => $contactObject->getUuid(),
					'userUID' => $owner['userUID'],
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try

	}//end updateContactPersonObjectOwner()

	/**
	 * Set the owner and organisation on a contactpersoon entity: in its @self
	 * metadata, in its organisation field when that is empty, and on the entity.
	 *
	 * @param object $contactObject The contactpersoon object.
	 * @param array  $owner         `contactId`, `userUID` and `organizationUuidOverride`.
	 *
	 * @return array The @self metadata that was set.
	 */
	private function stageContactOwner(object $contactObject, array $owner): array {
		$currentObject = $contactObject->getObject();

		$selfMetadata = ($currentObject['@self'] ?? []);
		$selfMetadata['owner'] = $owner['userUID'];

		$organizationUuid = $this->ownerOrganisation(currentObject: $currentObject, owner: $owner);
		if (empty($organizationUuid) === false) {
			$selfMetadata['organisation'] = $organizationUuid;
		}

		// Restore the organisatie field if it was removed during username save.
		// This is the safety net that ensures the contact→org link is never lost.
		if (empty($organizationUuid) === false && empty($currentObject['organization']) === true) {
			$currentObject['organization'] = $organizationUuid;
			$this->logger->info(
				'OrganizationSyncService: Restored missing organisatie field on contact person',
				[
					'contactId' => $owner['contactId'],
					'organizationUuid' => $organizationUuid,
				]
			);
		}

		$currentObject['@self'] = $selfMetadata;
		$contactObject->setObject($currentObject);

		// The entity's owner and organisation fields control multi-tenancy.
		$contactObject->setOwner($owner['userUID']);
		if (empty($organizationUuid) === false) {
			$contactObject->setOrganisation($organizationUuid);
		}

		return $selfMetadata;

	}//end stageContactOwner()

	/**
	 * The organisation a contactpersoon's owner belongs to: the override, else
	 * the object's own organisation field.
	 *
	 * @param array $currentObject The contactpersoon object data.
	 * @param array $owner         `contactId` and `organizationUuidOverride`.
	 *
	 * @return mixed The organisation uuid, empty when there is none.
	 */
	private function ownerOrganisation(array $currentObject, array $owner): mixed {
		$orgUuid = $currentObject['organisation'] ?? $currentObject['organization'] ?? '';
		$organizationUuid = ($owner['organizationUuidOverride'] ?? $orgUuid);
		if (empty($organizationUuid) === false) {
			$sourceValue = 'object';
			if (empty($owner['organizationUuidOverride']) === false) {
				$sourceValue = 'override';
			}

			$this->logger->info(
				'OrganizationSyncService: Setting @self.organisation metadata',
				[
					'contactId' => $owner['contactId'],
					'organizationUuid' => $organizationUuid,
					'source' => $sourceValue,
				]
			);
		}

		return $organizationUuid;

	}//end ownerOrganisation()

	/**
	 * Start a sync run reported to the container's progress tracker, when it has one.
	 *
	 * @param string $trigger `scheduled` or `manual`.
	 *
	 * @return SyncProgress The started run.
	 *
	 * @spec openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-002-the-organisation-sync-shall-report-its-progress-and-keep-the-result-of-its-last-run
	 */
	private function startProgress(string $trigger): SyncProgress {
		$tracker = null;
		try {
			$candidate = $this->container->get(ProgressTracker::class);
			if ($candidate instanceof ProgressTracker) {
				$tracker = $candidate;
			}
		} catch (\Throwable) {
			$tracker = null;
		}

		return (new SyncProgress(tracker: $tracker, trigger: $trigger))->begin();
	}//end startProgress()
}//end class
