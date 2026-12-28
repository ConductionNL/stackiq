<?php

/**
 * The OpenRegister access the offer and offered-usage services share.
 *
 * Both services read an object across several schemas, write it back or
 * delete it as the system (RBAC and multitenancy off), stamp registeredBy
 * from the accepting organisation, and answer an empty page when there is
 * nothing to list. These steps were written out twice; this trait holds them
 * once.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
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

namespace OCA\Stackiq\Service\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectDeletion;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\EmptyListing;
use OCA\Stackiq\Service\OpenRegisterLookup;

/**
 * Shared system reads and writes of the offer services. The using class has
 * $userSession, $logger and $settingsService, and returns its app manager and
 * container from lookupServices().
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
trait OfferObjectAccess {

	/**
	 * Read an object in one register and schema as the system.
	 *
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param string                 $id            The object id.
	 * @param string|int|null        $register      The register id.
	 * @param string|int|null        $schema        The schema id.
	 *
	 * @return ObjectEntityInterface|null
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function findAsSystem(
		ObjectServiceInterface $objectService,
		string $id,
		string|int|null $register,
		string|int|null $schema
	): ?ObjectEntityInterface {
		return $objectService->find(
			id: $id,
			options: new ObjectFindOptions(register: $register, schema: $schema),
			_rbac: false,
			_multitenancy: false
		);
	}//end findAsSystem()

	/**
	 * Write an object back over a stored one, as the system, in the stored one's register and schema.
	 *
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param ObjectEntityInterface  $existing      The stored object.
	 * @param array<string, mixed>   $object        The full payload (saveObject is PUT-semantic).
	 * @param string                 $uuid          The object's uuid.
	 *
	 * @return ObjectEntityInterface The saved object.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function saveOverAsSystem(
		ObjectServiceInterface $objectService,
		ObjectEntityInterface $existing,
		array $object,
		string $uuid
	): ObjectEntityInterface {
		$target = new ObjectFindTarget(register: $existing->getRegister(), schema: $existing->getSchema());
		return $objectService->saveObject(
			object: $object,
			options: new ObjectSaveOptions(target: $target, uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end saveOverAsSystem()

	/**
	 * Delete an object as the system; the object service's register and schema must already be set.
	 *
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param string                 $uuid          The object's uuid.
	 *
	 * @return bool Whether it was deleted.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function deleteAsSystem(ObjectServiceInterface $objectService, string $uuid): bool {
		return $objectService->deleteObject(
			new ObjectDeletion(uuid: $uuid),
			_rbac: false,
			_multitenancy: false
		);
	}//end deleteAsSystem()

	/**
	 * Stamp registeredBy on an object from the accepting organisation's type.
	 *
	 * @param ObjectServiceInterface $objectService    The object service.
	 * @param array<string, mixed>   $objectData       The object.
	 * @param string                 $organisationUuid The accepting organisation.
	 *
	 * @return array<string, mixed> The object with registeredBy set.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function withRegisteredBy(ObjectServiceInterface $objectService, array $objectData, string $organisationUuid): array {
		return (new RegisteredByFromOrganisation(settingsService: $this->settingsService, logger: $this->logger))->apply(
			objectService: $objectService,
			objectData: $objectData,
			organisationUuid: $organisationUuid
		);
	}//end withRegisteredBy()

	/**
	 * The empty listing page, to which a caller may add a `message` or `error`.
	 *
	 * @return array{results: array, total: int, page: int, pages: int, limit: int, offset: int}
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function emptyPage(): array {
		return (new EmptyListing())->page();
	}//end emptyPage()

	/**
	 * The OpenRegister lookups, built from the service's app manager, container, session and logger.
	 *
	 * @return OpenRegisterLookup
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function openRegisterLookup(): OpenRegisterLookup {
		[$appManager, $container] = $this->lookupServices();
		return new OpenRegisterLookup(
			appManager: $appManager,
			container: $container,
			userSession: $this->userSession,
			logger: $this->logger
		);
	}//end openRegisterLookup()

	/**
	 * The app manager and container the lookups need. The using class returns
	 * its own, so those properties are read in the class itself and a static
	 * analyser that sees the class without this trait does not call them unused.
	 *
	 * @return array{0: \OCP\App\IAppManager, 1: \Psr\Container\ContainerInterface}
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	abstract private function lookupServices(): array;
}//end trait
