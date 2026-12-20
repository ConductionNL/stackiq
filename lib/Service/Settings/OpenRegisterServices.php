<?php

/**
 * OpenRegister Services for Stackiq
 *
 * Resolves OpenRegister's object, register, configuration and register
 * resolver services from the container, moved out of CatalogueLocator.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Hands out OpenRegister's services while OpenRegister is installed.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class OpenRegisterServices {

	/**
	 * The unique identifier for the OpenRegister application
	 *
	 * @var string The ID of the OpenRegister app
	 */
	private const OPENREGISTER_APP_ID = 'openregister';

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager Tells whether OpenRegister is installed.
	 * @param ContainerInterface $container  Resolves the OpenRegister services.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Checks if OpenRegister is installed and meets version requirements
	 *
	 * @param string|null $minVersion Minimum required version
	 *
	 * @return bool True if OpenRegister is installed and meets version requirements
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function isInstalled(?string $minVersion): bool {
		if ($this->appManager->isInstalled(appId: self::OPENREGISTER_APP_ID) === false) {
			return false;
		}

		if ($minVersion === null) {
			return true;
		}

		$currentVersion = $this->appManager->getAppVersion(self::OPENREGISTER_APP_ID);
		return version_compare($currentVersion, $minVersion, '>=');
	}//end isInstalled()

	/**
	 * Checks if OpenRegister is enabled
	 *
	 * @return bool True if OpenRegister is enabled
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function isEnabled(): bool {
		return $this->appManager->isEnabledForUser(self::OPENREGISTER_APP_ID);
	}//end isEnabled()

	/**
	 * Attempts to retrieve the OpenRegister service from the container
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null The OpenRegister service if available
	 *
	 * @throws \RuntimeException If the service is not available
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function objectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end objectService()

	/**
	 * Get the OpenRegister RegisterService.
	 *
	 * @return \OCA\OpenRegister\Service\RegisterService|null The RegisterService instance or null if not available.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function registerService(): ?\OCA\OpenRegister\Service\RegisterService {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\RegisterService');
		}

		throw new RuntimeException('OpenRegister RegisterService is not available.');
	}//end registerService()

	/**
	 * Attempts to retrieve the Configuration service from the container
	 *
	 * @return \OCA\OpenRegister\Service\ConfigurationService|null The Configuration service if available
	 *
	 * @throws \RuntimeException If the service is not available
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function configurationService(): ?\OCA\OpenRegister\Service\ConfigurationService {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			return $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
		}

		throw new RuntimeException('Configuration service is not available.');
	}//end configurationService()

	/**
	 * Attempts to retrieve the RegisterResolverService from the container.
	 *
	 * The resolver centralises `<context>_register` / `<context>_schema` / `<context>_property`
	 * config-key reads so per-install admin overrides (and request-scoped caching + tenant
	 * awareness) behave identically across consumer apps. Returns `null` when OpenRegister
	 * is not installed, or when the OR version pre-dates the resolver class (graceful
	 * fallback — callers must consult their existing `getValueString` path in that case).
	 *
	 * @return \OCA\OpenRegister\Service\RegisterResolverService|null The resolver or null.
	 *
	 * @spec openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
	 */
	public function registerResolverService(): ?\OCA\OpenRegister\Service\RegisterResolverService {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === false) {
			return null;
		}

		if (class_exists('\OCA\OpenRegister\Service\RegisterResolverService') === false) {
			// OR is installed but pre-dates the resolver (shipped on OR development 2026-06-12,
			// commit 50a6a0afc). Caller falls back to the legacy IAppConfig path.
			return null;
		}

		try {
			return $this->container->get('OCA\OpenRegister\Service\RegisterResolverService');
		} catch (\Throwable $e) {
			// Container resolution may fail in test contexts where OR services are not wired.
			return null;
		}
	}//end registerResolverService()
}//end class
