<?php

/**
 * One run of the organisation contact sync job
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Kernel\OrganizationContactSyncSchedule;
use OCA\Stackiq\Service\Contactpersoon\ContactsUidLink;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use Psr\Log\LoggerInterface;

/**
 * The organisation sync, then the refresh of every catalogue record's
 * contactsUid link, each protected so a failure leaves the cron pass intact.
 *
 * @category BackgroundJob
 * @package  OCA\Stackiq\BackgroundJob
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
final class OrganizationContactSyncRun {

	/**
	 * Build the run.
	 *
	 * @param OrganizationSyncServiceInterface   $orgSyncService  The sync service
	 * @param StackiqContactSyncServiceInterface $contactSync     The Nextcloud-Contacts bridge
	 * @param RegisterConfigReaderInterface      $settingsService The settings service (register/schema id resolution)
	 * @param CronjobSettingsInterface           $cronjobSettings The cronjob settings (whether the job is switched on)
	 * @param IAppManager                        $appManager      The Nextcloud app manager
	 * @param LoggerInterface                    $logger          The logger
	 * @param ContactsUidLink                    $links           Where a record's contactsUid link is read from and written to
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function __construct(
		private readonly OrganizationSyncServiceInterface $orgSyncService,
		private readonly StackiqContactSyncServiceInterface $contactSync,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly CronjobSettingsInterface $cronjobSettings,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly ContactsUidLink $links,
	) {
	}//end __construct()

	/**
	 * The scheduled sync and link refresh.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function run(): void {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$this->logger->info('[OrganizationContactSyncJob] OpenRegister not installed, skipping sync');
			return;
		}

		// An admin can switch the job off in the cronjob settings (for example
		// during a migration); then neither the sync nor the link refresh runs.
		if ($this->cronjobSettings->isCronjobEnabled(jobId: OrganizationContactSyncSchedule::JOB_ID) === false) {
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
	}//end run()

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
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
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
			$onProfile      = ($objectType === 'organization' && $this->links->organisationsOnProfile() === true);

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
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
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
	 * @param array{register: int, schema: int, onProfile: bool} $target Where the record lives, and whether its link lives on its profile.
	 * @param string $objectType The object type.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function refreshOne(
		object $objectService,
		mixed $object,
		array $target,
		string $objectType,
	): void {
		try {
			$data    = self::objectData(object: $object);
			$uuid    = self::objectUuid(object: $object, data: $data);
			$data    = $this->links->read(data: $data, uuid: $uuid, target: $target);
			$current = trim((string)($data['contactsUid'] ?? ''));
			if ($this->isLinkFresh(current: $current) === true) {
				return;
			}

			$resolved = $this->contactSync->syncToContacts($objectType, $data);
			if (self::isNewLink(resolved: $resolved, current: $current) === false) {
				return;
			}

			$data['contactsUid'] = $resolved;

			$this->links->save(objectService: $objectService, data: $data, uuid: $uuid, target: $target);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[OrganizationContactSyncJob] Could not refresh contactsUid link — record left intact',
				['objectType' => $objectType, 'error' => $e->getMessage()]
			);
		}//end try
	}//end refreshOne()

	/**
	 * The record's data, from the entity's getObject() when it has one.
	 *
	 * @param mixed $object The OpenRegister object entity or a plain array.
	 *
	 * @return array<string, mixed> The record data.
	 */
	private static function objectData(mixed $object): array {
		if (is_object($object) === true && method_exists($object, 'getObject') === true) {
			return (array)$object->getObject();
		}

		return (array)$object;
	}//end objectData()

	/**
	 * The record's uuid, from the entity's getUuid() when it has one, else the data's id.
	 *
	 * @param mixed $object The OpenRegister object entity or a plain array.
	 * @param array<string, mixed> $data The record data.
	 *
	 * @return string The uuid.
	 */
	private static function objectUuid(mixed $object, array $data): string {
		if (is_object($object) === true && method_exists($object, 'getUuid') === true) {
			return (string)$object->getUuid();
		}

		return (string)($data['id'] ?? '');
	}//end objectUuid()

	/**
	 * Whether the stored contactsUid still points at an existing contact.
	 *
	 * @param string $current The stored contactsUid, trimmed.
	 *
	 * @return bool True when the link is already fresh.
	 */
	private function isLinkFresh(string $current): bool {
		return $current !== '' && $this->contactSync->findContactByUid($current) !== null;
	}//end isLinkFresh()

	/**
	 * Whether the resolved contactsUid is a real, changed link worth saving.
	 *
	 * @param string|null $resolved The uid the contact sync returned.
	 * @param string $current The stored contactsUid, trimmed.
	 *
	 * @return bool True when the record needs saving.
	 */
	private static function isNewLink(?string $resolved, string $current): bool {
		return $resolved !== null && $resolved !== '' && $resolved !== $current;
	}//end isNewLink()
}//end class
