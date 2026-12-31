<?php

/**
 * Contactgegevens writer for Software Catalog organisations.
 *
 * Turns the contact persons listed on an organisation into contactgegevens
 * objects: finds the one that already exists for an email and organisation,
 * builds its payload and role list, and saves it. Split out of the
 * OrganizationHandler, which keeps the group and hierarchy work.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use Exception;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Writes the contactgegevens of an organisation's contact persons.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ContactgegevensWriter {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $_container  Resolves OpenRegister's object service.
	 * @param IAppManager        $_appManager Tells whether OpenRegister is installed.
	 * @param LoggerInterface    $_logger     Logs skipped contacts and writes.
	 */
	public function __construct(
		private readonly ContainerInterface $_container,
		private readonly IAppManager $_appManager,
		private readonly LoggerInterface $_logger,
	) {
	}//end __construct()

	/**
	 * The OpenRegister object service, when OpenRegister is installed.
	 *
	 * @return ObjectServiceInterface The service.
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function objectService(): ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->_appManager->getInstalledApps()) === true) {
			return $this->_container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end objectService()

	/**
	 * Upsert the contactgegevens of every listed contact person, skipping (and logging) a failing one.
	 *
	 * @param array<int|string,mixed> $contactpersonen The contact persons listed on the organisation.
	 * @param string|int              $organizationUuid The organisation UUID.
	 *
	 * @return array The created or updated contactgegevens objects.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function upsertEachContact(array $contactpersonen, string|int $organizationUuid): array {
		$processedContacts = [];
		$objectService     = $this->objectService();

		foreach ($contactpersonen as $index => $contactPerson) {
			$contact = ['contactPerson' => $contactPerson, 'index' => $index, 'organizationUuid' => $organizationUuid];
			try {
				$processedContacts[] = $this->upsertContactgegevens(contact: $contact, objectService: $objectService);
			} catch (Exception $e) {
				$this->logContactFailure(exception: $e, contact: $contact);
			}
		}

		return $processedContacts;
	}//end upsertEachContact()

	/**
	 * Log that one contact person of an organisation could not be processed.
	 *
	 * @param Exception          $exception What went wrong.
	 * @param array<string,mixed> $contact   Keyed by contactPerson, index and organizationUuid.
	 *
	 * @return void
	 */
	private function logContactFailure(Exception $exception, array $contact): void {
		$this->_logger->error(
			'Failed to process contactPerson: ' . $exception->getMessage(),
			[
				'organizationId' => $contact['organizationUuid'],
				'contactpersoonIndex' => $contact['index'],
				'contactPerson' => $contact['contactPerson'],
				'exception' => $exception,
			]
		);

	}//end logContactFailure()

	/**
	 * Create or update the contactgegevens record of one contact person of an organisation.
	 *
	 * @param array<string,mixed> $contact       Keyed by contactPerson (as listed on the organisation), index (its
	 *                                           position in the list) and organizationUuid.
	 * @param object              $objectService OpenRegister's object service.
	 *
	 * @return object The saved contactgegevens object.
	 *
	 * @throws Exception When the register is not configured or the save fails.
	 */
	private function upsertContactgegevens(array $contact, object $objectService): object {
		[$registerId, $schemaId] = $this->contactgegevensTarget();
		$contact                += [
			'email'                   => $this->contactEmail(contactPerson: $contact['contactPerson']),
			'objectService'           => $objectService,
			'registerId'              => $registerId,
			'contactgegevensSchemaId' => $schemaId,
		];

		// Check if contactgegevens object already exists for this email + organization.
		$contact['existing'] = $this->findExistingContactgegevens(parts: $contact);

		$this->logUpsert(contact: $contact);

		return $this->saveContactgegevens(parts: $contact);
	}//end upsertContactgegevens()

	/**
	 * Save the contactgegevens payload of one contact person and log the outcome.
	 *
	 * @param array $parts Keyed by contactPerson, index, organizationUuid, email, existing, objectService, registerId,
	 *                     contactgegevensSchemaId.
	 *
	 * @return object The saved contactgegevens object.
	 */
	private function saveContactgegevens(array $parts): object {
		$saver                 = new ObjectSaver();
		$place                 = ['register' => $parts['registerId'], 'schema' => $parts['contactgegevensSchemaId']];
		$place['uuid']         = $parts['existing']?->getUuid();
		$contactObject = $saver->save(
			objectService: $parts['objectService'],
			object: $this->contactgegevensPayload(contact: $parts),
			target: $saver->target(place: $place)
		);

		// SaveObject() returns a non-nullable entity and throws on failure; no null guard needed.
		$this->logUpserted(parts: $parts, saved: $contactObject);

		return $contactObject;
	}//end saveContactgegevens()

	/**
	 * Resolve the register and schema that hold the contactgegevens.
	 *
	 * @return array{0: mixed, 1: mixed} The register ID and the contactgegevens schema ID.
	 *
	 * @throws Exception When the register is not configured.
	 */
	private function contactgegevensTarget(): array {
		$settingsService = $this->_container->get(RegisterConfigReaderInterface::class);
		$schemaId        = $settingsService->getSchemaIdForObjectType('contactgegevens');
		$registerId      = $settingsService->getVoorzieningenRegisterId();

		if ($registerId === null) {
			throw new Exception('Voorzieningen register ID not configured');
		}

		return [$registerId, $schemaId];
	}//end contactgegevensTarget()

	/**
	 * Log that a contactgegevens record is about to be created or updated.
	 *
	 * @param array<string,mixed> $contact Keyed as saveContactgegevens: contactgegevensSchemaId, organizationUuid, index,
	 *                                     email and the stored `existing` record, if any.
	 *
	 * @return void
	 */
	private function logUpsert(array $contact): void {
		$existing   = $contact['existing'];
		$message    = 'Updating existing contactgegevens object';
		$existingId = $existing?->getId();
		if ($existing === null) {
			$message = 'Creating new contactgegevens object';
		}

		$context = [
			'contactgegevensSchemaId' => $contact['contactgegevensSchemaId'],
			'organizationUuid' => $contact['organizationUuid'],
			'contactpersoonIndex' => $contact['index'],
			'email' => $contact['email'],
		];
		$this->_logger->info($message, ($context + ['existingId' => $existingId]));

	}//end logUpsert()

	/**
	 * Log that a contactgegevens record was created or updated.
	 *
	 * @param array  $parts Keyed as saveContactgegevens: organizationUuid, index, email and the stored `existing` record, if any.
	 * @param object $saved The saved record.
	 *
	 * @return void
	 */
	private function logUpserted(array $parts, object $saved): void {
		$message = 'Updated existing contactgegevens from contactpersoon';
		$action  = 'update';
		if ($parts['existing'] === null) {
			$message = 'Created new contactgegevens from contactpersoon';
			$action  = 'create';
		}

		$context = [
			'organizationId' => $parts['organizationUuid'],
			'contactpersoonIndex' => $parts['index'],
			'email' => $parts['email'],
		];
		// UUID, not getId(): getId() is not on ObjectEntityInterface (ADR-084).
		$this->_logger->info($message, ($context + ['contactgegevensId' => $saved->getUuid(), 'action' => $action]));

	}//end logUpserted()

	/**
	 * The contactgegevens payload for one contact person of an organisation.
	 *
	 * An existing record keeps its username, which is set when the user is created.
	 *
	 * @param array<string,mixed> $contact Keyed by contactPerson (as listed on the organisation), index (its position in
	 *                                     the list, the first one is the first contact), organizationUuid and the stored
	 *                                     `existing` contactgegevens record, if any.
	 *
	 * @return array<string,mixed> The payload.
	 */
	private function contactgegevensPayload(array $contact): array {
		$contactRole = ($contact['contactPerson']['role'] ?? '');

		return $this->contactPersonFields(contactPerson: $contact['contactPerson']) + [
			'role' => $contactRole,
			// Link to organization.
			'organisation' => $contact['organizationUuid'],
			'roles' => $this->mapRoleToRoles(role: $contactRole, isFirstContact: ($contact['index'] === 0)),
			// Set when the user is created.
			'username' => ($contact['existing']?->getObject()['username'] ?? ''),
		];

	}//end contactgegevensPayload()

	/**
	 * The name and contact fields of a contact person, as the contactgegevens schema holds them.
	 *
	 * @param array<string,mixed> $contactPerson The contact person as listed on the organisation.
	 *
	 * @return array<string,mixed> The fields.
	 */
	private function contactPersonFields(array $contactPerson): array {
		return [
			// Required by OpenRegister.
			'title' => $this->buildContactPersonTitle(contactPerson: $contactPerson),
			'voornaam' => ($contactPerson['voornaam'] ?? ''),
			'tussenvoegsel' => ($contactPerson['tussenvoegsel'] ?? ''),
			'achternaam' => ($contactPerson['achternaam'] ?? ''),
			'telefoon' => ($contactPerson['telefoon'] ?? ''),
			'email' => $this->contactEmail(contactPerson: $contactPerson),
		];

	}//end contactPersonFields()

	/**
	 * The email address of a contact person, from `email` or else `e-mailadres`.
	 *
	 * @param array<string,mixed> $contactPerson The contact person as listed on the organisation.
	 *
	 * @return string The address, empty when there is none.
	 */
	private function contactEmail(array $contactPerson): string {
		return ($contactPerson['email'] ?? $contactPerson['e-mailadres'] ?? '');

	}//end contactEmail()

	/**
	 * Finds existing contactgegevens object for a given email and organization.
	 *
	 * @param array $parts Keyed by email, organizationUuid, objectService, registerId, contactgegevensSchemaId: The email address to
	 *                     search for; The organization UUID; The object service; The register ID; The contactgegevens schema ID.
	 *
	 * @return object|null The existing contactgegevens object or null if not found
	 */
	private function findExistingContactgegevens(array $parts): ?object {
		try {
			if (empty($parts['email']) === true || empty($parts['organizationUuid']) === true) {
				return null;
			}

			$existingObjects = $this->searchContactgegevens(parts: $parts);

			if (empty($existingObjects) === false) {
				$this->_logger->info(
					'Found existing contactgegevens object',
					[
						'email' => $parts['email'],
						'organizationUuid' => $parts['organizationUuid'],
						'existingId' => $existingObjects[0]->getUuid(),
						'totalFound' => count($existingObjects),
					]
				);
				// Return the first match.
				return $existingObjects[0];
			}

			return null;
		} catch (Exception $e) {
			$this->_logger->error(
				'Failed to find existing contactgegevens: ' . $e->getMessage(),
				[
					'email' => $parts['email'],
					'organizationUuid' => $parts['organizationUuid'],
					'exception' => $e,
				]
			);
			return null;
		}//end try
	}//end findExistingContactgegevens()

	/**
	 * Search the contactgegevens of one email address within one organisation.
	 *
	 * @param array $parts The same keyed parts as findExistingContactgegevens.
	 *
	 * @return array The matching objects.
	 */
	private function searchContactgegevens(array $parts): array {
		return $parts['objectService']->findAll(
			config: [
				'filters' => [
					'email' => $parts['email'],
					'organisation' => $parts['organizationUuid'],
				],
				'_register' => $parts['registerId'],
				'_schema' => $parts['contactgegevensSchemaId'],
			]
		);
	}//end searchContactgegevens()

	/**
	 * Gets all available roles in the system.
	 *
	 * @return array Array of all available roles
	 */
	private function getAllAvailableRoles(): array {
		return [
			'Functioneel-beheerder',
			'Aanbod-beheerder',
			'Gebruik-beheerder',
			'Gebruik-raadpleger',
			'VNG-raadpleger',
			// Add beheerder role for group assignment.
			'maintainer',
		];
	}//end getAllAvailableRoles()

	/**
	 * Maps functie (job function) to appropriate roles.
	 *
	 * @param string $role The job function
	 * @param bool $isFirstContact Whether this is the first contact in the organization
	 *
	 * @return array Array of roles
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isFirstContact is a simple role-assignment toggle
	 */
	private function mapRoleToRoles(string $role, bool $isFirstContact = false): array {
		// If this is the first contact, give them all available roles.
		if ($isFirstContact === true) {
			$this->_logger->info('Assigning all roles to first contact', ['role' => $role]);
			return $this->getAllAvailableRoles();
		}

		$role = strtolower(trim($role));

		// Default role mappings based on common job functions.
		$roleMapping = [
			'ceo' => ['Functioneel-beheerder', 'Aanbod-beheerder'],
			'manager' => ['Functioneel-beheerder', 'Gebruik-beheerder'],
			'maintainer' => ['Gebruik-beheerder', 'maintainer'],
			'administrator' => ['Functioneel-beheerder'],
			'inkoper' => ['Gebruik-beheerder'],
			'procurement' => ['Gebruik-beheerder'],
			'raadpleger' => ['Gebruik-raadpleger'],
			'viewer' => ['Gebruik-raadpleger'],
			'vng' => ['VNG-raadpleger'],
		];

		// Check for specific matches.
		foreach ($roleMapping as $key => $roles) {
			if (strpos(haystack: $role, needle: $key) !== false) {
				return $roles;
			}
		}

		// Default role for unknown functions.
		return ['Gebruik-raadpleger'];
	}//end mapFunctieToRoles()

	/**
	 * Builds a human-readable title for a contactpersoon row.
	 *
	 * Prefers `voornaam + tussenvoegsel + achternaam` (joined with single
	 * spaces); falls back to the email address; final fallback is the literal
	 * "Contact Person". Extracted from {@see processContactpersonen()} as part
	 * of task 8.1.
	 *
	 * @param array<string, mixed> $contactPerson The raw contactpersoon payload.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-8
	 */
	private function buildContactPersonTitle(array $contactPerson): string {
		$parts = array_filter(
			[
				$contactPerson['voornaam'] ?? '',
				$contactPerson['tussenvoegsel'] ?? '',
				$contactPerson['achternaam'] ?? '',
			]
		);

		if (empty($parts) === false) {
			return implode(' ', $parts);
		}

		return $contactPerson['email'] ?? 'Contact Person';
	}//end buildContactpersoonTitle()
}//end class
