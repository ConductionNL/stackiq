<?php

/**
 * Stackiq UsageSource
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

use Exception;
use OCP\App\IAppManager;

/**
 * The catalogue register and its usage and module schemas, for the readers
 * that count usages (peer usage, reference component coverage).
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Settings
 *
 * @spec openspec/specs/settings-service/spec.md
 */
final class UsageSource {

	public const NOT_CONFIGURED = 'Voorzieningen configuration not found. Please configure the schemas in the admin panel.';

	/**
	 * The register and the usage and module schema ids; the module id is 0 when unset.
	 *
	 * @param IAppManager                   $appManager Tells whether OpenRegister is installed.
	 * @param RegisterConfigReaderInterface $config     The voorzieningen configuration.
	 *
	 * @return array{register: int, usage: int, module: int}
	 *
	 * @throws Exception When OpenRegister is not installed, or the register or usage schema is unset.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	public static function fromConfig(IAppManager $appManager, RegisterConfigReaderInterface $config): array {
		if (in_array('openregister', $appManager->getInstalledApps(), true) === false) {
			throw new Exception('OpenRegister app is not installed');
		}

		$voorzieningen = $config->getVoorzieningenConfig();
		$source = [
			'register' => (int)($voorzieningen['register'] ?? 0),
			'usage'    => (int)($voorzieningen['gebruik_schema'] ?? 0),
			'module'   => (int)($voorzieningen['module_schema'] ?? 0),
		];
		if ($source['register'] === 0 || $source['usage'] === 0) {
			throw new Exception(self::NOT_CONFIGURED);
		}

		return $source;
	}//end fromConfig()
}//end class
