<?php

/**
 * Tests that the EOL matcher and sync read OpenRegister only and never call the feed over HTTP.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Reads the source of the three EOL classes, the same way the requirement says to inspect them.
 */
final class EolFeedHasNoHttpTest extends TestCase {

	private const FILES = [
		'lib/Service/EolMatcherService.php',
		'lib/Service/EolSyncService.php',
		'lib/BackgroundJob/EolSyncJob.php',
	];

	/**
	 * The code of a file, without its comments.
	 *
	 * @param string $relative The path under the app root.
	 *
	 * @return string The PHP tokens that are not comments.
	 */
	private function codeOf(string $relative): string {
		$source = (string) file_get_contents(__DIR__ . '/../../../' . $relative);
		$code   = '';
		foreach (token_get_all($source) as $token) {
			if (is_array($token) === true && in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) === true) {
				continue;
			}

			$code .= is_array($token) === true ? $token[1] : $token;
		}

		return $code;
	}//end codeOf()

	/**
	 * No HTTP client and no URL of the feed appears in the EOL code.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-the-matchers-data-source-is-openregister-not-http
	 *
	 * @return void
	 */
	public function testTheEolCodeNeverReachesForTheFeedOverHttp(): void {
		foreach (self::FILES as $file) {
			$code = $this->codeOf($file);

			$this->assertDoesNotMatchRegularExpression('#https?://#i', $code, $file . ' holds a URL');
			$this->assertDoesNotMatchRegularExpression('#IClientService|GuzzleHttp|curl_init|file_get_contents\s*\(#', $code, $file . ' holds an HTTP client');
		}
	}//end testTheEolCodeNeverReachesForTheFeedOverHttp()

	/**
	 * The sync reads and writes through the OpenRegister object service.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#scenario-the-matchers-data-source-is-openregister-not-http
	 *
	 * @return void
	 */
	public function testTheSyncReadsThroughTheObjectService(): void {
		$code = $this->codeOf('lib/Service/EolSyncService.php');

		$this->assertStringContainsString('getObjectService', $code);
		$this->assertStringContainsString('searchObjects', $code);
	}//end testTheSyncReadsThroughTheObjectService()
}//end class
