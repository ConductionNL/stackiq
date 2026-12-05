<?php

/**
 * Organization Contact Synchronization Background Job
 *
 * This file contains the background job class for synchronizing organizations and contact persons
 * between Stackiq objects and OpenRegister entities.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: 1.0.0
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Kernel\OrganizationContactSyncSchedule;
use OCA\Stackiq\Service\Contactpersoon\SystemContactWrites;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Background job for comprehensive organization and contact person synchronization
 *
 * This job runs every 5 minutes to ensure data consistency between Stackiq objects
 * and OpenRegister entities using full sync (all organizations). All business logic is
 * delegated to the OrganizationSyncService.
 *
 * All sync operations use _rbac: false and _multitenancy: false since this is a
 * system-level background job that needs unrestricted access to all objects.
 *
 * @category BackgroundJob
 * @package  OCA\Stackiq\BackgroundJob
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: 1.0.0
 * @link     https://github.com/ConductionNL/stackiq
 */
class OrganizationContactSyncJob extends TimedJob {

	/**
	 * The id this job's switch is stored under in `cronjob_config`.
	 *
	 * @var string
	 */
	public const JOB_ID = OrganizationContactSyncSchedule::JOB_ID;

	/**
	 * How often the job runs, in seconds; the cronjob settings show the same value.
	 *
	 * @var integer
	 */
	public const INTERVAL_SECONDS = OrganizationContactSyncSchedule::INTERVAL_SECONDS;

	/**
	 * Organization synchronization service
	 *
	 * @var OrganizationSyncServiceInterface The service handling sync operations
	 */
	private OrganizationSyncServiceInterface $orgSyncService;

	/**
	 * Constructor for OrganizationContactSyncJob
	 *
	 * @param ITimeFactory $timeFactory The time factory for job scheduling
	 * @param OrganizationSyncServiceInterface $orgSyncService The sync service
	 * @param StackiqContactSyncServiceInterface $contactSync The Nextcloud-Contacts bridge
	 * @param RegisterConfigReaderInterface $settingsService The settings service (register/schema id resolution)
	 * @param CronjobSettingsInterface $cronjobSettings The cronjob settings (whether this job is switched on)
	 * @param IAppManager $appManager The Nextcloud app manager
	 * @param LoggerInterface $logger The logger
	 * @param OrganisationProfileWriter|null $profiles Where an organisation's contactsUid lives once organisations
	 *                                                 resolve to the shared organisation; null keeps it on the organisation.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		OrganizationSyncServiceInterface $orgSyncService,
		private readonly StackiqContactSyncServiceInterface $contactSync,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly CronjobSettingsInterface $cronjobSettings,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly ?OrganisationProfileWriter $profiles = null,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->orgSyncService = $orgSyncService;
	}//end __construct()

	/**
	 * Runs the background job
	 *
	 * Delegates organisation/contact synchronisation to the
	 * OrganizationSyncService, then keeps every catalog relationship record's
	 * `contactsUid` link to the Nextcloud addressbook fresh via
	 * StackiqContactSyncService. Per cross-app interface contract #2,
	 * identity lives in Nextcloud Contacts — this job refreshes the link, it
	 * does NOT mirror identity into OpenRegister.
	 *
	 * No user context is needed since all ObjectService calls use _rbac: false.
	 *
	 * @param mixed $argument Job arguments (not used)
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @spec                                          openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	protected function run($argument): void {
		(new SystemContactWrites())->run(fn () => $this->runSync());
	}//end run()

	/**
	 * The scheduled sync and link refresh.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	private function runSync(): void {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$this->logger->info('[OrganizationContactSyncJob] OpenRegister not installed, skipping sync');
			return;
		}

		// An admin can switch the job off in the cronjob settings (for example
		// during a migration); then neither the sync nor the link refresh runs.
		if ($this->cronjobSettings->isCronjobEnabled(jobId: self::JOB_ID) === false) {
			$this->logger->info('[OrganizationContactSyncJob] Switched off in the cronjob settings, skipping sync');
			return;
		}

		$this->logger->info('[OrganizationContactSyncJob] Starting scheduled organization sync');
		try {
			$this->orgSyncService->performScheduledSync();
		} catch (\Throwable $e) {
			$this->logger->error(
				'[OrganizationContactSyncJob] Fatal error during sync — cron pass protected',
				[
					'error' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try

		// Keep contactsUid links fresh (identity stays in NC Contacts).
		try {
			$this->refreshContactsUidLinks();
		} catch (\Throwable $e) {
			$this->logger->error(
				'[OrganizationContactSyncJob] Fatal error during contactsUid link refresh — cron pass protected',
				[
					'error' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try
	}//end runSync()

	/**
	 * Refresh the `contactsUid` link on every contactpersoon/organisatie record.
	 *
	 * For each record this (re)resolves its Nextcloud Contact through
	 * StackiqContactSyncService and writes back the UID only when it is
	 * missing or has changed. Never mirrors identity into OpenRegister and
	 * never deletes a source object — a record that cannot be resolved is left
	 * intact for a later pass.
	 *
	 * Once organisations resolve to the shared organisation they are read from
	 * the register that serves it, and an organisation's link is read from and
	 * written to its profile: the shared organisation holds only the identity.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function refreshContactsUidLinks(): void {
		if ($this->contactSync->isAvailable() === false) {
			$this->logger->info('[OrganizationContactSyncJob] Nextcloud Contacts unavailable, skipping link refresh');
			return;
		}

		$registerId = $this->settingsService->getVoorzieningenRegisterId();
		if ($registerId === null) {
			$this->logger->info('[OrganizationContactSyncJob] Voorzieningen register not configured, skipping link refresh');
			return;
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			return;
		}

		foreach (['contactPerson', 'organization'] as $objectType) {
			$schemaId = $this->settingsService->getSchemaIdForObjectType($objectType);
			if ($schemaId === null) {
				continue;
			}

			$typeRegisterId = $this->registerIdFor(objectType: $objectType, catalogueRegisterId: $registerId);
			$onProfile      = ($objectType === 'organization' && $this->profiles?->isOnProfile() === true);

			$objects = $objectService->setRegister($typeRegisterId)
				->setSchema($schemaId)
				->findAll(config: [], _rbac: false, _multitenancy: false);

			foreach ($objects as $object) {
				$this->refreshOne(
					objectService: $objectService,
					object: $object,
					target: ['register' => $typeRegisterId, 'schema' => $schemaId, 'onProfile' => $onProfile],
					objectType: $objectType
				);
			}
		}//end foreach
	}//end refreshContactsUidLinks()

	/**
	 * The register an object type's records are read from.
	 *
	 * Contact persons live in the catalogue register; an organisation lives in
	 * the register its schema resolves to, which is the register serving the
	 * shared organisation once organisations resolve to it.
	 *
	 * @param string  $objectType          The object type.
	 * @param integer $catalogueRegisterId The catalogue (voorzieningen) register.
	 *
	 * @return integer The register id.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function registerIdFor(string $objectType, int $catalogueRegisterId): int {
		if ($objectType !== 'organization') {
			return $catalogueRegisterId;
		}

		return ($this->settingsService->getRegisterIdForObjectType('organization') ?? $catalogueRegisterId);
	}//end registerIdFor()

	/**
	 * Refresh the contactsUid link for a single record.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param mixed $object The OpenRegister object entity.
	 * @param array{register: int, schema: int, onProfile: bool} $target Where the record lives, and whether
	 *                                                                    its link lives on its profile.
	 * @param string $objectType The object type.
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Complexity 12 (threshold 10) and NPath 217
	 * (threshold 200) are almost entirely defensive duck-typing against an OpenRegister entity
	 * whose shape is not guaranteed here (`method_exists($object, 'getObject'/'getUuid')`) plus
	 * four independent early-return guards that each mean "this record is already correct, skip
	 * it". Every branch is a flat guard clause; there is no nesting to extract.
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity) See the CyclomaticComplexity note above — the 217
	 * paths are the product of those same independent guard clauses, not real logic depth.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function refreshOne(
		object $objectService,
		mixed $object,
		array $target,
		string $objectType,
	): void {
		try {
			$data = (array)$object;
			if (is_object($object) === true && method_exists($object, 'getObject') === true) {
				$data = (array)$object->getObject();
			}

			$uuid = (string)($data['id'] ?? '');
			if (is_object($object) === true && method_exists($object, 'getUuid') === true) {
				$uuid = (string)$object->getUuid();
			}

			if ($target['onProfile'] === true && $uuid !== '' && $this->profiles !== null) {
				$data = $this->profiles->read(organisationUuid: $uuid, record: $data);
			}

			$current = trim((string)($data['contactsUid'] ?? ''));
			if ($current !== '' && $this->contactSync->findContactByUid($current) !== null) {
				// Link already fresh.
				return;
			}

			$resolved = $this->contactSync->syncToContacts($objectType, $data);
			if ($resolved === null || $resolved === '' || $resolved === $current) {
				return;
			}

			$data['contactsUid'] = $resolved;

			$this->writeLink(objectService: $objectService, data: $data, uuid: $uuid, target: $target);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[OrganizationContactSyncJob] Could not refresh contactsUid link — record left intact',
				['objectType' => $objectType, 'error' => $e->getMessage()]
			);
		}//end try
	}//end refreshOne()

	/**
	 * Save a record with its refreshed link, to its profile when the link lives there.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param array<string, mixed> $data The record with its new contactsUid.
	 * @param string $uuid The record's uuid, or '' for none.
	 * @param array{register: int, schema: int, onProfile: bool} $target Where the record lives.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function writeLink(object $objectService, array $data, string $uuid, array $target): void {
		if ($target['onProfile'] === true && $uuid !== '' && $this->profiles !== null) {
			$this->profiles->save(organisationUuid: $uuid, record: $data);
			return;
		}

		$uuidArg = null;
		if ($uuid !== '') {
			$uuidArg = $uuid;
		}

		$objectService->saveObject(
			object: $data,
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: $target['register'], schema: $target['schema']),
				uuid: $uuidArg
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end writeLink()
}//end class
