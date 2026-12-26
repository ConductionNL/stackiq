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
	 * The apps with `module` set where the catalogue knows the app id, and the application's icon and colour
	 * copied onto the row; an app the catalogue does not know keeps the module it had, and an application
	 * without an icon or colour leaves its row without one.
	 *
	 * @param array<int, mixed>                                   $apps               The environment's apps.
	 * @param array<string, string>                               $modulesByAppId     Module uuid by Nextcloud app id.
	 * @param array<string, array{icon?: string, color?: string}> $appearanceByAppId  Icon and colour by Nextcloud app id.
	 *
	 * @return array<int, mixed> The apps.
	 *
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-002-an-environment-holds-its-nextcloud-version-and-its-apps-with-installed-versions
	 */
	public function link(array $apps, array $modulesByAppId, array $appearanceByAppId = []): array {
		foreach ($apps as $index => $app) {
			if (is_array($app) === false || is_string($app['appId'] ?? null) === false) {
				continue;
			}

			$module = ($modulesByAppId[$app['appId']] ?? null);
			if ($module !== null && ($app['module'] ?? null) !== $module) {
				$apps[$index]['module'] = $module;
			}

			if ($module !== null) {
				$apps[$index] = $this->withAppearance(app: $apps[$index], appearance: ($appearanceByAppId[$app['appId']] ?? []));
			}
		}

		return $apps;
	}//end link()

	/**
	 * The app row with exactly the icon and colour the application has.
	 *
	 * @param array<string, mixed>                $app        The app row.
	 * @param array{icon?: string, color?: string} $appearance The application's icon and colour.
	 *
	 * @return array<string, mixed> The app row.
	 */
	private function withAppearance(array $app, array $appearance): array {
		foreach (['icon', 'color'] as $key) {
			if (isset($appearance[$key]) === true) {
				$app[$key] = $appearance[$key];
				continue;
			}

			unset($app[$key]);
		}

		return $app;
	}//end withAppearance()
}//end class
