<?php

/**
 * Stackiq ContactVCardWriter.
 *
 * Writes vCards and mints their UIDs, split out of StackiqContactSyncService.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;


/**
 * Writes vCards and mints their UIDs, split out of StackiqContactSyncService.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
final class ContactVCardWriter
{
	/**
	 * The folded content line of one vCard property, or null when it is not written.
	 *
	 * Non-scalar and empty values are left out, and so are UID and VERSION,
	 * which serialiseVCard() writes itself.
	 *
	 * @param int|string $name The property name.
	 * @param mixed $value The property value.
	 *
	 * @return string|null The content line, or null.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function vCardLine(int|string $name, mixed $value): ?string {
		if ($this->isWrittenVCardProperty(name: $name, value: $value) === false) {
			return null;
		}

		$text = $this->escapeVCardText(text: (string)$value);
		if ($name === 'N') {
			$text = implode(';', array_map(fn (string $part): string => $this->escapeVCardText(text: $part), explode(';', (string)$value)));
		}

		return $this->foldVCardLine(line: strtoupper((string)$name) . ':' . $text);
	}//end vCardLine()
	/**
	 * Whether a vCard property is written: a non-empty scalar other than UID and VERSION.
	 *
	 * @param int|string $name The property name.
	 * @param mixed $value The property value.
	 *
	 * @return bool True when the property gets a content line.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function isWrittenVCardProperty(int|string $name, mixed $value): bool {
		return is_scalar($value) === true
			&& (string)$value !== ''
			&& in_array($name, ['UID', 'VERSION'], true) === false;
	}//end isWrittenVCardProperty()
	/**
	 * Escape a vCard text value: backslash, comma, semicolon and line breaks.
	 *
	 * @param string $text The value.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function escapeVCardText(string $text): string {
		return str_replace(["\\", ',', ';', "\r\n", "\n", "\r"], ["\\\\", '\\,', '\\;', '\\n', '\\n', '\\n'], $text);
	}//end escapeVCardText()
	/**
	 * Fold a vCard content line at 75 octets, never inside a UTF-8 character.
	 *
	 * @param string $line The unfolded line.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function foldVCardLine(string $line): string {
		$folded = [];
		while (strlen($line) > 75) {
			$cut = mb_strcut($line, 0, 75, 'UTF-8');
			$folded[] = $cut;
			$line = ' ' . substr($line, strlen($cut));
		}

		$folded[] = $line;

		return implode("\r\n", $folded);
	}//end foldVCardLine()
	/**
	 * A random UUID v4 for a new contact.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function newUid(): string {
		$bytes = random_bytes(16);
		$bytes[6] = chr((ord($bytes[6]) & 0x0F) | 0x40);
		$bytes[8] = chr((ord($bytes[8]) & 0x3F) | 0x80);

		return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($bytes), 4));
	}//end newUid()

	/**
	 * A vCard 3.0 for a new contact, from the property set RecordVCard::properties() builds.
	 *
	 * @param string $uid The contact UID.
	 * @param array<string, mixed> $properties The vCard property set.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function serialise(string $uid, array $properties): string {
		$lines = ['BEGIN:VCARD', 'VERSION:3.0', 'UID:' . $this->escapeVCardText(text: $uid)];
		foreach ($properties as $name => $value) {
			$line = $this->vCardLine(name: $name, value: $value);
			if ($line !== null) {
				$lines[] = $line;
			}
		}

		$lines[] = 'END:VCARD';

		return implode("\r\n", $lines) . "\r\n";
	}//end serialise()
}//end class
