<?php

/**
 * The per-part size bound of a CMDB workbook, applied only to the parts the import can parse.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * PhpSpreadsheet builds the whole XML tree of every part it parses, so a part
 * that unpacks to more than the profile's `maxPartBytes` is refused before
 * anything is parsed. An export carries sheets the import never reads (an
 * archive, a list of resolver groups, the original data), and one of those
 * may unpack to more than the bound. Such a part is not refused but blanked:
 * the reader reads a copy of the package in which it is an empty worksheet
 * (CmdbWorkbookReader). The verdict here only decides between refusing and
 * blanking, so a wrong verdict on a crafted package costs an empty sheet,
 * never a large tree: PhpSpreadsheet resolves targets in more ways than can
 * be mirrored (`..`, root-relative paths, the Apache POI retry).
 *
 * A part is blanked when every relationship in the package that may name it
 * is the worksheet relationship of a sheet that is not a source sheet. Any
 * doubt refuses it with a message that names it: a part that some other
 * relationship may name, a worksheet relationship no sheet refers to, a
 * sheet whose name matches a source sheet whatever its case, and any
 * relationships part or `[Content_Types].xml`. "May name" compares the last
 * path segment, case-insensitively and also without its first character.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use XMLReader;

/**
 * Refuses a part beyond the per-part bound, or lists it for blanking when only unread sheets refer to it.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
 */
class CmdbPartReferences {
	/**
	 * Refuse the first part beyond the limit that the import may parse, and list the ones to blank.
	 *
	 * @param array{path: string, oversized: array<string, int>, sourceSheets: array<int, string>, limit: int} $workbook The xlsx
	 *        file, its parts beyond the limit (part name => unpacked size), the sheet names the import reads and the
	 *        profile's `maxPartBytes`.
	 * @param object $scanner PhpSpreadsheet's XmlScanner, which every part passes before it is read.
	 *
	 * @return array<int, string> The names of the parts beyond the limit that only unread sheets refer to.
	 *
	 * @throws CmdbImportException WORKBOOK_TOO_LARGE for a part the import may parse, with `maxPartBytes`,
	 *                             `part`, `size` and, for a sheet, `sheet`.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-4
	 */
	public function assertPartSizes(array $workbook, object $scanner): array {
		$oversized = $workbook['oversized'];
		if ($oversized === []) {
			return [];
		}

		$references = self::references(path: $workbook['path'], scanner: $scanner, sourceSheets: $workbook['sourceSheets']);
		$blank = [];
		foreach ($oversized as $part => $size) {
			$verdict = self::verdict(part: (string)$part, references: $references);
			if ($verdict['unread'] === true) {
				$blank[] = (string)$part;
				continue;
			}

			throw self::tooLarge(details: ['maxPartBytes' => $workbook['limit'], 'part' => $part, 'size' => $size], sheet: $verdict['sheet']);
		}

		return $blank;
	}//end assertPartSizes()

	/**
	 * The refusal of a part the import may parse, naming its sheet when it has one.
	 *
	 * @param array{maxPartBytes: int, part: int|string, size: int} $details The limit, the part and its unpacked size.
	 * @param string|null                                          $sheet   The sheet the part belongs to, or null.
	 *
	 * @return CmdbImportException
	 */
	private static function tooLarge(array $details, ?string $sheet): CmdbImportException {
		if ($sheet !== null) {
			$details['sheet'] = $sheet;
		}

		return new CmdbImportException(
			errorCode: CmdbImportException::WORKBOOK_TOO_LARGE,
			message: 'A part of the workbook the import reads unpacks to more bytes than the profile allows',
			details: $details
		);
	}//end tooLarge()

	/**
	 * Whether only unread sheets may name a part, and the sheet the refusal names.
	 *
	 * The refusal names the sheet of the relationship that keeps the limit,
	 * which is null when that relationship is not a sheet's.
	 *
	 * @param string $part The part's name in the package.
	 * @param array<int, array{keys: array<int, string>, sheet: ?string, unread: bool}> $references Every relationship.
	 *
	 * @return array{unread: bool, sheet: ?string}
	 */
	private static function verdict(string $part, array $references): array {
		$key = self::lastSegment(path: $part);
		if (str_ends_with($key, '.rels') === true || str_ends_with($key, 'content_types].xml') === true) {
			return ['unread' => false, 'sheet' => null];
		}

		return self::referencesVerdict(key: $key, references: $references);
	}//end verdict()

	/**
	 * Whether only unread sheets name a part by this key, and the sheet of the first relationship that is read.
	 *
	 * @param string $key The last segment of the part's name.
	 * @param array<int, array{keys: array<int, string>, sheet: ?string, unread: bool}> $references Every relationship.
	 *
	 * @return array{unread: bool, sheet: ?string}
	 */
	private static function referencesVerdict(string $key, array $references): array {
		$unread = false;
		foreach ($references as $reference) {
			if (in_array($key, $reference['keys'], true) === false) {
				continue;
			}

			if ($reference['unread'] === false) {
				return ['unread' => false, 'sheet' => $reference['sheet']];
			}

			$unread = true;
		}

		return ['unread' => $unread, 'sheet' => null];
	}//end referencesVerdict()

	/**
	 * Every relationship in the package: the names it may resolve to, its sheet, and whether that sheet is unread.
	 *
	 * Every part is read, whatever its name, for `Relationship` elements and
	 * for `sheet` elements. A worksheet relationship takes the names of the
	 * sheets that refer to its id from the part its relationships file
	 * belongs to (`dir/_rels/name.rels` belongs to `dir/name`).
	 *
	 * @param string $path The xlsx file.
	 * @param object $scanner PhpSpreadsheet's XmlScanner.
	 * @param array<int, string> $sourceSheets The sheet names the import reads.
	 *
	 * @return array<int, array{keys: array<int, string>, sheet: ?string, unread: bool}>
	 */
	private static function references(string $path, object $scanner, array $sourceSheets): array {
		$relationships = [];
		$sheets = [];
		(new CmdbWorkbookBounds())->eachPart(
			path: $path,
			scanner: $scanner,
			consume: static function (XMLReader $xml, string $name) use (&$relationships, &$sheets): void {
				self::collect(xml: $xml, name: $name, relationships: $relationships, sheets: $sheets);
			}
		);

		$read = array_map(static fn (string $sheet): string => mb_strtolower(trim($sheet)), $sourceSheets);
		$references = [];
		foreach ($relationships as $relationship) {
			$names = [];
			if ($relationship['worksheet'] === true) {
				$names = $sheets[$relationship['owner']][$relationship['id']] ?? [];
			}

			$references[] = ['keys' => self::keys(target: $relationship['target'])] + self::sheetOf(names: $names, read: $read);
		}

		return $references;
	}//end references()

	/**
	 * The sheet a relationship belongs to, and whether only unread sheets refer to it.
	 *
	 * The last sheet the import reads wins; with none read, the first name is kept and the relationship is unread.
	 *
	 * @param array<int, string> $names The names of the sheets that refer to the relationship.
	 * @param array<int, string> $read  The sheet names the import reads, lowercased and trimmed.
	 *
	 * @return array{sheet: ?string, unread: bool}
	 */
	private static function sheetOf(array $names, array $read): array {
		$found = ['sheet' => ($names[0] ?? null), 'unread' => ($names !== [])];
		foreach ($names as $sheetName) {
			if (in_array(mb_strtolower(trim($sheetName)), $read, true) === true) {
				$found = ['sheet' => $sheetName, 'unread' => false];
			}
		}

		return $found;
	}//end sheetOf()

	/**
	 * Collect the relationships and the sheet elements of one part.
	 *
	 * @param XMLReader $xml The reader, opened on the part.
	 * @param string $name The part's name in the package.
	 * @param array<int, array{owner: string, id: string, target: string, worksheet: bool}> $relationships Added to.
	 * @param array<string, array<string, array<int, string>>> $sheets Owner part => relationship id => sheet names; added to.
	 *
	 * @return void
	 */
	private static function collect(XMLReader $xml, string $name, array &$relationships, array &$sheets): void {
		$owner = self::owner(relsPart: $name);
		$self = mb_strtolower($name);
		while ($xml->read() === true) {
			if ($xml->nodeType === XMLReader::ELEMENT && $xml->localName === 'Relationship') {
				$relationships[] = self::relationship(xml: $xml, owner: $owner);
				continue;
			}

			$sheet = self::sheetElement(xml: $xml);
			if ($sheet !== null) {
				$sheets[$self][$sheet['id']][] = $sheet['name'];
			}
		}
	}//end collect()

	/**
	 * The id and name of the `sheet` element the reader is on, or null for any other node or a sheet without a name.
	 *
	 * @param XMLReader $xml The reader, on any node.
	 *
	 * @return array{id: string, name: string}|null
	 */
	private static function sheetElement(XMLReader $xml): ?array {
		$name = $xml->getAttribute('name');
		if ($xml->nodeType !== XMLReader::ELEMENT || $xml->localName !== 'sheet' || $name === null) {
			return null;
		}

		return ['id' => self::idAttribute(xml: $xml), 'name' => $name];
	}//end sheetElement()

	/**
	 * Read the Relationship element the reader is positioned on.
	 *
	 * @param XMLReader $xml   The reader, on a Relationship element.
	 * @param string    $owner The part that owns the relationships.
	 *
	 * @return array{owner: string, id: string, target: string, worksheet: bool}
	 */
	private static function relationship(XMLReader $xml, string $owner): array {
		return [
			'owner'     => $owner,
			'id'        => (string)$xml->getAttribute('Id'),
			'target'    => (string)$xml->getAttribute('Target'),
			'worksheet' => str_ends_with(mb_strtolower((string)$xml->getAttribute('Type')), '/worksheet'),
		];
	}//end relationship()

	/**
	 * The value of the element's `id` attribute in any namespace (PhpSpreadsheet reads `r:id`).
	 *
	 * @param XMLReader $xml The reader, on the element; it is moved back to it.
	 *
	 * @return string
	 */
	private static function idAttribute(XMLReader $xml): string {
		$id = '';
		if ($xml->moveToFirstAttribute() === true) {
			do {
				if ($xml->localName === 'id') {
					$id = $xml->value;
				}
			} while ($xml->moveToNextAttribute() === true);

			$xml->moveToElement();
		}

		return $id;
	}//end idAttribute()

	/**
	 * The part a relationships part belongs to, lower-cased: `dir/_rels/name.rels` belongs to `dir/name`.
	 *
	 * @param string $relsPart The relationships part's name.
	 *
	 * @return string An empty string for a part that is not named like a relationships part.
	 */
	private static function owner(string $relsPart): string {
		$path = mb_strtolower(str_replace('\\', '/', $relsPart));
		if (preg_match('#^(?:(.*)/)?_rels/([^/]+)\.rels$#', $path, $match) !== 1) {
			return '';
		}

		return ltrim($match[1] . '/' . $match[2], '/');
	}//end owner()

	/**
	 * The last path segments a relationship target may resolve to, lower-cased.
	 *
	 * @param string $target The relationship's `Target`.
	 *
	 * @return array<int, string>
	 */
	private static function keys(string $target): array {
		$keys = [];
		foreach ([$target, rawurldecode($target)] as $candidate) {
			$segment = self::lastSegment(path: $candidate);
			$keys[] = $segment;
			$keys[] = substr($segment, 1);
		}

		return array_values(array_unique($keys));
	}//end keys()

	/**
	 * The last segment of a path, after `/` or `\`, lower-cased.
	 *
	 * @param string $path The path.
	 *
	 * @return string
	 */
	private static function lastSegment(string $path): string {
		$segments = preg_split('#[/\\\\]#', $path);
		return mb_strtolower((string)end($segments));
	}//end lastSegment()
}//end class
