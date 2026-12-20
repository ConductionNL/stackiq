<?php

/**
 * Tests that the vendor-visibility route audit names every gebruik, koppeling and contract route.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/vendor-visibility-rbac/spec.md#requirement-every-route-touching-gebruik-koppeling-or-contract-objects-must-have-a-documented-tested-authorization-posture-req-007
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use PHPUnit\Framework\TestCase;

/**
 * The REQ-007 route audit in docs/security/vendor-visibility-rbac.md.
 */
class VendorVisibilityRouteAuditTest extends TestCase {

	/**
	 * Controllers whose routes read or write gebruik, koppeling or contract objects.
	 */
	private const CONTROLLERS = ['gebruik', 'contractApproval', 'publication', 'usageClassification', 'connectionSuggestion'];

	/**
	 * Path segments that name a gebruik, koppeling or contract resource.
	 */
	private const PATH_PATTERN = '#/(gebruik|koppeling|contract|usages?)(/|$)#i';

	/**
	 * The routes that touch gebruik, koppeling or contract objects, as "VERB url" without the /v1 alias.
	 *
	 * @return list<string>
	 */
	private static function touchingRoutes(): array {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$touching = [];
		foreach ($routes as $group) {
			foreach ($group as $route) {
				if (is_array($route) === false || isset($route['url'], $route['name']) === false) {
					continue;
				}

				$controller = explode('#', (string)$route['name'])[0];
				$url = preg_replace('#^/api/v1/#', '/api/', (string)$route['url']);
				if (in_array($controller, self::CONTROLLERS, true) === true || preg_match(self::PATH_PATTERN, $url) === 1) {
					$touching[] = strtoupper((string)($route['verb'] ?? 'GET')) . ' ' . $url;
				}
			}
		}

		return array_values(array_unique($touching));
	}//end touchingRoutes()

	/**
	 * The audit document.
	 *
	 * @return string
	 */
	private static function audit(): string {
		return (string)file_get_contents(__DIR__ . '/../../../docs/security/vendor-visibility-rbac.md');
	}//end audit()

	/**
	 * Every route that touches gebruik, koppeling or contract objects has a row in the audit table.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vendor-visibility-rbac/spec.md#requirement-every-route-touching-gebruik-koppeling-or-contract-objects-must-have-a-documented-tested-authorization-posture-req-007
	 */
	public function testEveryTouchingRouteIsInTheAuditTable(): void {
		$routes = self::touchingRoutes();
		$audit = self::audit();

		$this->assertGreaterThanOrEqual(10, count($routes), 'the enumeration finds the known routes');
		$missing = array_values(array_filter($routes, static fn (string $route): bool => str_contains($audit, '`' . $route . '`') === false));
		$this->assertSame([], $missing, 'every gebruik/koppeling/contract route has a documented authorization posture');
	}//end testEveryTouchingRouteIsInTheAuditTable()

	/**
	 * Every row names the test that covers it, and every named test class exists.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/vendor-visibility-rbac/spec.md#requirement-every-route-touching-gebruik-koppeling-or-contract-objects-must-have-a-documented-tested-authorization-posture-req-007
	 */
	public function testEveryNamedTestExists(): void {
		preg_match_all('/`([A-Z][A-Za-z]+Test)`/', self::audit(), $named);

		$this->assertNotEmpty($named[1]);
		foreach (array_unique($named[1]) as $testClass) {
			$found = glob(__DIR__ . '/../../Unit/{,*/,*/*/}' . $testClass . '.php', GLOB_BRACE);
			$this->assertNotEmpty($found, $testClass . ' exists');
		}
	}//end testEveryNamedTestExists()
}//end class
