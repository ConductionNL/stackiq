<?php

/**
 * AMEF Config Reader for Stackiq
 *
 * Reads the AMEF register configuration, through ArchiMateService when it is
 * available and from the app config otherwise.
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

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionClass;

/**
 * Reads the AMEF configuration.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class AmefConfigReader {

	/**
	 * The legacy scalar app-config keys, by the key of the structure they fill.
	 *
	 * @var array<string, string>
	 */
	private const LEGACY_KEYS = [
		'register_id' => 'amef_register_id',
		'organizations_schema' => 'amef_organizations_schema',
		'elements_schema' => 'amef_elements_schema',
		'relationships_schema' => 'amef_relationships_schema',
		'views_schema' => 'amef_views_schema',
		'models_schema' => 'amef_models_schema',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $config    The app config holding the AMEF configuration.
	 * @param ContainerInterface $container Resolves ArchiMateService.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Gets the AMEF configuration from ArchiMateService, to avoid duplicating it.
	 *
	 * @return array The AMEF configuration.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function read(): array {
		try {
			// Get ArchiMateService from container to avoid circular dependency.
			$archiMateService = $this->container->get(\OCA\Stackiq\Service\ArchiMateService::class);

			// ArchiMateService's getAmefConfig is private; reflection invokes it
			// (setAccessible() is unnecessary on PHP 8.1+).
			$reflection = new ReflectionClass($archiMateService);
			$method = $reflection->getMethod('getAmefConfig');

			return $method->invoke($archiMateService);
		} catch (\Exception $e) {
			$this->logFailure(error: $e);

			// Fallback to direct config access if ArchiMateService is not available.
			return $this->fromAppConfig();
		}
	}//end read()

	/**
	 * Log that the config could not be read from ArchiMateService.
	 *
	 * @param \Exception $error What was thrown.
	 *
	 * @return void
	 */
	private function logFailure(\Exception $error): void {
		$this->logger->error(
			'SettingsService: Failed to get AMEF config from ArchiMateService',
			[
				'error' => $error->getMessage(),
				'trace' => $error->getTraceAsString(),
			]
		);
	}//end logFailure()

	/**
	 * The stored AMEF configuration, or one built from the legacy scalar keys.
	 *
	 * @return array The AMEF configuration.
	 */
	private function fromAppConfig(): array {
		$config = $this->config->getValueString(AppIdentity::APP_ID, 'amef_config', '{}');
		$decoded = json_decode($config, true);

		if (is_array($decoded) === true) {
			return $decoded;
		}

		// Fallback to individual config values for backward compatibility.
		$legacy = [];
		foreach (self::LEGACY_KEYS as $key => $configKey) {
			$legacy[$key] = $this->config->getValueString(AppIdentity::APP_ID, $configKey, '');
		}

		return $legacy;
	}//end fromAppConfig()
}//end class
