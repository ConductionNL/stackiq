<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The organisation export puts the elements it adds into typed folders: only a
 * folder with content appears, and every item points at an element it adds.
 *
 * @spec openspec/specs/org-archimate-export/spec.md
 */
#[CoversClass(ArchiMateExportService::class)]
final class ArchiMateExportOrgFoldersTest extends TestCase {
	/**
	 * Build the folders for the given parts.
	 *
	 * @param array $parts The gebruikt, deelnames, relationship and view parts.
	 *
	 * @return array The folders, each with a label and its items.
	 */
	private function folders(array $parts): array {
		$service = (new ReflectionClass(ArchiMateExportService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($service, 'buildSwcOrganizationFolders');
		$method->setAccessible(true);
		return $method->invoke($service, $parts);
	}

	/**
	 * Folder labels, in order.
	 *
	 * @param array $folders The folders.
	 *
	 * @return array<int, string> The labels.
	 */
	private function labels(array $folders): array {
		return array_map(static fn (array $folder): string => $folder['label']['_value'], $folders);
	}

	public function testEachTypeWithContentGetsItsOwnFolder(): void {
		$folders = $this->folders([
			'gebruiktAppElements'  => [['identifier' => 'app-1']],
			'deelnamesAppElements' => [['identifier' => 'deelname-1']],
			'relationships'        => [['identifier' => 'rel-1']],
			'viewCopies'           => [['identifier' => 'view-1']],
		]);

		$this->assertSame(
			['Gebruikt (Stackiq)', 'Deelnames (Stackiq)', 'Relaties (Stackiq)', 'Views (Stackiq)'],
			$this->labels($folders)
		);
	}

	public function testAFolderWithoutContentIsLeftOut(): void {
		$folders = $this->folders([
			'gebruiktAppElements'  => [['identifier' => 'app-1']],
			'deelnamesAppElements' => [],
			'relationships'        => [],
			'viewCopies'           => [],
		]);

		$this->assertSame(['Gebruikt (Stackiq)'], $this->labels($folders));
	}

	public function testOnlyDeelnamesGivesOnlyTheDeelnamesFolder(): void {
		$folders = $this->folders([
			'deelnamesAppElements' => [['identifier' => 'deelname-1']],
		]);

		$this->assertSame(['Deelnames (Stackiq)'], $this->labels($folders));
	}

	public function testEveryItemReferencesTheElementItsFolderHolds(): void {
		$folders = $this->folders([
			'gebruiktAppElements' => [['identifier' => 'app-1'], ['identifier' => 'app-2'], ['identifier' => 'app-3']],
		]);

		$refs = array_column($folders[0]['items'], '_identifierRef');
		$this->assertSame(['app-1', 'app-2', 'app-3'], $refs);
	}

	/**
	 * A part keyed by name still gives a folder whose items are a list.
	 *
	 * @return void
	 */
	public function testKeyedPartsGiveListedItems(): void {
		$folders = $this->folders(parts: ['viewCopies' => ['a' => ['identifier' => 'view-a'], 'b' => ['identifier' => 'view-b']]]);

		$this->assertSame(
			expected: [['_identifierRef' => 'view-a'], ['_identifierRef' => 'view-b']],
			actual: $folders[0]['items']
		);
	}
}
