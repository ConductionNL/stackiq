<?php

/**
 * The catalogue's namespaced schema slugs as the register and the repair order ship them.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/software-catalog/spec.md#requirement-the-catalogue-contract-points-at-the-shillinq-contract-req-sc-060
 * @spec openspec/specs/software-catalog/spec.md#requirement-the-catalogue-service-is-namespaced-req-sc-061
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Repair\RenameCollidingSchemaSlugs;
use OCA\Stackiq\Repair\RenameDutchSchemaSlugs;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The contract facet points at shillinq, the service is namespaced, and the Dutch pass runs before the colliding pass.
 */
#[CoversNothing]
class SoftwareCatalogNamespacingTest extends TestCase {

	/**
	 * The schemas of the shipped register.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function schemas(): array {
		$file     = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$register = json_decode(json: (string) file_get_contents($file), associative: true);

		return $register['components']['schemas'];
	}//end schemas()

	/**
	 * The repair steps of one block of appinfo/info.xml, in the order they run.
	 *
	 * @param string $block The block name, `post-migration` or `install`.
	 *
	 * @return list<string>
	 */
	private static function steps(string $block): array {
		// Read the bytes, not the path: Nextcloud's external entity loader makes
		// simplexml_load_file() return false for a valid file in CI.
		$info = simplexml_load_string((string) file_get_contents(__DIR__ . '/../../../appinfo/info.xml'));
		$out  = [];
		foreach ($info->{'repair-steps'}->{$block}->step as $step) {
			$out[] = trim((string) $step);
		}

		return $out;
	}//end steps()

	/**
	 * The catalogue contract is `catalogContract` and carries a plain uuid `contract` aimed at shillinq.
	 *
	 * @spec openspec/specs/software-catalog/spec.md#scenario-the-catalogue-facet-points-at-its-owner
	 *
	 * @return void
	 */
	public function testTheCatalogueFacetPointsAtItsOwner(): void {
		$schemas = self::schemas();
		$this->assertArrayNotHasKey(key: 'contract', array: $schemas);
		$this->assertArrayHasKey(key: 'catalogContract', array: $schemas);

		$contract = $schemas['catalogContract']['properties']['contract'];
		$this->assertSame(expected: 'string', actual: $contract['type']);
		$this->assertSame(expected: 'uuid', actual: $contract['format']);
		$this->assertSame(expected: 'shillinq', actual: $contract['x-external-register']);
		$this->assertArrayNotHasKey(key: '$ref', array: $contract);
	}//end testTheCatalogueFacetPointsAtItsOwner()

	/**
	 * The catalogue service is `catalogService` and the contract's `service` property refers to it.
	 *
	 * @return void
	 */
	public function testTheServiceIsNamespaced(): void {
		$schemas = self::schemas();
		$this->assertArrayNotHasKey(key: 'service', array: $schemas);
		$this->assertArrayHasKey(key: 'catalogService', array: $schemas);
		$this->assertSame(
			expected: '#/components/schemas/catalogService',
			actual: $schemas['catalogContract']['properties']['service']['$ref']
		);
	}//end testTheServiceIsNamespaced()

	/**
	 * In every block that renames, the Dutch pass runs before the colliding pass, so `dienst` can end on `catalogService`.
	 *
	 * @spec openspec/specs/software-catalog/spec.md#scenario-the-dutch-pass-and-the-colliding-pass-compose
	 *
	 * @return void
	 */
	public function testTheDutchPassRunsBeforeTheCollidingPass(): void {
		foreach (['post-migration', 'install'] as $block) {
			$steps    = self::steps(block: $block);
			$dutch    = array_search(needle: RenameDutchSchemaSlugs::class, haystack: $steps, strict: true);
			$collides = array_search(needle: RenameCollidingSchemaSlugs::class, haystack: $steps, strict: true);
			$this->assertIsInt(actual: $dutch, message: "Dutch pass in <{$block}>");
			$this->assertIsInt(actual: $collides, message: "colliding pass in <{$block}>");
			$this->assertLessThan(expected: $collides, actual: $dutch, message: "order in <{$block}>");
		}
	}//end testTheDutchPassRunsBeforeTheCollidingPass()
}//end class
