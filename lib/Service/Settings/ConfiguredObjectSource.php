<?php

/**
 * Stackiq ConfiguredObjectSource
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use RuntimeException;

/**
 * The configured register, schema and object service of one object type,
 * for readers that cannot work without all three.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Settings
 *
 * @spec openspec/specs/settings-service/spec.md
 */
final class ConfiguredObjectSource {
	/**
	 * The register, schema and object service of an object type.
	 *
	 * @param RegisterConfigReaderInterface $config     Where the object types are configured.
	 * @param string                        $objectType The object type, e.g. 'contactPerson'.
	 * @param string                        $label      How the error names it, e.g. 'contact person'.
	 *
	 * @return array{register: int, schema: int, objectService: ObjectServiceInterface}
	 *
	 * @throws RuntimeException When the register, the schema or the object service is missing.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	public static function forObjectType(RegisterConfigReaderInterface $config, string $objectType, string $label): array {
		$register = $config->getRegisterIdForObjectType($objectType);
		$schema = $config->getSchemaIdForObjectType($objectType);
		$objectService = $config->getObjectService();
		if ($register === null || $schema === null || $objectService === null) {
			throw new RuntimeException('The ' . $label . ' register or schema is not configured.');
		}

		return ['register' => $register, 'schema' => $schema, 'objectService' => $objectService];
	}//end forObjectType()
}//end class
