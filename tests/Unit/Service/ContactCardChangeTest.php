<?php

/**
 * Tests for ContactCardChange.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ContactCardChange;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The value an account change writes to a card property.
 */
#[CoversClass(ContactCardChange::class)]
final class ContactCardChangeTest extends TestCase {

	/**
	 * Cases as [property, current, value, previous, expected].
	 *
	 * @return array<string, array{0: string, 1: mixed, 2: string, 3: ?string, 4: mixed}>
	 */
	public static function changeProvider(): array {
		return [
			'a new name replaces FN' => ['FN', 'Alice', 'Alice Doe', 'Alice', 'Alice Doe'],
			'an empty name leaves FN' => ['FN', 'Alice', ' ', 'Alice', null],
			'the same name writes nothing' => ['FN', 'Alice', 'Alice', 'Alice', null],
			'the previous address is replaced, case-insensitively' => [
				'EMAIL', [['type' => 'WORK', 'value' => 'OLD@example.com'], 'other@example.com'], 'new@example.com', 'old@example.com',
				[['type' => 'WORK', 'value' => 'new@example.com'], ['type' => null, 'value' => 'other@example.com']],
			],
			'without the previous address the new one goes first' => [
				'EMAIL', 'other@example.com', 'new@example.com', 'old@example.com',
				[['type' => null, 'value' => 'new@example.com'], ['type' => null, 'value' => 'other@example.com']],
			],
			'a card without addresses gets the new one' => [
				'EMAIL', null, 'new@example.com', null, [['type' => null, 'value' => 'new@example.com']],
			],
			'a removed address is dropped' => [
				'EMAIL', ['old@example.com', 'other@example.com'], '', 'old@example.com', [['type' => null, 'value' => 'other@example.com']],
			],
			'an address already on the card is kept once' => [
				'EMAIL', ['old@example.com', 'new@example.com'], 'new@example.com', 'old@example.com', [['type' => null, 'value' => 'new@example.com']],
			],
			'an address that is already there writes nothing' => ['EMAIL', ['new@example.com'], 'new@example.com', 'old@example.com', null],
			'a stored address with padding is kept trimmed' => [
				'EMAIL', ['  other@example.com '], 'new@example.com', null,
				[['type' => null, 'value' => 'new@example.com'], ['type' => null, 'value' => 'other@example.com']],
			],
			'blank stored entries are dropped' => [
				'EMAIL', ['   ', ['type' => 'WORK']], 'new@example.com', null, [['type' => null, 'value' => 'new@example.com']],
			],
			'another property writes nothing' => ['TEL', '0612345678', '0687654321', null, null],
		];
	}

	/**
	 * The value written for each case.
	 *
	 * @param string      $property The property.
	 * @param mixed       $current  The card's current value.
	 * @param string      $value    The new value.
	 * @param string|null $previous The previous value.
	 * @param mixed       $expected The value written, or null.
	 *
	 * @return void
	 */
	#[DataProvider('changeProvider')]
	public function testTheValueWritten(string $property, mixed $current, string $value, ?string $previous, mixed $expected): void {
		self::assertSame($expected, (new ContactCardChange())->valueFor(property: $property, current: $current, value: $value, previous: $previous));
	}
}
