<?php

/**
 * Fills `%KEY%` placeholders in a template value (flow templates and the like).
 *
 * Stateless: a caller makes one with `new` where it needs it.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/sharing-itsm-exchange/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Replaces `%KEY%` placeholders in the strings of a value.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 */
final class PlaceholderTemplate {

	/**
	 * Replace every `%KEY%` placeholder in the strings of a value.
	 *
	 * A string that is exactly one placeholder takes the value as it is, so a
	 * list or an object can be filled in; any other string gets text.
	 *
	 * @param mixed                $value  The template, or a part of it.
	 * @param array<string, mixed> $values The placeholder values, by key without the percent signs.
	 *
	 * @return mixed The filled value.
	 *
	 * @spec openspec/changes/sharing-itsm-exchange/specs/itsm-exchange/spec.md#requirement-req-itx-001-an-administrator-sets-up-the-exchange-without-stackiq-holding-a-credential
	 */
	public function fill(mixed $value, array $values): mixed {
		if (is_array($value) === true) {
			return array_map(fn (mixed $item): mixed => $this->fill(value: $item, values: $values), $value);
		}

		if (is_string($value) === false) {
			return $value;
		}

		return $this->fillText(text: $value, values: $values);
	}//end fill()

	/**
	 * Fill the placeholders of one string.
	 *
	 * @param string               $text   The string.
	 * @param array<string, mixed> $values The placeholder values, by key without the percent signs.
	 *
	 * @return mixed The value itself for a string that is exactly one known placeholder, else the filled text.
	 */
	private function fillText(string $text, array $values): mixed {
		if (preg_match('/^%([A-Z_]+)%$/', $text, $whole) === 1 && array_key_exists($whole[1], $values) === true) {
			return $values[$whole[1]];
		}

		[$search, $replace] = $this->textReplacements(values: $values);

		return str_replace($search, $replace, $text);
	}//end fillText()

	/**
	 * The placeholders that take text, and their texts; list and object values are left out.
	 *
	 * @param array<string, mixed> $values The placeholder values, by key without the percent signs.
	 *
	 * @return array{0: array<int, string>, 1: array<int, string>} The placeholders and their texts.
	 */
	private function textReplacements(array $values): array {
		$search  = [];
		$replace = [];
		foreach ($values as $key => $text) {
			if (is_array($text) === false) {
				$search[]  = '%' . $key . '%';
				$replace[] = (string) $text;
			}
		}

		return [$search, $replace];
	}//end textReplacements()
}//end class
