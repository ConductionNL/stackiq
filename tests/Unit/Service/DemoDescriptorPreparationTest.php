<?php

/**
 * Unit tests for DemoDescriptorPreparation.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Service\DemoDescriptorPreparation;
use OCA\Stackiq\Service\DemoObjectFields;
use OCA\Stackiq\Service\EmptyDemoPlaceholders;
use OCA\Stackiq\Service\RelativeDemoDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The demo descriptor gets real dates and loses its empty relation placeholders.
 *
 * @spec openspec/changes/archive/2026-11-25-insight-supplier-facet/tasks.md#task-4-seed-suppliers-and-document-the-facet
 */
#[CoversClass(DemoDescriptorPreparation::class)]
#[UsesClass(RelativeDemoDates::class)]
#[UsesClass(EmptyDemoPlaceholders::class)]
#[UsesClass(DemoObjectFields::class)]
final class DemoDescriptorPreparationTest extends TestCase {

	/**
	 * Relative dates resolve against the import day and placeholder lists are emptied, in one pass.
	 *
	 * @return void
	 */
	public function testDatesResolveAndPlaceholdersEmpty(): void {
		$data = ['components' => ['objects' => [[
			'@self'   => ['register' => 'stackiq', 'schema' => 'module', 'slug' => 'm-1'],
			'name'    => 'One',
			'start'   => '{{today+45d}}',
			'modules' => [[]],
		]]]];

		$object = (new DemoDescriptorPreparation())->prepare(data: $data, today: new DateTimeImmutable('2026-11-14'))['components']['objects'][0];

		$this->assertSame(expected: '2026-12-29', actual: $object['start']);
		$this->assertSame(expected: [], actual: $object['modules']);
		$this->assertSame(expected: 'One', actual: $object['name']);
	}//end testDatesResolveAndPlaceholdersEmpty()

	/**
	 * A descriptor without objects passes through unchanged.
	 *
	 * @return void
	 */
	public function testADescriptorWithoutObjectsIsUnchanged(): void {
		$data = ['components' => ['schemas' => ['s' => []]]];

		$this->assertSame(expected: $data, actual: (new DemoDescriptorPreparation())->prepare(data: $data, today: new DateTimeImmutable('2026-11-14')));
	}//end testADescriptorWithoutObjectsIsUnchanged()
}//end class
