<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every `{placeholder}` in a route URL must be a parameter of the action it names.
 *
 * Nextcloud binds a path segment to the controller argument of the SAME name. A
 * route `/api/contactpersonen/{contactpersoonId}/disable` on an action that takes
 * `$contactPersonId` never binds the id: the framework answers a bare, empty 400
 * before the app runs, so the action can never be called (found by the Newman
 * write-guard collection, 13 Dec 2026). The route table is evaluated, not grepped.
 *
 * @spec openspec/specs/contactpersonen-api/spec.md
 */
class RoutePlaceholderBindingTest extends TestCase {
	/**
	 * Actions served by an OpenRegister AppHost generic that Application.php binds
	 * in place of a local controller, with that generic's parameter names
	 * (GenericStoreController::install(string $slug), ADR-080).
	 *
	 * @var array<string, list<string>>
	 */
	private const GENERIC_ACTION_PARAMS = [
		'store#install' => ['slug'],
	];

	/**
	 * Each route whose URL carries a placeholder, as [name, url, placeholders with a route default].
	 *
	 * A placeholder with a route `defaults` entry (the SPA catch-all `/{path}`) is
	 * a routing pattern only: it can never leave a required argument unbound.
	 *
	 * @return array<string, array{0: string, 1: string, 2: list<string>}>
	 */
	public static function routesWithPlaceholders(): array {
		$table = require __DIR__ . '/../../appinfo/routes.php';
		$cases = [];
		foreach (($table['routes'] ?? []) as $route) {
			if (preg_match('/\{\w+\}/', (string)$route['url']) !== 1) {
				continue;
			}

			$key = $route['name'] . ' ' . ($route['verb'] ?? 'GET') . ' ' . $route['url'];
			$cases[$key] = [(string)$route['name'], (string)$route['url'], array_keys($route['defaults'] ?? [])];
		}

		return $cases;
	}//end routesWithPlaceholders()

	/**
	 * The named action takes every placeholder of its URL as a parameter.
	 *
	 * @param string       $name     The route name, `controller#action`.
	 * @param string       $url      The route URL.
	 * @param list<string> $defaults Placeholders with a route default.
	 *
	 *
	 * @return void
	 */
	#[DataProvider('routesWithPlaceholders')]
	public function testEveryPlaceholderBindsToAParameter(string $name, string $url, array $defaults): void {
		[$controller, $action] = explode('#', $name);
		$class = 'OCA\\Stackiq\\Controller\\' . ucfirst($controller) . 'Controller';
		if (class_exists($class) === false && isset(self::GENERIC_ACTION_PARAMS[$name]) === true) {
			$params = self::GENERIC_ACTION_PARAMS[$name];
		} else {
			$this->assertTrue(class_exists($class), "$name: controller class $class exists");
			$this->assertTrue(method_exists($class, $action), "$name: action $class::$action exists");

			$params = array_map(
				static fn (\ReflectionParameter $p): string => $p->getName(),
				(new ReflectionMethod($class, $action))->getParameters()
			);
		}
		preg_match_all('/\{(\w+)\}/', $url, $m);
		foreach (array_diff($m[1], $defaults) as $placeholder) {
			$this->assertContains(
				$placeholder,
				$params,
				"$name: {{$placeholder}} in $url is not a parameter of $action(" . implode(', ', $params) . ')'
			);
		}
	}//end testEveryPlaceholderBindsToAParameter()
}//end class
