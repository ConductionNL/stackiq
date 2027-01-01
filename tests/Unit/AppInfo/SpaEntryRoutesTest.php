<?php

/**
 * The app's start page and its deep links are served by the one SPA controller action.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @spec openspec/specs/apphost-adoption/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\AppInfo;

use PHPUnit\Framework\TestCase;

/**
 * `/apps/stackiq/` and a deep link such as `/apps/stackiq/applications` both reach
 * `dashboard#page`, which the controller tests show answering 200 with the
 * `index` template: the bare root through its own entry, every other path through
 * the catch-all registered under the `spa` postfix so it does not displace the root.
 */
class SpaEntryRoutesTest extends TestCase {

	/**
	 * The route entries that target the SPA page action.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function pageRoutes(): array {
		$routes = include dirname(__DIR__, 3) . '/appinfo/routes.php';
		$this->assertIsArray(actual: $routes);

		return array_values(array_filter($routes['routes'], static fn (array $route): bool => $route['name'] === 'dashboard#page'));
	}//end pageRoutes()

	/**
	 * The bare root and the deep-link catch-all are two routes under two names.
	 *
	 * @return void
	 */
	public function testTheRootAndTheDeepLinkCatchAllAreBothRegistered(): void {
		$routes = $this->pageRoutes();

		$this->assertCount(expectedCount: 2, haystack: $routes, message: 'the root and the catch-all are two entries');

		$byUrl = [];
		foreach ($routes as $route) {
			$byUrl[(string)$route['url']] = $route;
		}

		$this->assertArrayHasKey(key: '/', array: $byUrl);
		$this->assertArrayHasKey(key: '/{path}', array: $byUrl);
		$this->assertSame(expected: 'GET', actual: $byUrl['/']['verb']);
		$this->assertSame(expected: 'GET', actual: $byUrl['/{path}']['verb']);

		// The catch-all needs its own name, or it displaces the root and the app's entry point 404s.
		$this->assertArrayNotHasKey(key: 'postfix', array: $byUrl['/']);
		$this->assertSame(expected: 'spa', actual: $byUrl['/{path}']['postfix']);

	}//end testTheRootAndTheDeepLinkCatchAllAreBothRegistered()

	/**
	 * The catch-all matches any non-empty path, so `/applications` and a nested route both reach the shell.
	 *
	 * @return void
	 */
	public function testTheCatchAllMatchesAnyFrontendPath(): void {
		$routes = $this->pageRoutes();
		$catchAll = null;
		foreach ($routes as $route) {
			if ($route['url'] === '/{path}') {
				$catchAll = $route;
			}
		}

		$this->assertNotNull(actual: $catchAll);
		$pattern = '#^' . $catchAll['requirements']['path'] . '$#';
		$this->assertSame(expected: 1, actual: preg_match(pattern: $pattern, subject: 'applications'));
		$this->assertSame(expected: 1, actual: preg_match(pattern: $pattern, subject: 'applications/3f2a/connections'));
		$this->assertSame(expected: 0, actual: preg_match(pattern: $pattern, subject: ''), message: 'the empty path belongs to the root entry');

	}//end testTheCatchAllMatchesAnyFrontendPath()

}//end class
