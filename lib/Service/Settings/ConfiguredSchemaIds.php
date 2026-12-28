<?php

/**
 * Configured Schema Ids for Stackiq
 *
 * The schema id of an object type as the AMEF JSON configuration and the
 * voorzieningen configuration hold it.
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
use Psr\Log\LoggerInterface;

/**
 * Reads the schema id an object type has in the AMEF or voorzieningen configuration.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class ConfiguredSchemaIds {

	/**
	 * Object type => key in the AMEF JSON config holding its schema id.
	 *
	 * Note relation vs relationship. Property definitions are root-level AMEF
	 * objects. The 'property' mapping was removed: properties are never
	 * root-level AMEF objects, only nested within other elements.
	 *
	 * @var array<string, string>
	 */
	private const AMEF_SCHEMA_KEYS = [
		'model' => 'model_schema',
		'element' => 'element_schema',
		'relationship' => 'relation_schema',
		'view' => 'view_schema',
		'property_definition' => 'property_definition_schema',
		'organization' => 'organization_schema',
	];

	/**
	 * Object type => key in the voorzieningen config holding its schema id.
	 *
	 * Every catalog object type stored in the voorzieningen register must
	 * be mapped here, or getSchemaIdForObjectType() returns null for it
	 * even though its `<type>_schema` id is present in the config — which
	 * silently killed the ratings feature (`beoordeeling` was unmapped, so
	 * ReviewService/ReviewAggregateService read "not configured" forever).
	 * The object type on the LEFT is the schema slug and moves with it.
	 * The config KEY on the right is a stored app-config key and does NOT:
	 * renaming it is a data migration across roughly forty sites in this
	 * class alone, including differently-prefixed families
	 * (`voorzieningen_contactpersoon_schema`) and compound keys
	 * (`koppeling_gebruik_schema`). Renaming a subset would resolve some
	 * types and silently leave others reporting "not configured", which is
	 * how the ratings feature died once already. Tracked as its own change.
	 *
	 * @var array<string, string>
	 */
	private const VOORZIENINGEN_SCHEMA_KEYS = [
		'module' => 'module_schema',
		'compliancy' => 'compliancy_schema',
		'moduleVersion' => 'moduleVersie_schema',
		'sbomComponent' => 'sbomComponent_schema',
		'software-review' => 'beoordeeling_schema',
		'catalogService' => 'dienst_schema',
		'usage' => 'gebruik_schema',
		'catalogContract' => 'contract_schema',
		'connection' => 'koppeling_schema',
		'suite' => 'suite_schema',
		'vulnerability' => 'kwetsbaarheid_schema',
		'sector' => 'sector_schema',
		// Planned maintenance on a product (lifecycle-maintenance-and-supplier-roadmap).
		'maintenanceWindow' => 'maintenanceWindow_schema',
		// Owner confirmation rounds (landscape-owner-attestation).
		'attestationRound' => 'attestationRound_schema',
		'attestationRequest' => 'attestationRequest_schema',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $config The app config holding the AMEF configuration.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The schema id the AMEF JSON config holds for an object type, or null.
	 *
	 * @param string $objectType The object type.
	 *
	 * @return int|null The schema id, or null when the AMEF config has none.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function fromAmef(string $objectType): ?int {
		$decoded = $this->amefConfig();
		$amefKey = self::AMEF_SCHEMA_KEYS[$objectType] ?? null;
		if ($decoded === null || isset($decoded[$amefKey]) === false || empty($decoded[$amefKey]) === true) {
			return null;
		}

		$result = (int)$decoded[$amefKey];
		$context = ['objectType' => $objectType, 'amefKey' => $amefKey, 'schemaId' => $result];
		$this->logger->debug('SettingsService: Found schema ID in AMEF JSON config', $context);

		return $result;
	}//end fromAmef()

	/**
	 * The decoded AMEF JSON config, or null when it is empty or not a JSON object.
	 *
	 * @return array<string, mixed>|null The config.
	 */
	private function amefConfig(): ?array {
		$amefConfig = $this->config->getValueString(AppIdentity::APP_ID, 'amef_config', '{}');
		if (empty($amefConfig) === true || $amefConfig === '{}') {
			return null;
		}

		$decoded = json_decode($amefConfig, true);
		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end amefConfig()

	/**
	 * The schema id the voorzieningen config holds for a catalog object type, or null.
	 *
	 * Only object types in VOORZIENINGEN_SCHEMA_KEYS are read here.
	 *
	 * @param string               $objectType          The object type.
	 * @param array<string, mixed> $voorzieningenConfig The voorzieningen config.
	 *
	 * @return int|null The schema id, or null when the type is unmapped or its key is absent or empty.
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function fromVoorzieningen(string $objectType, array $voorzieningenConfig): ?int {
		if (isset(self::VOORZIENINGEN_SCHEMA_KEYS[$objectType]) === false) {
			return null;
		}

		$voorzieningenKey = self::VOORZIENINGEN_SCHEMA_KEYS[$objectType];
		if (empty($voorzieningenConfig[$voorzieningenKey]) === true) {
			return null;
		}

		return (int)$voorzieningenConfig[$voorzieningenKey];
	}//end fromVoorzieningen()
}//end class
