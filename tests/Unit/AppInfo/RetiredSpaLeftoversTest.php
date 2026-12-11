<?php

/**
 * Pins the removal of the reads and tooling only the retired tilburg-woo-ui SPA had.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/aangeboden-gebruik-api/spec.md#requirement-the-system-shall-list-offered-usage-records-scoped-to-the-callers-role-req-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\AppInfo;

use OCA\Stackiq\Controller\AangebodenGebruikController;
use OCA\Stackiq\Controller\GebruikController;
use OCA\Stackiq\Kernel\Contracts\AangebodenGebruikServiceInterface;
use OCA\Stackiq\Service\AangebodenGebruikService;
use PHPUnit\Framework\TestCase;

/**
 * The civil-servant and participant reads no client calls stay unrouted and
 * unimplemented, and the SPA-era test tooling stays gone.
 *
 * The route table is evaluated, not grepped, so a commented-out entry does not count.
 */
class RetiredSpaLeftoversTest extends TestCase {
	/**
	 * The app root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * The removed routes as name, url and verb.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public static function removedRouteProvider(): array {
		return [
			'all usage for ambtenaar'    => ['aangebodenGebruik#getAllGebruiksForAmbtenaar', '/api/aangeboden-gebruik/ambtenaar'],
			'single usage for ambtenaar' => ['aangebodenGebruik#getSingleGebruikForAmbtenaar', '/api/aangeboden-gebruik/ambtenaar/{gebruikId}'],
			'usage for deelnemer'        => ['gebruik#getGebruikenForDeelnemer', '/api/gebruik/deelnemer'],
		];
	}//end removedRouteProvider()

	/**
	 * No route carries the removed name or url.
	 *
	 * @param string $name The controller#method of the removed route.
	 * @param string $url  The url of the removed route.
	 *
	 * @return void
	 *
	 * @dataProvider removedRouteProvider
	 */
	public function testRemovedRouteIsNotRegistered(string $name, string $url): void {
		$table = require $this->root() . '/appinfo/routes.php';
		foreach ($table['routes'] as $route) {
			$this->assertNotSame(expected: $name, actual: $route['name'] ?? null);
			$this->assertNotSame(expected: $url, actual: $route['url'] ?? null);
		}
	}//end testRemovedRouteIsNotRegistered()

	/**
	 * The controllers, service and contract no longer carry the removed reads.
	 *
	 * @return void
	 */
	public function testRemovedReadsAreNotImplemented(): void {
		$removed = [
			AangebodenGebruikController::class       => ['getAllGebruiksForAmbtenaar', 'getSingleGebruikForAmbtenaar'],
			AangebodenGebruikService::class          => ['getAllGebruiksForAmbtenaar', 'getSingleGebruikForAmbtenaar'],
			AangebodenGebruikServiceInterface::class => ['getAllGebruiksForAmbtenaar', 'getSingleGebruikForAmbtenaar'],
			GebruikController::class                 => ['getGebruikenForDeelnemer'],
		];
		foreach ($removed as $class => $methods) {
			foreach ($methods as $method) {
				$this->assertFalse(condition: method_exists(object_or_class: $class, method: $method), message: $class . '::' . $method . ' is still there');
			}
		}
	}//end testRemovedReadsAreNotImplemented()

	/**
	 * The legacy Postman folder and the SPA user-creation script are gone, and
	 * the seeding script no longer manages the SPA container.
	 *
	 * @return void
	 */
	public function testSpaToolingIsGone(): void {
		$this->assertDirectoryDoesNotExist(directory: $this->root() . '/postman');
		$this->assertFileDoesNotExist(filename: $this->root() . '/tests/test-organization-user-creation.sh');

		$setup = (string) file_get_contents($this->root() . '/test-setup.sh');
		$this->assertStringNotContainsStringIgnoringCase(needle: 'tilburg-woo-ui', haystack: $setup);
		$this->assertStringContainsString(needle: 'Step 1', haystack: $setup, message: 'the seeding steps stay');
	}//end testSpaToolingIsGone()
}//end class
