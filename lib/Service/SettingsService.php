<?php

/**
 * Service for handling settings-related operations in the Stackiq.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: 1.0.0
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkBatchDefaults;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\EmailTemplateDefaults;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\Settings\SeedNaturalKeys;
use OCA\Stackiq\Service\Settings\SettingsObjectCounts;
use OCA\Stackiq\Service\Settings\VoorzieningenConfigNormalizer;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;

/**
 * Service for handling settings-related operations in the Stackiq.
 *
 * Provides functionality for retrieving, saving, and loading settings,
 * as well as managing configuration for different object types.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: 1.0.0
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.StaticAccess)             — Transport::fromDsn is Symfony Mailer's static factory pattern
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class SettingsService implements RegisterConfigReaderInterface, SettingsServiceInterface {

	/**
	 * The application name for identification and configuration purposes
	 *
	 * @var string The name of the app
	 */
	private string $appName;


	/**
	 * SettingsService constructor
	 *
	 * @param CatalogueLocator $catalogue Where the catalogue lives in OpenRegister.
	 * @param IAppConfig $config App configuration interface
	 * @param RoleGroupSettings $roleGroupSettings The role group lists.
	 * @param ContainerInterface $container Container for dependency injection
	 * @param IAppManager $appManager App manager interface
	 * @param LoggerInterface $logger Logger interface
	 * @param IGroupManager $groupManager Group manager interface
	 * @param IL10N $l10n Localization service, used for the
	 *                    user-facing register-verification warning text
	 *                    surfaced via getConfigurationStatus().
	 * @param EmailSettings $emailSettings The stored e-mail settings and templates.
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly IAppConfig $config,
		private readonly RoleGroupSettings $roleGroupSettings,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly LoggerInterface $logger,
		private readonly IGroupManager $groupManager,
		private readonly IL10N $l10n,
		private readonly EmailSettings $emailSettings,
	) {
		$this->appName = 'stackiq';
	}//end __construct()

	/**
	 * Whether OpenRegister is installed in at least the given version.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @param string|null $minVersion Minimum required version
	 *
	 * @return bool
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function isOpenRegisterInstalled(?string $minVersion = CatalogueLocator::MIN_OPENREGISTER_VERSION): bool {
		return $this->catalogue->isOpenRegisterInstalled(minVersion: $minVersion);
	}//end isOpenRegisterInstalled()

	/**
	 * OpenRegister's object service.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectServiceInterface|null
	 *
	 * @throws \RuntimeException If the service is not available
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getObjectService(): ?\OCA\OpenRegister\Contract\ObjectServiceInterface {
		return $this->catalogue->getObjectService();
	}//end getObjectService()

	/**
	 * The configured schema id of an object type.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @param string $objectType The object type
	 *
	 * @return int|null
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getSchemaIdForObjectType(string $objectType): ?int {
		return $this->catalogue->getSchemaIdForObjectType(objectType: $objectType);
	}//end getSchemaIdForObjectType()

	/**
	 * The configured register id of an object type.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @param string $objectType The object type
	 *
	 * @return int|null
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getRegisterIdForObjectType(string $objectType): ?int {
		return $this->catalogue->getRegisterIdForObjectType(objectType: $objectType);
	}//end getRegisterIdForObjectType()

	/**
	 * Clear the cached schema and register ids.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function clearConfigurationCache(): void {
		$this->catalogue->clearConfigurationCache();
	}//end clearConfigurationCache()

	/**
	 * The configured voorzieningen register id.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @return int|null
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getVoorzieningenRegisterId(): ?int {
		return $this->catalogue->getVoorzieningenRegisterId();
	}//end getVoorzieningenRegisterId()

	/**
	 * The voorzieningen register configuration.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @return array
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getVoorzieningenConfig(): array {
		return $this->catalogue->getVoorzieningenConfig();
	}//end getVoorzieningenConfig()

	/**
	 * The AMEF register configuration.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @return array
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getAmefConfig(): array {
		return $this->catalogue->getAmefConfig();
	}//end getAmefConfig()

	/**
	 * Store the AMEF register configuration.
	 *
	 * Delegates to CatalogueLocator until every caller uses it directly.
	 *
	 * @param array $config The AMEF configuration.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function setAmefConfig(array $config): void {
		$this->catalogue->setAmefConfig(config: $config);
	}//end setAmefConfig()
	/**
	 * Retrieve the current settings
	 *
	 * @return array The current settings configuration
	 *
	 * @throws \RuntimeException If settings retrieval fails
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function getSettings(): array {
		$data = [];
		$data['registerTypes'] = $this->settingsRegisterTypes();

		// Deprecated: For backward compatibility only - use registerTypes instead.
		$data['objectTypes'] = [
			'organization',
			'contact',
		];

		$data['openRegisters'] = false;
		$data['availableRegisters'] = [];

		// Check if the OpenRegister service is available.
		try {
			if ($this->catalogue->getObjectService() !== null) {
				$data['openRegisters'] = true;
				$data['availableRegisters'] = $this->loadAvailableRegisters();
			}
		} catch (\RuntimeException $e) {
			// Service not available, continue with default values.
			$this->logger->info('OpenRegister service not available', ['exception' => $e->getMessage()]);
		}//end try

		$defaults = $this->settingsDefaults(registerTypes: $data['registerTypes'], objectTypes: $data['objectTypes']);

		// Old individual config keys are kept only for backward compatibility during migration.
		try {
			foreach ($defaults as $key => $defaultValue) {
				$data['configuration'][$key] = $this->config->getValueString($this->appName, $key, $defaultValue);
			}

			// Add catalog location.
			$data['catalogLocation'] = $this->getCatalogLocation();

			return $data;
		} catch (\Exception $e) {
			throw new \RuntimeException('Failed to retrieve settings: ' . $e->getMessage());
		}
	}//end getSettings()

	/**
	 * The register-specific configuration: register name, description and object types.
	 *
	 * @return array<string, array<string, mixed>> Register types keyed by register
	 */
	private function settingsRegisterTypes(): array {
		return [
			'amef' => [
				'name' => 'AMEF',
				'description' => 'AMEF register for architectural elements',
				'objectTypes' => ['organization', 'element', 'relation', 'view', 'model', 'property', 'property-definition'],
			],
			'voorzieningen' => [
				'name' => 'Voorzieningen',
				'description' => 'Voorzieningen register for software catalog services',
				'objectTypes' => [
					'sector',
					'suite',
					'catalogService',
					'vulnerability',
					'contactPerson',
					'organization',
					'usage',
					'catalogContract',
					'connection',
					'software-review',
					'module',
					'compliancy',
					'moduleVersion',
					'sbomComponent',
				],
			],
		];
	}//end settingsRegisterTypes()

	/**
	 * The default value of every settings key, for the register types and the legacy object types.
	 *
	 * @param array<string, array<string, mixed>> $registerTypes Register types keyed by register
	 * @param array<int, string>                  $objectTypes   Legacy object types
	 *
	 * @return array<string, string> Default values keyed by settings key
	 */
	private function settingsDefaults(array $registerTypes, array $objectTypes): array {
		$defaults = [];
		foreach ($registerTypes as $registerType => $config) {
			foreach ($config['objectTypes'] as $objectType) {
				$defaults = array_merge($defaults, $this->objectTypeDefaults(prefix: "{$registerType}_{$objectType}"));
			}
		}

		foreach ($objectTypes as $type) {
			$defaults = array_merge($defaults, $this->objectTypeDefaults(prefix: $type));
		}

		return $defaults;
	}//end settingsDefaults()

	/**
	 * The three default settings of one object type: source, schema and register.
	 *
	 * @param string $prefix The setting key prefix of the object type
	 *
	 * @return array<string,string> The defaults keyed by setting name
	 */
	private function objectTypeDefaults(string $prefix): array {
		return [
			"{$prefix}_source" => 'openregister',
			"{$prefix}_schema" => '',
			"{$prefix}_register" => '',
		];
	}//end objectTypeDefaults()

	/**
	 * Load the registers with their schemas, without the schema properties.
	 *
	 * @return array The registers, empty when OpenRegister fails internally
	 */
	private function loadAvailableRegisters(): array {
		try {
			$rawRegisters = array_map(
				static function ($register) {
					if (is_object($register) === true && method_exists($register, 'jsonSerialize') === true) {
						return $register->jsonSerialize();
					}

					return (array)$register;
				},
				$this->catalogue->getRegisterService()->findAll()
			);

			$schemaMap = $this->fetchSchemaMap(registers: $rawRegisters);

			return array_map(
				fn ($register) => $this->withoutSchemaProperties(register: $this->withSchemaDetails(register: $register, schemaMap: $schemaMap)),
				$rawRegisters
			);
		} catch (\TypeError $e) {
			// Handle OpenRegister internal errors (e.g. RegisterMapper parameter issues).
			$this->logger->warning(
				'OpenRegister internal error - using empty registers list',
				[
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		} catch (\Exception $e) {
			// Handle any other OpenRegister errors.
			$this->logger->warning(
				'OpenRegister getRegisters() failed - using empty registers list',
				[
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}//end try

		return [];
	}//end loadAvailableRegisters()

	/**
	 * Batch fetch the schemas the registers reference by id.
	 *
	 * @param array  $registers      The registers as arrays
	 * @param string $failureMessage Warning logged when the schema mapper fails
	 *
	 * @return array Serialized schemas keyed by schema id
	 */
	private function fetchSchemaMap(array $registers, string $failureMessage = 'Failed to batch fetch schemas'): array {
		$schemaIds = [];
		foreach ($registers as $register) {
			foreach (($register['schemas'] ?? []) as $schema) {
				if (is_int($schema) === true || is_numeric($schema) === true) {
					$schemaIds[] = (int)$schema;
				}
			}
		}

		$schemaMap = [];
		if (empty($schemaIds) === true) {
			return $schemaMap;
		}

		try {
			$schemaMapper = $this->container->get(\OCA\OpenRegister\Db\SchemaMapper::class);
			foreach ($schemaMapper->findMultipleOptimized(array_unique($schemaIds)) as $schema) {
				$schemaMap[$schema->getId()] = $schema->jsonSerialize();
			}
		} catch (\Exception $e) {
			$this->logger->warning($failureMessage, ['error' => $e->getMessage()]);
		}

		return $schemaMap;
	}//end fetchSchemaMap()

	/**
	 * Replace the schema ids of a register with the pre-fetched schema details.
	 *
	 * @param array $register  The register as array
	 * @param array $schemaMap Serialized schemas keyed by schema id
	 *
	 * @return array The register with its schema details
	 */
	private function withSchemaDetails(array $register, array $schemaMap): array {
		if (isset($register['schemas']) === false || is_array($register['schemas']) === false) {
			return $register;
		}

		$schemaDetails = [];
		foreach ($register['schemas'] as $schema) {
			if (is_array($schema) === true && isset($schema['slug']) === true) {
				// Schema is already a full object.
				$schemaDetails[] = $schema;
			}

			// An id; never true for the full objects above.
			if ((is_int($schema) === true || is_numeric($schema) === true) && isset($schemaMap[(int)$schema]) === true) {
				$schemaDetails[] = $schemaMap[(int)$schema];
			}
		}

		return array_replace($register, ['schemas' => $schemaDetails]);
	}//end withSchemaDetails()

	/**
	 * Drop the properties field from every schema of a register, for a cleaner response.
	 *
	 * @param array $register The register as array
	 *
	 * @return array The register without schema properties
	 */
	private function withoutSchemaProperties(array $register): array {
		if (isset($register['schemas']) === false || is_array($register['schemas']) === false) {
			return $register;
		}

		$register['schemas'] = array_map(
			static function ($schema) {
				if (is_array($schema) === true) {
					return array_diff_key($schema, ['properties' => true]);
				}

				return $schema;
			},
			$register['schemas']
		);

		return $register;
	}//end withoutSchemaProperties()

	/**
	 * Update the settings configuration
	 *
	 * @param array $data The settings data to update
	 *
	 * @return array The updated settings configuration
	 *
	 * @throws \RuntimeException If settings update fails
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function updateSettings(array $data): array {
		try {
			// Update each setting in the configuration.
			foreach ($data as $key => $value) {
				// Skip empty keys.
				if (empty($key) === true) {
					$this->logger->warning('Skipping empty key in updateSettings', ['value' => $value]);
					continue;
				}

				$stringValue = $this->settingValueAsString(value: $value);

				$this->config->setValueString($this->appName, $key, $stringValue);
				// Retrieve the updated value to confirm the change.
				$data[$key] = $this->config->getValueString($this->appName, $key);
			}//end foreach

			$this->logger->info('Settings updated successfully', ['updatedKeys' => array_keys($data)]);

			return $data;
		} catch (\Exception $e) {
			throw new \RuntimeException('Failed to update settings: ' . $e->getMessage());
		}//end try
	}//end updateSettings()

	/**
	 * A setting value as the string setValueString stores: arrays and objects as JSON, anything else cast.
	 *
	 * @param mixed $value The setting value.
	 *
	 * @return string The string to store.
	 */
	private function settingValueAsString(mixed $value): string {
		if (is_array($value) === true || is_object($value) === true) {
			return (string)json_encode($value);
		}

		return (string)$value;
	}//end settingValueAsString()

	/**
	 * Attempts to auto-configure registers and schemas
	 *
	 * @return array The updated configuration
	 *
	 * @throws \RuntimeException If auto-configuration fails
	 */

	/**
	 * Auto-configure settings based on available registers and schemas
	 * This method now uses the consolidated auto-configuration logic
	 *
	 * @param bool $force Whether to force reload regardless of version.
	 *
	 * @return array The auto-configuration results.
	 *
	 * @throws \RuntimeException If auto-configuration fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $force is a simple re-import toggle
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function autoConfigure(bool $force = false): array {
		return $this->performConsolidatedAutoConfiguration(force: $force);
	}//end autoConfigure()

	/**
	 * Auto-configures settings specifically after importing the softwarecatalogus_register_magic.json
	 *
	 * This method looks for the voorzieningen register and automatically configures
	 * ALL schemas using the new consolidated configuration format, and creates required user groups.
	 *
	 * @return array The updated configuration
	 *
	 * @throws \RuntimeException If auto-configuration fails
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function autoConfigureAfterImport(): array {
		try {
			// Check if auto-configuration has already been completed.
			$autoConfigCompleted = $this->config->getValueString(
				$this->appName,
				'auto_config_completed',
				'false'
			) === 'true';
			if ($autoConfigCompleted === true) {
				$this->logger->info('Auto-configuration already completed, skipping');
				return [];
			}

			$this->logger->info('Starting comprehensive auto-configuration after import');

			// Step 1: Create required user groups.
			$this->logger->info('Creating required user groups');
			$this->createRequiredUserGroups();
			$this->logger->info('User groups created successfully');

			// Step 2: Configure Voorzieningen using the consolidated method.
			$this->logger->info('Running voorzieningen auto-configuration');
			$voorzieningenResult = $this->configureVoorzieningen();

			if ($voorzieningenResult['success'] === false) {
				$this->logger->warning('Voorzieningen auto-configuration failed', ['message' => $voorzieningenResult['message'] ?? 'Unknown error']);
				return [];
			}

			$this->logger->info(
				'Voorzieningen auto-configuration completed successfully',
				[
					'configured' => $voorzieningenResult['configured'] ?? [],
				]
			);

			$optionalResults = $this->configureOptionalSteps();

			// Mark auto-configuration as completed.
			$this->config->setValueString($this->appName, 'auto_config_completed', 'true');
			$this->logger->info('Comprehensive auto-configuration marked as completed');

			// Return the consolidated configuration result.
			return [
				'voorzieningen' => $voorzieningenResult,
				'amef' => $optionalResults['amef'],
				'opencatalogi' => $optionalResults['opencatalogi'],
				'user_groups_created' => true,
			];
		} catch (\Exception $e) {
			throw new \RuntimeException('Failed to auto-configure after import: ' . $e->getMessage());
		}//end try
	}//end autoConfigureAfterImport()

	/**
	 * Runs the auto-configuration steps that may legitimately find nothing to do.
	 *
	 * @return array The AMEF and OpenCatalogi results, keyed amef and opencatalogi.
	 */
	private function configureOptionalSteps(): array {
		$this->logger->info('Running AMEF auto-configuration');
		$amefResult = $this->configureAmef();
		$this->logOptionalStepOutcome(result: $amefResult, step: ['label' => 'AMEF', 'fallback' => 'No AMEF register found']);

		$this->logger->info('Running OpenCatalogi auto-configuration');
		$openCatalogiResult = $this->configureOpenCatalogi();
		$step = ['label' => 'OpenCatalogi', 'fallback' => 'OpenCatalogi not installed or not needed'];
		$this->logOptionalStepOutcome(result: $openCatalogiResult, step: $step);

		return ['amef' => $amefResult, 'opencatalogi' => $openCatalogiResult];
	}//end configureOptionalSteps()

	/**
	 * Log the outcome of an optional auto-configuration step.
	 *
	 * @param array                 $result The step result with a success flag
	 * @param array{label: string, fallback: string} $step The step name used in the log line, and the message used when the step gave none
	 *
	 * @return void
	 */
	private function logOptionalStepOutcome(array $result, array $step): void {
		if (($result['success'] ?? false) === true) {
			$this->logger->info($step['label'].' auto-configuration completed successfully', ['configured' => $result['configured'] ?? []]);
			return;
		}

		$this->logger->info($step['label'].' auto-configuration not completed', ['message' => $result['message'] ?? $step['fallback']]);
	}//end logOptionalStepOutcome()

	/**
	 * Configure OpenCatalogi app settings for pages, menus, and themes
	 *
	 * This method automatically configures the opencatalogi app to use the correct
	 * schema and register IDs for pages, menus, and themes from the publication register.
	 *
	 * @return array Configuration result with success status and configured settings
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function configureOpenCatalogi(): array {
		$result = [
			'success' => false,
			'message' => '',
			'configured' => [],
		];

		try {
			// Check if opencatalogi app is installed.
			if (in_array('opencatalogi', $this->appManager->getInstalledApps()) === false) {
				$result['message'] = 'OpenCatalogi app is not installed';
				return $result;
			}

			// Get OpenRegister services.
			$schemaMapper = $this->container->get('OCA\OpenRegister\Db\SchemaMapper');
			$registerMapper = $this->container->get('OCA\OpenRegister\Db\RegisterMapper');

			$publicationRegister = $this->findPublicationRegister(registerMapper: $registerMapper);

			if ($publicationRegister === null) {
				$result['message'] = 'Publication register not found';
				return $result;
			}

			$registerId = (string)$publicationRegister->getId();

			$themeSchemaId = $this->findThemeSchemaId(schemaMapper: $schemaMapper, registerId: $registerId);

			$configured = $this->storeThemeConfiguration(registerId: $registerId, themeSchemaId: $themeSchemaId);

			$result['message'] = 'No page/menu/theme schemas with data found';
			if (empty($configured) === false) {
				$result['success'] = true;
				$result['configured'] = $configured;
				$result['message'] = 'OpenCatalogi configured successfully';
				$this->logger->info('OpenCatalogi configuration set', $configured);
			}
		} catch (\Exception $e) {
			$result['message'] = 'Failed to configure OpenCatalogi: ' . $e->getMessage();
			$this->logger->error('OpenCatalogi configuration failed', ['exception' => $e->getMessage()]);
		}//end try

		return $result;
	}//end configureOpenCatalogi()

	/**
	 * Points OpenCatalogi at the theme schema and register, when there is a theme schema.
	 *
	 * @param string      $registerId    The publication register id.
	 * @param string|null $themeSchemaId The theme schema id, or null when there is none.
	 *
	 * @return array<string, string> The settings written; empty when there is no theme schema.
	 */
	private function storeThemeConfiguration(string $registerId, ?string $themeSchemaId): array {
		if ($themeSchemaId === null) {
			return [];
		}

		$this->config->setValueString('opencatalogi', 'theme_schema', $themeSchemaId);
		$this->config->setValueString('opencatalogi', 'theme_register', $registerId);

		return [
			'theme_schema' => $themeSchemaId,
			'theme_register' => $registerId,
		];
	}//end storeThemeConfiguration()

	/**
	 * Finds the register OpenCatalogi publishes into, by its slug.
	 *
	 * @param object $registerMapper OpenRegister's register mapper.
	 *
	 * @return object|null The register, or null when there is none.
	 */
	private function findPublicationRegister(object $registerMapper): ?object {
		$publicationRegister = null;
		$registers = $registerMapper->findAll();
		foreach ($registers as $register) {
			if ($register->getSlug() === 'publication') {
				$publicationRegister = $register;
				break;
			}
		}

		return $publicationRegister;
	}//end findPublicationRegister()

	/**
	 * Finds the theme schema that holds data in the magic mapper tables of a register.
	 *
	 * @param object $schemaMapper OpenRegister's schema mapper.
	 * @param string $registerId   The publication register id.
	 *
	 * @return string|null The schema id, or null when no theme schema has data.
	 */
	private function findThemeSchemaId(object $schemaMapper, string $registerId): ?string {
		// Find the theme schema that has data in magic mapper tables.
		//
		// `page` and `menu` were here too, until opencatalogi retired its CMS
		// and those moved to Portaliq. Writing `page_schema` / `menu_schema`
		// into opencatalogi's app config now points it at schemas that no
		// longer exist there, which reads as a configured integration and
		// resolves to nothing.
		$schemas = $schemaMapper->listSchemas(
			search: new SchemaSearchConditions(),
			page: new SchemaPage(query: new ListQuery(limit: ListQuery::UNBOUNDED), multitenancy: true)
		);
		$themeSchemaId = null;

		foreach ($schemas as $schema) {
			$slug = $schema->getSlug();
			$schemaId = $schema->getId();

			// Check if this schema has a magic mapper table with data for register 1.
			$tableName = 'oc_openregister_table_' . $registerId . '_' . $schemaId;

			// Try to find schemas that have actual data.
			if ($slug === 'theme' && $themeSchemaId === null) {
				if ($this->tableHasData(tableName: $tableName) === true) {
					$themeSchemaId = (string)$schemaId;
				}
			}
		}//end foreach

		return $themeSchemaId;
	}//end findThemeSchemaId()

	/**
	 * Check if a database table exists and has data
	 *
	 * @param string $tableName The table name to check
	 *
	 * @return bool True if table exists and has data
	 */
	private function tableHasData(string $tableName): bool {
		try {
			$connection = $this->container->get('OCP\IDBConnection');
			$sql = "SELECT COUNT(*) as cnt FROM {$tableName} WHERE _deleted IS NULL LIMIT 1";
			$stmt = $connection->executeQuery($sql);
			$row = $stmt->fetch();
			return ($row !== false && (int)$row['cnt'] > 0);
		} catch (\Exception $e) {
			// Table doesn't exist or other error.
			return false;
		}
	}//end tableHasData()

	/**
	 * Checks if all required object types are configured
	 *
	 * @return bool True if all object types have schemas configured
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function isFullyConfigured(): bool {
		// Use contactpersoon instead of contact to match the actual schema naming.
		$objectTypes = ['organization', 'contactPerson'];

		foreach ($objectTypes as $type) {
			$schemaId = $this->catalogue->getSchemaIdForObjectType(objectType: $type);
			if ($schemaId === null) {
				return false;
			}
		}

		return true;
	}//end isFullyConfigured()

	/**
	 * Gets configuration status for each object type
	 *
	 * @return array Configuration status information
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getConfigurationStatus(): array {
		return [
			'organization' => $this->buildObjectTypeStatusEntry(objectType: 'organization'),
			'contact' => $this->buildObjectTypeStatusEntry(objectType: 'contactPerson'),
			'registerVerification' => $this->getRegisterVerificationStatus(),
		];
	}//end getConfigurationStatus()

	/**
	 * Reads back the most recent register-verification result persisted by
	 * persistRegisterVerificationStatus() (register-import-reliability),
	 * so a no-op or partial import is visible in the settings status
	 * payload rather than looking identical to a fully successful one.
	 *
	 * @return array{
	 *     ok: bool,
	 *     checked: bool,
	 *     missingSchemas: array<int, string>,
	 *     unresolvedObjectTypes: array<int, string>,
	 *     message: string|null
	 * }
	 *
	 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-read-and-persist-every-configuration-domain-req-002
	 */
	protected function getRegisterVerificationStatus(): array {
		$unchecked = [
			'ok' => true,
			'checked' => false,
			'missingSchemas' => [],
			'unresolvedObjectTypes' => [],
			'message' => null,
		];

		$raw = $this->config->getValueString($this->appName, 'register_verification_status', '');
		if ($raw === '') {
			return $unchecked;
		}

		$decoded = json_decode($raw, true);
		if (is_array($decoded) === false) {
			return $unchecked;
		}

		$ok = ($decoded['ok'] ?? true) === true;

		$missingSchemas = [];
		if (is_array($decoded['missingSchemas'] ?? null) === true) {
			$missingSchemas = $decoded['missingSchemas'];
		}

		$unresolvedObjectTypes = [];
		if (is_array($decoded['unresolvedObjectTypes'] ?? null) === true) {
			$unresolvedObjectTypes = $decoded['unresolvedObjectTypes'];
		}

		$message = null;
		if ($ok === false) {
			$message = $this->l10n->t(
				'The most recent register import did not fully reach OpenRegister — some schemas or '
				. 'object types could not be verified. Re-run the import or check the server log for details.'
			);
		}

		return [
			'ok' => $ok,
			'checked' => true,
			'missingSchemas' => $missingSchemas,
			'unresolvedObjectTypes' => $unresolvedObjectTypes,
			'message' => $message,
		];
	}//end getRegisterVerificationStatus()

	/**
	 * Builds a single object-type status entry (configured/schemaId/registerId).
	 *
	 * Extracted from getConfigurationStatus() (W31 method-decomposition 1.5) —
	 * collapses the duplicated three-line "lookup + array literal" block that
	 * was repeated per object type.
	 *
	 * @param string $objectType Schema object type slug ('organization',
	 *                           'contactPerson', etc.)
	 *
	 * @return array{configured: bool, schemaId: ?int, registerId: ?int}
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-1-5
	 */
	private function buildObjectTypeStatusEntry(string $objectType): array {
		$schemaId = $this->catalogue->getSchemaIdForObjectType(objectType: $objectType);
		$registerId = $this->catalogue->getRegisterIdForObjectType(objectType: $objectType);

		return [
			'configured' => (empty($schemaId) === false && empty($registerId) === false),
			'schemaId' => $schemaId,
			'registerId' => $registerId,
		];
	}//end buildObjectTypeStatusEntry()

	/**
	 * Initializes the app with all required components
	 *
	 * @param string|null $minOrVersion Minimum required OpenRegister version
	 *
	 * @return array The initialization results
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function initialize(?string $minOrVersion = CatalogueLocator::MIN_OPENREGISTER_VERSION): array {
		$startTime = microtime(true);
		$results = [
			'openRegister' => false,
			'autoConfigured' => false,
			'fullyConfigured' => false,
			'settingsLoaded' => false,
			'configurationImported' => false,
			'autoConfigAfterImport' => false,
			'errors' => [],
			'warnings' => [],
			'timing' => [],
		];

		$this->logger->info('SettingsService: Starting initialization', ['minOpenRegisterVersion' => $minOrVersion]);

		try {
			if ($this->checkOpenRegister(results: $results, minOrVersion: $minOrVersion) === false) {
				return $results;
			}

			$this->initializeLoadSettings(results: $results);
			$this->initializeAutoConfigure(results: $results);
			$this->initializeFinish(results: $results, startTime: $startTime);
		} catch (\Exception $e) {
			$error = 'Initialization failed: ' . $e->getMessage();
			$results['errors'][] = $error;
			$this->logger->error(
				'SettingsService: ' . $error,
				[
					'exception' => $e,
					'trace' => $e->getTraceAsString(),
				]
			);
		}//end try

		return $results;
	}//end initialize()

	/**
	 * Checks that OpenRegister is installed at the minimum version and enabled, and records the outcome.
	 *
	 * @param array       $results      The initialization results, updated in place.
	 * @param string|null $minOrVersion Minimum required OpenRegister version
	 *
	 * @return bool True when OpenRegister is available
	 */
	private function checkOpenRegister(array &$results, ?string $minOrVersion): bool {
		$checkStart = microtime(true);

		$error = $this->openRegisterProblem(minOrVersion: $minOrVersion);
		if ($error !== null) {
			$results['errors'][] = $error;
			$this->logger->error('SettingsService: ' . $error);
			return false;
		}

		$results['openRegister'] = true;
		$results['timing']['openregister_check'] = (string) round((microtime(true) - $checkStart) * 1000.0, 2) . 'ms';

		$this->logger->info('SettingsService: OpenRegister is available');

		return true;
	}//end checkOpenRegister()

	/**
	 * Says why OpenRegister cannot be used: not installed at the minimum version, or not enabled.
	 *
	 * @param string|null $minOrVersion Minimum required OpenRegister version
	 *
	 * @return string|null The problem, or null when OpenRegister is available
	 */
	private function openRegisterProblem(?string $minOrVersion): ?string {
		if ($this->catalogue->isOpenRegisterInstalled(minVersion: $minOrVersion) === false) {
			return 'OpenRegister is not installed or does not meet minimum version requirements';
		}

		if ($this->catalogue->isOpenRegisterEnabled() === false) {
			return 'OpenRegister is not enabled';
		}

		return null;
	}//end openRegisterProblem()

	/**
	 * Loads the settings from file when they are out of date and records the outcome.
	 *
	 * @param array $results The initialization results, updated in place.
	 *
	 * @return void
	 */
	private function initializeLoadSettings(array &$results): void {
		// Load settings from file if needed (do this first).
		$loadStart = microtime(true);
		try {
			$this->loadSettingsWhenOutOfDate(results: $results);
		} catch (\Exception $e) {
			$error = 'Settings loading failed: ' . $e->getMessage();
			$results['errors'][] = $error;
			$this->logger->error('SettingsService: ' . $error, ['exception' => $e]);
		}//end try

		$results['timing']['settings_load'] = (string) round((microtime(true) - $loadStart) * 1000.0, 2) . 'ms';
	}//end initializeLoadSettings()

	/**
	 * Loads the settings from file when they are out of date.
	 *
	 * @param array $results The initialization results, updated in place.
	 *
	 * @return void
	 *
	 * @throws \Exception When the settings cannot be loaded.
	 */
	private function loadSettingsWhenOutOfDate(array &$results): void {
		if ($this->shouldLoadSettings() !== true) {
			$results['settingsLoaded'] = true;
			// Already up to date.
			$this->logger->info('SettingsService: Settings already up to date');
			return;
		}

		$this->logger->info('SettingsService: Loading settings from file');
		$loadResult = $this->loadSettings();
		$results['settingsLoaded'] = true;
		$results['configurationImported'] = empty($loadResult['stackiq_imported']) === false;
		$this->logger->info('SettingsService: Settings loaded successfully', ['imported' => $results['configurationImported']]);
	}//end loadSettingsWhenOutOfDate()

	/**
	 * Auto-configures the app after import when it is not fully configured, and records the outcome.
	 *
	 * @param array $results The initialization results, updated in place.
	 *
	 * @return void
	 */
	private function initializeAutoConfigure(array &$results): void {
		// Try auto-configuration after import if not already configured.
		$autoConfigStart = microtime(true);
		$fullyConfigured = $this->isFullyConfigured();
		if ($fullyConfigured !== false) {
			$this->logger->info('SettingsService: App is already fully configured');
		}

		if ($fullyConfigured === false) {
			$this->logger->info('SettingsService: App not fully configured, attempting auto-configuration');

			try {
				$this->runAutoConfiguration(results: $results);
			} catch (\Exception $e) {
				$error = 'Auto-configuration failed: ' . $e->getMessage();
				$results['errors'][] = $error;
				$this->logger->error('SettingsService: ' . $error, ['exception' => $e]);
			}//end try
		}//end if

		$results['timing']['auto_config'] = (string) round((microtime(true) - $autoConfigStart) * 1000.0, 2) . 'ms';
	}//end initializeAutoConfigure()

	/**
	 * Applies the post-import auto-configuration, or the general one when that yields nothing.
	 *
	 * @param array $results The initialization results, updated in place.
	 *
	 * @return void
	 */
	private function runAutoConfiguration(array &$results): void {
		// First try the post-import auto-configuration (more specific).
		$afterImport = $this->applyConfiguration(
			configuration: $this->autoConfigureAfterImport(),
			label: 'Auto-configuration after import'
		);
		if ($afterImport === true) {
			$results['autoConfigAfterImport'] = true;
			$results['autoConfigured'] = true;
			return;
		}

		// Fallback to general auto-configuration.
		$this->logger->info('SettingsService: Post-import auto-config yielded no results, trying general auto-config');
		if ($this->applyConfiguration(configuration: $this->autoConfigure(), label: 'General auto-configuration') === true) {
			$results['autoConfigured'] = true;
		}
	}//end runAutoConfiguration()

	/**
	 * Saves a found configuration and logs which settings it set.
	 *
	 * @param array  $configuration The configuration found, empty when none was found.
	 * @param string $label         The configuration's name in the log message.
	 *
	 * @return bool True when there was a configuration to save
	 */
	private function applyConfiguration(array $configuration, string $label): bool {
		if (empty($configuration) === true) {
			return false;
		}

		$this->updateSettings(data: $configuration);
		$this->logger->info(
			'SettingsService: ' . $label . ' successful',
			[
				'configuration' => array_keys($configuration),
			]
		);

		return true;
	}//end applyConfiguration()

	/**
	 * Records the final configuration status, a warning when it is incomplete, and the timing.
	 *
	 * @param array $results   The initialization results, updated in place.
	 * @param float $startTime When initialization started.
	 *
	 * @return void
	 */
	private function initializeFinish(array &$results, float $startTime): void {
		// Final configuration status check.
		$results['fullyConfigured'] = $this->isFullyConfigured();

		if ($results['fullyConfigured'] === false) {
			$warning = 'App is not fully configured after initialization. Manual configuration may be required.';
			$results['warnings'][] = $warning;
			$this->logger->warning(
				'SettingsService: ' . $warning,
				[
					'configStatus' => $this->getConfigurationStatus(),
				]
			);
		}

		$results['timing']['total'] = (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms';

		$this->logger->info(
			'SettingsService: Initialization completed',
			[
				'results' => [
					'openRegister' => $results['openRegister'],
					'autoConfigured' => $results['autoConfigured'],
					'fullyConfigured' => $results['fullyConfigured'],
					'settingsLoaded' => $results['settingsLoaded'],
					'errors' => count($results['errors']),
					'warnings' => count($results['warnings']),
				],
				'timing' => $results['timing'],
			]
		);
	}//end initializeFinish()

	/**
	 * The register configuration with every ADR-037 fragment merged in, and the fragments' signature.
	 *
	 * Each OpenSpec change drops its own fragment file in Settings/register.d
	 * instead of editing the monolith, so concurrent builds touch disjoint
	 * files. Shipped seeds whose natural key an administrator already holds
	 * under another slug are left out ({@see SeedNaturalKeys}).
	 *
	 * @param array<string, mixed> $settings The monolith's configuration.
	 *
	 * @return array{0: array<string, mixed>, 1: string} The merged configuration and the `filename:md5;` signature.
	 *
	 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
	 */
	private function mergeRegisterFragments(array $settings): array {
		$fragmentDir = __DIR__ . '/../Settings/register.d';
		$fragmentSig = '';
		if (is_dir($fragmentDir) === true) {
			$fragmentFiles = glob($fragmentDir . '/*.json');
			sort($fragmentFiles);
			foreach ($fragmentFiles as $fragmentFile) {
				$fragmentContent = file_get_contents($fragmentFile);
				if ($fragmentContent === false) {
					continue;
				}

				$fragmentData = json_decode($fragmentContent, true);
				if (json_last_error() !== JSON_ERROR_NONE) {
					$this->logger->warning(
						'SettingsService: skipping malformed register fragment ' . basename($fragmentFile)
						. ': ' . json_last_error_msg()
					);
					continue;
				}

				$settings = self::keepHighestSchemaVersions(
					before: $settings,
					after: self::deepMergeConfig(base: $settings, overlay: $fragmentData)
				);
				$fragmentSig .= basename($fragmentFile) . ':' . md5($fragmentContent) . ';';
			}
		}//end if

		// A shipped seed whose natural key (a BIO measure's code) an
		// administrator already entered under another slug is left out.
		$settings = (new SeedNaturalKeys(logger: $this->logger))->withoutHeldSeeds(config: $settings, reader: $this);

		return [$settings, $fragmentSig];
	}//end mergeRegisterFragments()

	/**
	 * Load settings from register configuration files
	 *
	 * @param bool $force Whether to force the import regardless of version checks.
	 *
	 * @return array The loaded settings configuration
	 *
	 * @throws \RuntimeException If settings loading fails
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $force is a simple re-import toggle
	 * @spec                                        openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function loadSettings(bool $force = false): array {
		$results = [];

		try {
			// Load settings from merged softwarecatalogus_register.json (magic mapper enabled for performance).
			$softwareCatalogPath = __DIR__ . '/../Settings/softwarecatalogus_register.json';
			if (file_exists($softwareCatalogPath) === true) {
				$softwareCatalogContent = file_get_contents($softwareCatalogPath);
				$softwareCatalogSettings = json_decode($softwareCatalogContent, true);

				if (json_last_error() === JSON_ERROR_NONE) {
					// ADR-037: merge modular register fragments from Settings/register.d/*.json.
					// Each OpenSpec change drops its own fragment file instead of editing this
					// monolith, so concurrent builds touch disjoint files (no merge conflicts).
					// OpenAPI `components.schemas` / `paths` are keyed objects, so disjoint
					// fragments union cleanly by key.
					[$softwareCatalogSettings, $fragmentSig] = $this->mergeRegisterFragments(settings: $softwareCatalogSettings);

					$results['stackiq'] = $softwareCatalogSettings;

					$results = array_merge(
						$results,
						$this->importRegisterSettings(
							settings: $softwareCatalogSettings,
							source: ['content' => $softwareCatalogContent, 'fragmentSig' => $fragmentSig, 'force' => $force]
						)
					);
				}//end if
			}//end if

			if (empty($results) === true) {
				throw new \Exception('No register configuration files found');
			}

			return $results;
		} catch (\Exception $e) {
			throw new \RuntimeException('Failed to load settings: ' . $e->getMessage());
		}//end try
	}//end loadSettings()

	/**
	 * Imports the merged register through OpenRegister and verifies the result.
	 *
	 * @param array<string, mixed> $settings The merged register (monolith plus fragments).
	 * @param array<string, mixed> $source   The raw `content`, the `fragmentSig` and the caller's `force` flag.
	 *
	 * @return array<string, mixed> The import outcome keys to merge into the load results.
	 *
	 * @throws \RuntimeException When a forced import fails.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function importRegisterSettings(array $settings, array $source): array {
		// Default to the caller's flag so the catch block has a value if planning throws first.
		$effectiveForce = $source['force'];
		try {
			$plan           = $this->planRegisterImport(settings: $settings, source: $source);
			$effectiveForce = $plan['force'];

			return $this->runRegisterImport(settings: $settings, plan: $plan);
		} catch (\Exception $e) {
			return $this->failRegisterImport(exception: $e, flags: [$source['force'], $effectiveForce]);
		}
	}//end importRegisterSettings()

	/**
	 * Works out the service, content-derived version and effective force of an import.
	 *
	 * The import is forced when the content-derived version differs from the stored one
	 * (register-import-reliability, https://github.com/ConductionNL/openregister/issues/2075):
	 * OpenRegister's importFromApp(force: false) records the new version without applying
	 * property or authorization changes to schemas that already exist.
	 *
	 * @param array<string, mixed> $settings The merged register.
	 * @param array<string, mixed> $source   The raw `content`, the `fragmentSig` and the caller's `force` flag.
	 *
	 * @return array{service: \OCA\OpenRegister\Service\ConfigurationService, version: string, force: bool} The plan.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function planRegisterImport(array $settings, array $source): array {
		$service = $this->catalogue->getConfigurationService();
		$version = self::computeConfigVersion(
			baseVersion: (string)($settings['info']['version'] ?? '0.0.0'),
			monolithContent: $source['content'],
			fragmentSig: $source['fragmentSig']
		);
		$force   = $this->resolveImportForce(
			configurationService: $service,
			appId: \OCA\Stackiq\Kernel\AppIdentity::APP_ID,
			configVersion: $version,
			force: $source['force']
		);

		return ['service' => $service, 'version' => $version, 'force' => $force];
	}//end planRegisterImport()

	/**
	 * Runs the OpenRegister import, then verifies the result.
	 *
	 * @param array<string, mixed>                   $settings The merged register.
	 * @param array{service: object, version: string, force: bool} $plan The import plan.
	 *
	 * @return array<string, mixed> The import outcome keys.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function runRegisterImport(array $settings, array $plan): array {
		$appId = \OCA\Stackiq\Kernel\AppIdentity::APP_ID;
		$this->logger->info(
			'SettingsService: Attempting to import softwarecatalogus_register.json',
			['effective_force' => $plan['force'], 'app_id' => $appId, 'config_version' => $plan['version']]
		);

		// The importFromApp call creates the Configuration entity itself. Duplicate Configuration rows
		// come from OpenRegister's organisation-scoped lookup, not from this call
		// (https://github.com/ConductionNL/openregister/issues/2072): do not de-duplicate here.
		$importResult = (new OpenRegisterAppImport())->run(
			importer: $plan['service'],
			import: ['appId' => $appId, 'data' => $this->importData(settings: $settings), 'version' => $plan['version'], 'force' => $plan['force']]
		);
		$this->logger->info('SettingsService: Import completed successfully', ['import_result' => $importResult]);

		return ['stackiq_imported' => true, 'import_result' => $importResult] + $this->verifyImportedRegister(settings: $settings);
	}//end runRegisterImport()

	/**
	 * Confirms every declared schema slug resolves in OpenRegister and records the outcome.
	 *
	 * A version-gate skip or a partial import can look successful while nothing changed
	 * (register-import-reliability), so the effective merged register is walked after the import.
	 *
	 * @param array<string, mixed> $settings The merged register.
	 *
	 * @return array<string, mixed> The `registerVerification` result.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function verifyImportedRegister(array $settings): array {
		$verification = $this->verifyRegisterAgainstEffectiveConfig(effectiveRegister: $settings);
		$this->persistRegisterVerificationStatus(verification: $verification);

		return ['registerVerification' => $verification];
	}//end verifyImportedRegister()

	/**
	 * Logs a failed register import and surfaces it when it was forced.
	 *
	 * The effective flag (second entry) covers a force that came from a version mismatch.
	 *
	 * @param \Exception $exception The failure.
	 * @param array<int, bool> $flags The caller's force flag, then the effective one.
	 *
	 * @return array<string, string> The error key to merge into the load results.
	 *
	 * @throws \RuntimeException When the import was forced.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function failRegisterImport(\Exception $exception, array $flags): array {
		$this->logger->error(
			'Failed to import stackiq settings: ' . $exception->getMessage(),
			[
				'exception' => $exception,
				'trace' => $exception->getTraceAsString(),
				'force_flag' => $flags[0], 'effective_force' => $flags[1],
				'app_id' => \OCA\Stackiq\Kernel\AppIdentity::APP_ID,
			]
		);

		if ($flags[1] === true) {
			throw new \RuntimeException('Force import failed: ' . $exception->getMessage(), 0, $exception);
		}

		return ['stackiq_import_error' => $exception->getMessage()];
	}//end failRegisterImport()

	/**
	 * The register as it is imported on this instance.
	 *
	 * A migrated instance (stackiq-uses-the-shared-organisation 4.4) keeps its
	 * organisations on OpenRegister's shared projection: the shipped seed
	 * organisations are not written back into a re-created local schema.
	 *
	 * @param array<string, mixed> $settings The merged register.
	 *
	 * @return array<string, mixed> The register to import.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	private function importData(array $settings): array {
		if ($this->catalogue->organisationRetired() === true) {
			return self::withoutRetiredOrganisationSeeds(settings: $settings);
		}

		return $settings;
	}//end importData()

	/**
	 * The register without the seed objects of the retired `organization` schema.
	 *
	 * Once an instance has adopted its organisations into OpenRegister and pruned
	 * the local schema, a register import must not seed the shipped organisations
	 * into a re-created local schema: they would be a second, stale copy beside
	 * the shared organisations. The schema itself stays in the register, because
	 * seventeen properties of other schemas `$ref` it; organisation lookups no
	 * longer resolve to it (CatalogueLocator::organisationRetired()).
	 *
	 * @param array<string, mixed> $settings The merged register.
	 *
	 * @return array<string, mixed> The register without organisation seed objects.
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public static function withoutRetiredOrganisationSeeds(array $settings): array {
		$objects = ($settings['components']['objects'] ?? null);
		if (is_array($objects) === false) {
			return $settings;
		}

		$kept = array_filter(
			$objects,
			static fn ($object): bool => (is_array($object) === false || (($object['@self']['schema'] ?? null) !== 'organization'))
		);

		if (array_is_list($objects) === true) {
			$kept = array_values($kept);
		}

		$settings['components']['objects'] = $kept;
		return $settings;
	}//end withoutRetiredOrganisationSeeds()

	/**
	 * Computes the content-derived import version passed to
	 * ConfigurationService::importFromApp()'s version gate.
	 *
	 * Folds an md5 of the monolith register file's OWN raw content into the
	 * signature (`+base.<md5-8>`) alongside the existing ADR-037 fragment
	 * signature (`+frag.<md5-8>`), so ANY register change — whether it
	 * edits the monolith directly or lands as a fragment file — produces a
	 * version string OpenRegister has not seen before and therefore
	 * re-imports. Before this, the signature was derived only from
	 * `info.version` + the fragment hash: a monolith edit that did not also
	 * bump `info.version` by hand produced a byte-identical version and the
	 * import was silently skipped.
	 *
	 * Deliberately content-derived rather than "always re-import" — the
	 * hash is cheap (one extra md5() call on a string already read into
	 * memory) and only changes when the shipped register content actually
	 * changes, so an unchanged register still short-circuits at
	 * OpenRegister's version gate.
	 *
	 * @param string $baseVersion The register JSON's own `info.version` field.
	 * @param string $monolithContent The raw (unparsed) content of the monolith register file.
	 * @param string $fragmentSig The accumulated `filename:md5;` signature of merged
	 *                            ADR-037 fragment files, or an empty string if none exist.
	 *
	 * @return string The content-derived version, e.g. `2.4.0+base.1a2b3c4d+frag.9003c029`.
	 *
	 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-run-auto-configuration-import-and-configuration-maintenance-req-003
	 */
	private static function computeConfigVersion(string $baseVersion, string $monolithContent, string $fragmentSig): string {
		$configVersion = $baseVersion;
		$configVersion .= '+base.' . substr(md5($monolithContent), 0, 8);

		if ($fragmentSig !== '') {
			$configVersion .= '+frag.' . substr(md5($fragmentSig), 0, 8);
		}

		return $configVersion;
	}//end computeConfigVersion()

	/**
	 * Decides whether `importFromApp()` should be forced for this
	 * `loadSettings()` call.
	 *
	 * Workaround for https://github.com/ConductionNL/openregister/issues/2075:
	 * `ConfigurationService::importFromApp(force: false)` advances the
	 * STORED configuration version whenever any registers/schemas/objects
	 * come back from the import, but does NOT apply property or
	 * authorization changes to schemas that already exist — only
	 * newly-created schemas receive the full payload. A register edit that
	 * only touches an EXISTING schema therefore advances the version,
	 * makes the instance LOOK up to date, and leaves the schema itself
	 * stale — worse than a plain no-op, because the version this call just
	 * wrote also gates off every later non-forced import attempt.
	 *
	 * This method treats the content-derived `$configVersion` computed by
	 * `computeConfigVersion()` as the authority for "something changed":
	 * it reads back the version OpenRegister already has stored for this
	 * app via `ConfigurationService::getConfiguredAppVersion()` — the same
	 * content-derived scheme, so this is a like-for-like comparison
	 * (unlike the app-semver-vs-content-version comparison removed from
	 * `shouldLoadSettings()`, see that method's docblock) — and forces the
	 * import whenever the two differ, so the change actually applies
	 * instead of merely being recorded. When they match, the caller's
	 * `$force` is passed through unchanged, preserving the existing cheap
	 * no-op path (this method MUST NOT force an import on every request).
	 *
	 * An explicit caller-supplied `$force=true` always forces, regardless
	 * of the version comparison.
	 *
	 * A stored version of `null` — either nothing has ever been imported
	 * for this app, or `getConfiguredAppVersion()` itself could not
	 * determine one (it swallows its own exceptions and returns `null`,
	 * see its docblock) — is treated as "differs". For a first-ever
	 * import there is nothing existing to skip, so forcing is harmless.
	 * For an undeterminable lookup, this mirrors `importFromApp()`'s own
	 * internal `findByApp()`/organisation-scope lookup (see the
	 * register-import-reliability note above the `importFromApp()` call
	 * in `loadSettings()`): a miss there already causes OpenRegister to
	 * treat the call as a fresh import today, so this does not introduce
	 * a new failure mode.
	 *
	 * @param \OCA\OpenRegister\Service\ConfigurationService $configurationService The resolved OpenRegister configuration service.
	 * @param string $appId The app id to look up the stored version for.
	 * @param string $configVersion The version this call just computed via `computeConfigVersion()`.
	 * @param bool $force The caller-supplied `$force` argument to `loadSettings()`.
	 *
	 * @return bool Whether `importFromApp()` should be called with `force=true`.
	 *
	 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-run-auto-configuration-import-and-configuration-maintenance-req-003
	 */
	private function resolveImportForce(
		\OCA\OpenRegister\Service\ConfigurationService $configurationService,
		string $appId,
		string $configVersion,
		bool $force,
	): bool {
		if ($force === true) {
			return true;
		}

		return $this->storedConfigVersion(configurationService: $configurationService, appId: $appId) !== $configVersion;
	}//end resolveImportForce()

	/**
	 * The config version OpenRegister stored for an app, or null when unknown.
	 *
	 * @param \OCA\OpenRegister\Service\ConfigurationService $configurationService The OpenRegister configuration service
	 * @param string                                          $appId                The app id
	 *
	 * @return string|null The stored version, or null when it is unknown or the lookup failed
	 */
	private function storedConfigVersion(\OCA\OpenRegister\Service\ConfigurationService $configurationService, string $appId): ?string {
		try {
			return $configurationService->getConfiguredAppVersion($appId);
		} catch (\Exception $e) {
			// Defensive only — getConfiguredAppVersion() already catches its
			// own exceptions and returns null. Treat as "unknown", same as a
			// null return.
			return null;
		}
	}//end storedConfigVersion()

	/**
	 * Verifies the live OpenRegister schema set against the register this
	 * app just (attempted to) import, so a no-op or partial import is
	 * observable instead of looking identical to a full success.
	 *
	 * Walks every schema slug declared in the effective (monolith +
	 * merged fragments) register and confirms it resolves in OpenRegister,
	 * and confirms every schema id this app resolves for its own tracked
	 * object types (per getConfigurationStatus()) is non-null. Any miss is
	 * logged as a WARNING and recorded in the returned summary rather than
	 * failing the request — verification is a diagnostic, not a gate.
	 *
	 * @param array<string, mixed> $effectiveRegister The merged register data
	 *                                                (monolith + fragments) that was just imported.
	 *
	 * @return array{ok: bool, missingSchemas: array<int, string>, unresolvedObjectTypes: array<int, string>}
	 *
	 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-run-auto-configuration-import-and-configuration-maintenance-req-003
	 */
	private function verifyRegisterAgainstEffectiveConfig(array $effectiveRegister): array {
		$verification = [
			'ok' => true,
			'missingSchemas' => [],
			'unresolvedObjectTypes' => [],
		];

		$schemas = $effectiveRegister['components']['schemas'] ?? [];
		if (is_array($schemas) === false || empty($schemas) === true) {
			return $verification;
		}

		try {
			$schemaMapper = $this->container->get(\OCA\OpenRegister\Db\SchemaMapper::class);
		} catch (\Throwable $e) {
			// Cannot verify without the mapper — do not fail the import over a diagnostic.
			$this->logger->warning(
				'SettingsService: could not resolve SchemaMapper for register verification, skipping',
				['exception' => $e->getMessage()]
			);
			return $verification;
		}

		foreach ($this->unresolvedSchemaSlugs(slugs: array_keys($schemas), schemaMapper: $schemaMapper) as $slug) {
			$verification['ok'] = false;
			$verification['missingSchemas'][] = $slug;
			$this->logger->warning(
				'SettingsService: register verification found a schema slug from the shipped '
				. 'register that does not resolve in OpenRegister — the import may not have '
				. 'reached this instance.',
				['schemaSlug' => $slug]
			);
		}

		$verification['unresolvedObjectTypes'] = $this->unresolvedObjectTypes();
		if (empty($verification['unresolvedObjectTypes']) === false) {
			$verification['ok'] = false;
		}

		return $verification;
	}//end verifyRegisterAgainstEffectiveConfig()

	/**
	 * The object types this app's own status reporting tracks that resolve to no schema id after import.
	 *
	 * Each one is logged as a warning (see getConfigurationStatus()).
	 *
	 * @return array<int, string> The unresolved object types.
	 */
	private function unresolvedObjectTypes(): array {
		$unresolved = [];
		foreach (['organization', 'contactPerson'] as $objectType) {
			if ($this->catalogue->getSchemaIdForObjectType(objectType: $objectType) === null) {
				$unresolved[] = $objectType;
				$this->logger->warning(
					'SettingsService: register verification found an object type this app tracks '
					. 'that does not resolve to a configured schema id after import.',
					['objectType' => $objectType]
				);
			}
		}

		return $unresolved;
	}//end unresolvedObjectTypes()

	/**
	 * The schema slugs that do not resolve in OpenRegister; non-string and empty slugs are skipped.
	 *
	 * @param array<int|string, mixed> $slugs        The slugs declared in the register.
	 * @param object                   $schemaMapper The OpenRegister schema mapper.
	 *
	 * @return array<int, string> The slugs without a schema.
	 */
	private function unresolvedSchemaSlugs(array $slugs, object $schemaMapper): array {
		$missing = [];
		foreach ($slugs as $slug) {
			if (is_string($slug) === true && $slug !== '' && $this->schemaSlugExists(slug: $slug, schemaMapper: $schemaMapper) === false) {
				$missing[] = $slug;
			}
		}

		return $missing;
	}//end unresolvedSchemaSlugs()

	/**
	 * Whether the schema mapper finds a schema for the slug.
	 *
	 * @param string $slug         The schema slug.
	 * @param object $schemaMapper The OpenRegister schema mapper.
	 *
	 * @return bool True when a schema exists.
	 */
	private function schemaSlugExists(string $slug, object $schemaMapper): bool {
		try {
			return empty($schemaMapper->slugMatches(slug: $slug, query: new ListQuery(limit: 1), multitenancy: true)) === false;
		} catch (\Throwable $e) {
			return false;
		}
	}//end schemaSlugExists()

	/**
	 * Persists the most recent register-verification result to app config
	 * so getConfigurationStatus() can surface it without re-running an
	 * import — verification only runs when loadSettings() actually
	 * attempts an import, while status can be polled independently.
	 *
	 * @param array<string, mixed> $verification The summary from verifyRegisterAgainstEffectiveConfig().
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-read-and-persist-every-configuration-domain-req-002
	 */
	private function persistRegisterVerificationStatus(array $verification): void {
		try {
			$this->config->setValueString(
				$this->appName,
				'register_verification_status',
				json_encode($verification, JSON_THROW_ON_ERROR)
			);
		} catch (\Throwable $e) {
			$this->logger->warning('SettingsService: failed to persist register verification status', ['exception' => $e->getMessage()]);
		}
	}//end persistRegisterVerificationStatus()

	/**
	 * The settings keys the debug view reports.
	 *
	 * @var list<string>
	 */
	private const DEBUG_CONFIG_KEYS = [
		'amef_organization_source',
		'amef_organization_register',
		'amef_organization_schema',
		'voorzieningen_organisatie_source',
		'voorzieningen_organisatie_register',
		'voorzieningen_organisatie_schema',
		'voorzieningen_contactpersoon_source',
		'voorzieningen_contactpersoon_register',
		'voorzieningen_contactpersoon_schema',
		'voorzieningen_register',
		// Sync service expects this key.
		'organization_source',
		'organization_register',
		'organization_schema',
		'contact_source',
		'contact_register',
		'contact_schema',
	];

	/**
	 * The settings keys that must be filled for each email transport type.
	 */
	private const TRANSPORT_CREDENTIAL_KEYS = [
		'smtp' => ['smtpHost', 'smtpPort'],
		'mailjet' => ['mailjetApiKey', 'mailjetSecretKey'],
		'sendgrid' => ['sendgridApiKey'],
		'mailgun' => ['mailgunApiKey', 'mailgunDomain'],
		'postmark' => ['postmarkApiKey'],
		'ses' => ['sesAccessKey', 'sesSecretKey'],
	];

	/**
	 * The AMEF config keys that hold a schema id.
	 */
	private const AMEF_SCHEMA_KEYS = [
		'organization_schema',
		'element_schema',
		'relation_schema',
		'view_schema',
		'model_schema',
		'property_definition_schema',
	];

	/**
	 * The user groups the app needs, by id, with what each is for (matching the role-based system).
	 */
	private const REQUIRED_USER_GROUPS = [
		// Role-based user groups (exact match with ContactPersoon roles).
		'aanbod-beheerder' => 'Manages software offerings and catalog content',
		'gebruik-beheerder' => 'Manages software usage and procurement',
		'gebruik-raadpleger' => 'Views software usage and procurement data',
		'functioneel-beheerder' => 'Manages functional aspects of the system',
		'vng-raadpleger' => 'Views VNG-related information',
		'organisatie-beheerder' => 'Manages organization data and settings',

		// Plural form for organization contacts.
		'organisaties-beheerder' => 'Organization administrators (plural)',

		// Special groups (available for manual assignment).
		'ambtenaar' => 'Civil servants - available for manual assignment (no automatic assignment)',
		'software-catalog-users' => 'General software catalog users',

		// Super user groups.
		'software-catalog-admins' => 'Software catalog system administrators',
	];

	/**
	 * Creates and configures required user groups for the software catalog
	 *
	 * This is the public method that creates user groups and returns status information.
	 *
	 * @return array Results of user group creation and configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function createAndConfigureUserGroups(): array {
		try {
			$this->logger->info('SettingsService: Starting user group creation and configuration');

			$result = [
				'success' => true,
				'message' => 'User groups configured successfully',
				'created' => [],
				'existing' => [],
				'total' => 0,
			];

			$requiredGroups = self::REQUIRED_USER_GROUPS;

			foreach (array_keys($requiredGroups) as $groupId) {
				$this->ensureRequiredGroup(groupId: $groupId, result: $result);
			}

			$result['total'] = count($requiredGroups);

			$this->applyDefaultRoleGroups();

			$result['message'] = $this->describeGroupCreation(
				createdCount: count($result['created']),
				existingCount: count($result['existing'])
			);

			$this->logger->info(
				'SettingsService: User group creation and configuration completed',
				[
					'created_groups' => $result['created'],
					'existing_groups' => $result['existing'],
					'total_required' => $result['total'],
					'success' => $result['success'],
				]
			);

			return $result;
		} catch (\Exception $e) {
			$this->logger->error('SettingsService: Failed to create and configure user groups', ['exception' => $e->getMessage()]);
			return $this->failedGroupCreation(message: $e->getMessage());
		}//end try
	}//end createAndConfigureUserGroups()

	/**
	 * The result of a user group creation that failed.
	 *
	 * @param string $message The failure's message
	 *
	 * @return array{success: false, message: string, created: array, existing: array, total: int, error: string} The failed result
	 */
	private function failedGroupCreation(string $message): array {
		return [
			'success' => false,
			'message' => 'Failed to create user groups: ' . $message,
			'created' => [],
			'existing' => [],
			'total' => 0,
			'error' => $message,
		];
	}//end failedGroupCreation()

	/**
	 * Create one required group unless it exists, recording the outcome in the result.
	 *
	 * @param string $groupId The group id
	 * @param array  $result  The running result, extended in place
	 *
	 * @return void
	 */
	private function ensureRequiredGroup(string $groupId, array &$result): void {
		$this->logger->debug("SettingsService: Processing group: {$groupId}");

		if ($this->groupManager->groupExists($groupId) === true) {
			$result['existing'][] = $groupId;
			$this->logger->debug("SettingsService: Group {$groupId} already exists");
			return;
		}

		if ($this->groupManager->createGroup($groupId) !== null) {
			$result['created'][] = $groupId;
			$this->logger->info("SettingsService: Created user group: {$groupId}");
			return;
		}

		$this->logger->warning("SettingsService: Failed to create user group: {$groupId}");
		$result['success'] = false;
	}//end ensureRequiredGroup()

	/**
	 * Describe how many groups were created and how many already existed.
	 *
	 * @param int $createdCount  Groups created in this run
	 * @param int $existingCount Groups that already existed
	 *
	 * @return string The summary message
	 */
	private function describeGroupCreation(int $createdCount, int $existingCount): string {
		if ($createdCount > 0) {
			return "Created {$createdCount} new groups, {$existingCount} already existed";
		}

		return "All {$existingCount} required groups already exist";
	}//end describeGroupCreation()

	/**
	 * Store the default role groups: only the generic catalogue users group,
	 * no automatic organisation admin groups, and the admin groups as super users.
	 *
	 * Role-specific groups are assigned based on organization type, not as generic groups.
	 *
	 * @return void
	 */
	private function applyDefaultRoleGroups(): void {
		$this->roleGroupSettings->setGenericUserGroups(
			groups: [
				'software-catalog-users',
			]
		);

		// No automatic organization admin groups - can be configured via settings.
		$this->roleGroupSettings->setOrganizationAdminGroups(groups: []);

		$this->roleGroupSettings->setSuperUserGroups(
			groups: [
				// Keep existing admin group.
				'admin',
				'software-catalog-admins',
			]
		);
	}//end applyDefaultRoleGroups()

	/**
	 * Creates required user groups for the software catalog
	 *
	 * This method creates the default user groups needed for proper operation:
	 * - Generic user groups for general access
	 * - Organization admin groups for managing organizations
	 * - Super user groups for system administration
	 *
	 * @return void
	 *
	 * @throws \RuntimeException If group creation fails
	 */
	private function createRequiredUserGroups(): void {
		try {
			$this->logger->info('Starting creation of required user groups');

			$result = [
				'success' => true,
				'created' => [],
				'existing' => [],
			];
			foreach (array_keys(self::REQUIRED_USER_GROUPS) as $groupId) {
				$this->ensureRequiredGroup(groupId: $groupId, result: $result);
			}

			$this->applyDefaultRoleGroups();

			$this->logger->info(
				'User group creation completed',
				[
					'created_groups' => $result['created'],
					'existing_groups' => $result['existing'],
					'total_required' => count(self::REQUIRED_USER_GROUPS),
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'Failed to create required user groups: ' . $e->getMessage(),
				[
					'exception' => $e,
				]
			);
			throw new \RuntimeException('Failed to create required user groups: ' . $e->getMessage());
		}//end try
	}//end createRequiredUserGroups()

	/**
	 * Gets debug information for settings
	 *
	 * @return array Debug information
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getDebugInfo(): array {
		$debugInfo = [];

		try {
			$debugInfo['configuration'] = $this->debugConfiguration();

			// Get group configurations.
			$debugInfo['userGroups'] = [
				'generic' => $this->roleGroupSettings->getGenericUserGroups(),
				'organizationAdmin' => $this->roleGroupSettings->getOrganizationAdminGroups(),
				'superUser' => $this->roleGroupSettings->getSuperUserGroups(),
			];

			$debugInfo['emailSettings'] = $this->debugEmailSettings();
			$debugInfo['openRegister'] = $this->debugOpenRegister();
		} catch (\Exception $e) {
			$debugInfo['error'] = $e->getMessage();
		}//end try

		return $debugInfo;
	}//end getDebugInfo()

	/**
	 * Read every settings key the debug view reports, empty string when unset.
	 *
	 * @return array<string, string> The current configuration values
	 */
	private function debugConfiguration(): array {
		$configuration = [];
		foreach (self::DEBUG_CONFIG_KEYS as $key) {
			$value = $this->config->getValueString($this->appName, $key, '');
			$configuration[$key] = $value;
		}

		return $configuration;
	}//end debugConfiguration()

	/**
	 * The email settings with every secret removed.
	 *
	 * @return array The email settings safe to show
	 */
	private function debugEmailSettings(): array {
		$emailSettings = $this->emailSettings->getEmailSettings();
		foreach (['smtpPassword', 'sendgridApiKey', 'mailgunApiKey', 'postmarkApiKey', 'sesSecretKey', 'mailjetSecretKey'] as $secret) {
			unset($emailSettings[$secret]);
		}

		return $emailSettings;
	}//end debugEmailSettings()

	/**
	 * The OpenRegister install state and, when usable, its registers.
	 *
	 * @return array The OpenRegister status
	 */
	private function debugOpenRegister(): array {
		$status = [
			'installed' => $this->catalogue->isOpenRegisterInstalled(),
			'enabled' => $this->catalogue->isOpenRegisterEnabled(),
			'availableRegisters' => [],
		];

		if ($status['installed'] === true && $status['enabled'] === true) {
			try {
				$status['availableRegisters'] = $this->catalogue->getRegisterService()->findAll();
			} catch (\Exception $e) {
				$status['error'] = $e->getMessage();
			}
		}

		return $status;
	}//end debugOpenRegister()

	/**
	 * Sends a test email
	 *
	 * @param string $email The email address to send to
	 * @param array $emailSettings The email settings to use
	 *
	 * @return array Result of the test email
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function sendTestEmail(string $email, array $emailSettings = []): array {
		if (empty($email) === true) {
			$this->logger->warning('Stackiq: Test email request missing email address');
			return ['success' => false, 'message' => 'Email address is required'];
		}

		$this->logger->info(
			'Stackiq: Starting sendTestEmail process',
			['recipient' => $email, 'has_email_settings' => empty($emailSettings) === false]
		);

		try {
			return $this->deliverTestEmail(email: $email, emailSettings: $emailSettings);
		} catch (\Exception $e) {
			return $this->testEmailFailure(email: $email, exception: $e);
		}
	}//end sendTestEmail()

	/**
	 * Logs a failed test email and answers the failure.
	 *
	 * @param string     $email     The address the test was meant for.
	 * @param \Exception $exception What went wrong.
	 *
	 * @return array The failure answer.
	 */
	private function testEmailFailure(string $email, \Exception $exception): array {
		$this->logger->error(
			'Stackiq: Failed to send test email',
			[
				'recipient' => $email,
				'exception_class' => get_class($exception),
				'exception_message' => $exception->getMessage(),
				'exception_code' => $exception->getCode(),
				'trace' => $exception->getTraceAsString(),
			]
		);
		return ['success' => false, 'message' => 'Failed to send test email: ' . $exception->getMessage()];
	}//end testEmailFailure()

	/**
	 * Resolves the settings and recipient of a test email, then sends it.
	 *
	 * @param string $email         The requested recipient.
	 * @param array  $emailSettings The provided settings, or empty to use the stored ones.
	 *
	 * @return array The answer.
	 */
	private function deliverTestEmail(string $email, array $emailSettings): array {
		include_once __DIR__ . '/../../vendor/autoload.php';

		$emailSettings = $this->testEmailSettings(emailSettings: $emailSettings);
		$this->logTestEmailConfiguration(emailSettings: $emailSettings);

		if (($emailSettings['enabled'] ?? false) === false) {
			$this->logger->warning('Stackiq: Email notifications are disabled');
			return ['success' => false, 'message' => 'Email notifications are disabled'];
		}

		return $this->mailTestEmail(recipient: $this->testEmailRecipient(email: $email, emailSettings: $emailSettings), emailSettings: $emailSettings);
	}//end deliverTestEmail()

	/**
	 * The settings a test email uses: the provided ones, or the stored ones when none are provided.
	 *
	 * @param array $emailSettings The provided settings, or empty to use the stored ones.
	 *
	 * @return array The settings in use.
	 */
	private function testEmailSettings(array $emailSettings): array {
		if (empty($emailSettings) === true) {
			$this->logger->info('Stackiq: Loaded email settings from storage');
			return $this->emailSettings->getEmailSettings();
		}

		$this->logger->info('Stackiq: Using provided email settings');
		return $emailSettings;
	}//end testEmailSettings()

	/**
	 * The recipient of a test email: the settings' receiver override, else the requested address.
	 *
	 * @param string $email         The requested recipient.
	 * @param array  $emailSettings The settings in use.
	 *
	 * @return string The final recipient.
	 */
	private function testEmailRecipient(string $email, array $emailSettings): string {
		$recipient = $emailSettings['testReceiverOverride'] ?? $email;
		$this->logger->info(
			'Stackiq: Final recipient determined',
			['original_recipient' => $email, 'final_recipient' => $recipient, 'using_override' => empty($emailSettings['testReceiverOverride']) === false]
		);
		return $recipient;
	}//end testEmailRecipient()

	/**
	 * Builds the transport and message of a test email and sends it.
	 *
	 * @param string $recipient     The final recipient.
	 * @param array  $emailSettings The settings in use.
	 *
	 * @return array The success answer.
	 */
	private function mailTestEmail(string $recipient, array $emailSettings): array {
		$mailer        = new Mailer($this->createEmailTransport(emailSettings: $emailSettings));
		$senderEmail   = $emailSettings['senderEmail'] ?? 'noreply@softwarecatalogus.nl';
		$transportType = $emailSettings['transportType'] ?? 'smtp';
		$message       = $this->buildTestEmail(
			senderEmail: $senderEmail,
			senderName: $emailSettings['senderName'] ?? 'Software Catalogus',
			recipient: $recipient,
			transportType: $transportType
		);
		$mailer->send($message);

		return $this->testEmailSent(recipient: $recipient, transportType: $transportType, senderEmail: $senderEmail);
	}//end mailTestEmail()

	/**
	 * Log a sent test email and build the success answer.
	 *
	 * @param string $recipient     The address the mail went to.
	 * @param string $transportType The transport used.
	 * @param string $senderEmail   The sender address.
	 *
	 * @return array The success answer.
	 */
	private function testEmailSent(string $recipient, string $transportType, string $senderEmail): array {
		$this->logger->info(
			'Stackiq: Email sent successfully via Symfony Mailer',
			['recipient' => $recipient, 'transport' => $transportType, 'sender' => $senderEmail]
		);
		return ['success' => true, 'message' => "Test email sent successfully to {$recipient} via {$transportType}"];
	}//end testEmailSent()

	/**
	 * Logs the email configuration of a test email, without the secrets.
	 *
	 * @param array $emailSettings The email settings in use.
	 *
	 * @return void
	 */
	private function logTestEmailConfiguration(array $emailSettings): void {
		$this->logger->info(
			'Stackiq: Email configuration',
			[
				'enabled' => $emailSettings['enabled'] ?? false,
				'transport_type' => $emailSettings['transportType'] ?? 'unknown',
				'sender_email' => $emailSettings['senderEmail'] ?? 'not set',
				'sender_name' => $emailSettings['senderName'] ?? 'not set',
				'has_mailjet_api_key' => empty($emailSettings['mailjetApiKey']) === false,
				'has_mailjet_secret_key' => empty($emailSettings['mailjetSecretKey']) === false,
			]
		);
	}//end logTestEmailConfiguration()

	/**
	 * The test email message.
	 *
	 * @param string $senderEmail   The sender address.
	 * @param string $senderName    The sender name.
	 * @param string $recipient     The recipient address.
	 * @param string $transportType The transport, shown in the message.
	 *
	 * @return Email The message.
	 */
	private function buildTestEmail(string $senderEmail, string $senderName, string $recipient, string $transportType): Email {
		return (new Email())
			->from(new Address($senderEmail, $senderName))
			->to($recipient)
			->subject('Software Catalogus - Test Email')
			->html($this->testEmailBody(transportType: $transportType));
	}//end buildTestEmail()

	/**
	 * The HTML body of the test email.
	 *
	 * @param string $transportType The transport type shown in the body
	 *
	 * @return string The HTML body
	 */
	private function testEmailBody(string $transportType): string {
		return '
                    <h1>Test Email - Software Catalogus</h1>
                    <p>Dit is een test email van de Software Catalogus.</p>
                    <p>Als u deze email ontvangt, werkt het email systeem correct.</p>
                    <p><strong>Transport Type:</strong> ' . htmlspecialchars($transportType) . '</p>
                    <p><strong>Datum:</strong> ' . date('Y-m-d H:i:s') . '</p>
                    <p>Met vriendelijke groet,<br>Het Software Catalogus Team</p>
                ';
	}//end testEmailBody()

	/**
	 * Test email connection without sending an actual email
	 *
	 * @param array $emailSettings The email settings to test
	 *
	 * @return array Result of the connection test
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function testEmailConnection(array $emailSettings = []): array {
		$this->logger->info('Stackiq: Starting email connection test', ['has_email_settings' => empty($emailSettings) === false]);

		try {
			// Ensure vendor autoloader is loaded.
			include_once __DIR__ . '/../../vendor/autoload.php';
			$this->logger->debug('Stackiq: Vendor autoloader loaded');

			$emailSettings = $this->resolveConnectionTestSettings(emailSettings: $emailSettings);

			$refusal = $this->emailTestRefusal(emailSettings: $emailSettings);
			if ($refusal !== null) {
				return $refusal;
			}

			$transportType = $emailSettings['transportType'] ?? 'smtp';
			$senderEmail   = $emailSettings['senderEmail'];

			// Create transport based on configuration (this tests the connection).
			$this->logger->info('Stackiq: Creating email transport for connection test');
			$transport = $this->createEmailTransport(emailSettings: $emailSettings);
			$this->logger->info('Stackiq: Email transport created successfully');

			// Test the connection by creating a mailer instance.
			$mailer = new Mailer($transport);
			$this->logger->info('Stackiq: Mailer instance created for connection test');

			// For some transports, we can test the connection more directly.
			$connectionDetails = $this->getConnectionDetails(emailSettings: $emailSettings);

			$this->logger->info('Stackiq: Email connection test completed successfully', ['transport' => $transportType, 'sender' => $senderEmail]);

			return [
				'success' => true,
				'message' => "Email connection test successful for {$transportType}",
				'details' => $connectionDetails,
			];
		} catch (\Exception $e) {
			$this->logger->error(
				'Stackiq: Email connection test failed',
				[
					'exception_class' => get_class($e),
					'exception_message' => $e->getMessage(),
					'exception_code' => $e->getCode(),
					'trace' => $e->getTraceAsString(),
				]
			);
			return [
				'success' => false,
				'message' => 'Email connection test failed: ' . $e->getMessage(),
			];
		}//end try
	}//end testEmailConnection()

	/**
	 * Says why an email connection test cannot start, or null when it can.
	 *
	 * @param array $emailSettings The resolved email settings.
	 *
	 * @return array|null The failure answer, or null.
	 */
	private function emailTestRefusal(array $emailSettings): ?array {
		if (($emailSettings['enabled'] ?? false) === false) {
			$this->logger->warning('Stackiq: Email notifications are disabled');
			return ['success' => false, 'message' => 'Email notifications are disabled'];
		}

		if (empty($emailSettings['senderEmail'] ?? '') === true) {
			return ['success' => false, 'message' => 'Sender email address is required'];
		}

		return null;
	}//end emailTestRefusal()

	/**
	 * Use the provided email settings or fall back to the stored ones, logging the choice and a secret-free summary.
	 *
	 * @param array $emailSettings The provided settings, empty to use the stored ones
	 *
	 * @return array The settings to test
	 */
	private function resolveConnectionTestSettings(array $emailSettings): array {
		if (empty($emailSettings) === false) {
			$this->logger->info('Stackiq: Using provided email settings');
			$this->logConnectionTestConfiguration(emailSettings: $emailSettings);

			return $emailSettings;
		}

		$emailSettings = $this->emailSettings->getEmailSettings();
		$this->logger->info('Stackiq: Loaded email settings from storage');

		$this->logConnectionTestConfiguration(emailSettings: $emailSettings);

		return $emailSettings;
	}//end resolveConnectionTestSettings()

	/**
	 * Log a secret-free summary of the email settings a connection test runs with.
	 *
	 * @param array $emailSettings The settings to test
	 *
	 * @return void
	 */
	private function logConnectionTestConfiguration(array $emailSettings): void {
		$this->logger->info(
			'Stackiq: Email configuration for connection test',
			[
				'enabled' => $emailSettings['enabled'] ?? false,
				'transport_type' => $emailSettings['transportType'] ?? 'unknown',
				'sender_email' => $emailSettings['senderEmail'] ?? 'not set',
				'sender_name' => $emailSettings['senderName'] ?? 'not set',
				'has_credentials' => $this->hasValidCredentials(emailSettings: $emailSettings),
			]
		);

	}//end logConnectionTestConfiguration()

	/**
	 * Check if email settings have valid credentials for the transport type
	 *
	 * @param array $emailSettings Email settings.
	 *
	 * @return bool True if credentials are present.
	 */
	private function hasValidCredentials(array $emailSettings): bool {
		$required = self::TRANSPORT_CREDENTIAL_KEYS[($emailSettings['transportType'] ?? 'smtp')] ?? null;
		if ($required === null) {
			return false;
		}

		foreach ($required as $key) {
			if (empty($emailSettings[$key]) === true) {
				return false;
			}
		}

		return true;
	}//end hasValidCredentials()

	/**
	 * Whether a credential is set, as a word that never reveals it.
	 *
	 * @param mixed $value The credential.
	 *
	 * @return string `configured` when it is set, else `none`
	 */
	private function credentialState(mixed $value): string {
		if (empty($value) === false) {
			return 'configured';
		}

		return 'none';
	}//end credentialState()

	/**
	 * Get connection details for the email transport
	 *
	 * @param array $emailSettings Email settings.
	 *
	 * @return array Connection details.
	 */
	private function getConnectionDetails(array $emailSettings): array {
		$transportType = $emailSettings['transportType'] ?? 'smtp';

		return match ($transportType) {
			'smtp' => [
				'type' => 'SMTP',
				'host' => $emailSettings['smtpHost'] ?? '',
				'port' => $emailSettings['smtpPort'] ?? '',
				'encryption' => $emailSettings['smtpEncryption'] ?? 'none',
				'username' => $this->credentialState(value: ($emailSettings['smtpUsername'] ?? '')),
			],
			'mailjet' => [
				'type' => 'Mailjet API',
				'has_api_key' => empty($emailSettings['mailjetApiKey']) === false,
				'has_secret_key' => empty($emailSettings['mailjetSecretKey']) === false,
			],
			'sendgrid' => [
				'type' => 'SendGrid API',
				'has_api_key' => empty($emailSettings['sendgridApiKey']) === false,
			],
			'mailgun' => [
				'type' => 'Mailgun API',
				'has_api_key' => empty($emailSettings['mailgunApiKey']) === false,
				'domein' => $emailSettings['mailgunDomain'] ?? '',
			],
			'postmark' => [
				'type' => 'Postmark API',
				'has_api_key' => empty($emailSettings['postmarkApiKey']) === false,
			],
			'ses' => [
				'type' => 'Amazon SES',
				'has_access_key' => empty($emailSettings['sesAccessKey']) === false,
				'has_secret_key' => empty($emailSettings['sesSecretKey']) === false,
				'region' => $emailSettings['sesRegion'] ?? 'us-east-1',
			],
			default => ['type' => $transportType],
		};
	}//end getConnectionDetails()

	/**
	 * Creates an email transport based on configuration
	 *
	 * @param array $emailSettings Email settings.
	 *
	 * @return \Symfony\Component\Mailer\Transport\TransportInterface
	 *
	 * @throws \Exception If transport configuration is invalid.
	 */
	private function createEmailTransport(array $emailSettings): \Symfony\Component\Mailer\Transport\TransportInterface {
		$transportType = $emailSettings['transportType'] ?? 'smtp';

		$this->logger->info('Stackiq: Creating transport', ['transport_type' => $transportType]);

		switch ($transportType) {
			case 'mailjet':
				$this->logger->info('Stackiq: Creating Mailjet transport');
				return $this->createMailjetTransport(settings: $emailSettings);
			case 'smtp':
				$this->logger->info('Stackiq: Creating SMTP transport');
				return $this->createSmtpTransport(settings: $emailSettings);
			default:
				$this->logger->error('Stackiq: Unsupported transport type', ['transport_type' => $transportType]);
				throw new \InvalidArgumentException("Unsupported transport type: {$transportType}");
		}
	}//end createEmailTransport()

	/**
	 * Creates a Mailjet transport
	 *
	 * @param array $settings Email settings.
	 *
	 * @return \Symfony\Component\Mailer\Transport\TransportInterface
	 */
	private function createMailjetTransport(array $settings): \Symfony\Component\Mailer\Transport\TransportInterface {
		$apiKey = $settings['mailjetApiKey'] ?? '';
		$secretKey = $settings['mailjetSecretKey'] ?? '';

		$this->logger->info(
			'Stackiq: Mailjet transport configuration',
			[
				'has_api_key' => empty($apiKey) === false,
				'api_key_length' => strlen($apiKey),
				'has_secret_key' => empty($secretKey) === false,
				'secret_key_length' => strlen($secretKey),
			]
		);

		if (empty($apiKey) === true || empty($secretKey) === true) {
			$this->logger->error(
				'Stackiq: Mailjet API key and secret key are required',
				[
					'api_key_empty' => empty($apiKey) === true,
					'secret_key_empty' => empty($secretKey) === true,
				]
			);
			throw new \InvalidArgumentException('Mailjet API key and secret key are required');
		}

		$dsn = sprintf(
			'mailjet+api://%s:%s@default',
			urlencode($apiKey),
			urlencode($secretKey)
		);

		$this->logger->info('Stackiq: Creating Mailjet transport with DSN', ['dsn_pattern' => 'mailjet+api://***:***@default']);

		return $this->buildTransport(dsn: $dsn, label: 'Mailjet');
	}//end createMailjetTransport()

	/**
	 * Builds a mail transport from its DSN, logging the outcome and rethrowing a failure.
	 *
	 * @param string $dsn   The transport DSN.
	 * @param string $label The transport's name in the log messages, such as SMTP.
	 *
	 * @return \Symfony\Component\Mailer\Transport\TransportInterface
	 *
	 * @throws \Exception When the DSN cannot be turned into a transport.
	 */
	private function buildTransport(string $dsn, string $label): \Symfony\Component\Mailer\Transport\TransportInterface {
		try {
			$transport = Transport::fromDsn($dsn);
			$this->logger->info('Stackiq: ' . $label . ' transport created successfully', ['transport_class' => get_class($transport)]);
			return $transport;
		} catch (\Exception $e) {
			$this->logTransportFailure(label: $label, exception: $e);
			throw $e;
		}
	}//end buildTransport()

	/**
	 * Logs that a mail transport could not be created.
	 *
	 * @param string     $label     The transport's name, such as SMTP.
	 * @param \Exception $exception The failure.
	 *
	 * @return void
	 */
	private function logTransportFailure(string $label, \Exception $exception): void {
		$this->logger->error(
			'Stackiq: Failed to create ' . $label . ' transport',
			[
				'exception_class' => get_class($exception),
				'exception_message' => $exception->getMessage(),
			]
		);
	}//end logTransportFailure()

	/**
	 * Creates an SMTP transport
	 *
	 * @param array $settings Email settings.
	 *
	 * @return \Symfony\Component\Mailer\Transport\TransportInterface
	 */
	private function createSmtpTransport(array $settings): \Symfony\Component\Mailer\Transport\TransportInterface {
		$host = $settings['smtpHost'] ?? 'localhost';
		$port = $settings['smtpPort'] ?? 587;
		$encryption = $settings['smtpEncryption'] ?? 'tls';
		$username = $settings['smtpUsername'] ?? '';
		$password = $settings['smtpPassword'] ?? '';

		$this->logger->info(
			'Stackiq: SMTP transport configuration',
			[
				'host' => $host,
				'port' => $port,
				'encryption' => $encryption,
				'has_username' => empty($username) === false,
				'has_password' => empty($password) === false,
			]
		);

		$dsn = sprintf(
			'smtp://%s:%s@%s:%d',
			rawurlencode($username),
			rawurlencode($password),
			$host,
			$port
		);

		if ($encryption !== false && $encryption !== 'none') {
			$dsn .= '?encryption=' . $encryption;
		}

		$encSuffix = '';
		if (empty($encryption) === false && $encryption !== 'none') {
			$encSuffix = '?encryption=' . $encryption;
		}

		$dsnPattern = sprintf('smtp://***:***@%s:%d%s', $host, $port, $encSuffix);

		$this->logger->info('Stackiq: Creating SMTP transport with DSN', ['dsn_pattern' => $dsnPattern]);

		return $this->buildTransport(dsn: $dsn, label: 'SMTP');
	}//end createSmtpTransport()

	/**
	 * Whether initialize() should attempt loadSettings().
	 *
	 * ALWAYS true (register-import-reliability). This previously compared
	 * this app's own semantic version (`appManager->getAppVersion()`, e.g.
	 * "0.2.17") against `ConfigurationService::getConfiguredAppVersion()` —
	 * but that value is not an app semver at all: it is exactly the
	 * register-content version string this same service computes and
	 * passes as the `version` argument to `importFromApp()` (e.g.
	 * "2.3.1+frag.9003c029" — see computeConfigVersion()). Those are two
	 * unrelated versioning schemes sharing one stored slot.
	 * `version_compare("0.2.17", "2.3.1+frag.9003c029", ">")` evaluates to
	 * `false` (verified) because the leading numeral of an app semver here
	 * (0) is always less than the leading numeral of a register-content
	 * version (2). Once any import has ever stored such a value, this
	 * comparison could never return true again for any future app
	 * version bump — permanently preventing loadSettings() from being
	 * invoked, regardless of subsequent register changes. This is the
	 * confirmed mechanism behind the live evidence's "versions DID differ
	 * ... yet nothing imported and no import log line appeared": the
	 * "Attempting to import" log line in loadSettings() never fired
	 * because loadSettings() was never entered.
	 *
	 * loadSettings() is only ever reached from an explicit admin-triggered
	 * controller action or the install/upgrade repair step
	 * (InitializeSettings::run(), which has its own
	 * last_initialized_version gate against repeated runs within the same
	 * app version) — never from a per-request code path — so always
	 * attempting it here is cheap (a couple of file reads plus md5()). The
	 * actual, potentially expensive, schema/register write remains gated
	 * by importFromApp()'s own comparison of two like-for-like
	 * content-derived versions.
	 *
	 * @return bool Always true — see above.
	 *
	 * @spec openspec/specs/settings-service/spec.md#requirement-the-system-shall-run-auto-configuration-import-and-configuration-maintenance-req-003
	 */
	private function shouldLoadSettings(): bool {
		return true;
	}//end shouldLoadSettings()

	/**
	 * Get version information for the app and configuration.
	 *
	 * This method returns version information including the current app version
	 * and the stored configuration version in OpenRegister.
	 *
	 * @return array Version information with app and configuration versions.
	 * @throws \RuntimeException If version retrieval fails.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getVersionInfo(): array {
		try {
			$appId      = \OCA\Stackiq\Kernel\AppIdentity::APP_ID;
			$appVersion = $this->appManager->getAppVersion($appId);

			$this->logger->debug('SettingsService: Getting version information', ['current_app_version' => $appVersion]);

			$storedVersion = $this->storedConfigurationVersion(appId: $appId);
			$comparison    = $this->compareConfigurationVersion(appVersion: $appVersion, storedVersion: $storedVersion);

			$openRegisterInstalled = $this->catalogue->isOpenRegisterInstalled();

			$versionInfo = [
				'appName'               => 'Stackiq',
				'appVersion'            => $appVersion,
				'configuredVersion'     => $storedVersion,
				'versionsMatch'         => $comparison === 0,
				'needsUpdate'           => $comparison === null || $comparison > 0,
				'versionComparison'     => $comparison,
				'isFullyConfigured'     => $this->isFullyConfigured(),
				'autoConfigCompleted'   => $this->config->getValueString($this->appName, 'auto_config_completed', 'false') === 'true',
				'openRegisterInstalled' => $openRegisterInstalled,
				'openRegisterEnabled'   => $openRegisterInstalled && $this->catalogue->isOpenRegisterEnabled(),
			];

			$this->logger->info('SettingsService: Version information compiled', $versionInfo);

			return $versionInfo;
		} catch (\Exception $e) {
			$this->logger->error('SettingsService: Failed to get version information', ['exception' => $e]);
			throw new \RuntimeException('Failed to get version information: ' . $e->getMessage());
		}//end try
	}//end getVersionInfo()

	/**
	 * Reads the configuration version stored in OpenRegister, or null when it cannot be read.
	 *
	 * @param string $appId The app id.
	 *
	 * @return string|null The stored version.
	 */
	private function storedConfigurationVersion(string $appId): ?string {
		try {
			return $this->catalogue->getConfigurationService()->getConfiguredAppVersion($appId);
		} catch (\Exception $e) {
			$this->logger->warning('SettingsService: Could not retrieve stored configuration version', ['exception_message' => $e->getMessage()]);
			return null;
		}
	}//end storedConfigurationVersion()

	/**
	 * Compares the app version with the stored one; null when nothing is stored.
	 *
	 * @param string      $appVersion    The installed app version.
	 * @param string|null $storedVersion The stored configuration version.
	 *
	 * @return int|null -1, 0 or 1 as version_compare() answers, or null.
	 */
	private function compareConfigurationVersion(string $appVersion, ?string $storedVersion): ?int {
		if ($storedVersion === null) {
			return null;
		}

		return version_compare($appVersion, $storedVersion);
	}//end compareConfigurationVersion()

	/**
	 * Forces a complete configuration update regardless of version checks
	 *
	 * This method forces a complete reconfiguration by resetting all relevant
	 * flags and configurations, then performs import and auto-configuration.
	 *
	 * @return array The force update results
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function forceUpdate(): array {
		try {
			$this->logger->info('SettingsService: Starting force update');

			// Reset auto-configuration flag.
			$this->config->setValueString($this->appName, 'auto_config_completed', 'false');

			// Perform forced import.
			$importResult = $this->manualImport(forceImport: true);

			if ($importResult['success'] === false) {
				return [
					'success' => false,
					'message' => 'Force update failed during import: ' . ($importResult['message'] ?? 'Unknown error'),
					'importResult' => $importResult,
				];
			}

			// Verify configuration after force update.
			$finalVersionInfo = $this->getVersionInfo();
			$finalConfigStatus = $this->getConfigurationStatus();

			// For force update, if import succeeded, consider it successful.
			// Version matching is less critical since we forced the update.
			$success = self::forceUpdateSucceeded(importResult: $importResult, versionInfo: $finalVersionInfo);

			$this->logger->info(
				'SettingsService: Force update completed',
				[
					'success' => $success,
					'import_success' => $importResult['success'],
					'final_version_info' => $finalVersionInfo,
					'final_config_status' => $finalConfigStatus,
				]
			);

			return self::forceUpdateSummary(
				importResult: $importResult,
				final: ['versionInfo' => $finalVersionInfo, 'configStatus' => $finalConfigStatus]
			);
		} catch (\Exception $e) {
			$this->logger->error('SettingsService: Force update failed', ['exception_message' => $e->getMessage(), 'exception' => $e]);
			return [
				'success' => false,
				'message' => 'Force update failed: ' . $e->getMessage(),
				'error' => $e->getMessage(),
			];
		}//end try
	}//end forceUpdate()

	/**
	 * Whether a force update counts as successful: the import succeeded and
	 * the app is fully configured or its versions match. Version matching is
	 * less critical since the update was forced.
	 *
	 * @param array $importResult The forced import's result.
	 * @param array $versionInfo  The version information after the update.
	 *
	 * @return bool Whether the force update succeeded.
	 */
	private static function forceUpdateSucceeded(array $importResult, array $versionInfo): bool {
		return ($importResult['success'] ?? false) === true
			&& (($versionInfo['isFullyConfigured'] ?? null) !== false || ($versionInfo['versionsMatch'] ?? false) === true);
	}//end forceUpdateSucceeded()

	/**
	 * Builds the concise force-update answer; the full version and status
	 * structures are cut down to avoid serialization issues.
	 *
	 * @param array                                       $importResult The forced import's result.
	 * @param array{versionInfo: array, configStatus: array} $final     The version information and configuration status after the update.
	 *
	 * @return array The force update results.
	 */
	private static function forceUpdateSummary(array $importResult, array $final): array {
		$success = self::forceUpdateSucceeded(importResult: $importResult, versionInfo: $final['versionInfo']);
		$message = 'Force update completed but configuration needs attention';
		if ($success === true) {
			$message = 'Force update completed successfully';
		}

		return [
			'success'           => $success,
			'message'           => $message,
			'importSuccess'     => $importResult['success'] ?? false,
			'importMessage'     => $importResult['message'] ?? '',
			'finalVersionInfo'  => self::conciseVersionInfo(versionInfo: $final['versionInfo']),
			'finalConfigStatus' => $final['configStatus'],
		];
	}//end forceUpdateSummary()

	/**
	 * The version information fields the force-update answer keeps.
	 *
	 * @param array $versionInfo The version information after the update.
	 *
	 * @return array{appVersion: mixed, configuredVersion: mixed, versionsMatch: mixed, needsUpdate: mixed, isFullyConfigured: mixed}
	 */
	private static function conciseVersionInfo(array $versionInfo): array {
		return [
			'appVersion'        => $versionInfo['appVersion'] ?? null,
			'configuredVersion' => $versionInfo['configuredVersion'] ?? null,
			'versionsMatch'     => $versionInfo['versionsMatch'] ?? false,
			'needsUpdate'       => $versionInfo['needsUpdate'] ?? false,
			'isFullyConfigured' => $versionInfo['isFullyConfigured'] ?? false,
		];
	}//end conciseVersionInfo()

	/**
	 * Resets the auto-configuration to allow it to run again
	 *
	 * This method clears the auto-configuration completion flag and
	 * optionally resets schema/register configurations for testing.
	 *
	 * @param bool $resetConfiguration Whether to also clear schema/register settings
	 *
	 * @return array The reset results
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $resetConfiguration is a simple scope toggle
	 * @spec                                        openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function resetAutoConfiguration(bool $resetConfiguration = false): array {
		try {
			$this->logger->info('Resetting auto-configuration', ['reset_configuration' => $resetConfiguration]);

			// Reset the auto-configuration completion flag.
			$this->config->setValueString($this->appName, 'auto_config_completed', 'false');

			$resetItems = ['auto_config_completed_flag'];

			if ($resetConfiguration === true) {
				// Reset schema and register configurations.
				$configKeysToReset = [
					'voorzieningen_organisatie_source',
					'voorzieningen_organisatie_register',
					'voorzieningen_organisatie_schema',
					'voorzieningen_contactpersoon_source',
					'voorzieningen_contactpersoon_register',
					'voorzieningen_contactpersoon_schema',
					'organization_source',
					'organization_register',
					'organization_schema',
					'contact_source',
					'contact_register',
					'contact_schema',
				];

				foreach ($configKeysToReset as $key) {
					$this->config->setValueString($this->appName, $key, '');
				}

				$resetItems[] = 'schema_register_configurations';
			}//end if

			$this->logger->info('Auto-configuration reset completed', ['reset_items' => $resetItems]);

			return [
				'success' => true,
				'message' => 'Auto-configuration reset successfully',
				'reset_items' => $resetItems,
			];
		} catch (\Exception $e) {
			$this->logger->error('Failed to reset auto-configuration: ' . $e->getMessage());
			return [
				'success' => false,
				'message' => 'Failed to reset auto-configuration: ' . $e->getMessage(),
				'error' => $e->getMessage(),
			];
		}//end try
	}//end resetAutoConfiguration()

	/**
	 * Manually trigger configuration import from JSON.
	 *
	 * This method allows system administrators to manually trigger the import
	 * process, bypassing version checks.
	 *
	 * @param bool $forceImport Whether to force import regardless of version.
	 *
	 * @return array The import results with success/error information.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $forceImport is a simple re-import toggle
	 * @spec                                        openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function manualImport(bool $forceImport = false): array {
		try {
			$this->logger->info('SettingsService: Starting manual import', ['force_import' => $forceImport]);

			// Get version info first.
			$versionInfo = $this->getVersionInfo();

			$this->logger->info('SettingsService: Pre-import version info', $versionInfo);

			// Check if import is needed (unless forced).
			if ($forceImport === false
				&& $versionInfo['versionsMatch'] === true
				&& $versionInfo['isFullyConfigured'] === true
			) {
				$this->logger->info('SettingsService: Import not needed - versions match and fully configured');
				return [
					'success' => false,
					'message' => 'Configuration is already up to date. Use force import if you want to reimport.',
					'versionInfo' => $versionInfo,
				];
			}

			$this->resetAutoConfigFlag(forceImport: $forceImport, versionInfo: $versionInfo);

			// Perform the import.
			$this->logger->info('SettingsService: Starting settings import');
			$importResult = $this->loadSettings(force: $forceImport);
			$this->logger->info('SettingsService: Settings import completed', ['import_result' => $importResult]);

			$autoConfigResult = $this->autoConfigureAfterManualImport();

			// Wait a moment for any async operations to complete.
			usleep(100000);
			// 0.1 seconds.
			// Get updated version info - this should now reflect the changes.
			$this->logger->info('SettingsService: Getting updated version info after import');
			$updatedVersionInfo = $this->getVersionInfo();
			$this->logger->info('SettingsService: Post-import version info', $updatedVersionInfo);

			return [
				'success' => true,
				'message' => $this->manualImportMessage(forceImport: $forceImport, autoConfigured: empty($autoConfigResult) === false),
				'importResult' => $importResult,
				'autoConfigResult' => $autoConfigResult,
				'versionInfo' => $updatedVersionInfo,
				'configurationStatus' => $this->getConfigurationStatus(),
			];
		} catch (\Exception $e) {
			$this->logger->error('SettingsService: Manual import failed', ['exception_message' => $e->getMessage(), 'exception' => $e]);
			return [
				'success' => false,
				'message' => 'Import failed: ' . $e->getMessage(),
				'error' => $e->getMessage(),
				'versionInfo' => $this->getVersionInfo(),
			];
		}//end try
	}//end manualImport()

	/**
	 * Words the success message of a manual import.
	 *
	 * @param bool $forceImport    Whether the import was forced.
	 * @param bool $autoConfigured Whether auto-configuration ran after the import.
	 *
	 * @return string The message.
	 */
	private function manualImportMessage(bool $forceImport, bool $autoConfigured): string {
		$message = 'Configuration imported successfully';
		if ($autoConfigured === true) {
			$message .= ' and auto-configured';
		}

		if ($forceImport === true) {
			$message .= ' (forced import)';
		}

		return $message;
	}//end manualImportMessage()

	/**
	 * Resets the auto-configuration flag when the import is forced or auto-configuration never completed.
	 *
	 * @param bool  $forceImport Whether the import is forced.
	 * @param array $versionInfo The version info read before the import.
	 *
	 * @return void
	 */
	private function resetAutoConfigFlag(bool $forceImport, array $versionInfo): void {
		// If force import is requested or auto-config not completed, reset auto-configuration flag.
		if ($forceImport === true || $versionInfo['autoConfigCompleted'] === false) {
			$this->config->setValueString($this->appName, 'auto_config_completed', 'false');
			$this->logger->info(
				'SettingsService: Reset auto-configuration flag',
				['reason' => ['auto_config_not_completed', 'force_import_requested'][(int)$forceImport]]
			);
		}
	}//end resetAutoConfigFlag()

	/**
	 * Auto-configures after a manual import; a failure is logged and never fails the import.
	 *
	 * @return array|null The configuration that was stored, or null when there was none.
	 */
	private function autoConfigureAfterManualImport(): ?array {
		$autoConfigResult = null;
		try {
			$this->logger->info('SettingsService: Starting auto-configuration after import');
			$autoConfigResult = $this->autoConfigureAfterImport();
			if (empty($autoConfigResult) === true) {
				$this->logger->info('SettingsService: Auto-configuration yielded no results');
			}

			if (empty($autoConfigResult) === false) {
				$this->logger->info('SettingsService: Updating settings with auto-configuration result');
				$this->updateSettings(data: $autoConfigResult);
				$this->logger->info('SettingsService: Auto-configuration completed after import', ['configuration' => array_keys($autoConfigResult)]);
			}
		} catch (\Exception $e) {
			$context = ['exception_message' => $e->getMessage(), 'exception' => $e];
			$this->logger->warning('SettingsService: Auto-configuration failed after import', $context);
			// Don't fail the entire import if auto-configuration fails.
		}//end try

		return $autoConfigResult;
	}//end autoConfigureAfterManualImport()

	/**
	 * Perform consolidated auto-configuration with clean separation of concerns
	 *
	 * This method orchestrates the complete auto-configuration process:
	 * 1. Configuration file loading
	 * 2. Voorzieningen register configuration
	 * 3. AMEF register configuration
	 * 4. User groups configuration
	 *
	 * @param bool $force Whether to force configuration loading.
	 *
	 * @return array Consolidated configuration results
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $force is a simple re-import toggle
	 * @spec                                        openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function performConsolidatedAutoConfiguration(bool $force = false): array {
		$this->logger->info('SettingsService: Starting consolidated auto-configuration', ['force' => $force]);

		$results = [
			'success' => true,
			'message' => 'Auto-configuration completed successfully',
			'steps' => [],
			'errors' => [],
			'timestamp' => time(),
			'force' => $force,
		];

		// Step 1: Load configuration files.
		$this->logger->info('SettingsService: Step 1 - Loading configuration');
		$configResult = $this->loadConfiguration(force: $force);
		$results['steps']['configurationLoad'] = $configResult;
		$this->addStepResult(results: $results, stepResult: $configResult, stepName: 'Configuration loading');

		// Step 2: Configure Voorzieningen (Dutch register system).
		$this->logger->info('SettingsService: Step 2 - Configuring Voorzieningen');
		$voorzieningenResult = $this->configureVoorzieningen();
		$results['steps']['voorzieningenConfiguration'] = $voorzieningenResult;
		$this->addStepResult(results: $results, stepResult: $voorzieningenResult, stepName: 'Voorzieningen configuration');

		// Step 3: Configure AMEF (ArchiMate/English register system).
		$this->logger->info('SettingsService: Step 3 - Configuring AMEF');
		$amefResult = $this->configureAmef();
		$results['steps']['amefConfiguration'] = $amefResult;
		$this->addStepResult(results: $results, stepResult: $amefResult, stepName: 'AMEF configuration');

		// Step 4: Configure User Groups.
		$this->logger->info('SettingsService: Step 4 - Configuring User Groups');
		$groupsResult = $this->configureGroups();
		$results['steps']['groupsConfiguration'] = $groupsResult;
		$this->addStepResult(results: $results, stepResult: $groupsResult, stepName: 'User groups configuration');

		// Determine overall success.
		$results['success'] = empty($results['errors']) === true;
		if ($results['success'] === false) {
			$results['message'] = 'Auto-configuration completed with some issues';
		}

		$this->logger->info(
			'SettingsService: Consolidated auto-configuration completed',
			[
				'success' => $results['success'],
				'errors_count' => count($results['errors']),
			]
		);

		return $results;
	}//end performConsolidatedAutoConfiguration()

	/**
	 * Load configuration files
	 *
	 * @param bool $force Whether to force reload regardless of version.
	 *
	 * @return array Configuration loading result
	 */
	private function loadConfiguration(bool $force): array {
		try {
			$importResult = $this->manualImport(forceImport: $force);

			return ['success' => $importResult['success'], 'message' => $importResult['message'] ?? 'Configuration loaded', 'details' => $importResult];
		} catch (\Exception $e) {
			return ['success' => false, 'message' => 'Configuration loading failed: ' . $e->getMessage(), 'error' => $e->getMessage()];
		}
	}//end loadConfiguration()

	/**
	 * Schema slugs that identify the catalog register when its slug is not `stackiq`.
	 */
	private const VOORZIENINGEN_EXPECTED_SLUGS = [
		'sector',
		'suite',
		'catalogService',
		'vulnerability',
		'contactPerson',
		'organization',
		'usage',
		'catalogContract',
		'connection',
		'software-review',
		'module',
		'compliancy',
		'moduleversie',
		'moduleVersion',
	];

	/**
	 * Voorzieningen configuration key per schema slug. Both moduleversie and
	 * moduleVersion map to the same key.
	 */
	private const VOORZIENINGEN_SLUG_TO_KEY = [
		'organization' => 'organisatie_schema',
		'contactPerson' => 'contactpersoon_schema',
		'suite' => 'suite_schema',
		'catalogService' => 'dienst_schema',
		'vulnerability' => 'kwetsbaarheid_schema',
		'usage' => 'gebruik_schema',
		'catalogContract' => 'contract_schema',
		'connection' => 'koppeling_schema',
		'software-review' => 'beoordeeling_schema',
		'module' => 'module_schema',
		'compliancy' => 'compliancy_schema',
		'moduleversie' => 'moduleVersie_schema',
		'moduleVersion' => 'moduleVersie_schema',
		'sector' => 'sector_schema',
		'sbomComponent' => 'sbomComponent_schema',
		'maintenanceWindow' => 'maintenanceWindow_schema',
		'attestationRound' => 'attestationRound_schema',
		'attestationRequest' => 'attestationRequest_schema',
	];

	/**
	 * Configure Voorzieningen register and schemas
	 *
	 * @return array Voorzieningen configuration result
	 */
	private function configureVoorzieningen(): array {
		try {
			$objectService = $this->catalogue->getObjectService();
			if ($objectService === null) {
				return [
					'success' => false,
					'message' => 'OpenRegister service not available',
				];
			}

			$lookup = $this->findVoorzieningenTarget();
			if ($lookup['failure'] !== null) {
				return $lookup['failure'];
			}

			$targetRegister = $lookup['register'];

			$config = $this->mapVoorzieningenSchemas(targetRegister: $targetRegister);

			$this->logger->info('DEBUG: Final config before persist', ['config' => $config]);

			// Persist normalized config.
			$this->catalogue->setVoorzieningenConfig(config: array_merge($this->catalogue->getVoorzieningenConfig(), $config));

			return [
				'success' => true,
				'message' => 'Voorzieningen configured successfully',
				'configured' => $config,
			];
		} catch (\Exception $e) {
			return [
				'success' => false,
				'message' => 'Voorzieningen configuration failed: ' . $e->getMessage(),
				'error' => $e->getMessage(),
			];
		}//end try
	}//end configureVoorzieningen()

	/**
	 * Lists the registers and picks the Voorzieningen one.
	 *
	 * @return array The register under `register`, or the failure answer under `failure`.
	 */
	private function findVoorzieningenTarget(): array {
		try {
			$registers = $this->catalogue->getRegisterService()->findAll();
		} catch (\TypeError|\Exception $e) {
			return $this->registersUnavailable(error: $e);
		}

		if (empty($registers) === true) {
			return ['register' => null, 'failure' => ['success' => false, 'message' => 'No registers available']];
		}

		$targetRegister = $this->findVoorzieningenRegister(registers: $registers, schemaMapper: $this->voorzieningenSchemaMapper());
		if ($targetRegister === null) {
			return ['register' => null, 'failure' => ['success' => false, 'message' => 'Voorzieningen register not found']];
		}

		return ['register' => $targetRegister, 'failure' => null];
	}//end findVoorzieningenTarget()

	/**
	 * Log that the registers could not be listed and answer the failure.
	 *
	 * @param \Throwable $error Why listing the registers failed.
	 *
	 * @return array{register: null, failure: array{success: false, message: string}} The failure answer.
	 */
	private function registersUnavailable(\Throwable $error): array {
		$where = ['exception' => $error->getMessage(), 'file' => $error->getFile(), 'line' => $error->getLine()];
		$this->logger->warning('OpenRegister RegisterService->findAll() failed in configureVoorzieningen', $where);
		return ['register' => null, 'failure' => ['success' => false, 'message' => 'Failed to retrieve registers: ' . $error->getMessage()]];
	}//end registersUnavailable()

	/**
	 * The OpenRegister schema mapper, or null when it is not available.
	 *
	 * @return object|null The schema mapper.
	 */
	private function voorzieningenSchemaMapper(): ?object {
		try {
			return $this->container->get(\OCA\OpenRegister\Db\SchemaMapper::class);
		} catch (\Exception $e) {
			$this->logger->warning('SchemaMapper not available for Voorzieningen detection', ['error' => $e->getMessage()]);
			return null;
		}
	}//end voorzieningenSchemaMapper()

	/**
	 * Find the catalog register by slug, or by the presence of expected schema slugs.
	 *
	 * The slug moved `voorzieningen` -> `stackiq`; MigrateRegisterSlug renames the
	 * row before this ever runs, and the schema-slug fallback still finds the
	 * register on an install where that rename was refused. The `stackiq` register
	 * wins at once; otherwise the last register with six or more expected schema
	 * slugs is used.
	 *
	 * @param iterable    $registers    The registers, as entities or arrays.
	 * @param object|null $schemaMapper The schema mapper, if available.
	 *
	 * @return array|null The register with full schema details, or null.
	 */
	private function findVoorzieningenRegister(iterable $registers, ?object $schemaMapper): ?array {
		$targetRegister = null;
		foreach ($registers as $register) {
			if ($register instanceof \OCA\OpenRegister\Db\Register) {
				$register = $register->jsonSerialize();
			}

			$schemas = $register['schemas'] ?? [];
			if (strtolower($register['slug'] ?? '') === 'stackiq') {
				[$details, $failures] = $this->voorzieningenSchemaDetails(schemas: $schemas, schemaMapper: $schemaMapper);
				foreach ($failures as [$schemaId, $error]) {
					$this->logger->warning('Failed to fetch schema details', ['schemaId' => $schemaId, 'error' => $error]);
				}

				$register['schemas'] = $details;
				return $register;
			}

			$schemaSlugs = array_map(
				static fn (array $schema): string => strtolower($schema['slug'] ?? ''),
				$this->voorzieningenSchemaDetails(schemas: $schemas, schemaMapper: $schemaMapper)[0]
			);
			if (count(array_intersect(self::VOORZIENINGEN_EXPECTED_SLUGS, $schemaSlugs)) >= 6) {
				$register['schemas'] = $this->voorzieningenSchemaDetails(schemas: $schemas, schemaMapper: $schemaMapper)[0];
				$targetRegister = $register;
			}
		}

		return $targetRegister;
	}//end findVoorzieningenRegister()

	/**
	 * Full schema objects for a register's schemas: inline objects with a slug
	 * are kept, numeric ids are fetched through the schema mapper, and anything
	 * else or anything that cannot be fetched is skipped.
	 *
	 * @param array       $schemas      The register's schemas, as objects or ids.
	 * @param object|null $schemaMapper The schema mapper, if available.
	 *
	 * @return array{0: array, 1: list<array{0: int|string, 1: string}>} The schema objects, and each schema id that failed with its error.
	 */
	private function voorzieningenSchemaDetails(array $schemas, ?object $schemaMapper): array {
		$details  = [];
		$failures = [];
		foreach ($schemas as $schema) {
			try {
				$detail = $this->schemaDetail(schema: $schema, schemaMapper: $schemaMapper);
				if ($detail !== null) {
					$details[] = $detail;
				}
			} catch (\Exception $e) {
				$failures[] = [$schema, $e->getMessage()];
			}
		}

		return [$details, $failures];
	}//end voorzieningenSchemaDetails()

	/**
	 * One schema object: an inline object with a slug as it is, a numeric id
	 * fetched through the schema mapper, anything else skipped.
	 *
	 * @param mixed       $schema       The schema, as an object or an id.
	 * @param object|null $schemaMapper The schema mapper, if available.
	 *
	 * @return array|null The schema object, or null when it is skipped or not found.
	 *
	 * @throws \Exception When the mapper cannot fetch the schema.
	 */
	private function schemaDetail(mixed $schema, ?object $schemaMapper): ?array {
		if (is_array($schema) === true && isset($schema['slug']) === true) {
			return $schema;
		}

		if (is_numeric($schema) === false || $schemaMapper === null) {
			return null;
		}

		return $schemaMapper->find((int) $schema)?->jsonSerialize();
	}//end schemaDetail()

	/**
	 * Map the register's schemas to Voorzieningen configuration keys, trying
	 * each slug in its original case before lowercase.
	 *
	 * @param array $targetRegister The register with full schema details.
	 *
	 * @return array<string, string> The configuration.
	 */
	private function mapVoorzieningenSchemas(array $targetRegister): array {
		$slugToKey = self::VOORZIENINGEN_SLUG_TO_KEY;
		$config    = [ 'register' => (string)($targetRegister['id'] ?? '') ];

		$this->logger->info(
			'DEBUG: About to process schemas',
			[
				'register_id' => $targetRegister['id'],
				'schemas_count' => count($targetRegister['schemas'] ?? []),
				'slugToKey_map' => $slugToKey,
			]
		);

		foreach (($targetRegister['schemas'] ?? []) as $schema) {
			$originalSlug  = $schema['slug'] ?? '';
			$lowercaseSlug = strtolower($originalSlug);

			$this->logSchemaSlugs(
				schema: $schema,
				slugMapping: [
					[$originalSlug, isset($slugToKey[$originalSlug])],
					[$lowercaseSlug, isset($slugToKey[$lowercaseSlug])],
				]
			);

			$usedSlug = $this->mappedSlug(slugs: [$originalSlug, $lowercaseSlug], slugToKey: $slugToKey);

			if ($usedSlug === null) {
				$this->logger->debug(
					'DEBUG: No mapping found for schema slug',
					[
						'original_slug' => $originalSlug,
						'lowercase_slug' => $lowercaseSlug,
					]
				);
				continue;
			}

			$config[$slugToKey[$usedSlug]] = (string)$schema['id'];
			$this->logger->info(
				'DEBUG: Mapped schema successfully',
				[
					'used_slug' => $usedSlug,
					'config_key' => $slugToKey[$usedSlug],
					'schema_id' => $schema['id'],
				]
			);
		}//end foreach

		return $config;
	}//end mapVoorzieningenSchemas()

	/**
	 * Log a schema's slugs and whether either has a configuration key.
	 *
	 * @param array                          $schema      The schema.
	 * @param array<int, array{string,bool}> $slugMapping The slug as declared, then in lower case, each with whether it has a configuration key.
	 *
	 * @return void
	 */
	private function logSchemaSlugs(array $schema, array $slugMapping): void {
		[[$originalSlug, $hasOriginal], [$lowercaseSlug, $hasLowercase]] = $slugMapping;
		$this->logger->info(
			'DEBUG: Processing schema',
			[
				'original_slug' => $originalSlug,
				'lowercase_slug' => $lowercaseSlug,
				'schema_id' => $schema['id'] ?? 'NO_ID',
				'has_mapping_original' => $this->yesNo(flag: $hasOriginal),
				'has_mapping_lowercase' => $this->yesNo(flag: $hasLowercase),
			]
		);
	}//end logSchemaSlugs()

	/**
	 * The first of the slugs that has a configuration key.
	 *
	 * @param array<int, string>   $slugs     The slug as declared, then in lower case.
	 * @param array<string,string> $slugToKey The slug to configuration key map.
	 *
	 * @return string|null The slug to map with, or null when none has a key.
	 */
	private function mappedSlug(array $slugs, array $slugToKey): ?string {
		foreach ($slugs as $slug) {
			if (isset($slugToKey[$slug]) === true) {
				return $slug;
			}
		}

		return null;
	}//end mappedSlug()

	/**
	 * 'YES' or 'NO' for a log context flag.
	 *
	 * @param bool $flag The flag.
	 *
	 * @return string 'YES' or 'NO'.
	 */
	private function yesNo(bool $flag): string {
		if ($flag === true) {
			return 'YES';
		}

		return 'NO';
	}//end yesNo()

	/**
	 * Configure AMEF register and schemas
	 *
	 * @return array AMEF configuration result
	 */
	private function configureAmef(): array {
		try {
			if ($this->catalogue->getObjectService() === null) {
				return $this->amefFailure(message: 'OpenRegister service not available');
			}

			try {
				$registers = $this->catalogue->getRegisterService()->findAll();
			} catch (\TypeError|\Exception $e) {
				$this->logger->warning(
					'OpenRegister RegisterService->findAll() failed in configureAmef',
					[
						'exception' => $e->getMessage(),
						'file' => $e->getFile(),
						'line' => $e->getLine(),
					]
				);
				return $this->amefFailure(message: 'Failed to retrieve registers: ' . $e->getMessage());
			}

			if (empty($registers) === true) {
				return $this->amefFailure(message: 'No registers available');
			}

			$targetRegister = $this->detectAmefRegister(registers: $registers);
			if ($targetRegister === null) {
				return $this->amefFailure(message: 'AMEF register not found');
			}

			$config = $this->amefConfigFromRegister(register: $targetRegister);

			// Persist consolidated AMEF config JSON.
			$this->catalogue->setAmefConfig(config: $config);

			return [
				'success' => true,
				'message' => 'AMEF configuration completed successfully',
				'configured' => $config,
				'errors' => [],
			];
		} catch (\Exception $e) {
			return $this->amefFailure(message: 'AMEF configuration failed: ' . $e->getMessage()) + ['error' => $e->getMessage()];
		}//end try
	}//end configureAmef()

	/**
	 * The result of an AMEF configuration that did not complete.
	 *
	 * @param string $message Why it did not complete
	 *
	 * @return array{success: false, message: string} The failed result
	 */
	private function amefFailure(string $message): array {
		return [
			'success' => false,
			'message' => $message,
		];
	}//end amefFailure()

	/**
	 * Detect the AMEF register by the presence of core AMEF schemas (not by slug).
	 *
	 * @param array $registers The registers as returned by OpenRegister
	 *
	 * @return array|null The register with the most core schemas (at least 3), with schema details, or null
	 */
	private function detectAmefRegister(array $registers): ?array {
		$amefCoreSlugs = ['model', 'element', 'relation', 'view', 'organization', 'property', 'property-definition'];

		$registers = array_map(
			static function ($register) {
				if (($register instanceof \OCA\OpenRegister\Db\Register)) {
					return $register->jsonSerialize();
				}

				return (array)$register;
			},
			$registers
		);

		$schemaMap = $this->fetchSchemaMap(registers: $registers, failureMessage: 'SchemaMapper not available for AMEF detection');

		$best = null;
		$bestCount = 0;
		foreach ($registers as $register) {
			$register = $this->withSchemaDetails(register: $register, schemaMap: $schemaMap);
			$schemaSlugs = array_map(
				static fn ($schema) => strtolower($schema['slug'] ?? ''),
				($register['schemas'] ?? [])
			);

			// Threshold: at least model + 2 others; prefer the register with most matches.
			$matches = count(array_intersect($amefCoreSlugs, $schemaSlugs));
			if ($matches >= 3 && $matches > $bestCount) {
				$best = $register;
				$bestCount = $matches;
			}
		}

		return $best;
	}//end detectAmefRegister()

	/**
	 * Build the AMEF config (register id and one schema id per known key) from a register.
	 *
	 * @param array $register The AMEF register with schema details
	 *
	 * @return array<string, string> The AMEF configuration
	 */
	private function amefConfigFromRegister(array $register): array {
		// All known keys start empty to provide a stable shape.
		$config = ['register' => (string)($register['id'] ?? '')] + array_fill_keys(
			['organization_schema', 'element_schema', 'relation_schema', 'view_schema', 'model_schema', 'property_definition_schema'],
			''
		);

		$allowed = ['organization', 'element', 'relation', 'view', 'model', 'property-definition'];
		foreach (($register['schemas'] ?? []) as $schema) {
			$slug = strtolower($schema['slug'] ?? '');
			if (in_array($slug, $allowed, true) === true) {
				// The property-definition schema has an underscore in its config key.
				$config[str_replace('-', '_', $slug) . '_schema'] = (string)$schema['id'];
			}
		}

		return $config;
	}//end amefConfigFromRegister()

	/**
	 * Configure required user groups
	 *
	 * @return array User groups configuration result
	 */
	private function configureGroups(): array {
		try {
			return $this->groupsOutcome(result: $this->createAndConfigureUserGroups());
		} catch (\Exception $e) {
			return [
				'success' => false,
				'message' => 'User groups configuration failed: ' . $e->getMessage(),
				'error' => $e->getMessage(),
			];
		}
	}//end configureGroups()

	/**
	 * Shape the user-groups creation result with defaults for the optional counts.
	 *
	 * @param array $result The raw createAndConfigureUserGroups() result.
	 *
	 * @return array The configuration result.
	 */
	private function groupsOutcome(array $result): array {
		return [
			'success' => $result['success'],
			'message' => $result['message'],
			'created' => $result['created'] ?? [],
			'existing' => $result['existing'] ?? [],
			'total' => $result['total'] ?? 0,
		];
	}//end groupsOutcome()

	/**
	 * Add step result to overall results and handle errors
	 *
	 * @param array $results The results array (passed by reference).
	 * @param array $stepResult The result of a configuration step.
	 * @param string $stepName The name of the step for error reporting.
	 *
	 * @return void
	 */
	private function addStepResult(array &$results, array $stepResult, string $stepName): void {
		if ($stepResult['success'] !== false) {
			$this->logger->info("SettingsService: {$stepName} successful");
			return;
		}

		$results['errors'][] = $stepName . ' failed: ' . ($stepResult['message'] ?? 'Unknown error');
		$this->logger->warning(
			"SettingsService: {$stepName} failed",
			[
				'error' => $stepResult['message'] ?? 'Unknown error',
			]
		);
	}//end addStepResult()

	/**
	 * Get consolidated configuration as JSON objects
	 *
	 * @return array The consolidated configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getConsolidatedConfiguration(): array {
		// Get email config and include templates.
		$emailConfig = $this->getEmailConfig();
		$emailConfig['templates'] = [
			'organization_registration' => $this->emailSettings->getEmailTemplate(templateName: 'organization_registration'),
			'organization_activation' => $this->emailSettings->getEmailTemplate(templateName: 'organization_activation'),
			'user_creation' => $this->emailSettings->getEmailTemplate(templateName: 'user_creation'),
		];

		// Get Voorzieningen and AMEF configs (without object counts for performance).
		$voorzieningenConfig = $this->catalogue->getVoorzieningenConfig();
		$amefConfig = $this->catalogue->getAmefConfig();

		return [
			'voorzieningen' => $voorzieningenConfig,
			'amef' => $amefConfig,
			'email' => $emailConfig,
			'archimate' => $this->getArchiMateStatus(),
			'userGroups' => [
				'generic' => $this->roleGroupSettings->getGenericUserGroups(),
				'organizationAdmin' => $this->roleGroupSettings->getOrganizationAdminGroups(),
				'superUser' => $this->roleGroupSettings->getSuperUserGroups(),
			],
		];
	}//end getConsolidatedConfiguration()

	/**
	 * Get Email configuration as JSON object
	 *
	 * @return array The email configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getEmailConfig(): array {
		$config = $this->config->getValueString($this->appName, 'email_config', '{}');
		$decoded = json_decode($config, true);

		if (is_array($decoded) === false) {
			// Fallback to individual config values for backward compatibility.
			$decoded = [
				'enabled' => $this->config->getValueString($this->appName, 'email_enabled', 'false') === 'true',
				'transport_type' => $this->config->getValueString($this->appName, 'email_transport_type', 'smtp'),
				'smtp_host' => $this->config->getValueString($this->appName, 'email_smtp_host', ''),
				'smtp_port' => $this->config->getValueString($this->appName, 'email_smtp_port', '587'),
				'smtp_username' => $this->config->getValueString($this->appName, 'email_smtp_username', ''),
				'smtp_password' => $this->config->getValueString($this->appName, 'email_smtp_password', ''),
				'smtp_encryption' => $this->config->getValueString($this->appName, 'email_smtp_encryption', 'tls'),
				'sender_email' => $this->config->getValueString($this->appName, 'sender_email', ''),
				'sender_name' => $this->config->getValueString($this->appName, 'sender_name', ''),
				'mailjet_api_key' => $this->config->getValueString($this->appName, 'email_mailjet_api_key', ''),
				'mailjet_secret_key' => $this->config->getValueString($this->appName, 'email_mailjet_secret_key', ''),
			];
		}

		return $decoded;
	}//end getEmailConfig()

	/**
	 * Set Email configuration as JSON object
	 *
	 * @param array $config The email configuration.
	 *
	 * @return void
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function setEmailConfig(array $config): void {
		// Email config doesn't typically affect schema/register IDs, but clear cache for consistency.
		$this->catalogue->clearConfigurationCache();

		$jsonConfig = json_encode($config, JSON_PRETTY_PRINT);
		$this->config->setValueString($this->appName, 'email_config', $jsonConfig);
	}//end setEmailConfig()

	/**
	 * Get ArchiMate import/export status and AMEF object counts
	 *
	 * This method delegates to ArchiMateService to avoid code duplication
	 * and ensure consistency in ArchiMate status management.
	 *
	 * @return array The ArchiMate status with object counts
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getArchiMateStatus(): array {
		try {
			// Get ArchiMateService from container to avoid circular dependency.
			$archiMateService = $this->container->get(\OCA\Stackiq\Service\ArchiMateService::class);

			return $archiMateService->getArchiMateStatus();
		} catch (\Exception $e) {
			$this->logger->error(
				'SettingsService: Failed to get ArchiMate status from ArchiMateService',
				[
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			// Fallback to direct config access if ArchiMateService is not available.
			$importStatus = $this->config->getValueString($this->appName, 'archimate_import_status', '{}');
			$exportStatus = $this->config->getValueString($this->appName, 'archimate_export_status', '{}');

			$importDecoded = json_decode($importStatus, true);
			$exportDecoded = json_decode($exportStatus, true);

			// Get AMEF object counts.
			$amefObjectCounts = $this->objectCounts()->amefCounts();

			$importValue = [];
			if (is_array($importDecoded) === true) {
				$importValue = $importDecoded;
			}

			$exportValue = [];
			if (is_array($exportDecoded) === true) {
				$exportValue = $exportDecoded;
			}

			return [
				'import' => $importValue,
				'export' => $exportValue,
				'totalElementObjects' => $amefObjectCounts['totalElementObjects'],
				'totalOrganizationObjects' => $amefObjectCounts['totalOrganizationObjects'],
				'totalViewObjects' => $amefObjectCounts['totalViewObjects'],
				'totalRelationshipsObjects' => $amefObjectCounts['totalRelationshipsObjects'],
				'totalModelObjects' => $amefObjectCounts['totalModelObjects'],
			];
		}//end try
	}//end getArchiMateStatus()

	/**
	 * Configuration keys that compaction replaced; cleanup deletes them.
	 *
	 * @var string[]
	 */
	private const OLD_CONFIGURATION_KEYS = [
			// Voorzieningen keys - old individual keys.
			'voorzieningen_register',
			'voorzieningen_organisatie_schema',
			'voorzieningen_contactpersoon_schema',
			'voorzieningen_gebruiker_schema',
			// Deprecated - no longer used.
			'voorzieningen_contactgegevens_schema',
			// Deprecated - no longer used.
			'voorzieningen_organisatie_source',
			'voorzieningen_contactpersoon_source',
			'voorzieningen_gebruiker_source',
			// Deprecated - no longer used.
			'voorzieningen_contactgegevens_source',
			// Deprecated - no longer used.
			'voorzieningen_organisatie_register',
			'voorzieningen_contactpersoon_register',
			'voorzieningen_gebruiker_register',
			// Deprecated - no longer used.
			'voorzieningen_contactgegevens_register',
			// Deprecated - no longer used.
			// Old Voorzieningen schema keys that no longer exist in register.
			'voorzieningen_voorziening_schema',
			'voorzieningen_voorziening_aanbod_schema',
			'voorzieningen_voorziening_versie_schema',
			'voorzieningen_standaard_schema',
			'voorzieningen_review_schema',
			'voorzieningen_voorziening_module_schema',
			'voorzieningen_verklaring_schema',
			'voorzieningen_koppeling_gebruik_schema',
			'voorzieningen_module_gebruik_schema',
			'voorzieningen_module_versie_schema',

			// AMEF keys - old individual keys.
			'amef_register_id',
			'amef_organizations_schema',
			'amef_elements_schema',
			'amef_relationships_schema',
			'amef_views_schema',
			'amef_models_schema',
			'amef_property_definitions_schema',
			'amef_organization_source',
			'amef_organization_register',
			'amef_organization_schema',
			'amef_elementss_schema',
			'amef_organizationss_schema',
			'amef_relationshipss_schema',

			// AMEF keys with hyphen format (old).
			'amef_property-definition_schema',
			'amef_extendview_schema',
			// No longer in register.
			// Email keys.
			'email_enabled',
			'email_transport_type',
			'email_smtp_host',
			'email_smtp_port',
			'email_smtp_username',
			'email_smtp_password',
			'email_smtp_encryption',
			'sender_email',
			'sender_name',
			'email_mailjet_api_key',
			'email_mailjet_secret_key',
			'email_sendgrid_api_key',
			'email_mailgun_api_key',
			'email_mailgun_domain',
			'email_postmark_api_key',
			'email_ses_access_key',
			'email_ses_secret_key',
			'email_ses_region',
			'email_org_registration_enabled',
			'email_org_activation_enabled',
			'email_user_creation_enabled',
			'test_receiver_override',
	];

	/**
	 * Clean up old individual configuration values after compaction
	 * This method removes the old scattered config values after successful compaction
	 *
	 * @return array Cleanup results
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function cleanupOldConfiguration(): array {
		$results = ['success' => true, 'cleaned' => [], 'errors' => []];

		try {
			$this->deleteOldConfigurationKeys(results: $results);
			$this->logger->info(
				'Old configuration cleanup completed',
				['cleaned_keys' => count($results['cleaned']), 'errors' => count($results['errors'])]
			);
		} catch (\Exception $e) {
			$results['success']  = false;
			$results['errors'][] = 'Cleanup failed: ' . $e->getMessage();
			$this->logger->error('Old configuration cleanup failed', ['error' => $e->getMessage()]);
		}//end try

		return $results;
	}//end cleanupOldConfiguration()

	/**
	 * Deletes every old configuration key, recording the outcome per key.
	 *
	 * @param array $results The cleanup results, extended in place.
	 *
	 * @return void
	 */
	private function deleteOldConfigurationKeys(array &$results): void {
		foreach (self::OLD_CONFIGURATION_KEYS as $key) {
			try {
				$this->config->deleteKey($this->appName, $key);
				$results['cleaned'][] = $key;
			} catch (\Exception $e) {
				$results['errors'][] = "Failed to delete key '{$key}': " . $e->getMessage();
			}
		}
	}//end deleteOldConfigurationKeys()

	// ======================================================.
	// CONTROLLER BUSINESS LOGIC METHODS.
	// ======================================================.

	/**
	 * Get all settings including user groups and email settings
	 * This aggregates all settings data for the main settings endpoint
	 *
	 * @return array Complete settings data
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getAllSettings(): array {
		try {
			// Provide only lightweight settings data. Section-specific data is.
			// available via focused endpoints for performance.
			$base = $this->getSettings();

			$versionInfo = $this->getVersionInfo();

			// Get voorzieningen config (lightweight - just reads from config storage).
			$voorzieningenConfig = $this->catalogue->getVoorzieningenConfig();

			// Get amef config directly from config storage (avoid heavy ArchiMateService call).
			$amefConfigJson = $this->config->getValueString($this->appName, 'amef_config', '{}');
			$amefConfig = json_decode($amefConfigJson, true);
			if (is_array($amefConfig) === false) {
				$amefConfig = [
					'register' => $this->config->getValueString($this->appName, 'amef_register_id', ''),
					'organization_schema' => $this->config->getValueString($this->appName, 'amef_organizations_schema', ''),
					'element_schema' => $this->config->getValueString($this->appName, 'amef_elements_schema', ''),
					'relation_schema' => $this->config->getValueString($this->appName, 'amef_relationships_schema', ''),
					'view_schema' => $this->config->getValueString($this->appName, 'amef_views_schema', ''),
					'model_schema' => $this->config->getValueString($this->appName, 'amef_models_schema', ''),
				];
			}

			$result = [
				'availableRegisters' => $base['availableRegisters'] ?? [],
				'versionInfo' => $versionInfo,
				'voorzieningenConfig' => $voorzieningenConfig,
				'amefConfig' => $amefConfig,
				'timestamp' => time(),
			];

			return $result;
		} catch (\Exception $e) {
			$this->logger->error('SettingsService: Failed to get all settings', ['exception' => $e->getMessage()]);
			return [
				'success' => false,
				'error' => $e->getMessage(),
			];
		}//end try
	}//end getAllSettings()

	/**
	 * The counter behind the object counts and statistics.
	 *
	 * @return SettingsObjectCounts
	 */
	private function objectCounts(): SettingsObjectCounts {
		return new SettingsObjectCounts(settings: $this, container: $this->container, logger: $this->logger);

	}//end objectCounts()

	/**
	 * Get object counts statistics for all configured registers
	 *
	 * @return array Statistics for all registers with object counts
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getObjectCountsStatistics(): array {
		return $this->objectCounts()->statistics();
	}//end getObjectCountsStatistics()

	// ======================================================.
	// FOCUSED ENDPOINT METHODS FOR PERFORMANCE OPTIMIZATION.
	// ======================================================.

	/**
	 * Get ArchiMate configuration only
	 *
	 * @return array ArchiMate configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getArchiMateConfig(): array {
		try {
			$config = $this->catalogue->getAmefConfig();
			$status = $this->getArchiMateStatus();

			return [
				'success' => true,
				'config' => $config,
				'status' => $status,
				'timestamp' => time(),
			];
		} catch (\Exception $e) {
			return $this->failedConfigOutcome(verb: 'get', what: 'ArchiMate config', error: $e);
		}//end try
	}//end getArchiMateConfig()

	/**
	 * Update ArchiMate configuration
	 *
	 * @param array $config ArchiMate configuration data
	 *
	 * @return array Result of the update operation
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateArchiMateConfig(array $config): array {
		try {
			$this->catalogue->setAmefConfig(config: $config);

			return [
				'success' => true,
				'message' => 'ArchiMate configuration updated successfully',
				'config' => $this->catalogue->getAmefConfig(),
			];
		} catch (\Exception $e) {
			return $this->failedConfigOutcome(verb: 'update', what: 'ArchiMate config', error: $e, context: ['config' => $config]);
		}//end try
	}//end updateArchiMateConfig()

	/**
	 * Get email configuration only
	 *
	 * @return array Email configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getEmailConfigFocused(): array {
		try {
			return $this->redactedEmailConfig();
		} catch (\Exception $e) {
			$this->logger->error('Failed to get email config', ['exception' => $e->getMessage()]);
			return [
				'success' => false,
				'message' => 'Failed to get email config: ' . $e->getMessage(),
			];
		}//end try
	}//end getEmailConfigFocused()

	/**
	 * Email settings and templates with the secrets redacted.
	 *
	 * Redact before this leaves the process. getEmailSettings() returns the real
	 * secrets (SymfonyEmailService needs them to send); the result goes straight
	 * into an HTTP response, so the SMTP password and the SendGrid / Mailgun /
	 * Postmark / SES / Mailjet keys must never ride along.
	 *
	 * @return array The email configuration.
	 */
	private function redactedEmailConfig(): array {
		return [
			'success' => true,
			'emailSettings' => $this->emailSettings->redactEmailSecrets(settings: $this->emailSettings->getEmailSettings()),
			'emailTemplates' => $this->emailSettings->getAllEmailTemplates(),
			'timestamp' => time(),
		];
	}//end redactedEmailConfig()

	/**
	 * Update email configuration
	 *
	 * @param array $config Email configuration data
	 *
	 * @return array Result of the update operation
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateEmailConfig(array $config): array {
		try {
			// No isset($config) guard: it is a required, non-nullable parameter.
			$result = $this->emailSettings->updateEmailSettings(emailSettings: $config);
			if ($result['success'] === false) {
				return $result;
			}

			return [
				'success' => true,
				'message' => 'Email configuration updated successfully',
				'config' => $this->getEmailConfig(),
			];
		} catch (\Exception $e) {
			$this->logger->error(
				'Failed to update email config',
				[
					// Only the KEYS. The payload carries the SMTP password and the provider
					// API keys, so logging $config verbatim wrote them to nextcloud.log.
					'exception' => $e->getMessage(),
					'configKeys' => array_keys($config),
				]
			);
			return [
				'success' => false,
				'message' => 'Failed to update email config: ' . $e->getMessage(),
			];
		}//end try
	}//end updateEmailConfig()

	/**
	 * Get AMEF configuration only
	 *
	 * @return array AMEF configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getAmefConfigFocused(): array {
		try {
			$config = $this->catalogue->getAmefConfig();

			return [
				'success' => true,
				'config' => $config,
				'timestamp' => time(),
			];
		} catch (\Exception $e) {
			return $this->failedConfigOutcome(verb: 'get', what: 'AMEF config', error: $e);
		}
	}//end getAmefConfigFocused()

	/**
	 * Log a failed configuration read or write and build its failure outcome.
	 *
	 * @param string               $verb    What was attempted: "get" or "update"
	 * @param string               $what    What it was attempted on, e.g. "AMEF config"
	 * @param \Exception           $error   The failure
	 * @param array<string,mixed>  $context Extra log context
	 *
	 * @return array{success: false, message: string} The failure outcome
	 */
	private function failedConfigOutcome(string $verb, string $what, \Exception $error, array $context=[]): array {
		$this->logger->error('Failed to '.$verb.' '.$what, (['exception' => $error->getMessage()] + $context));
		return [
			'success' => false,
			'message' => 'Failed to '.$verb.' '.$what.': '.$error->getMessage(),
		];
	}//end failedConfigOutcome()

	/**
	 * Update AMEF configuration
	 *
	 * @param array $config AMEF configuration data
	 *
	 * @return array Result of the update operation
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateAmefConfig(array $config): array {
		try {
			// Remove framework routing keys.
			unset($config['_route']);

			// Load existing config to allow merging (getAmefConfig() is declared to return array).
			$existing = $this->catalogue->getAmefConfig();

			$targetRegisterId = (string)($config['register'] ?? ($existing['register'] ?? ''));

			// Only singular schema keys are accepted; unknown keys are ignored silently.
			$validated = [];
			if ($targetRegisterId !== '' && $this->catalogue->getObjectService() !== null) {
				$validated = $this->validatedAmefSchemaKeys(config: $config, registerId: $targetRegisterId);
			}

			// Merge: keep register and any validated schema keys; drop unknowns.
			$merged = $existing;
			if ($targetRegisterId !== '') {
				$merged['register'] = $targetRegisterId;
			}

			foreach (self::AMEF_SCHEMA_KEYS as $key) {
				// A validated id wins; an absent key gets an empty string for frontend mapping stability.
				if (array_key_exists($key, $validated) === true || array_key_exists($key, $merged) === false) {
					$merged[$key] = ($validated[$key] ?? '');
				}
			}

			$this->catalogue->setAmefConfig(config: $merged);

			return [
				'success' => true,
				'message' => 'AMEF configuration updated successfully',
				'config' => $this->catalogue->getAmefConfig(),
			];
		} catch (\Exception $e) {
			$this->logger->error('Failed to update AMEF config', ['exception' => $e->getMessage(), 'config' => $config]);
			return [
				'success' => false,
				'message' => 'Failed to update AMEF config: ' . $e->getMessage(),
			];
		}//end try
	}//end updateAmefConfig()

	/**
	 * Keep the provided AMEF schema ids that belong to the chosen register.
	 *
	 * @param array  $config     The provided AMEF configuration
	 * @param string $registerId The chosen register id
	 *
	 * @return array<string, string> The valid schema ids keyed by config key
	 */
	private function validatedAmefSchemaKeys(array $config, string $registerId): array {
		$schemaIdSet = $this->registerSchemaIdSet(registerId: $registerId);

		$validated = [];
		foreach (self::AMEF_SCHEMA_KEYS as $key) {
			if (array_key_exists($key, $config) === false) {
				continue;
			}

			$value = (string)$config[$key];
			if ($value !== '' && isset($schemaIdSet[$value]) === true) {
				$validated[$key] = $value;
				continue;
			}

			// Skip invalid or cross-register ids.
			$this->logger->warning(
				'SettingsService: Ignored AMEF config key, invalid schema/register combo',
				[
					'key' => $key,
					'value' => $value,
					'register' => $registerId,
				]
			);
		}

		return $validated;
	}//end validatedAmefSchemaKeys()

	/**
	 * The set of schema ids (as keys) of one register.
	 *
	 * @param string $registerId The register id
	 *
	 * @return array<string, true> Schema ids, empty when the registers cannot be read
	 */
	private function registerSchemaIdSet(string $registerId): array {
		$schemaIdSet = [];
		try {
			foreach ($this->catalogue->getRegisterService()->findAll() as $register) {
				$register = $register->jsonSerialize();
				if ((string)($register['id'] ?? '') !== $registerId) {
					continue;
				}

				foreach (($register['schemas'] ?? []) as $schema) {
					$schemaId = $schema;
					if (is_array($schema) === true && isset($schema['id']) === true) {
						$schemaId = $schema['id'];
					}

					$schemaIdSet[(string)$schemaId] = true;
				}

				break;
			}
		} catch (\TypeError|\Exception $e) {
			$this->logger->warning(
				'OpenRegister RegisterService->findAll() failed in updateAmefConfig',
				[
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
			// An empty schema set makes validation fail gracefully.
			return [];
		}

		return $schemaIdSet;
	}//end registerSchemaIdSet()

	/**
	 * Get Voorzieningen configuration only
	 *
	 * @return array Voorzieningen configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getVoorzieningenConfigFocused(): array {
		try {
			$config = $this->catalogue->getVoorzieningenConfig();

			return [
				'success' => true,
				'config' => $config,
				'timestamp' => time(),
			];
		} catch (\Exception $e) {
			return $this->failedConfigOutcome(verb: 'get', what: 'Voorzieningen config', error: $e);
		}
	}//end getVoorzieningenConfigFocused()

	/**
	 * Update Voorzieningen configuration
	 *
	 * The posted keys are merged over the stored configuration, so a caller
	 * that only knows some schema keys never wipes the others. The admin
	 * settings store posts thirteen schema keys and not the sbomComponent,
	 * maintenanceWindow, attestationRound and attestationRequest ones; a
	 * replace blanked those ids (seen live on a fresh install), and starting
	 * a confirmation round then failed on schema id 0. A key posted empty
	 * still clears it.
	 *
	 * @param array $config Voorzieningen configuration data
	 *
	 * @return array Result of the update operation
	 *
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateVoorzieningenConfig(array $config): array {
		try {
			$this->catalogue->setVoorzieningenConfig(config: array_merge($this->catalogue->getVoorzieningenConfig(), $config));

			return [
				'success' => true,
				'message' => 'Voorzieningen configuration updated successfully',
				'config' => $this->catalogue->getVoorzieningenConfig(),
			];
		} catch (\Exception $e) {
			return $this->failedConfigOutcome(verb: 'update', what: 'Voorzieningen config', error: $e, context: ['config' => $config]);
		}//end try
	}//end updateVoorzieningenConfig()

	/**
	 * Get object counts only (lightweight)
	 *
	 * @return array Object counts for all registers
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getObjectsCounts(): array {
		try {
			return ['success' => true, 'counts' => $this->countsSnapshot()];
		} catch (\Exception $e) {
			$this->logger->error('Failed to get object counts', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => 'Failed to get object counts: ' . $e->getMessage()];
		}//end try
	}//end getObjectsCounts()

	/**
	 * The lightweight object counts with a timestamp.
	 *
	 * @return array The counts per register family.
	 */
	private function countsSnapshot(): array {
		return [
			'voorzieningen' => $this->objectCounts()->voorzieningenCounts(),
			'amef'          => $this->objectCounts()->amefCounts(),
			'timestamp'     => time(),
		];
	}//end countsSnapshot()

	/**
	 * Get object statistics (full statistics with configuration)
	 *
	 * @return array Full object statistics
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getObjectsStatistics(): array {
		try {
			$statistics = $this->getObjectCountsStatistics();

			return [
				'success' => true,
				'statistics' => $statistics,
			];
		} catch (\Exception $e) {
			$this->logger->error('Failed to get object statistics', ['exception' => $e->getMessage()]);
			return [
				'success' => false,
				'message' => 'Failed to get object statistics: ' . $e->getMessage(),
			];
		}
	}//end getObjectsStatistics()

	/**
	 * Get catalog location
	 *
	 * @return string The catalog location URL
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getCatalogLocation(): string {
		return $this->config->getValueString($this->appName, 'catalog_location', '');
	}//end getCatalogLocation()

	/**
	 * Set catalog location
	 *
	 * @param string $location The catalog location URL.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function setCatalogLocation(string $location): void {
		$this->config->setValueString($this->appName, 'catalog_location', $location);
	}//end setCatalogLocation()

	/**
	 * High-performance sync of OpenRegister organisations to voorzieningen register
	 *
	 * Optimized for large-scale operations (1000+ organisations) using bulk operations.
	 * Uses OpenRegister's ultraFastBulkSave for maximum performance.
	 *
	 * @param array $options Configuration options:
	 *                       - batch_size: Number of organisations per batch (default: 500)
	 *                       - dry_run: Only check what would be created (default: false)
	 *
	 * @return array Sync results with performance metrics
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function syncOrganisationsToVoorzieningenOptimized(array $options = []): array {
		$startTime = microtime(true);
		$batchSize = $options['batch_size'] ?? 500;
		$isDryRun = $options['dry_run'] ?? false;

		try {
			$this->logger->info('Starting optimized organisation sync', ['batch_size' => $batchSize, 'dry_run' => $isDryRun]);

			$prerequisites = $this->organisationSyncPrerequisites();
			if (isset($prerequisites['failure']) === true) {
				return $prerequisites['failure'];
			}

			$objectService       = $prerequisites['objectService'];
			$voorzieningenConfig = $prerequisites['config'];

			$plan                  = $this->planOrganisationSync(objectService: $objectService, voorzieningenConfig: $voorzieningenConfig);
			$organisationsToCreate = $plan['create'];
			$results               = $plan['results'];

			if (empty($isDryRun) === false) {
				$results['message'] = "DRY RUN: Would create {$results['to_create_count']} organisations";
				return ['success' => true, 'results' => $results];
			}

			if (empty($organisationsToCreate) === true) {
				$results['message'] = 'All organisations already exist in voorzieningen register';
				return ['success' => true, 'results' => $results];
			}

			$results = $this->saveOrganisationBatches(
				objectService: $objectService,
				parts: ['voorzieningenConfig' => $voorzieningenConfig, 'organisations' => $organisationsToCreate,
					'batchSize' => $batchSize, 'results' => $results]
			);

			return $this->syncCompletedResponse(results: $results, startTime: $startTime);
		} catch (\Exception $e) {
			$this->logger->error('Organisation sync failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
			return [
				'success' => false,
				'message' => 'Organisation sync failed: ' . $e->getMessage(),
				'error' => $e->getMessage(),
			];
		}//end try
	}//end syncOrganisationsToVoorzieningenOptimized()

	/**
	 * Check that OpenRegister and the voorzieningen register are available for an organisation sync.
	 *
	 * @return array{failure?: array, objectService?: object, config?: array} The failure response, or the object service and configuration.
	 */
	private function organisationSyncPrerequisites(): array {
		$objectService = $this->catalogue->getObjectService();
		if ($objectService === null) {
			return ['failure' => ['success' => false, 'message' => 'OpenRegister service not available']];
		}

		$voorzieningenConfig = $this->catalogue->getVoorzieningenConfig();
		if (empty($voorzieningenConfig['register']) === true || empty($voorzieningenConfig['organisatie_schema']) === true) {
			return ['failure' => ['success' => false, 'message' => 'Voorzieningen register or organisatie schema not configured']];
		}

		$ids = ['register_id' => $voorzieningenConfig['register'], 'organisatie_schema_id' => $voorzieningenConfig['organisatie_schema']];
		$this->logger->debug('Prerequisites validated', $ids);

		return ['objectService' => $objectService, 'config' => $voorzieningenConfig];
	}//end organisationSyncPrerequisites()

	/**
	 * Fetch every organisation in one query and work out which are missing from the voorzieningen register.
	 *
	 * @param object              $objectService       The OpenRegister object service.
	 * @param array<string,mixed> $voorzieningenConfig The voorzieningen configuration.
	 *
	 * @return array{create: array, results: array<string,mixed>} The organisations to create and the sync results so far.
	 */
	private function planOrganisationSync(object $objectService, array $voorzieningenConfig): array {
		// BULK FETCH: Get all organisations in one query.
		$organisationMapper = $this->container->get(\OCA\OpenRegister\Db\OrganisationMapper::class);
		$allOrganisations   = $organisationMapper->findAllWithUserCount();

		$this->logger->info('Retrieved organisations from OpenRegister', ['total_organisations' => count($allOrganisations)]);

		$existingUuids = $this->existingOrganisationUuids(objectService: $objectService, voorzieningenConfig: $voorzieningenConfig);
		$analysis      = ['existing_uuids_count' => count($existingUuids), 'existing_uuids_sample' => array_slice(array_keys($existingUuids), 0, 3)];
		$this->logger->debug('Deduplication analysis', $analysis + ['total_openregister_orgs' => count($allOrganisations)]);

		$prepared              = $this->organisationsToCreate(allOrganisations: $allOrganisations, existingUuids: $existingUuids);
		$organisationsToCreate = $prepared['create'];

		$results  = ['total_organisations' => count($allOrganisations), 'existing_count' => count($existingUuids)];
		$results += ['to_create_count' => count($organisationsToCreate), 'created_count' => 0, 'failed_count' => 0];
		$results += ['batches_processed' => 0, 'performance' => []];

		$this->logOrganisationAnalysis(results: $results, skippedCount: $prepared['skipped']);

		return ['create' => $organisationsToCreate, 'results' => $results];
	}//end planOrganisationSync()

	/**
	 * Log the outcome of the organisation analysis of an optimized sync.
	 *
	 * @param array<string,mixed> $results      The sync results so far (total, existing and to-create counts).
	 * @param int                 $skippedCount How many organisations were skipped as already present.
	 *
	 * @return void
	 */
	private function logOrganisationAnalysis(array $results, int $skippedCount): void {
		$this->logger->info(
			'Organisation analysis completed',
			[
				'total' => $results['total_organisations'],
				'existing' => $results['existing_count'],
				'to_create' => $results['to_create_count'],
				'skipped_count' => $skippedCount,
				'deduplication_working' => $skippedCount > 0,
			]
		);
	}//end logOrganisationAnalysis()

	/**
	 * The UUIDs of the organisaties already in the voorzieningen register, as a lookup set.
	 *
	 * @param object $objectService       The OpenRegister object service.
	 * @param array  $voorzieningenConfig The voorzieningen register and schema ids.
	 *
	 * @return array<string, int> The UUIDs as keys.
	 */
	private function existingOrganisationUuids(
		object $objectService,
		array $voorzieningenConfig
	): array {
		// 3. BULK FETCH: Get existing organisaties in one query.
		$existingOrganisaties = $objectService->searchObjectsPaginated(
			query: [
				'@self' => [
					'register' => $voorzieningenConfig['register'],
					'schema' => $voorzieningenConfig['organisatie_schema'],
				],
				'_limit' => 10000,
				// Get all existing.
			],
			_rbac: false,
			_multitenancy: false
		);

		$this->logger->info(
			'Retrieved existing organisaties from voorzieningen register',
			[
				'existing_count' => count($existingOrganisaties['results'] ?? []),
			]
		);

		// 4. MEMORY-EFFICIENT: Build lookup set for existing UUIDs.
		// Now we can compare by UUID since we force UUIDs to match OpenRegister organisation UUIDs.
		$existingUuids = array_flip(
			array_map(
				function ($org) {
					if ($org instanceof \OCA\OpenRegister\Db\ObjectEntity) {
						return $org->getUuid() ?? '';
					}

					return $org['@self']['id'] ?? '';
				},
				$existingOrganisaties['results'] ?? []
			)
		);

		return $existingUuids;
	}//end existingOrganisationUuids()

	/**
	 * The organisation objects still to create, and how many were skipped because they already exist.
	 *
	 * @param array $allOrganisations The OpenRegister organisations.
	 * @param array $existingUuids    The UUIDs already in the voorzieningen register, as keys.
	 *
	 * @return array{create: array, skipped: int} The objects to create and the skipped count.
	 */
	private function organisationsToCreate(array $allOrganisations, array $existingUuids): array {
		$organisationsToCreate = [];
		$skippedCount = 0;
		foreach ($allOrganisations as $organisation) {
			$orgUuid = $organisation->getUuid();

			// DEBUG: Log first few comparisons.
			if (count($organisationsToCreate) < 3) {
				$this->logger->debug(
					'UUID comparison debug',
					[
						'openregister_uuid' => $orgUuid,
						'exists_in_voorzieningen' => isset($existingUuids[$orgUuid]) === true,
						'organisation_name' => $organisation->getName(),
					]
				);
			}

			// Skip if already exists (compare by UUID now that we force UUIDs).
			if (isset($existingUuids[$orgUuid]) === true) {
				$skippedCount++;
				continue;
			}

			// Prepare organisatie data with forced UUID.
			$statusValue = 'Inactief';
			if ($organisation->getActive() === true) {
				$statusValue = 'Active';
			}

			$organisationsToCreate[] = [
				'id' => $orgUuid,
				// Force the UUID to match OpenRegister organisation UUID.
				'@self' => [
					'id' => $orgUuid,
					// Also set in @self section for consistency.
					'uuid' => $orgUuid,
				],
				'name' => $organisation->getName(),
				'description' => $organisation->getDescription() ?? '',
				'type' => $this->determineOrganisationType(organisation: $organisation),
				'status' => $statusValue,
				'website' => '',
				'e-mailadres' => null,
				'telefoonnummer' => null,
				'oin' => '',
				'cbs' => '',
				'participants' => [],
				'contactpersonen' => [],
			];
		}//end foreach

		return ['create' => $organisationsToCreate, 'skipped' => $skippedCount];
	}//end organisationsToCreate()

	/**
	 * Saves the organisation objects in batches and adds the counts and the timing per batch to the results.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array<string, mixed> $parts The voorzieningenConfig, organisations, batchSize and results so far.
	 *
	 * @return array The results with the batch figures added.
	 */
	private function saveOrganisationBatches(object $objectService, array $parts): array {
		$voorzieningenConfig = $parts['voorzieningenConfig'];
		$organisations       = $parts['organisations'];
		$batchSize           = $parts['batchSize'];
		$results             = $parts['results'];

		$objectService->setRegister($voorzieningenConfig['register']);
		$objectService->setSchema($voorzieningenConfig['organisatie_schema']);

		$batches = array_chunk($organisations, $batchSize);

		foreach ($batches as $batchIndex => $batch) {
			$results = $this->saveOrganisationBatch(
				batchInfo: [
					'objectService' => $objectService,
					'voorzieningenConfig' => $voorzieningenConfig,
					'batch' => $batch,
					'batchIndex' => $batchIndex,
					'totalBatches' => count($batches),
				],
				results: $results
			);
		}//end foreach

		return $results;
	}//end saveOrganisationBatches()

	/**
	 * Saves one batch of organisation objects and adds its counts and timing to the results.
	 *
	 * @param array<string, mixed> $batchInfo The objectService, voorzieningenConfig, batch, batchIndex and totalBatches.
	 * @param array                $results   The results so far.
	 *
	 * @return array The results with this batch added.
	 */
	private function saveOrganisationBatch(array $batchInfo, array $results): array {
		$batchStartTime = microtime(true);
		$this->logger->debug('Processing batch', $this->organisationBatchLogContext(batchInfo: $batchInfo));

		try {
			$bulkResult = $this->bulkSaveOrganisationBatch(batchInfo: $batchInfo);
		} catch (\Exception $e) {
			$results['failed_count'] += count($batchInfo['batch']);
			$this->logOrganisationBatchFailure(batchInfo: $batchInfo, exception: $e);
			return $results;
		}

		$batchInfo['statistics'] = ($bulkResult['statistics'] ?? []);
		$batchInfo['seconds']    = (microtime(true) - $batchStartTime);

		return $this->withOrganisationBatchFigures(batchInfo: $batchInfo, results: $results);
	}//end saveOrganisationBatch()

	/**
	 * Creates a whole batch of organisation objects in one bulk operation.
	 *
	 * @param array<string, mixed> $batchInfo The objectService, voorzieningenConfig and batch.
	 *
	 * @return array The bulk save result.
	 */
	private function bulkSaveOrganisationBatch(array $batchInfo): array {
		$voorzieningenConfig = $batchInfo['voorzieningenConfig'];

		return $batchInfo['objectService']->saveObjects(
			objects: $batchInfo['batch'],
			options: new BulkSaveOptions(defaults: new BulkBatchDefaults(
					register: $voorzieningenConfig['register'],
					schema: $voorzieningenConfig['organisatie_schema']
				)),
			_rbac: false,
			_multitenancy: false
		);
	}//end bulkSaveOrganisationBatch()

	/**
	 * Adds the counts and the timing of a saved batch to the results, and logs it.
	 *
	 * @param array<string, mixed> $batchInfo The batch, batchIndex, totalBatches, statistics and seconds.
	 * @param array                $results   The results so far.
	 *
	 * @return array The results with this batch added.
	 */
	private function withOrganisationBatchFigures(array $batchInfo, array $results): array {
		$performance = $this->organisationBatchPerformance(batchInfo: $batchInfo);

		$results['created_count'] += $batchInfo['statistics']['saved'] ?? 0;
		$results['failed_count']  += $batchInfo['statistics']['errors'] ?? 0;
		$results['batches_processed']++;
		$results['performance'][] = $performance;

		$context = $this->organisationBatchLogContext(batchInfo: $batchInfo);
		$context['objects_per_second'] = $performance['objects_per_second'];
		$this->logger->info('Bulk organisation sync batch completed', $context);

		return $results;
	}//end withOrganisationBatchFigures()

	/**
	 * The performance entry of a saved batch: its size, its time and its speed.
	 *
	 * @param array<string, mixed> $batchInfo The batch, batchIndex and seconds.
	 *
	 * @return array The performance entry.
	 */
	private function organisationBatchPerformance(array $batchInfo): array {
		$objects = count($batchInfo['batch']);

		return [
			'batch' => $batchInfo['batchIndex'] + 1,
			'objects' => $objects,
			'time_seconds' => round($batchInfo['seconds'], 3),
			'objects_per_second' => round((float) $objects / $batchInfo['seconds'], 0),
		];
	}//end organisationBatchPerformance()

	/**
	 * The log context of a batch: its number, the number of batches and its size.
	 *
	 * @param array<string, mixed> $batchInfo The batch, batchIndex and totalBatches.
	 *
	 * @return array The log context.
	 */
	private function organisationBatchLogContext(array $batchInfo): array {
		return [
			'batch' => $batchInfo['batchIndex'] + 1,
			'total_batches' => $batchInfo['totalBatches'],
			'objects_in_batch' => count($batchInfo['batch']),
		];
	}//end organisationBatchLogContext()

	/**
	 * Log that a batch of organisation objects could not be saved.
	 *
	 * @param array<string, mixed> $batchInfo The batch and batchIndex.
	 * @param \Exception           $exception Why the batch failed.
	 *
	 * @return void
	 */
	private function logOrganisationBatchFailure(array $batchInfo, \Exception $exception): void {
		$this->logger->error(
			'Bulk organisation sync batch failed',
			[
				'batch' => $batchInfo['batchIndex'] + 1,
				'error' => $exception->getMessage(),
				'objects_in_batch' => count($batchInfo['batch']),
			]
		);
	}//end logOrganisationBatchFailure()

	/**
	 * The response of a finished organisation sync: the message, the totals and the speed.
	 *
	 * @param array $results   The results with the batch figures.
	 * @param float $startTime When the sync started.
	 *
	 * @return array The response.
	 */
	private function syncCompletedResponse(array $results, float $startTime): array {
		$totalTime = microtime(true) - $startTime;
		$overallPerformance = 0;
		if ($results['created_count'] > 0) {
			$overallPerformance = (int)round($results['created_count'] / max($totalTime, 0.001));
		}

		$estimatedImprovementValue = 'baseline';
		if ($overallPerformance > 10) {
			$estimatedImprovementValue = 'high';
		}

		$createdCount = $results['created_count'];
		$existingCount = $results['existing_count'];
		$failedCount = $results['failed_count'];
		$syncMessage = "Sync completed: {$createdCount} created, {$existingCount} existing, {$failedCount} failed";

		return [
			'success' => true,
			'message' => $syncMessage,
			'results' => array_merge(
				$results,
				[
					'total_time_seconds' => round($totalTime, 3),
					'overall_objects_per_second' => round($overallPerformance, 0),
					'estimated_improvement' => $estimatedImprovementValue,
				]
			),
		];
	}//end syncCompletedResponse()

	/**
	 * Determine organisation type based on organisation properties
	 *
	 * @param \OCA\OpenRegister\Db\Organisation $organisation The organisation entity.
	 *
	 * @return string The organisation type.
	 */
	private function determineOrganisationType(\OCA\OpenRegister\Db\Organisation $organisation): string {
		$name = strtolower($organisation->getName());

		if (strpos($name, 'gemeente') !== false) {
			return 'Municipality';
		}

		if (strpos($name, 'provincie') !== false) {
			return 'Provincie';
		}

		if (strpos($name, 'ministerie') !== false) {
			return 'Ministerie';
		}

		// Default.
		return 'Supplier';
	}//end determineOrganisationType()

	// ======================================================.
	// CRONJOB CONFIGURATION METHODS.
	// ======================================================.

	/**
	 * Get available users for cronjob configuration.
	 *
	 * @deprecated Cronjob context is no longer needed since sync operations use _rbac: false.
	 *             Will be removed in a future version.
	 *
	 * @return array List of users with id and display name
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getAvailableUsersForCronjobs(): array {
		try {
			$userManager = $this->container->get(\OCP\IUserManager::class);
			$groupManager = $this->container->get(\OCP\IGroupManager::class);

			$users = [];

			// Get admin group users.
			$adminGroup = $groupManager->get('admin');
			if ($adminGroup !== null) {
				foreach ($adminGroup->getUsers() as $user) {
					$users[] = $this->userEntry(user: $user);
				}
			}

			// Also include users from super user groups if configured.
			foreach ($this->roleGroupSettings->getSuperUserGroups() as $groupName) {
				$group = $groupManager->get($groupName);
				if ($group !== null) {
					$users = $this->withNewUsersOf(users: $users, group: $group);
				}
			}

			return [
				'success' => true,
				'users' => $users,
			];
		} catch (\Exception $e) {
			$this->logger->error('Failed to get available users for cronjobs', ['exception' => $e->getMessage()]);
			return [
				'success' => false,
				'message' => 'Failed to get available users: ' . $e->getMessage(),
				'users' => [],
			];
		}//end try
	}//end getAvailableUsersForCronjobs()

	/**
	 * A user as the cronjob user list shows it.
	 *
	 * @param \OCP\IUser $user The user.
	 *
	 * @return array{id: string, displayName: string, email: string|null} The entry
	 */
	private function userEntry(\OCP\IUser $user): array {
		return [
			'id' => $user->getUID(),
			'displayName' => $user->getDisplayName(),
			'email' => $user->getEMailAddress(),
		];
	}//end userEntry()

	/**
	 * The list with the group's users added, skipping those already in it.
	 *
	 * @param array        $users The entries so far.
	 * @param \OCP\IGroup $group The group.
	 *
	 * @return array The list, extended
	 */
	private function withNewUsersOf(array $users, \OCP\IGroup $group): array {
		foreach ($group->getUsers() as $user) {
			// Avoid duplicates.
			$exists = array_filter($users, fn ($u) => $u['id'] === $user->getUID());
			if (empty($exists) === true) {
				$users[] = $this->userEntry(user: $user);
			}
		}

		return $users;
	}//end withNewUsersOf()

	/**
	 * After a fragment merge, give every schema the highest version any file declared.
	 *
	 * A fragment's scalar `version` overwrites the one before it, so with plain
	 * merging the fragment that sorts LAST decides a schema's version. A later
	 * fragment that raised a version lost it to an earlier-named one that set a
	 * lower number, and OpenRegister skips a schema whose version did not go up,
	 * so the later fragment's properties never deployed. The highest number wins
	 * instead, whatever the file names.
	 *
	 * @param array<string, mixed> $before The register before this fragment.
	 * @param array<string, mixed> $after  The register after merging it.
	 *
	 * @return array<string, mixed> The merged register with the highest version per schema.
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-003-a-fragment-never-lowers-a-schema-version
	 */
	private static function keepHighestSchemaVersions(array $before, array $after): array {
		foreach (($after['components']['schemas'] ?? []) as $key => $schema) {
			$previous = (string) ($before['components']['schemas'][$key]['version'] ?? '');
			$current  = (string) ($schema['version'] ?? '');
			if ($previous !== '' && ($current === '' || version_compare($previous, $current, '>') === true)) {
				$after['components']['schemas'][$key]['version'] = $previous;
			}
		}

		return $after;
	}//end keepHighestSchemaVersions()

	/**
	 * Deep-merge a register fragment onto the base config (ADR-037).
	 *
	 * Associative arrays (OpenAPI objects like `components.schemas`, `paths`) are
	 * merged by key union (recursing on shared keys); list arrays are concatenated;
	 * scalars in the fragment overwrite the base. Disjoint fragments never collide.
	 *
	 * EXCEPTION (catalog-ratings, stackiq#375): any key literally named
	 * `authorization` switches its entire subtree to REPLACE semantics for list
	 * values, instead of the general concatenation above. Concatenating an RBAC
	 * rule list is a fail-OPEN trap: if the base already carries an unconditional
	 * entry such as `read: ["public"]`, concatenating a narrower overlay rule onto
	 * it produces `["public", {...}]` — the dangerous unconditional entry is still
	 * present, so the schema stays fully world-readable no matter what the overlay
	 * adds (the same class of bug as OR's veto-after-grant trap, or#2025, one layer
	 * up in the config-merge step). A fragment narrowing a schema's authorization
	 * MUST be able to remove a dangerous base entry outright, so `authorization`
	 * lists are replaced wholesale. This is scoped to that one key name — every
	 * other merge (including every fragment that predates this one) is unaffected.
	 *
	 * @param array<mixed> $base The accumulated config.
	 * @param array<mixed> $overlay The fragment to merge in.
	 * @param bool $replaceLists Whether list values in this subtree replace
	 *                           (true, inside an `authorization` block)
	 *                           rather than concatenate (false, the general
	 *                           case).
	 *
	 * @return array<mixed> The merged config.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) `$replaceLists` is not a caller-facing mode
	 * switch — it is the recursion state of this private static helper. Public callers always
	 * enter with the default `false`; the flag is set to `true` only by the recursive call once
	 * an `authorization` key has been crossed, and it stays true for that whole subtree. Turning
	 * it into two methods would mean duplicating the merge for the sole purpose of removing a
	 * parameter that no external caller ever passes, and would make the fail-open trap this flag
	 * exists to close (stackiq#375) easier to reintroduce.
	 */
	private static function deepMergeConfig(array $base, array $overlay, bool $replaceLists = false): array {
		foreach ($overlay as $key => $value) {
			$childReplaceLists = ($replaceLists === true || $key === 'authorization');
			$base[$key] = self::mergedValue(current: $base[$key] ?? null, value: $value, replaceLists: $childReplaceLists);
		}//end foreach

		return $base;
	}//end deepMergeConfig()

	/**
	 * Merge one overlay value into the current value of the same key.
	 *
	 * Non-arrays replace; two lists are replaced under `authorization` (fail-closed) and
	 * appended elsewhere; other arrays merge recursively.
	 *
	 * @param mixed $current      The current value, or null when absent.
	 * @param mixed $value        The overlay value.
	 * @param bool  $replaceLists Whether lists replace instead of append in this subtree.
	 *
	 * @return mixed The merged value.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) Recursion state of deepMergeConfig(), see there.
	 */
	private static function mergedValue(mixed $current, mixed $value, bool $replaceLists): mixed {
		if (is_array($value) === false || is_array($current) === false) {
			return $value;
		}

		if (self::isListArray(value: $current) === false || self::isListArray(value: $value) === false) {
			return self::deepMergeConfig(base: $current, overlay: $value, replaceLists: $replaceLists);
		}

		if ($replaceLists === true) {
			return $value;
		}

		return array_merge($current, $value);
	}//end mergedValue()

	/**
	 * Whether an array is empty or a list with keys 0..n-1.
	 *
	 * @param array $value The array.
	 *
	 * @return bool
	 */
	private static function isListArray(array $value): bool {
		return ($value === [] || array_keys($value) === range(0, (count($value) - 1)));
	}//end isListArray()
}//end class
