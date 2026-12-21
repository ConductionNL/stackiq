<?php

/**
 * Module Lookup.
 *
 * Reads one module from OpenRegister by uuid, without RBAC or multitenancy,
 * for background work that runs without a user.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\AppFramework\Db\DoesNotExistException;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Finds a module by uuid in its register and schema.
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */
final class ModuleLookup {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's object service.
	 * @param ObjectTypeLocatorInterface $locator Resolves the module register and schema.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectTypeLocatorInterface $locator,
	) {
	}//end __construct()

	/**
	 * Read the module as it is now.
	 *
	 * @param string $moduleUuid The module.
	 *
	 * @return ObjectEntityInterface|null The module, or null when it no longer exists.
	 *
	 * @throws DoesNotExistException When the module no longer exists (OpenRegister's find() throws rather than returning null).
	 * @throws Throwable When OpenRegister is absent or the read fails.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function find(string $moduleUuid): ?ObjectEntityInterface {
		$objects = $this->container->get(ObjectServiceInterface::class);
		if (($objects instanceof ObjectServiceInterface) === false) {
			throw new RuntimeException('OpenRegister\'s object service is not available');
		}

		return $objects->find(
			id: $moduleUuid,
			options: new ObjectFindOptions(
				register: $this->locator->getRegisterIdForObjectType('module'),
				schema: $this->locator->getSchemaIdForObjectType('module')
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end find()
}//end class
