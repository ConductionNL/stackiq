<?php

/**
 * Contact card change for Stackiq
 *
 * Computes the value a changed account feature writes to a property of the
 * linked Nextcloud contact card.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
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

namespace OCA\Stackiq\Service;

/**
 * The new value of one contact card property after an account change.
 *
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 */
final class ContactCardChange {

	/**
	 * The value to write to a card property, or null when the card is left as it is.
	 *
	 * FN is replaced by a non-empty name; an empty name leaves FN alone, since
	 * a vCard needs one. EMAIL is a list: the entry with the previous address
	 * gets the new address and keeps its type, any other address is kept, and
	 * without a previous entry the new address goes first. An empty new
	 * address removes the previous one.
	 *
	 * @param string      $property The vCard property, FN or EMAIL.
	 * @param mixed       $current  The card's current value, as a contacts search with types returns it.
	 * @param string      $value    The new value.
	 * @param string|null $previous The previous value.
	 *
	 * @return mixed The value to write, or null when nothing changes.
	 *
	 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function valueFor(string $property, mixed $current, string $value, ?string $previous): mixed {
		$value = trim($value);
		if ($property === 'FN') {
			if ($value === '' || $value === $current) {
				return null;
			}

			return $value;
		}

		if ($property === 'EMAIL') {
			return $this->emails(current: $current, value: $value, previous: trim((string) $previous));
		}

		return null;
	}//end valueFor()

	/**
	 * The card's address list with the previous address replaced by the new one.
	 *
	 * @param mixed  $current  The current EMAIL value: a string, a list of strings or of type/value entries.
	 * @param string $value    The new address, or '' when it was removed.
	 * @param string $previous The previous address, or ''.
	 *
	 * @return array<int, array{type: mixed, value: string}>|null The list to write, or null when it is unchanged.
	 */
	private function emails(mixed $current, string $value, string $previous): ?array {
		$entries = $this->entries(current: $current);
		$result  = self::withNew(entries: $entries, value: $value);
		$index   = self::indexOf(entries: $entries, address: $previous);
		if ($index !== null) {
			// Replace in place; an empty new value drops the entry, as entries() never holds empty ones.
			$result         = $entries;
			$result[$index] = ['type' => $entries[$index]['type'], 'value' => $value];
			$result         = array_values(array_filter($result, static fn (array $entry): bool => $entry['value'] !== ''));
		}

		$result = $this->distinct(entries: $result);
		if ($result === $entries) {
			return null;
		}

		return $result;
	}//end emails()

	/**
	 * The position of the first entry with this address, compared case-insensitively.
	 *
	 * @param array<int, array{type: mixed, value: string}> $entries The entries.
	 * @param string                                        $address The address, or '' for none.
	 *
	 * @return int|null The position, or null when the address is '' or not in the list.
	 */
	private static function indexOf(array $entries, string $address): ?int {
		if ($address === '') {
			return null;
		}

		foreach ($entries as $index => $entry) {
			if (strcasecmp($entry['value'], $address) === 0) {
				return $index;
			}
		}

		return null;
	}//end indexOf()

	/**
	 * The entries with a new address in front, or unchanged when the address is ''.
	 *
	 * @param array<int, array{type: mixed, value: string}> $entries The entries.
	 * @param string                                        $value   The new address, or ''.
	 *
	 * @return array<int, array{type: mixed, value: string}> The entries.
	 */
	private static function withNew(array $entries, string $value): array {
		if ($value !== '') {
			array_unshift($entries, ['type' => null, 'value' => $value]);
		}

		return $entries;
	}//end withNew()

	/**
	 * Normalise an EMAIL value to type/value entries, dropping empty ones.
	 *
	 * @param mixed $current The current EMAIL value.
	 *
	 * @return array<int, array{type: mixed, value: string}> The entries.
	 */
	private function entries(mixed $current): array {
		if (is_array($current) === false) {
			$current = [$current];
		}

		$entries = [];
		foreach ($current as $entry) {
			$read = $this->entryOf(entry: $entry);
			if ($read !== null) {
				$entries[] = $read;
			}
		}

		return $entries;
	}//end entries()

	/**
	 * One contact entry as a type and a trimmed value, or null when it holds no value.
	 *
	 * @param mixed $entry A string or a {type, value} array.
	 *
	 * @return array{type: mixed, value: string}|null The entry.
	 */
	private function entryOf(mixed $entry): ?array {
		$type = null;
		if (is_array($entry) === true) {
			$type  = ($entry['type'] ?? null);
			$entry = ($entry['value'] ?? '');
		}

		if (is_string($entry) === true && trim($entry) !== '') {
			return ['type' => $type, 'value' => trim($entry)];
		}

		return null;
	}//end entryOf()

	/**
	 * The entries with every address kept once, case-insensitively, first one wins.
	 *
	 * @param array<int, array{type: mixed, value: string}> $entries The entries.
	 *
	 * @return array<int, array{type: mixed, value: string}> The distinct entries.
	 */
	private function distinct(array $entries): array {
		$seen     = [];
		$distinct = [];
		foreach ($entries as $entry) {
			$key = strtolower($entry['value']);
			if (isset($seen[$key]) === true) {
				continue;
			}

			$seen[$key] = true;
			$distinct[] = $entry;
		}

		return $distinct;
	}//end distinct()
}//end class
