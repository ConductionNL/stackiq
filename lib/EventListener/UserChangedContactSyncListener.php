<?php

/**
 * UserChangedEvent listener for the contactpersoon sync.
 *
 * Listens for Nextcloud account changes and copies the changed value onto
 * the contactpersoon that belongs to the account and onto the contact card
 * it links.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @spec openspec/changes/profile-sync-on-user-changed/specs/contactpersoon-sync/spec.md
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\SavePolicy;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Service\ContactCardUpdater;
use OCA\Stackiq\Service\ProfileFieldMapper;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserChangedEvent;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Syncs Nextcloud account changes to the corresponding contactpersoon object.
 *
 * Nextcloud dispatches UserChangedEvent for one feature at a time
 * (displayName, eMailAddress, enabled, quota, managers, avatar). Only the
 * features ProfileFieldMapper maps reach the sync; every other change returns
 * before a service is resolved. The contactpersoon is found by its username,
 * with an e-mail fallback. The contact card it links by `contactsUid` gets the
 * mapped card property, and the mapped legacy field is patched onto it.
 *
 * @implements IEventListener<Event>
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Coupling 14 (threshold 13). The listener
 * writes two stores for one change, the contactpersoon through OpenRegister's save contract
 * (four value types) and the linked contact card through ContactCardUpdater, and resolves
 * both lazily from the container so an account change never fails on either.
 */
class UserChangedContactSyncListener implements IEventListener {
	/**
	 * Constructor for UserChangedContactSyncListener.
	 *
	 * OpenRegister's object service is resolved from the container only when a
	 * mapped feature changes, so an account change never fails on it.
	 *
	 * @param ContainerInterface $container DI container for lazy service resolution.
	 * @param ProfileFieldMapper $fieldMapper Maps a changed feature to its contactpersoon field.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ProfileFieldMapper $fieldMapper,
	) {
	}//end __construct()

	/**
	 * Handle the UserChangedEvent.
	 *
	 * @param Event $event The dispatched event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/profile-sync-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof UserChangedEvent === false) {
			return;
		}

		$contactField = $this->fieldMapper->mapToContactField(feature: $event->getFeature());
		$cardProperty = $this->fieldMapper->mapToCardProperty(feature: $event->getFeature());
		if ($contactField === null && $cardProperty === null) {
			return;
		}

		try {
			$this->syncFeature(event: $event, fields: [($contactField ?? ''), ($cardProperty ?? '')]);
		} catch (\Throwable $e) {
			$this->logFailure(event: $event, error: $e);
		}
	}//end handle()

	/**
	 * Sync one mapped account change to the contactpersoon and its contact card.
	 *
	 * @param UserChangedEvent $event The account change.
	 * @param array{0: string, 1: string} $fields The contactpersoon field and the card property ('' when unmapped).
	 *
	 * @return void
	 */
	private function syncFeature(UserChangedEvent $event, array $fields): void {
		$logger = $this->container->get(LoggerInterface::class);
		$logger->info(
			'[UserChangedContactSyncListener] Syncing account change to contactpersoon',
			['userId' => $event->getUser()->getUID(), 'feature' => $event->getFeature()]
		);

		$sync = $this->startContactPersonSync(event: $event, logger: $logger);
		if ($sync === null) {
			return;
		}

		[$sync->contactField, $sync->cardProperty] = $fields;
		$this->syncToContactPerson(sync: $sync);
	}//end syncFeature()

	/**
	 * Log a failed sync; a logger that cannot be resolved is ignored.
	 *
	 * @param UserChangedEvent $event The dispatched event.
	 * @param \Throwable $error The failure.
	 *
	 * @return void
	 */
	private function logFailure(UserChangedEvent $event, \Throwable $error): void {
		try {
			$this->container->get(LoggerInterface::class)->error(
				'[UserChangedContactSyncListener] Error syncing account change to contactpersoon',
				[
					'userId' => $event->getUser()->getUID(),
					'feature' => $event->getFeature(),
					'exception' => $error->getMessage(),
					'file' => $error->getFile(),
					'line' => $error->getLine(),
				]
			);
		} catch (\Throwable $logException) {
			// An account change must not fail because logging does.
		}
	}//end logFailure()

	/**
	 * Find the contactpersoon by username (with email fallback), update its contact card and patch its field.
	 *
	 * @param ProfileContactSync $sync The sync, with the mapped field and card property.
	 *
	 * @return void
	 */
	private function syncToContactPerson(ProfileContactSync $sync): void {
		$contactPerson = $this->findContactPerson(sync: $sync);
		if ($contactPerson === null) {
			$this->logNoContactPerson(sync: $sync);
			return;
		}

		$sync->contactData = $contactPerson->getObject();
		$this->syncContactCard(sync: $sync);
		if ($sync->contactField !== '') {
			$this->patchContactPerson(sync: $sync, contactPerson: $contactPerson);
		}
	}//end syncToContactPerson()

	/**
	 * Write the changed value to the contact card the contactpersoon links.
	 *
	 * A failure is logged and does not stop the legacy field patch.
	 *
	 * @param ProfileContactSync $sync The sync, with the event, the card property and the contact data.
	 *
	 * @return void
	 */
	private function syncContactCard(ProfileContactSync $sync): void {
		if ($sync->cardProperty === '') {
			return;
		}

		$contactsUid = $sync->contactsUid();
		if ($contactsUid === '') {
			$sync->logger->info('[UserChangedContactSyncListener] Contactpersoon links no contact card', ['userId' => $sync->userId]);
			return;
		}

		$this->writeContactCard(sync: $sync, contactsUid: $contactsUid);
	}//end syncContactCard()

	/**
	 * Write the changed value to the given contact card, logging the outcome.
	 *
	 * @param ProfileContactSync $sync The sync, with the card property and the logger.
	 * @param string $contactsUid The UID of the linked contact card.
	 *
	 * @return void
	 */
	private function writeContactCard(ProfileContactSync $sync, string $contactsUid): void {
		$context = ['userId' => $sync->userId, 'contactsUid' => $contactsUid, 'property' => $sync->cardProperty];
		try {
			$written = $this->container->get(ContactCardUpdater::class)->update(
				uid: $contactsUid,
				property: $sync->cardProperty,
				value: $sync->newValue(),
				previous: $sync->previousValue()
			);
			$sync->logger->info('[UserChangedContactSyncListener] Contact card sync done', $context + ['written' => $written]);
		} catch (\Throwable $e) {
			$message = '[UserChangedContactSyncListener] Error syncing account change to contact card';
			$sync->logger->warning($message, $context + ['exception' => $e->getMessage()]);
		}
	}//end writeContactCard()

	/**
	 * Start a sync from the voorzieningen configuration, or stop when its register or schema is missing.
	 *
	 * @param UserChangedEvent $event The account change.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return ProfileContactSync|null The sync, or null when the configuration is incomplete.
	 */
	private function startContactPersonSync(UserChangedEvent $event, LoggerInterface $logger): ?ProfileContactSync {
		$settingsService = $this->container->get(SettingsServiceInterface::class);

		$sync = new ProfileContactSync();
		$sync->voorzieningenConfig = $settingsService->getVoorzieningenConfig();
		if (empty($sync->register()) === true || empty($sync->schema()) === true) {
			$logger->warning('[UserChangedContactSyncListener] Voorzieningen config missing register or contactpersoon_schema');
			return null;
		}

		$sync->event         = $event;
		$sync->logger        = $logger;
		$sync->userId        = $event->getUser()->getUID();
		$sync->objectService = $this->container->get(ObjectServiceInterface::class);
		return $sync;
	}//end startContactPersonSync()

	/**
	 * Log that no contactpersoon matches the user.
	 *
	 * @param ProfileContactSync $sync The sync.
	 *
	 * @return void
	 */
	private function logNoContactPerson(ProfileContactSync $sync): void {
		$sync->logger->info(
			'[UserChangedContactSyncListener] No contactpersoon found for user',
			[
				'userId' => $sync->userId,
				'register' => $sync->register(),
				'schema' => $sync->schema(),
			]
		);
	}//end logNoContactPerson()

	/**
	 * Patch the changed field onto the contactpersoon and store it.
	 *
	 * @param ProfileContactSync $sync The sync.
	 * @param object $contactPerson The contactpersoon entity.
	 *
	 * @return void
	 */
	private function patchContactPerson(ProfileContactSync $sync, object $contactPerson): void {
		$sync->patch = $this->buildContactPatch(sync: $sync, contactPersonId: $contactPerson->getUuid());

		$this->storeContactPatch(sync: $sync, contactPerson: $contactPerson);
	}//end patchContactPerson()

	/**
	 * Store the patch merged into the full contactpersoon payload.
	 *
	 * @param ProfileContactSync $sync The sync, with the contact data and the patch.
	 * @param object $contactPerson The contactpersoon entity.
	 *
	 * @return void
	 */
	private function storeContactPatch(ProfileContactSync $sync, object $contactPerson): void {
		$context = $this->patchContext(sync: $sync, contactPerson: $contactPerson);
		$sync->logger->info('[UserChangedContactSyncListener] Patching contactpersoon object', $context + ['patch' => $sync->patch]);

		$this->persistContactPersonPatch(sync: $sync, contactPerson: $contactPerson);

		$sync->logger->info(
			'[UserChangedContactSyncListener] Successfully synced account change to contactpersoon',
			$context + ['patchedFields' => array_keys($sync->patch)]
		);
	}//end storeContactPatch()

	/**
	 * The log context naming the user and the contactpersoon being patched.
	 *
	 * @param ProfileContactSync $sync The sync.
	 * @param object $contactPerson The contactpersoon entity.
	 *
	 * @return array{userId: string, contactpersoonId: mixed}
	 */
	private function patchContext(ProfileContactSync $sync, object $contactPerson): array {
		return ['userId' => $sync->userId, 'contactpersoonId' => $contactPerson->getUuid()];
	}//end patchContext()

	/**
	 * Build the contactpersoon patch: the changed field, plus a username
	 * backfill when the contactpersoon was found through the e-mail fallback.
	 *
	 * @param ProfileContactSync $sync The sync, with the event and the current contact data.
	 * @param string $contactPersonId The contactpersoon UUID (for logging).
	 *
	 * @return array<string,mixed> The patch.
	 */
	private function buildContactPatch(ProfileContactSync $sync, string $contactPersonId): array {
		$patch = [$sync->contactField => $sync->newValue()];

		if (empty($sync->contactData['username']) === true) {
			$patch['username'] = $sync->userId;
			$sync->logger->info(
				'[UserChangedContactSyncListener] Backfilling username on contactpersoon',
				[
					'userId' => $sync->userId,
					'contactpersoonId' => $contactPersonId,
				]
			);
		}

		return $patch;
	}//end buildContactPatch()

	/**
	 * Persist the patched contactpersoon payload through the published
	 * OpenRegister contract. `saveObject()` regenerates the `_name` metadata.
	 *
	 * `saveObject()` is PUT-semantic, so the FULL payload (the contact data with
	 * the patch merged in) is stored, not only the changed keys. Validation is
	 * skipped because schema validation can reject legacy values this sync never touched.
	 *
	 * @param ProfileContactSync $sync The sync, with the object service, the contact data and the patch.
	 * @param object $contactPerson The contactpersoon entity (read for its coordinates).
	 *
	 * @return void
	 */
	private function persistContactPersonPatch(ProfileContactSync $sync, object $contactPerson): void {
		$sync->objectService->saveObject(
			object: array_merge($sync->contactData, $sync->patch),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(
					register: $contactPerson->getRegister(),
					schema: $contactPerson->getSchema()
				),
				uuid: $contactPerson->getUuid(),
				policy: new SavePolicy(silent: true, validation: false)
			)
		);
	}//end persistContactPersonPatch()

	/**
	 * Find a contactpersoon by username, falling back to a case-insensitive email search.
	 *
	 * @param ProfileContactSync $sync The sync.
	 *
	 * @return object|null The contactpersoon entity or null if not found.
	 */
	private function findContactPerson(ProfileContactSync $sync): ?object {
		$contactPerson = $this->findContactPersonByUsername(sync: $sync);
		if ($contactPerson !== null) {
			return $contactPerson;
		}

		return $this->findContactPersonByEmail(sync: $sync);
	}//end findContactPerson()

	/**
	 * Search the contactpersoon whose username is the user id.
	 *
	 * Scoped to the user's organisation (multitenancy), so a contactpersoon of
	 * another organisation with the same username is never updated.
	 *
	 * @param ProfileContactSync $sync The sync.
	 *
	 * @return object|null The first contactpersoon found, or null.
	 */
	private function findContactPersonByUsername(ProfileContactSync $sync): ?object {
		$results = $sync->objectService->searchObjects(
			query: ['@self' => $sync->selfQuery(), 'username' => $sync->userId, '_limit' => 5],
			_rbac: false,
			_multitenancy: true
		);

		if (empty($results) === true) {
			return null;
		}

		if (is_array($results) === true) {
			return reset($results);
		}

		return $results;
	}//end findContactPersonByUsername()

	/**
	 * Search the contactpersoon by e-mail, trying each candidate address in turn.
	 *
	 * @param ProfileContactSync $sync The sync.
	 *
	 * @return object|null The first contactpersoon whose stored address matches, or null.
	 */
	private function findContactPersonByEmail(ProfileContactSync $sync): ?object {
		foreach ($sync->emailCandidates() as $emailCandidate) {
			$contactPerson = $this->findContactPersonWithEmail(sync: $sync, emailCandidate: $emailCandidate);
			if ($contactPerson !== null) {
				return $contactPerson;
			}
		}

		return null;
	}//end findContactPersonByEmail()

	/**
	 * Search the contactpersoon whose stored address is an e-mail candidate.
	 *
	 * `_search` matches case-insensitively; the stored address is verified in
	 * PHP. Scoped to the user's organisation via multitenancy.
	 *
	 * @param ProfileContactSync $sync The sync.
	 * @param string $emailCandidate The address to search for.
	 *
	 * @return object|null The first contactpersoon whose stored address matches, or null.
	 */
	private function findContactPersonWithEmail(ProfileContactSync $sync, string $emailCandidate): ?object {
		$sync->logger->debug(
			'[UserChangedContactSyncListener] Username lookup failed, trying email fallback',
			[
				'userId' => $sync->userId,
				'emailCandidate' => $emailCandidate,
			]
		);

		$results = $this->searchByEmail(sync: $sync, emailCandidate: $emailCandidate);
		if (is_array($results) === false) {
			return null;
		}

		return self::withStoredEmail(results: $results, emailCandidate: $emailCandidate);
	}//end findContactPersonWithEmail()

	/**
	 * Search the contactpersonen for an address, as OpenRegister's search answers it.
	 *
	 * @param ProfileContactSync $sync The sync.
	 * @param string $emailCandidate The address to search for.
	 *
	 * @return mixed The search answer.
	 */
	private function searchByEmail(ProfileContactSync $sync, string $emailCandidate): mixed {
		return $sync->objectService->searchObjects(
			query: ['@self' => $sync->selfQuery(), '_search' => $emailCandidate, '_limit' => 5],
			_rbac: false,
			_multitenancy: true
		);
	}//end searchByEmail()

	/**
	 * The first result whose stored `e-mailadres` (else `email`) equals the candidate, case-insensitively.
	 *
	 * @param array $results The search results.
	 * @param string $emailCandidate The address searched for.
	 *
	 * @return object|null The matching contactpersoon, or null.
	 */
	private static function withStoredEmail(array $results, string $emailCandidate): ?object {
		foreach ($results as $result) {
			$data = $result->getObject();
			$storedEmail = $data['e-mailadres'] ?? $data['email'] ?? '';
			if (strcasecmp((string) $storedEmail, $emailCandidate) === 0) {
				return $result;
			}
		}

		return null;
	}//end withStoredEmail()
}//end class
