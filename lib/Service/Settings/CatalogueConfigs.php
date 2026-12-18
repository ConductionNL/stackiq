<?php

/**
 * Catalogue Configs for Stackiq
 *
 * The stored voorzieningen and AMEF register configurations and the
 * voorzieningen register id, moved out of CatalogueLocator.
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

/**
 * Reads and stores the register configurations.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class CatalogueConfigs {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $config     The app config holding the register configuration.
	 * @param ContainerInterface $container  Resolves ArchiMateService for the AMEF configuration.
	 * @param LoggerInterface    $logger     The logger.
	 * @param CatalogueLocator   $locator    Forgets the cached schema and register ids after a write.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly CatalogueLocator $locator,
	) {
	}//end __construct()

	/**
	 * Gets the configured register ID for the voorzieningen register
	 *
	 * @param callable $organizationRegister Gives the catalogue's organization register id, or null: fn (): ?int.
	 *
	 * @return int|null The register ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function voorzieningenRegisterId(callable $organizationRegister): ?int {
		return (new VoorzieningenRegisterLookup(config: $this->config, logger: $this->logger))->find(
			organizationRegister: fn (): ?int => $organizationRegister()
		);
	}//end voorzieningenRegisterId()

	/**
	 * Get Voorzieningen configuration as JSON object
	 *
	 * @return array The voorzieningen configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getVoorzieningenConfig(): array {
		$config = $this->config->getValueString(AppIdentity::APP_ID, 'voorzieningen_config', '{}');
		$decoded = json_decode($config, true);

		// Backward compatibility: build minimal structure from legacy scalar keys.
		if (is_array($decoded) === false) {
			$decoded = [
				'register' => $this->config->getValueString(
					AppIdentity::APP_ID,
					'voorzieningen_register',
					''
				),
				'organisatie_schema' => $this->config->getValueString(
					AppIdentity::APP_ID,
					'voorzieningen_organisatie_schema',
					''
				),
				'contactpersoon_schema' => $this->config->getValueString(
					AppIdentity::APP_ID,
					'voorzieningen_contactpersoon_schema',
					''
				),
			];
		}

		// Normalize to the new, clean structure: no *_source or *_register keys,.
		// include all known schema keys, and accept legacy 'voorzieningen_*_schema' fallbacks.
		return (new VoorzieningenConfigNormalizer())->normalize(input: $decoded);
	}//end getVoorzieningenConfig()

	/**
	 * Set Voorzieningen configuration as JSON object
	 *
	 * @param array $config The voorzieningen configuration.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function setVoorzieningenConfig(array $config): void {
		// Clear cache since voorzieningen config affects schema and register IDs.
		$this->locator->clearConfigurationCache();

		// Persist only normalized structure.
		$normalized = (new VoorzieningenConfigNormalizer())->normalize(input: $config);
		$jsonConfig = json_encode($normalized, JSON_PRETTY_PRINT);
		$this->config->setValueString(AppIdentity::APP_ID, 'voorzieningen_config', $jsonConfig);
	}//end setVoorzieningenConfig()

	/**
	 * Gets AMEF configuration using ArchiMateService to avoid code duplication
	 *
	 * @return array The AMEF configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getAmefConfig(): array {
		return (new AmefConfigReader(config: $this->config, container: $this->container, logger: $this->logger))->read();
	}//end getAmefConfig()

	/**
	 * Set AMEF configuration as JSON object
	 *
	 * @param array $config The AMEF configuration.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function setAmefConfig(array $config): void {
		$jsonConfig = json_encode($config, JSON_PRETTY_PRINT);
		$this->config->setValueString(AppIdentity::APP_ID, 'amef_config', $jsonConfig);

		// Clear configuration cache when AMEF config is updated.
		$this->locator->clearConfigurationCache();

		$this->logger->debug(
			'SettingsService: AMEF configuration updated and cache cleared',
			[
				'config_keys' => array_keys($config),
				'cache_cleared' => true,
			]
		);
	}//end setAmefConfig()
}//end class
