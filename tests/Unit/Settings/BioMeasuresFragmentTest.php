<?php

/**
 * The shipped BIO 2.0 measures (register.d/bio-measures.json) as the import sees them.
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
 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\Settings\SeedNaturalKeys;
use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Every shipped measure is a complete bioMeasure seed on the stackiq register.
 */
#[CoversNothing]
class BioMeasuresFragmentTest extends TestCase {

	/**
	 * The published source the measures are taken from.
	 */
	private const SOURCE = 'https://github.com/MinBZK/Baseline-Informatiebeveiliging-Overheid/blob/main/docs/maatregelen/index.md';

	/**
	 * The register configuration after every fragment is merged in, as loadSettings() merges them.
	 *
	 * @return array<string, mixed>
	 */
	private static function merged(): array {
		$dir    = __DIR__ . '/../../../lib/Settings';
		$merged = json_decode(json: (string) file_get_contents($dir . '/softwarecatalogus_register.json'), associative: true);
		$merge  = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');

		$files = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$merged = $merge->invoke(null, $merged, json_decode(json: (string) file_get_contents($file), associative: true));
		}

		return $merged;
	}//end merged()

	/**
	 * The shipped bioMeasure seeds of the merged register.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function measures(): array {
		return array_values(
			array_filter(
				self::merged()['components']['objects'],
				static fn (array $object): bool => ($object['@self']['schema'] ?? '') === 'bioMeasure'
			)
		);
	}//end measures()

	/**
	 * The fragment ships the BIO 2.0 overheidsmaatregelen, each complete and with its source.
	 *
	 * @return void
	 */
	public function testEveryMeasureHasCodeNameThemeVersionAndSource(): void {
		$measures = self::measures();
		$this->assertGreaterThanOrEqual(expected: 100, actual: count($measures));

		$themes = [];
		foreach ($measures as $measure) {
			$code = $measure['code'];
			$this->assertMatchesRegularExpression(pattern: '/^[5-8]\.\d{2}\.\d{2}$/', string: $code);
			$this->assertSame(expected: $code, actual: $measure['name']);
			$this->assertSame(expected: 'BIO 2.0', actual: $measure['bioVersion']);
			$this->assertNotSame(expected: '', actual: trim($measure['omschrijving']));
			$this->assertLessThanOrEqual(expected: 5000, actual: mb_strlen($measure['omschrijving']));
			$this->assertStringNotContainsString(needle: '<', haystack: $measure['omschrijving'], message: $code);
			$this->assertStringStartsWith(prefix: self::SOURCE . '#', string: $measure['bron']);
			$this->assertArrayNotHasKey(key: 'bbnLevel', array: $measure, message: 'BIO2 has no BBN levels');
			$this->assertSame(expected: 'stackiq', actual: $measure['@self']['register']);
			$themes[$measure['thema']] = true;
		}

		$this->assertSame(
			expected: ['Fysieke maatregelen', 'Mensgerichte maatregelen', 'Organisatorische maatregelen', 'Technologische maatregelen'],
			actual: self::sortedKeys(map: $themes)
		);
	}//end testEveryMeasureHasCodeNameThemeVersionAndSource()

	/**
	 * The keys of a map, sorted.
	 *
	 * @param array<string, bool> $map The map.
	 *
	 * @return list<string>
	 */
	private static function sortedKeys(array $map): array {
		$keys = array_keys($map);
		sort($keys);
		return $keys;
	}//end sortedKeys()

	/**
	 * Placeholders, moved and withdrawn numbers are not shipped as measures.
	 *
	 * @return void
	 */
	public function testNoPlaceholderIsShipped(): void {
		$placeholder = '/^(Verplaatst naar|Geen overheidsmaatregel|Vervallen|Vervalt|Zie overheidsmaatregel'
			. '|Dit maatregelnummer is vervallen|Deze maatregel is ondergebracht in)/';
		foreach (self::measures() as $measure) {
			$this->assertDoesNotMatchRegularExpression(pattern: $placeholder, string: $measure['omschrijving'], message: $measure['code']);
		}
	}//end testNoPlaceholderIsShipped()

	/**
	 * Codes and slugs are unique, and the slug follows from the code, so a seed is found again on every import.
	 *
	 * @return void
	 */
	public function testCodesAndSlugsAreUniqueAndStable(): void {
		$measures = self::measures();
		$codes    = array_column($measures, 'code');
		$slugs    = array_map(static fn (array $m): string => $m['@self']['slug'], $measures);

		$this->assertSame(expected: $codes, actual: array_values(array_unique($codes)));
		$this->assertSame(expected: $slugs, actual: array_values(array_unique($slugs)));
		foreach ($measures as $measure) {
			$this->assertSame(expected: 'bio2-' . str_replace(search: '.', replace: '-', subject: $measure['code']), actual: $measure['@self']['slug']);
		}
	}//end testCodesAndSlugsAreUniqueAndStable()

	/**
	 * Every shipped property is one the bioMeasure schema declares.
	 *
	 * @return void
	 */
	public function testOnlyDeclaredPropertiesAreShipped(): void {
		$declared = array_keys(self::merged()['components']['schemas']['bioMeasure']['properties']);
		foreach (self::measures() as $measure) {
			$shipped = array_keys(array_diff_key($measure, ['@self' => true]));
			$this->assertSame(expected: [], actual: array_values(array_diff($shipped, $declared)), message: $measure['code']);
		}
	}//end testOnlyDeclaredPropertiesAreShipped()

	/**
	 * The bioMeasure schema is keyed on its code, so a hand-entered measure with the same code is kept.
	 *
	 * @return void
	 */
	public function testMeasuresAreKeyedOnCode(): void {
		$this->assertSame(expected: 'code', actual: SeedNaturalKeys::KEYS['bioMeasure']);
	}//end testMeasuresAreKeyedOnCode()
}//end class
