<?php

/**
 * Tests for the vCard 3.0 text the contact sync writes into the address book.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ContactVCardWriter;
use PHPUnit\Framework\TestCase;

/**
 * ContactVCardWriter.
 */
class ContactVCardWriterTest extends TestCase {

	/**
	 * The writer under test.
	 *
	 * @var ContactVCardWriter
	 */
	private ContactVCardWriter $writer;

	/**
	 * Build the writer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->writer = new ContactVCardWriter();
	}//end setUp()

	/**
	 * A card has the fixed header, the escaped UID, one line per written property, and CRLF endings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testSerialiseWritesAVCard30(): void {
		$card = $this->writer->serialise(
			uid: 'a;b',
			properties: [
				'FN' => 'Gemeente Utrecht, afdeling ICT',
				'N' => 'Jansen;Piet;;;',
				'org' => 'Utrecht',
				'UID' => 'ignored',
				'VERSION' => '4.0',
				'EMAIL' => '',
				'TEL' => ['not', 'scalar'],
				'NOTE' => "line one\nline two",
			]
		);

		$this->assertSame(
			"BEGIN:VCARD\r\nVERSION:3.0\r\nUID:a\\;b\r\nFN:Gemeente Utrecht\\, afdeling ICT\r\nN:Jansen;Piet;;;\r\n"
			."ORG:Utrecht\r\nNOTE:line one\\nline two\r\nEND:VCARD\r\n",
			$card
		);
	}//end testSerialiseWritesAVCard30()

	/**
	 * Text escaping covers backslash, comma, semicolon and every newline style.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testEscapeVCardText(): void {
		$this->assertSame('a\\\\b\\,c\\;d\\ne\\nf\\ng', $this->writer->escapeVCardText(text: "a\\b,c;d\r\ne\nf\rg"));
	}//end testEscapeVCardText()

	/**
	 * Only non-empty scalars other than UID and VERSION are written.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testWhichPropertiesAreWritten(): void {
		$this->assertTrue($this->writer->isWrittenVCardProperty(name: 'FN', value: 'x'));
		$this->assertTrue($this->writer->isWrittenVCardProperty(name: 'X-COUNT', value: 0));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'FN', value: ''));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'FN', value: null));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'FN', value: ['x']));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'UID', value: 'x'));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'VERSION', value: '3.0'));
		$this->assertNull($this->writer->vCardLine(name: 'UID', value: 'x'));
		$this->assertSame('X-ID:5', $this->writer->vCardLine(name: 'x-id', value: 5));
	}//end testWhichPropertiesAreWritten()

	/**
	 * A line over 75 octets folds with CRLF and a leading space, never inside a UTF-8 character.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testLongLinesFoldAt75OctetsOnCharacterBoundaries(): void {
		$short = str_repeat('a', 75);
		$this->assertSame($short, $this->writer->foldVCardLine(line: $short));

		$folded = $this->writer->foldVCardLine(line: str_repeat('a', 74).'é'.str_repeat('b', 80));
		$parts = explode("\r\n", $folded);
		$this->assertSame(str_repeat('a', 74), $parts[0], 'the two-byte é does not fit in octet 75, so it moves to the next line');
		foreach ($parts as $index => $part) {
			$this->assertLessThanOrEqual(75, strlen($part));
			$this->assertTrue(mb_check_encoding($part, 'UTF-8'));
			if ($index > 0) {
				$this->assertSame(' ', $part[0]);
			}
		}

		$this->assertSame(
			str_repeat('a', 74).'é'.str_repeat('b', 80),
			implode('', array_map(static fn (string $p, int $i): string => $i === 0 ? $p : substr($p, 1), $parts, array_keys($parts))),
			'unfolding gives the original line back'
		);
	}//end testLongLinesFoldAt75OctetsOnCharacterBoundaries()

	/**
	 * A new UID is a random version-4 UUID.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testNewUidIsAVersion4Uuid(): void {
		$uid = $this->writer->newUid();

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uid);
		$this->assertNotSame($uid, $this->writer->newUid());
	}//end testNewUidIsAVersion4Uuid()
}//end class
