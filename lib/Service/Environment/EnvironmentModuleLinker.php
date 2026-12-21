<?php

/**
 * Stackiq environment module linker.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

/**
 * Links each installed app on an environment to the catalogue application with
 * the same Nextcloud app id. Pure.
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-002-an-environment-holds-its-nextcloud-version-and-its-apps-with-installed-versions
 */
class EnvironmentModuleLinker {

	/**
	 * The apps with `module` set where the catalogue knows the app id; an app the
	 * catalogue does not know keeps the module it had.
	 *
	 * @param array<int, mixed>     $apps           The environment's apps.
	 * @param array<string, string> $modulesByAppId Module uuid by Nextcloud app id.
	 *
	 * @return array<int, mixed> The apps.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-002-an-environment-holds-its-nextcloud-version-and-its-apps-with-installed-versions
	 */
	public function link(array $apps, array $modulesByAppId): array {
		foreach ($apps as $index => $app) {
			if (is_array($app) === false || is_string($app['appId'] ?? null) === false) {
				continue;
			}

			$module = ($modulesByAppId[$app['appId']] ?? null);
			if ($module !== null && ($app['module'] ?? null) !== $module) {
				$apps[$index]['module'] = $module;
			}
		}

		return $apps;
	}//end link()
}//end class
