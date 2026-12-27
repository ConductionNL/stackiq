<?php

/**
 * Entry move
 *
 * OpenRegister's move of a catalogue entry to another schema, and the permission
 * check that move asks, for a type change.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\EntryType
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\EntryType;

use OCA\OpenRegister\Service\Object\MoveAddress;
use OCA\OpenRegister\Service\Object\ObjectMove;
use OCA\OpenRegister\Service\Object\PermissionAsk;
use OCA\Stackiq\Service\ObjectSaver;
use OCA\Stackiq\Service\SaveTarget;
use OCA\Stackiq\Service\EntryTypeService;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks OpenRegister whether an entry may move and moves it.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
 */
final class EntryMove {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container   Resolves OpenRegister's mappers, move and permission check.
	 * @param IUserSession       $userSession The caller, who must be allowed on both sides.
	 * @param LoggerInterface    $logger      Logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Whether the caller may update the entry and create in the target schema,
	 * the rights OpenRegister's own move endpoint asks. Fails closed.
	 *
	 * @param array<string, mixed> $context The change.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	public function isAllowed(array $context): bool {
		$user = $this->userSession->getUser();
		try {
			$permissions = $this->container->get(EntryTypeService::PERMISSIONS);
			$asks = $this->permissionAsks(context: $context);
			return $user !== null
				&& $permissions->hasPermission(ask: $asks['update']) === true
				&& $permissions->hasPermission(ask: $asks['create']) === true;
		} catch (Throwable $e) {
			$this->logger->warning('EntryTypeService: the permission check failed', ['exception' => $e->getMessage()]);
			return false;
		}

	}//end isAllowed()

	/**
	 * The two permission questions of a move: update the source entry, create in the target schema.
	 *
	 * @param array<string, mixed> $context The change.
	 *
	 * @return array{update: PermissionAsk, create: PermissionAsk}
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	private function permissionAsks(array $context): array {
		$schemas = $this->container->get(EntryReferences::SCHEMA_MAPPER);
		$entity = $context['entity'];
		// OpenRegister takes one PermissionAsk; a null user is the signed-in one.
		$update = (new PermissionAsk(schema: $schemas->find($context['sourceSchemaId']), action: 'update'))
			->askedBy(userId: null, objectOwner: $entity->getOwner())
			->about(object: $entity, register: null);
		$create = new PermissionAsk(schema: $schemas->find($context['targetSchemaId']), action: 'create');

		return ['update' => $update, 'create' => $create];
	}//end permissionAsks()

	/**
	 * Call OpenRegister's move for the entry.
	 *
	 * @param array<string, mixed> $context The change.
	 * @param object|null          $object  The entry as stored now.
	 *
	 * @return array<string, mixed> OpenRegister's answer.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	public function perform(array $context, ?object $object): array {
		$registers = $this->container->get(EntryReferences::REGISTER_MAPPER);
		$schemas = $this->container->get(EntryReferences::SCHEMA_MAPPER);
		$register = $registers->find($context['registerId']);

		return $this->container->get(EntryTypeService::MOVE)->perform(
			move: new ObjectMove(
				object: $object,
				source: new MoveAddress(register: $register, schema: $schemas->find($context['sourceSchemaId'])),
				target: new MoveAddress(register: $register, schema: $schemas->find($context['targetSchemaId'])),
				actor: (string)$this->userSession->getUser()?->getUID(),
			)
		);

	}//end perform()

	/**
	 * Save the entry's data at its current address.
	 *
	 * @param array<string, mixed> $context The change.
	 * @param array<string, mixed> $data    The data to store.
	 * @param array<string, bool>  $checks  The checks to set; one left out keeps the service default.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-change-entry-type/specs/entry-type-change/spec.md#requirement-req-etc-001-an-entry-changes-type-and-keeps-its-identity
	 */
	public function saveInPlace(array $context, array $data, array $checks=[]): void {
		$saver = new ObjectSaver();
		$saver->save(
			objectService: $context['objects'],
			object: $data,
			target: new SaveTarget(register: $context['registerId'], schema: $context['sourceSchemaId'], uuid: $context['preview']['uuid']),
			checks: $checks
		);

	}//end saveInPlace()
}//end class
