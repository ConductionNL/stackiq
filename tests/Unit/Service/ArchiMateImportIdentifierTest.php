<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/BuildsArchiMateImportService.php';

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Tests\Unit\Support\BuildsArchiMateImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Which identifier an imported item gets: for organisations the referenced
 * element (directly, the first referencing child, or the label), for every
 * other section the identifier, id or name in the first spelling present.
 *
 * @spec openspec/specs/archimate-import/spec.md
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateImportService::class)]
final class ArchiMateImportIdentifierTest extends TestCase {
	use BuildsArchiMateImportService;

	/**
	 * Items per section and the identifier each yields.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: ?string}>
	 */
	public static function items(): array {
		return [
			'identifier attribute'               => ['elements', ['_attributes' => ['identifier' => 'id-a', 'id' => 'id-b'], 'identifier' => 'id-c'], 'id-a'],
			'id attribute'                       => ['elements', ['_attributes' => ['id' => 'id-b', 'name' => 'n'], 'identifier' => 'id-c'], 'id-b'],
			'identifier with a value'            => ['elements', ['identifier' => ['_value' => 'id-c'], 'id' => 'id-d'], 'id-c'],
			'identifier as text'                 => ['elements', ['identifier' => 'id-c', 'id' => 'id-d'], 'id-c'],
			'identifier without a value'         => ['elements', ['identifier' => ['lang' => 'nl'], 'id' => 'id-d'], 'id-d'],
			'id with a value'                    => ['views', ['id' => ['_value' => 'id-e']], 'id-e'],
			'id as text'                         => ['views', ['id' => 'id-f', 'name' => 'Overzicht'], 'id-f'],
			'name attribute'                     => ['relationships', ['_attributes' => ['name' => 'Rel'], 'name' => 'Other'], 'Rel'],
			'name with a value'                  => ['relationships', ['name' => ['_value' => 'Gebruik']], 'Gebruik'],
			'name as text'                       => ['relationships', ['name' => 'Gebruik'], 'Gebruik'],
			'nothing to identify'                => ['elements', ['documentation' => 'x', '_attributes' => ['identifier' => ['nested']]], null],
			'organisation reference'             => ['organizations', ['_attributes' => ['identifierRef' => 'e-1', 'identifier' => 'ignored'], 'label' => 'L'], 'e-1'],
			'organisation first referring child' => [
				'organizations',
				['item' => [['label' => 'folder'], ['_attributes' => ['identifierRef' => 'e-7']], ['_attributes' => ['identifierRef' => 'e-8']]]],
				'e-7',
			],
			'organisation label with a value'    => ['organizations', ['item' => [['label' => 'no ref']], 'label' => ['_value' => 'Gemeente']], 'Gemeente'],
			'organisation label as text'         => ['organizations', ['label' => 'Gemeente'], 'Gemeente'],
			'organisation item that is text'     => ['organizations', ['item' => 'text', 'identifier' => 'ignored'], null],
		];
	}

	/**
	 * The first pattern of the section that matches gives the identifier.
	 *
	 * @param string               $section  The section.
	 * @param array<string, mixed> $item     The item.
	 * @param string|null          $expected The identifier.
	 *
	 * @return void
	 */
	#[DataProvider('items')]
	public function testTheFirstMatchingPatternGivesTheIdentifier(string $section, array $item, ?string $expected): void {
		$service = $this->importService(objectService: $this->createMock(ObjectServiceInterface::class));

		$this->assertSame($expected, $this->extract($service, $item, $section));
	}

	/**
	 * Once a section's patterns are cached, later items of that section and
	 * of other sections still resolve by their own section's patterns.
	 *
	 * @return void
	 */
	public function testCachedPatternsStayPerSection(): void {
		$service = $this->importService(objectService: $this->createMock(ObjectServiceInterface::class));
		$item    = ['_attributes' => ['identifier' => 'id-x', 'identifierRef' => 'ref-x']];

		$this->assertSame('id-x', $this->extract($service, $item, 'elements'));
		$this->assertSame('ref-x', $this->extract($service, $item, 'organizations'));
		$this->assertSame('id-x', $this->extract($service, $item, 'elements'));
		$this->assertSame('ref-x', $this->extract($service, $item, 'organizations'));
		$this->assertNull($this->extract($service, ['label' => ['other' => 'x']], 'organizations'));
	}

	/**
	 * Run extractIdentifier().
	 *
	 * @param ArchiMateImportService $service The service.
	 * @param array<string, mixed>   $item    The item.
	 * @param string                 $section The section.
	 *
	 * @return string|null
	 */
	private function extract(ArchiMateImportService $service, array $item, string $section): ?string {
		return (new ReflectionMethod($service, 'extractIdentifier'))->invoke($service, $item, $section);
	}
}
