<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * Every place a tool reads the app's licence declares the EUPL-1.2 of the
 * shipped LICENSE file.
 *
 * @spec openspec/specs/licence-declaration/spec.md
 */

namespace OCA\Stackiq\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class LicenceDeclarationTest extends TestCase {
	private const ROOT = __DIR__ . '/../..';

	/**
	 * The text of a repository file.
	 *
	 * @param string $path The path from the repository root.
	 *
	 * @return string
	 */
	private static function read(string $path): string {
		$text = file_get_contents(self::ROOT . '/' . $path);
		self::assertIsString($text, "$path is readable");

		return $text;
	}

	/**
	 * Every PHP file under lib/, by path.
	 *
	 * @return array<string, string> Path to contents.
	 */
	private static function libFiles(): array {
		$files = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/lib'));
		foreach ($iterator as $file) {
			if ($file->isFile() === true && $file->getExtension() === 'php') {
				$files[$file->getPathname()] = (string)file_get_contents($file->getPathname());
			}
		}

		self::assertNotEmpty($files);

		return $files;
	}

	/**
	 * @spec openspec/specs/licence-declaration/spec.md#scenario-app-store-metadata-matches-the-shipped-licence
	 */
	public function testTheAppStoreLicenceIsTheShippedLicence(): void {
		$this->assertStringStartsWith('EUROPEAN UNION PUBLIC LICENCE v. 1.2', self::read('LICENSE'));

		$info = simplexml_load_string(self::read('appinfo/info.xml'));
		$this->assertNotFalse($info);
		$licences = array_map('strval', iterator_to_array($info->licence, false));
		$this->assertSame(['EUPL-1.2'], $licences, 'info.xml is what the App Store and occ app:list read');
		$this->assertStringNotContainsStringIgnoringCase('agpl', self::read('appinfo/info.xml'));
	}

	/**
	 * @spec openspec/specs/licence-declaration/spec.md#scenario-metadata-files-agree
	 */
	public function testTheMetadataFilesAgree(): void {
		$composer = json_decode(self::read('composer.json'), true);
		$this->assertSame('EUPL-1.2', $composer['license']);

		$this->assertSame(1, preg_match('/^legal:\n(?:  .*\n)*?  license: (\S+)$/m', self::read('publiccode.yml'), $match));
		$this->assertSame('EUPL-1.2', $match[1]);

		$info = simplexml_load_string(self::read('appinfo/info.xml'));
		$this->assertSame('EUPL-1.2', (string)$info->licence);
	}

	/**
	 * @spec openspec/specs/licence-declaration/spec.md#scenario-spdx-scan-finds-no-agpl-identifier
	 */
	public function testNoLibFileDeclaresAgplAndEveryOneDeclaresEupl(): void {
		$withAgpl = [];
		$withoutEupl = [];
		foreach (self::libFiles() as $path => $text) {
			if (str_contains($text, 'AGPL-3.0') === true) {
				$withAgpl[] = $path;
			}

			if (str_contains($text, 'SPDX-License-Identifier: EUPL-1.2') === false) {
				$withoutEupl[] = $path;
			}
		}

		$this->assertSame([], $withAgpl);
		$this->assertSame([], $withoutEupl);
	}

	/**
	 * @spec openspec/specs/licence-declaration/spec.md#scenario-a-redistributor-reading-per-file-headers-inherits-eupl-terms
	 */
	public function testEveryFileHeaderNamesOnlyEupl(): void {
		$contradicting = [];
		foreach (self::libFiles() as $path => $text) {
			// The main file docblock is the first one in the file.
			$header = substr($text, 0, (int)strpos($text, '*/'));
			preg_match_all('/SPDX-License-Identifier:\s*(\S+)/', $header, $ids);
			if ($ids[1] !== ['EUPL-1.2']) {
				$contradicting[$path] = $ids[1];
			}
		}

		$this->assertSame([], $contradicting, 'the first docblock of every lib/ file declares EUPL-1.2 and nothing else');
	}
}
