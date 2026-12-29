<?php

/**
 * Unit tests for the placeholder template filler.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\PlaceholderTemplate;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how %KEY% placeholders are replaced in text, lists and nested objects.
 */
#[CoversClass(PlaceholderTemplate::class)]
final class PlaceholderTemplateTest extends TestCase {

	/**
	 * A placeholder inside longer text is replaced by the value as text.
	 *
	 * @return void
	 */
	public function testPlaceholderInsideTextIsReplaced(): void {
		$filled = (new PlaceholderTemplate())->fill(value: 'Host %NAME% on port %PORT%', values: ['NAME' => 'web-1', 'PORT' => 8080]);

		$this->assertSame(expected: 'Host web-1 on port 8080', actual: $filled);
	}//end testPlaceholderInsideTextIsReplaced()

	/**
	 * A string that is exactly one placeholder takes the value as it is, so a list survives.
	 *
	 * @return void
	 */
	public function testWholeStringPlaceholderKeepsTheValueType(): void {
		$filled = (new PlaceholderTemplate())->fill(value: '%TAGS%', values: ['TAGS' => ['a', 'b']]);

		$this->assertSame(expected: ['a', 'b'], actual: $filled);
	}//end testWholeStringPlaceholderKeepsTheValueType()

	/**
	 * A list value inside longer text is left alone, because it cannot be written as text.
	 *
	 * @return void
	 */
	public function testListValueInsideTextIsLeftOut(): void {
		$filled = (new PlaceholderTemplate())->fill(value: 'Tags: %TAGS%', values: ['TAGS' => ['a']]);

		$this->assertSame(expected: 'Tags: %TAGS%', actual: $filled);
	}//end testListValueInsideTextIsLeftOut()

	/**
	 * Nested arrays are filled at every depth and non-strings pass through unchanged.
	 *
	 * @return void
	 */
	public function testNestedValuesAreFilledAndNonStringsPassThrough(): void {
		$template = ['name' => '%NAME%', 'meta' => ['label' => 'App %NAME%', 'count' => 3, 'on' => true, 'none' => null]];

		$filled = (new PlaceholderTemplate())->fill(value: $template, values: ['NAME' => 'crm']);

		$this->assertSame(
			expected: ['name' => 'crm', 'meta' => ['label' => 'App crm', 'count' => 3, 'on' => true, 'none' => null]],
			actual: $filled
		);
	}//end testNestedValuesAreFilledAndNonStringsPassThrough()

	/**
	 * An unknown placeholder stays as written.
	 *
	 * @return void
	 */
	public function testUnknownPlaceholderStaysAsWritten(): void {
		$template = new PlaceholderTemplate();

		$this->assertSame(expected: '%MISSING%', actual: $template->fill(value: '%MISSING%', values: ['NAME' => 'x']));
		$this->assertSame(expected: 'a %MISSING% b', actual: $template->fill(value: 'a %MISSING% b', values: []));
	}//end testUnknownPlaceholderStaysAsWritten()
}//end class
