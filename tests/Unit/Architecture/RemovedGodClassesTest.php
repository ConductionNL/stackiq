<?php

/**
 * Tests that the unused god-class StackiqService and its helpers stay deleted.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Architecture
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Architecture;

use PHPUnit\Framework\TestCase;

/**
 * Reads the lib tree the way a build does.
 */
class RemovedGodClassesTest extends TestCase {

	/**
	 * The four files the decomposition removed.
	 *
	 * @return void
	 */
	public function testTheUnusedGodClassAndItsHelpersAreGone(): void {
		$lib = dirname(__DIR__, 3) . '/lib/Service';
		foreach (['StackiqService.php', 'ApiClient.php', 'DataMapper.php', 'ConflictResolver.php'] as $file) {
			$this->assertFileDoesNotExist($lib . '/' . $file);
		}
	}//end testTheUnusedGodClassAndItsHelpersAreGone()

	/**
	 * The handlers under lib/Service/Stackiq stay, and no PHP file names a removed class.
	 *
	 * @return void
	 */
	public function testHandlersRemainAndNothingReferencesTheRemovedClasses(): void {
		$root = dirname(__DIR__, 3);
		$this->assertFileExists($root . '/lib/Service/Stackiq/OrganizationHandler.php');
		$this->assertFileExists($root . '/lib/Service/Stackiq/GroupHandler.php');

		$pattern = '/\\\\Service\\\\(StackiqService|ApiClient|DataMapper|ConflictResolver)\b/';
		$hits = [];
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root . '/lib', \FilesystemIterator::SKIP_DOTS));
		foreach ($files as $file) {
			if ($file->getExtension() === 'php' && preg_match($pattern, (string)file_get_contents($file->getPathname())) === 1) {
				$hits[] = $file->getPathname();
			}
		}

		$this->assertSame([], $hits);
	}//end testHandlersRemainAndNothingReferencesTheRemovedClasses()
}//end class
