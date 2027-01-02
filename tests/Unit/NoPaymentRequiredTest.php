<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * Using the catalogue asks for no payment, licence key or subscription: the app ships no
 * price, no licence check and no page that collects money.
 *
 * @spec openspec/specs/open-data-publishing/spec.md#scenario-a-municipality-uses-the-catalogue-without-paying
 */

namespace OCA\Stackiq\Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

class NoPaymentRequiredTest extends TestCase {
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
	 * The code files under lib/ that name a licence check or a payment step.
	 *
	 * @return array<int, string> The paths found.
	 */
	private static function gatedFiles(): array {
		$found = [];
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::ROOT . '/lib'));
		foreach ($iterator as $file) {
			if ($file->isFile() === false || $file->getExtension() !== 'php') {
				continue;
			}

			$code = (string)file_get_contents($file->getPathname());
			$gate = '/licen[cs]e_?key|licen[cs]eKey|isLicensed|STATUS_PAYMENT_REQUIRED|checkout|paymentUrl|stripe|mollie/i';
			if (preg_match($gate, $code) === 1) {
				$found[] = substr($file->getPathname(), strlen(self::ROOT) + 1);
			}
		}

		return $found;
	}

	/**
	 * @return void
	 */
	public function testTheAppStoreListingAsksNoPrice(): void {
		$info = self::read('appinfo/info.xml');

		$this->assertDoesNotMatchRegularExpression('/<price>|<payment|<subscription/i', $info);
	}

	/**
	 * @return void
	 */
	public function testNoCodeChecksALicenceKeyOrTakesPayment(): void {
		$this->assertSame([], self::gatedFiles());
	}

	/**
	 * @return void
	 */
	public function testNoPageOfTheManifestCollectsPayment(): void {
		$manifest = strtolower(self::read('src/manifest.json'));

		$this->assertDoesNotMatchRegularExpression('/"route":\s*"[^"]*(checkout|payment|billing|subscribe)/', $manifest);
		$this->assertStringNotContainsString('licence key', $manifest);
	}
}
