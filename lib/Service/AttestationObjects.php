<?php

/**
 * The attestation objects in OpenRegister, as the answer service reads and writes them.
 *
 * Requests are searched and saved without RBAC; an entry is read with or
 * without it, as the caller says. The ObjectService is resolved once, and
 * an object type that is not configured is refused.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * OpenRegister access for the attestation answers.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 */
final class AttestationObjects {

	/**
	 * The most requests one search reads.
	 */
	private const REQUEST_LIMIT = 1000;

	/**
	 * OpenRegister's ObjectService, once resolved.
	 *
	 * @var ObjectServiceInterface|null
	 */
	private ?ObjectServiceInterface $objectServiceCache = null;

	/**
	 * Constructor.
	 *
	 * @param ObjectTypeLocatorInterface $locator   Register and schema per object type.
	 * @param ContainerInterface         $container Resolves OpenRegister's ObjectService.
	 */
	public function __construct(
		private readonly ObjectTypeLocatorInterface $locator,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * OpenRegister's ObjectService, resolved once.
	 *
	 * @return ObjectServiceInterface
	 *
	 * @throws RuntimeException When OpenRegister is not available.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function objectService(): ObjectServiceInterface {
		if ($this->objectServiceCache !== null) {
			return $this->objectServiceCache;
		}

		try {
			$service = $this->container->get(ObjectServiceInterface::class);
		} catch (Throwable $e) {
			$service = null;
		}

		if (($service instanceof ObjectServiceInterface) === false) {
			throw new RuntimeException('OpenRegister is not available');
		}

		$this->objectServiceCache = $service;
		return $service;
	}//end objectService()

	/**
	 * The register and schema ids of an object type.
	 *
	 * @param string $type The object type.
	 *
	 * @return array{0: int, 1: int}
	 *
	 * @throws RuntimeException When the type is not configured.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function location(string $type): array {
		$register = $this->locator->getRegisterIdForObjectType($type);
		$schema   = $this->locator->getSchemaIdForObjectType($type);
		if ($register === null || $schema === null) {
			throw new RuntimeException($type . ' is not configured');
		}

		return [(int) $register, (int) $schema];
	}//end location()

	/**
	 * One object, or null when it does not exist or cannot be read.
	 *
	 * @param array{0: int, 1: int, 2: bool} $location The register id, the schema id and whether RBAC and multitenancy apply.
	 * @param string                         $id       The object id.
	 *
	 * @return ObjectEntityInterface|null
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function findOrNull(array $location, string $id): ?ObjectEntityInterface {
		[$register, $schema, $rbac] = $location;
		try {
			return $this->objectService()->find(
				id: $id,
				options: new ObjectFindOptions(register: $register, schema: $schema),
				_rbac: $rbac,
				_multitenancy: $rbac
			);
		} catch (Throwable $e) {
			return null;
		}
	}//end findOrNull()

	/**
	 * Requests matching the filters, by id, without RBAC.
	 *
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return array<string, array<string, mixed>>
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function requests(array $filters): array {
		[$register, $schema] = $this->location(type: 'attestationRequest');
		$found = $this->objectService()->searchObjects(
			query: array_merge(['register' => $register, 'schema' => $schema, '_limit' => self::REQUEST_LIMIT], $filters),
			_rbac: false,
			_multitenancy: false
		);

		$requests = [];
		foreach ((array) $found as $object) {
			$request = $this->requestOf(object: $object);
			if ($request !== null) {
				$requests[$request[0]] = $request[1];
			}
		}

		return $requests;
	}//end requests()

	/**
	 * The id and data of a found object, or null when it is no entity or has no id.
	 *
	 * @param mixed $object One search result.
	 *
	 * @return array{0: string, 1: array<string, mixed>}|null
	 */
	private function requestOf(mixed $object): ?array {
		if (($object instanceof ObjectEntityInterface) === false) {
			return null;
		}

		$data = (array) $object->getObject();
		$id   = (string) ($object->getUuid() ?? ($data['id'] ?? ''));
		if ($id === '') {
			return null;
		}

		return [$id, $data];
	}//end requestOf()

	/**
	 * Save one object without RBAC and return it with its id.
	 *
	 * @param string               $type   The object type.
	 * @param array<string, mixed> $object The object.
	 * @param string               $uuid   Its id.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function save(string $type, array $object, string $uuid): array {
		$saved = $this->objectService()->saveObject(
			object: $object,
			options: $this->saveOptions(type: $type, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);

		return ['id' => $uuid] + (array) $saved->getObject();
	}//end save()

	/**
	 * Save one object without RBAC, for a caller that does not need it back.
	 *
	 * @param string               $type   The object type.
	 * @param array<string, mixed> $object The object.
	 * @param string               $uuid   Its id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function store(string $type, array $object, string $uuid): void {
		$this->objectService()->saveObject(
			object: $object,
			options: $this->saveOptions(type: $type, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end store()

	/**
	 * Save an entry whole, with or without RBAC and multitenancy.
	 *
	 * @param array{0: int, 1: int, 2: bool} $location The register id, the schema id and whether RBAC and multitenancy apply.
	 * @param string                         $id       The entry id.
	 * @param array<string, mixed>           $data     The entry.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function saveEntry(array $location, string $id, array $data): void {
		[$register, $schema, $rbac] = $location;
		$this->objectService()->saveObject(
			object: $data,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $id),
			_rbac: $rbac,
			_multitenancy: $rbac
		);
	}//end saveEntry()

	/**
	 * The save options for one object of a type: its register, schema and id.
	 *
	 * @param string $type The object type.
	 * @param string $uuid Its id.
	 *
	 * @return ObjectSaveOptions
	 */
	private function saveOptions(string $type, string $uuid): ObjectSaveOptions {
		[$register, $schema] = $this->location(type: $type);

		return new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema), uuid: $uuid);
	}//end saveOptions()
}//end class
