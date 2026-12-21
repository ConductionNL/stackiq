<?php

/**
 * Organisation record lookup for group handling
 *
 * Finds an organisation's OpenRegister object data by UUID, for the
 * organisation-group assignment in GroupHandler.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Finds organisation records in OpenRegister by UUID
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationRecordLookup {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container  Provides the object service and the register config.
	 * @param IAppManager        $appManager Tells whether OpenRegister is installed.
	 * @param LoggerInterface    $logger     Logs a missing configuration.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Resolves the organisation object data for a given organisation UUID.
	 *
	 * Returns null when the register/schema configuration is missing or the
	 * organisatie can't be found.
	 *
	 * @param string $organisationUuid The organisation UUID to resolve
	 *
	 * @return array|null The decoded organisatie object data, or null when not resolvable
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function find(string $organisationUuid): ?array {
		$objectService = $this->objectService();
		$ids           = $this->organisationIds();
		if ($ids === null) {
			$this->logger->warning('Register or schema ID not configured for organisatie.');
			return null;
		}

		$organizationObject = $objectService->find(
			id: $organisationUuid,
			options: new ObjectFindOptions(register: $ids['register'], schema: $ids['schema'])
		);
		if ($organizationObject === null) {
			return null;
		}

		return $organizationObject->getObject();
	}//end find()

	/**
	 * The register and schema ids of the organisation type, or null when either is not configured.
	 *
	 * @return array{register: int, schema: int}|null The ids.
	 */
	private function organisationIds(): ?array {
		$settingsService = $this->container->get(RegisterConfigReaderInterface::class);
		$registerId      = $settingsService->getRegisterIdForObjectType('organization');
		$schemaId        = $settingsService->getSchemaIdForObjectType('organization');
		if ($registerId === null || $schemaId === null) {
			return null;
		}

		return ['register' => $registerId, 'schema' => $schemaId];
	}//end organisationIds()

	/**
	 * The OpenRegister ObjectService.
	 *
	 * @return ObjectServiceInterface The object service.
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 */
	private function objectService(): ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end objectService()
}//end class
