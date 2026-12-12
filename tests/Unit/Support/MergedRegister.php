<?php

/**
 * The register as the app imports it: the monolith with every fragment merged in file name order.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Support;

use OCA\Stackiq\Service\SettingsService;
use ReflectionMethod;

/**
 * Merges the register the way SettingsService::mergeRegisterFragments does.
 */
final class MergedRegister {

	/**
	 * The merged register's schemas, keyed by slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	public static function schemas(): array {
		return self::register()['components']['schemas'];
	}//end schemas()

	/**
	 * The merged register.
	 *
	 * @return array<string, mixed>
	 */
	public static function register(): array {
		$dir    = __DIR__ . '/../../../lib/Settings';
		$merged = json_decode((string) file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$merge  = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$keep   = new ReflectionMethod(SettingsService::class, 'keepHighestSchemaVersions');
		$files  = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$merged = $keep->invoke(null, $merged, $merge->invoke(null, $merged, json_decode((string) file_get_contents($file), true)));
		}

		return $merged;
	}//end register()
}//end class
