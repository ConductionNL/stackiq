<?php

/**
 * The BIO compliance pages, detail fields and quick filters declared in src/manifest.json.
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
 * @spec openspec/specs/bio-compliance-assessment/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * The BIO surface is manifest configuration, so the manifest is what these tests read.
 */
#[CoversNothing]
class BioManifestDeclarationTest extends TestCase {

	/**
	 * The decoded manifest pages, keyed by page id.
	 *
	 * @var array<string,array<string,mixed>>
	 */
	private array $pages = [];

	/**
	 * Load the manifest once.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$path = __DIR__ . '/../../../src/manifest.json';
		$this->assertFileExists(filename: $path);
		$decoded = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray(actual: $decoded);
		foreach ($decoded['pages'] as $page) {
			$this->pages[$page['id']] = $page;
		}
	}//end setUp()

	/**
	 * The fields the module detail data widget shows.
	 *
	 * @return array<int,string> The include list.
	 */
	private function moduleDetailFields(): array {
		$this->assertArrayHasKey(key: 'ModuleDetail', array: $this->pages);
		foreach ($this->pages['ModuleDetail']['config']['widgets'] as $widget) {
			$include = $widget['content']['include'] ?? [];
			if (in_array(needle: 'bbnLevel', haystack: $include, strict: true) === true) {
				return $include;
			}
		}

		$this->fail(message: 'no ModuleDetail widget lists bbnLevel');
	}//end moduleDetailFields()

	/**
	 * The BIO measure catalogue is an index page with a detail page behind it.
	 *
	 * @return void
	 */
	public function testMeasureCatalogueHasAnIndexAndADetailPage(): void {
		$this->assertSame(expected: 'index', actual: $this->pages['BioMaatregelen']['type']);
		$this->assertSame(expected: '/bio-maatregelen', actual: $this->pages['BioMaatregelen']['route']);
		$this->assertSame(expected: 'detail', actual: $this->pages['BioMaatregelDetail']['type']);
		$this->assertSame(expected: '/bio-maatregelen/:id', actual: $this->pages['BioMaatregelDetail']['route']);
		$this->assertSame(
			expected: $this->pages['BioMaatregelen']['config']['schema'],
			actual: $this->pages['BioMaatregelDetail']['config']['schema']
		);
		$this->assertContains(needle: 'code', haystack: $this->pages['BioMaatregelen']['config']['columns']);
		$this->assertContains(needle: 'bbnLevel', haystack: $this->pages['BioMaatregelen']['config']['columns']);
	}//end testMeasureCatalogueHasAnIndexAndADetailPage()

	/**
	 * The module detail shows the BBN level, the four DPIA fields and the register reference.
	 *
	 * @return void
	 */
	public function testModuleDetailShowsBbnDpiaAndVerwerkingsregisterFields(): void {
		$fields = $this->moduleDetailFields();
		foreach (['bbnLevel', 'dpiaStatus', 'dpiaDate', 'dpiaNextAssessment', 'dpiaDocumentRef', 'verwerkingsregisterRef'] as $field) {
			$this->assertContains(needle: $field, haystack: $fields, message: "ModuleDetail must show $field");
		}
	}//end testModuleDetailShowsBbnDpiaAndVerwerkingsregisterFields()

	/**
	 * The module index lists BBN level and DPIA status as columns.
	 *
	 * @return void
	 */
	public function testModuleIndexListsBbnLevelAndDpiaStatus(): void {
		$keys = array_column($this->pages['Modules']['config']['columns'], 'key');
		$this->assertContains(needle: 'bbnLevel', haystack: $keys);
		$this->assertContains(needle: 'dpiaStatus', haystack: $keys);
	}//end testModuleIndexListsBbnLevelAndDpiaStatus()

	/**
	 * The module index filters on one BBN level and on BBN2+ without an executed DPIA.
	 *
	 * @return void
	 */
	public function testModuleQuickFiltersCoverBbnLevelAndMissingDpia(): void {
		$filters = [];
		foreach ($this->pages['Modules']['config']['quickFilters'] as $quick) {
			$filters[$quick['label']] = $quick['filter'];
		}

		foreach (['BBN1', 'BBN2', 'BBN3'] as $level) {
			$this->assertSame(expected: ['bbnLevel' => $level], actual: $filters[$level]);
		}

		$missing = $filters['Without DPIA (BBN2+)'];
		$this->assertSame(expected: ['BBN2', 'BBN3'], actual: $missing['bbnLevel']);
		$this->assertNotContains(needle: 'executed', haystack: $missing['dpiaStatus']);
		$this->assertNotEmpty(actual: $missing['dpiaStatus']);
	}//end testModuleQuickFiltersCoverBbnLevelAndMissingDpia()
}//end class
