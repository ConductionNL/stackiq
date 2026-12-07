<?php

/**
 * Stackiq Event Listener
 *
 * This file contains the listener class for handling events from OpenRegister
 * specific to the Stackiq application.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/integriq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectLockedEvent;
use OCA\OpenRegister\Event\ObjectRevertedEvent;
use OCA\OpenRegister\Event\ObjectUnlockedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Kernel\Contracts\ContactpersoonServiceInterface;
use OCA\Stackiq\Kernel\Contracts\GebruikSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Event listener for handling software catalog specific events.
 *
 * This listener handles organization, contact, and user (gebruiker) related events
 * in the software catalog, including user management, email notifications, and
 * user blocking/unblocking functionality.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/integriq
 * @todo     This listener should be moved to the software catalog app.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 */
class StackiqEventListener implements IEventListener {
	/**
	 * The log lines for a contact person (or contactgegevens) update or deletion:
	 * matched, done and failed.
	 */
	private const CONTACT_MESSAGES = [
		'update'   => [
			'contactPerson'   => [
				'Stackiq: Matched contactpersoon schema - processing update',
				'Stackiq: Successfully processed contactpersoon update',
				'Stackiq: Failed to process contactpersoon update',
			],
			'contactgegevens' => [
				'Stackiq: Matched contactgegevens schema - processing update (backward compatibility)',
				'Stackiq: Successfully processed contactgegevens update (as contactpersoon)',
				'Stackiq: Failed to process contactgegevens update',
			],
		],
		'deletion' => [
			'contactPerson'   => [
				'Stackiq: Matched contactpersoon schema - processing deletion',
				'Stackiq: Successfully processed contactpersoon deletion',
				'Stackiq: Failed to process contactpersoon deletion',
			],
			'contactgegevens' => [
				'Stackiq: Matched contactgegevens schema - processing deletion (backward compatibility)',
				'Stackiq: Successfully processed contactgegevens deletion',
				'Stackiq: Failed to process contactgegevens deletion',
			],
		],
	];

	/**
	 * Constructor for StackiqEventListener
	 *
	 * @param ContainerInterface $container DI container for lazy service resolution.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Handles events related to software catalog objects
	 *
	 * DISABLED: All processing is now handled by cron-based OrganizationSyncService
	 * to avoid race conditions and ensure consistent processing.
	 *
	 * @param Event $event The event to handle
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function handle(Event $event): void {
		try {
			$logger = $this->container->get(LoggerInterface::class);
			$contactSvc = $this->container->get(ContactpersoonServiceInterface::class);
			$settingsService = $this->container->get(SettingsServiceInterface::class);

			$logger->info(
				'Stackiq: Processing event',
				[
					'eventType' => get_class($event),
					'timestamp' => date('Y-m-d H:i:s'),
				]
			);

			$this->dispatchEvent(
				event: $event,
				services: ['contactSvc' => $contactSvc, 'settings' => $settingsService, 'logger' => $logger]
			);
		} catch (\Exception $e) {
			try {
				$logger = $this->container->get(LoggerInterface::class);
				$logger->error(
					'Stackiq: Error in event handler',
					[
						'eventType' => get_class($event),
						'exception' => $e->getMessage(),
						'file' => $e->getFile(),
						'line' => $e->getLine(),
						'trace' => $e->getTraceAsString(),
					]
				);
			} catch (\Exception $logException) {
				// Silently fail if logging fails - better than breaking the event system.
			}
		}//end try
	}//end handle()

	/**
	 * Dispatches the supplied event to the matching per-lifecycle handler.
	 *
	 * @param Event $event The event to dispatch.
	 * @param array<string, mixed> $services The contactSvc, settings and logger services.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	private function dispatchEvent(Event $event, array $services): void {
		if ($event instanceof ObjectCreatedEvent) {
			$this->handleObjectCreated(event: $event, services: $services);
			return;
		}

		if ($event instanceof ObjectUpdatedEvent) {
			$this->handleObjectUpdated(event: $event, services: $services);
			return;
		}

		if ($event instanceof ObjectDeletedEvent) {
			$this->handleObjectDeleted(event: $event, services: $services);
			return;
		}

		$this->logIgnoredLifecycleEvent(event: $event, logger: $services['logger']);
	}//end dispatchEvent()

	/**
	 * Log a lock, unlock or revert event, which the listener ignores.
	 *
	 * @param Event           $event  The event.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 */
	private function logIgnoredLifecycleEvent(Event $event, LoggerInterface $logger): void {
		if ($event instanceof ObjectLockedEvent
			|| $event instanceof ObjectUnlockedEvent
			|| $event instanceof ObjectRevertedEvent
		) {
			$logger->debug(
				'Stackiq: Ignoring object lifecycle event',
				[
					'eventType' => get_class($event),
				]
			);
		}
	}//end logIgnoredLifecycleEvent()

	/**
	 * Resolves the catalog schema-id lookup table for the supplied settings service.
	 *
	 * Replaces the four inline `getSchemaIdForObjectType()` calls that previously
	 * lived at the top of each per-lifecycle handler. Returning a normalised
	 * `int|null` map keeps callers from having to repeat the `(int)` cast and the
	 * null guard.
	 *
	 * @param SettingsServiceInterface $settingsService The settings service handle.
	 *
	 * @return array{organization:int|null, contactPerson:int|null, contactgegevens:int|null, usage:int|null}
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	private function resolveCatalogSchemaIds(SettingsServiceInterface $settingsService): array {
		$cast = static function ($raw): ?int {
			if ($raw === null || $raw === '') {
				return null;
			}

			return (int)$raw;
		};

		return [
			'organization' => $cast($settingsService->getSchemaIdForObjectType(objectType: 'organization')),
			'contactPerson' => $cast($settingsService->getSchemaIdForObjectType(objectType: 'contactPerson')),
			'contactgegevens' => $cast($settingsService->getSchemaIdForObjectType(objectType: 'contactgegevens')),
			'usage' => $cast($settingsService->getSchemaIdForObjectType(objectType: 'usage')),
		];
	}//end resolveCatalogSchemaIds()

	/**
	 * Returns true when the supplied status string is the active state (Dutch or English).
	 *
	 * @param string $status The status, lower-cased by caller.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	private function isActiveStatus(string $status): bool {
		return in_array(needle: $status, haystack: ['actief', 'active'], strict: true) === true;
	}//end isActiveStatus()

	/**
	 * Returns true when the supplied object schema matches the configured catalog
	 * schema id (either side may be null).
	 *
	 * @param int $objectSchemaIdInt The object's schema id (already cast).
	 * @param int|null $configured The configured schema id from settings.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	private function matchesSchema(int $objectSchemaIdInt, ?int $configured): bool {
		return $configured !== null && $objectSchemaIdInt === $configured;
	}//end matchesSchema()

	/**
	 * Runs OrganizationSyncService::processSpecificOrganization for the supplied
	 * object, capturing both the success log entry and the structured failure log.
	 *
	 * Extracted from the three lifecycle handlers as part of task 6.4 so the
	 * organisation-sync invocation no longer ships three near-identical try/catch
	 * blocks.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The organisation object.
	 * @param string $phase "creation"/"update"/"deletion".
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	private function runOrganizationSync(
		\OCA\OpenRegister\Db\ObjectEntity $object,
		string $phase,
		LoggerInterface $logger,
	): void {
		$objectId = $object->getUuid();
		try {
			$orgSyncService = $this->container->get(OrganizationSyncServiceInterface::class);
			$result = $orgSyncService->processSpecificOrganization($object);
			$logger->info(
				'Stackiq: Successfully processed organization ' . $phase,
				[
					'objectId' => $objectId,
					'processResult' => $result,
				]
			);
		} catch (\Exception $e) {
			$logger->error(
				'Stackiq: Failed to process organization ' . $phase,
				[
					'objectId' => $objectId,
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try
	}//end runOrganizationSync()

	/**
	 * Runs GebruikSyncService::processSpecificGebruik for the supplied object,
	 * capturing success + failure logs.
	 *
	 * Extracted from the create/update lifecycle handlers as part of task 6.4
	 * so the gebruik-sync invocation no longer ships two near-identical
	 * try/catch blocks.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The gebruik object.
	 * @param string $phase "creation"/"update".
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	private function runGebruikSync(
		\OCA\OpenRegister\Db\ObjectEntity $object,
		string $phase,
		LoggerInterface $logger,
	): void {
		$objectId = $object->getUuid();
		try {
			$gebruikSyncService = $this->container->get(GebruikSyncServiceInterface::class);
			$result = $gebruikSyncService->processSpecificGebruik($object);
			$logger->info(
				'Stackiq: Successfully processed gebruik ' . $phase,
				[
					'objectId' => $objectId,
					'processResult' => $result,
				]
			);
		} catch (\Exception $e) {
			$logger->error(
				'Stackiq: Failed to process gebruik ' . $phase,
				[
					'objectId' => $objectId,
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try
	}//end runGebruikSync()

	/**
	 * Refetches an organisation by uuid, expanding contactpersonen so that
	 * the downstream OrganizationSyncService sees the full contact data.
	 *
	 * Returns null when the lookup fails so the caller can early-skip without
	 * tripping the sync helper. Extracted from {@see handleObjectUpdated()} as
	 * part of task 6.3 — the inline ObjectService::find + log block previously
	 * lived in the middle of the lifecycle handler.
	 *
	 * @param string $objectId The organisation uuid.
	 * @param SettingsServiceInterface $settingsService Settings handle for the register/schema lookup.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return \OCA\OpenRegister\Db\ObjectEntity|null
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function refetchOrganizationWithContactpersonen(
		string $objectId,
		SettingsServiceInterface $settingsService,
		LoggerInterface $logger,
	): ?\OCA\OpenRegister\Db\ObjectEntity {
		try {
			$voorzieningenConfig = $settingsService->getVoorzieningenConfig();
			$register = ($settingsService->getRegisterIdForObjectType(objectType: 'organization') ?? $voorzieningenConfig['register'] ?? '');
			$organizationSchema = ($settingsService->getSchemaIdForObjectType(objectType: 'organization') ?? $voorzieningenConfig['organisatie_schema'] ?? '');

			$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			$orgWithContacts = $objectService->find(
				id: $objectId,
				options: new ObjectFindOptions(
					register: $register,
					schema: $organizationSchema,
					extend: ['contactpersonen']
				),
				_rbac: false,
				_multitenancy: false
			);

			$logger->info(
				'Stackiq: Refetched organization with contactpersonen',
				[
					'objectId' => $objectId,
					'contactpersonenCount' => count(
						$orgWithContacts->getObject()['contactpersonen'] ?? []
					),
				]
			);

			return $orgWithContacts;
		} catch (\Exception $e) {
			$logger->error(
				'Stackiq: Failed to refetch organization with contactpersonen',
				[
					'objectId' => $objectId,
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
			return null;
		}//end try
	}//end refetchOrganizationWithContactpersonen()

	/**
	 * The facts every handler reads off an object, with the services.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity $object The event's object.
	 * @param array<string, mixed> $services The contactSvc, settings and logger services.
	 *
	 * @return array<string, mixed> The object, its id, schema (raw and as int) and register, and the services.
	 */
	private function objectContext(\OCA\OpenRegister\Db\ObjectEntity $object, array $services): array {
		$schemaId = $object->getSchema();
		return $services + [
			'object'      => $object,
			'objectId'    => $object->getUuid(),
			'schemaId'    => $schemaId,
			'schemaIdInt' => (int)$schemaId,
			'registerId'  => $object->getRegister(),
		];
	}//end objectContext()

	/**
	 * Look the catalog schemas up one by one, until one matches the object's schema.
	 *
	 * @param array<string, mixed> $ctx   The object context.
	 * @param array<int, string>   $kinds The catalog object types, in lookup order.
	 *
	 * @return array{kind: string|null, ids: array<string, int|null>} The matching type and the ids looked up.
	 */
	private function firstMatchingSchema(array $ctx, array $kinds): array {
		$ids = [];
		foreach ($kinds as $kind) {
			$ids[$kind] = $ctx['settings']->getSchemaIdForObjectType(objectType: $kind);
			if ($this->matchesSchema(objectSchemaIdInt: $ctx['schemaIdInt'], configured: $ids[$kind]) === true) {
				return ['kind' => $kind, 'ids' => $ids];
			}
		}

		return ['kind' => null, 'ids' => $ids];
	}//end firstMatchingSchema()

	/**
	 * Handles object creation events
	 *
	 * @param ObjectCreatedEvent $event The creation event
	 * @param array<string, mixed> $services The contactSvc, settings and logger services.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function handleObjectCreated(ObjectCreatedEvent $event, array $services): void {
		$object = $event->getObject();
		if ($object === null) {
			$services['logger']->warning('Stackiq: ObjectCreatedEvent received with null object');
			return;
		}

		$ctx = $this->objectContext(object: $object, services: $services);
		$this->logObjectCreation(ctx: $ctx);

		$ids = $this->resolveCatalogSchemaIds(settingsService: $ctx['settings']);
		$this->logCatalogSchemaLookup(ctx: $ctx, ids: $ids);

		$this->onObjectCreated(ctx: $ctx, ids: $ids);
	}//end handleObjectCreated()

	/**
	 * Log the creation being processed.
	 *
	 * @param array<string, mixed> $ctx The object context.
	 *
	 * @return void
	 */
	private function logObjectCreation(array $ctx): void {
		$ctx['logger']->info(
			'Stackiq: Processing object creation',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'schemaIdInt' => $ctx['schemaIdInt'],
				'registerId' => $ctx['registerId'],
				'objectData' => json_encode($ctx['object']->getObject()),
			]
		);
	}//end logObjectCreation()

	/**
	 * Log the catalog schema ids looked up for a created object.
	 *
	 * @param array<string, mixed>     $ctx The object context.
	 * @param array<string, int|null> $ids The catalog schema ids.
	 *
	 * @return void
	 */
	private function logCatalogSchemaLookup(array $ctx, array $ids): void {
		$ctx['logger']->debug(
			'Stackiq: Configuration lookup results',
			[
				'organisatieSchemaId' => $ids['organization'],
				'contactpersoonSchemaId' => $ids['contactPerson'],
				'contactgegevensSchemaId' => $ids['contactgegevens'],
				'gebruikSchemaId' => $ids['usage'],
				'objectSchemaId' => $ctx['schemaIdInt'],
			]
		);
	}//end logCatalogSchemaLookup()

	/**
	 * Hand a created object to the handler of its catalog type.
	 *
	 * @param array<string, mixed>     $ctx The object context.
	 * @param array<string, int|null> $ids The catalog schema ids.
	 *
	 * @return void
	 */
	private function onObjectCreated(array $ctx, array $ids): void {
		match ($this->firstConfiguredKind(ids: $ids, schemaIdInt: $ctx['schemaIdInt'])) {
			'organization' => $this->onOrganisationCreated(ctx: $ctx),
			'contactPerson' => $this->onContactPersonCreated(ctx: $ctx),
			'contactgegevens' => $ctx['logger']->info('Stackiq: Processing contactgegevens creation (deprecated)', ['objectId' => $ctx['objectId']]),
			'usage' => $this->onUsageCreated(ctx: $ctx),
			default => $this->onOtherObjectCreated(ctx: $ctx, ids: $ids),
		};
	}//end onObjectCreated()

	/**
	 * A created object of no catalog type: an organisation profile is handled, anything else logged.
	 *
	 * @param array<string, mixed>     $ctx The object context.
	 * @param array<string, int|null> $ids The catalog schema ids.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function onOtherObjectCreated(array $ctx, array $ids): void {
		if ($this->isOrganisationProfile(ctx: $ctx) === true) {
			$this->onOrganisationProfileChanged(ctx: $ctx + ['oldObject' => null]);
			return;
		}

		$this->logUnhandledCreation(ctx: $ctx, ids: $ids);
	}//end onOtherObjectCreated()

	/**
	 * The first catalog type whose configured schema is the object's schema.
	 *
	 * @param array<string, int|null> $ids         The catalog schema ids, by type.
	 * @param int                     $schemaIdInt The object's schema id.
	 *
	 * @return string|null The type, or null when none matches.
	 */
	private function firstConfiguredKind(array $ids, int $schemaIdInt): ?string {
		foreach ($ids as $type => $configured) {
			if ($this->matchesSchema(objectSchemaIdInt: $schemaIdInt, configured: $configured) === true) {
				return $type;
			}
		}

		return null;
	}//end firstConfiguredKind()

	/**
	 * Log a creation of an object that is not a supported catalog type.
	 *
	 * @param array<string, mixed>     $ctx The object context.
	 * @param array<string, int|null> $ids The catalog schema ids.
	 *
	 * @return void
	 */
	private function logUnhandledCreation(array $ctx, array $ids): void {
		$ctx['logger']->debug(
			'Stackiq: Object creation not handled - not a supported object type',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaIdInt'],
				'registerId' => $ctx['registerId'],
				'supportedSchemas' => $ids,
			]
		);
	}//end logUnhandledCreation()

	/**
	 * A created organisation is synced when it is active.
	 *
	 * A shared organisation's status is read from its profile.
	 *
	 * @param array<string, mixed> $ctx The object context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function onOrganisationCreated(array $ctx): void {
		$status = $this->organisationStatuses(organisation: $ctx['object'], oldOrganisation: null)['status'];
		if ($this->isActiveStatus(status: $status) === false) {
			$ctx['logger']->debug(
				'Stackiq: Skipping non-active organization creation',
				[
					'objectId' => $ctx['objectId'],
					'status' => $status,
				]
			);
			return;
		}

		$ctx['logger']->info(
			'Stackiq: Processing active organization creation',
			[
				'objectId' => $ctx['objectId'],
				'status' => $status,
			]
		);

		$this->runOrganizationSync(object: $ctx['object'], phase: 'creation', logger: $ctx['logger']);
	}//end onOrganisationCreated()

	/**
	 * A created contact person gets processed.
	 *
	 * @param array<string, mixed> $ctx The object context.
	 *
	 * @return void
	 */
	private function onContactPersonCreated(array $ctx): void {
		$ctx['logger']->info('Stackiq: Processing contactpersoon creation', ['objectId' => $ctx['objectId']]);
		$ctx['contactSvc']->processContactpersoon($ctx['object']);
	}//end onContactPersonCreated()

	/**
	 * A created usage gets synced.
	 *
	 * @param array<string, mixed> $ctx The object context.
	 *
	 * @return void
	 */
	private function onUsageCreated(array $ctx): void {
		$ctx['logger']->info('Stackiq: Processing gebruik creation', ['objectId' => $ctx['objectId']]);
		$this->runGebruikSync(object: $ctx['object'], phase: 'creation', logger: $ctx['logger']);
	}//end onUsageCreated()

	/**
	 * Handles object update events
	 *
	 * @param ObjectUpdatedEvent $event The update event
	 * @param array<string, mixed> $services The contactSvc, settings and logger services.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function handleObjectUpdated(ObjectUpdatedEvent $event, array $services): void {
		$object = $event->getNewObject();
		if ($object === null) {
			$services['logger']->warning('Stackiq: ObjectUpdatedEvent received with null object');
			return;
		}

		$ctx = $this->objectContext(object: $object, services: $services) + ['oldObject' => $event->getOldObject()];
		$this->logObjectUpdate(ctx: $ctx);

		if ($this->isOrganisationUpdate(ctx: $ctx) === true) {
			$this->onOrganisationUpdated(ctx: $ctx);
			return;
		}

		$this->onCatalogObjectUpdated(ctx: $ctx);
	}//end handleObjectUpdated()

	/**
	 * Log the update being processed.
	 *
	 * @param array<string, mixed> $ctx The object context, with the old object.
	 *
	 * @return void
	 */
	private function logObjectUpdate(array $ctx): void {
		$ctx['logger']->info(
			'Stackiq: Processing object update',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'schemaIdInt' => $ctx['schemaIdInt'],
				'registerId' => $ctx['registerId'],
				'hasOldObject' => $ctx['oldObject'] !== null,
			]
		);
	}//end logObjectUpdate()

	/**
	 * Hand an updated object that is not an organisation to the handler of its catalog type.
	 *
	 * @param array<string, mixed> $ctx The object context, with the organisation schema id.
	 *
	 * @return void
	 */
	private function onCatalogObjectUpdated(array $ctx): void {
		$match = $this->firstMatchingSchema(ctx: $ctx, kinds: ['contactPerson', 'contactgegevens', 'usage']);
		if ($match['kind'] === 'contactPerson' || $match['kind'] === 'contactgegevens') {
			$this->runContactAction(ctx: $ctx, action: ['phase' => 'update', 'kind' => $match['kind'], 'configured' => $match['ids'][$match['kind']]]);
			return;
		}

		if ($match['kind'] === 'usage') {
			$this->onUsageUpdated(ctx: $ctx, configuredSchemaId: $match['ids']['usage']);
			return;
		}

		if ($this->isOrganisationProfile(ctx: $ctx) === true) {
			$this->onOrganisationProfileChanged(ctx: $ctx);
			return;
		}

		$this->logUnhandledUpdate(ctx: $ctx, ids: $match['ids']);
	}//end onCatalogObjectUpdated()

	/**
	 * An updated usage gets synced.
	 *
	 * @param array<string, mixed> $ctx                The object context.
	 * @param int|null             $configuredSchemaId The configured usage schema id.
	 *
	 * @return void
	 */
	private function onUsageUpdated(array $ctx, ?int $configuredSchemaId): void {
		$ctx['logger']->info(
			'Stackiq: Matched gebruik schema - processing update',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'configuredSchemaId' => $configuredSchemaId,
			]
		);

		$this->runGebruikSync(object: $ctx['object'], phase: 'update', logger: $ctx['logger']);
	}//end onUsageUpdated()

	/**
	 * Log an update of an object that is not a handled catalog type.
	 *
	 * @param array<string, mixed>     $ctx The object context, with the organisation schema id.
	 * @param array<string, int|null> $ids The catalog schema ids looked up.
	 *
	 * @return void
	 */
	private function logUnhandledUpdate(array $ctx, array $ids): void {
		$ctx['logger']->debug(
			'Stackiq: Object update not handled - focusing only on organisatie, contactpersonen, and gebruik',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'schemaIdInt' => $ctx['schemaIdInt'],
				'schemaIdType' => gettype($ctx['schemaId']),
				'registerId' => $ctx['registerId'],
				'handledSchemas' => ['organization' => $ctx['organisationSchemaId']] + $ids,
			]
		);
	}//end logUnhandledUpdate()

	/**
	 * Whether an updated object is an organisation; logs the schema check.
	 *
	 * @param array<string, mixed> $ctx The object context; gets the organisation schema id.
	 *
	 * @return bool True when the object's schema is the organisation schema.
	 */
	private function isOrganisationUpdate(array &$ctx): bool {
		$organisationSchemaId        = $ctx['settings']->getSchemaIdForObjectType(objectType: 'organization');
		$ctx['organisationSchemaId'] = $organisationSchemaId;
		$orgSchemaIdInt = (int)$organisationSchemaId;

		$ctx['logger']->debug(
			'Got organisation schema ID',
			[
				'app' => 'stackiq',
				'organisatieSchemaId' => $organisationSchemaId,
				'organisatieSchemaIdInt' => $orgSchemaIdInt,
			]
		);

		$ctx['logger']->debug(
			'Organization schema check',
			[
				'app' => 'stackiq',
				'objectSchemaId' => $ctx['schemaId'],
				'objectSchemaIdInt' => $ctx['schemaIdInt'],
				'organisatieSchemaId' => $organisationSchemaId,
				'organisatieSchemaIdInt' => $orgSchemaIdInt,
				'matches' => ($ctx['schemaIdInt'] === $orgSchemaIdInt),
			]
		);

		return $this->matchesSchema(objectSchemaIdInt: $ctx['schemaIdInt'], configured: $organisationSchemaId);
	}//end isOrganisationUpdate()

	/**
	 * An updated organisation that just became active is refetched with its contact persons and synced.
	 *
	 * A shared organisation's status is read from its profile, for the old and the new
	 * version alike: a change to its identity alone is no change of status. Its status
	 * changes arrive as profile updates (onOrganisationProfileChanged()).
	 *
	 * @param array<string, mixed> $ctx The object context, with the old object.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function onOrganisationUpdated(array $ctx): void {
		$statuses  = $this->organisationStatuses(organisation: $ctx['object'], oldOrganisation: $ctx['oldObject']);
		$status    = $statuses['status'];
		$oldStatus = $statuses['oldStatus'];

		$becameActive = $this->isActiveStatus(status: $status) === true && $status !== $oldStatus;
		$ctx['logger']->debug(
			'Organization status check',
			[
				'app' => 'stackiq',
				'objectId' => $ctx['objectId'],
				'status' => $status,
				'oldStatus' => $oldStatus,
				'statusChanged' => ($status !== $oldStatus),
				'isActief' => $this->isActiveStatus(status: $status),
				'willProcess' => $becameActive,
			]
		);

		$facts = [
			'objectId' => $ctx['objectId'],
			'status' => $status,
			'schemaId' => $ctx['schemaId'],
		];
		if ($becameActive === false) {
			$ctx['logger']->debug('Stackiq: Skipping non-active organization update', $facts);
			return;
		}

		$ctx['logger']->info('Stackiq: Processing active organization update', $facts);
		$orgWithContacts = $this->refetchOrganizationWithContactpersonen(
			objectId: $ctx['objectId'],
			settingsService: $ctx['settings'],
			logger: $ctx['logger']
		);
		if ($orgWithContacts !== null) {
			$this->runOrganizationSync(object: $orgWithContacts, phase: 'update', logger: $ctx['logger']);
		}
	}//end onOrganisationUpdated()

	/**
	 * Hand an updated or deleted contact person (or contactgegevens) to the contact person service.
	 *
	 * @param array<string, mixed>                                         $ctx    The object context.
	 * @param array{phase: string, kind: string, configured: int|null} $action The phase, the matched type and its configured schema id.
	 *
	 * @return void
	 */
	private function runContactAction(array $ctx, array $action): void {
		[$matched, $done, $failed] = self::CONTACT_MESSAGES[$action['phase']][$action['kind']];
		$ctx['logger']->info(
			$matched,
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'configuredSchemaId' => $action['configured'],
			]
		);

		$call = fn () => $ctx['contactSvc']->handleContactDeletion($ctx['object']);
		if ($action['phase'] === 'update') {
			$call = fn () => $ctx['contactSvc']->handleContactpersoonUpdate(
				contactPersonObject: $ctx['object'],
				oldContactPersonObject: $ctx['oldObject']
			);
		}

		try {
			$call();

			$ctx['logger']->info(
				$done,
				[
					'objectId' => $ctx['objectId'],
					'timestamp' => date('Y-m-d H:i:s'),
				]
			);
		} catch (\Exception $e) {
			$ctx['logger']->error(
				$failed,
				[
					'objectId' => $ctx['objectId'],
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
					'trace' => $e->getTraceAsString(),
				]
			);
		}//end try
	}//end runContactAction()

	/**
	 * Handles object deletion events
	 *
	 * @param ObjectDeletedEvent $event The deletion event
	 * @param array<string, mixed> $services The contactSvc, settings and logger services.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function handleObjectDeleted(ObjectDeletedEvent $event, array $services): void {
		$object = $event->getObject();
		if ($object === null) {
			$services['logger']->warning('Stackiq: ObjectDeletedEvent received with null object');
			return;
		}

		$ctx = $this->objectContext(object: $object, services: $services);
		$ctx['logger']->info(
			'Stackiq: Processing object deletion',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'registerId' => $ctx['registerId'],
				'objectData' => $object->getObject(),
			]
		);

		$match = $this->firstMatchingSchema(ctx: $ctx, kinds: ['organization', 'contactPerson', 'contactgegevens', 'usage']);
		match ($match['kind']) {
			'organization' => $this->onOrganisationDeleted(ctx: $ctx),
			'contactPerson', 'contactgegevens' => $this->runContactAction(
				ctx: $ctx,
				action: ['phase' => 'deletion', 'kind' => $match['kind'], 'configured' => $match['ids'][$match['kind']]]
			),
			'usage' => $this->onUsageDeleted(ctx: $ctx, configured: $match['ids']['usage']),
			default => $ctx['logger']->debug(
				'Stackiq: Object deletion not handled - focusing only on organisatie, contactpersonen, and gebruik',
				[
					'objectId' => $ctx['objectId'],
					'schemaId' => $ctx['schemaId'],
					'registerId' => $ctx['registerId'],
					'handledSchemas' => $match['ids'],
				]
			),
		};
	}//end handleObjectDeleted()

	/**
	 * A deleted organisation gets synced.
	 *
	 * @param array<string, mixed> $ctx The object context.
	 *
	 * @return void
	 */
	private function onOrganisationDeleted(array $ctx): void {
		$ctx['logger']->info('Stackiq: Processing organization deletion', ['objectId' => $ctx['objectId']]);
		$this->runOrganizationSync(object: $ctx['object'], phase: 'deletion', logger: $ctx['logger']);
	}//end onOrganisationDeleted()

	/**
	 * A deleted usage is only logged; it needs no clean-up.
	 *
	 * @param array<string, mixed> $ctx        The object context.
	 * @param int|null             $configured The configured usage schema id.
	 *
	 * @return void
	 */
	private function onUsageDeleted(array $ctx, ?int $configured): void {
		$objectData = $ctx['object']->getObject();
		$ctx['logger']->info(
			'Stackiq: Matched gebruik schema - processing deletion',
			[
				'objectId' => $ctx['objectId'],
				'schemaId' => $ctx['schemaId'],
				'configuredSchemaId' => $configured,
				'consumer' => $objectData['consumer']['name'] ?? 'Unknown',
				'product' => $objectData['product']['name'] ?? 'Unknown',
			]
		);

		$ctx['logger']->info(
			'Stackiq: Gebruik object deleted - no specific cleanup required',
			[
				'objectId' => $ctx['objectId'],
				'timestamp' => date('Y-m-d H:i:s'),
			]
		);
	}//end onUsageDeleted()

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
	 * The lower-cased status of an organisation and of its previous version.
	 *
	 * Read off the organisation itself while organisations are this app's own;
	 * on a shared organisation `status` is a catalogue fact on its profile, joined
	 * on for both versions in one read.
	 *
	 * @param \OCA\OpenRegister\Db\ObjectEntity      $organisation    The organisation.
	 * @param \OCA\OpenRegister\Db\ObjectEntity|null $oldOrganisation Its previous version, if any.
	 *
	 * @return array{status: string, oldStatus: string} The statuses; empty when there is none.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function organisationStatuses(
		\OCA\OpenRegister\Db\ObjectEntity $organisation,
		?\OCA\OpenRegister\Db\ObjectEntity $oldOrganisation,
	): array {
		$uuid     = (string) $organisation->getUuid();
		$versions = [['id' => $uuid] + $organisation->getObject()];
		if ($oldOrganisation !== null) {
			$versions[] = ['id' => $uuid] + $oldOrganisation->getObject();
		}

		$reader = $this->profileReader();
		if ($reader !== null) {
			$versions = $reader->join(organisations: $versions);
		}

		$oldStatus = '';
		if ($oldOrganisation !== null) {
			$oldStatus = self::lowerStatus(data: ($versions[1] ?? []));
		}

		return ['status' => self::lowerStatus(data: ($versions[0] ?? [])), 'oldStatus' => $oldStatus];
	}//end organisationStatuses()

	/**
	 * The lower-cased `status` of an object's data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return string The status, or an empty string when it has none.
	 */
	private static function lowerStatus(array $data): string {
		$status = ($data['status'] ?? '');
		if (is_string($status) === false) {
			return '';
		}

		return strtolower($status);
	}//end lowerStatus()

	/**
	 * Whether the event's object is an organisation profile (`catalogOrganization`).
	 *
	 * Only once organisations resolve to the shared organisation: before that the
	 * catalogue facts live on the organisation and a profile drives nothing.
	 *
	 * @param array<string, mixed> $ctx The object context.
	 *
	 * @return bool True for a profile in the catalogue register.
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function isOrganisationProfile(array $ctx): bool {
		$target = $this->profileReader()?->profileTarget();
		if ($target === null) {
			return false;
		}

		return $ctx['schemaIdInt'] === $target['schema'] && (int) $ctx['registerId'] === $target['register'];
	}//end isOrganisationProfile()

	/**
	 * A shared organisation whose profile just became active is synced.
	 *
	 * Its status is a catalogue fact on the profile, so a status change arrives as
	 * a profile created or updated, not as an organisation update. The organisation
	 * the profile belongs to is read from the register its schema lives in and
	 * synced as an organisation that became active: the sync joins the profile on.
	 *
	 * @param array<string, mixed> $ctx The object context, with the old object (null on creation).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function onOrganisationProfileChanged(array $ctx): void {
		$profile   = $ctx['object']->getObject();
		$status    = self::lowerStatus(data: $profile);
		$oldStatus = '';
		if ($ctx['oldObject'] !== null) {
			$oldStatus = self::lowerStatus(data: $ctx['oldObject']->getObject());
		}

		$organisationUuid = ($profile['organization'] ?? '');
		$facts            = ['objectId' => $ctx['objectId'], 'organization' => $organisationUuid, 'status' => $status, 'oldStatus' => $oldStatus];
		if ($this->isActiveStatus(status: $status) === false || $status === $oldStatus
			|| is_string($organisationUuid) === false || $organisationUuid === ''
		) {
			$ctx['logger']->debug('Stackiq: Skipping organisation profile that did not become active', $facts);
			return;
		}

		$ctx['logger']->info('Stackiq: Processing organisation whose profile became active', $facts);
		$organisation = $this->refetchOrganizationWithContactpersonen(
			objectId: $organisationUuid,
			settingsService: $ctx['settings'],
			logger: $ctx['logger']
		);
		if ($organisation !== null) {
			$this->runOrganizationSync(object: $organisation, phase: 'profile update', logger: $ctx['logger']);
		}
	}//end onOrganisationProfileChanged()
}//end class
