<?php

/**
 * Unit tests for ContactVCardWriter.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ContactVCardWriter;
use PHPUnit\Framework\TestCase;

/**
 * The vCard writer escapes, folds and serialises a contact card.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
final class ContactVCardWriterTest extends TestCase {

	/**
	 * The writer under test.
	 *
	 * @var ContactVCardWriter
	 */
	private ContactVCardWriter $writer;

	/**
	 * Set up the writer.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->writer = new ContactVCardWriter();
	}//end setUp()

	/**
	 * Backslash, comma, semicolon and every newline are escaped.
	 *
	 * @return void
	 */
	public function testEscapeVCardText(): void {
		$this->assertSame(
			'a\\\\b\\,c\\;d\\ne\\nf\\ng',
			$this->writer->escapeVCardText(text: "a\\b,c;d\r\ne\nf\rg")
		);
	}//end testEscapeVCardText()

	/**
	 * UID, VERSION, empty and non-scalar values are not written.
	 *
	 * @return void
	 */
	public function testIsWrittenVCardProperty(): void {
		$this->assertTrue($this->writer->isWrittenVCardProperty(name: 'FN', value: 'Jan'));
		$this->assertTrue($this->writer->isWrittenVCardProperty(name: 'X-COUNT', value: 0));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'UID', value: 'x'));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'VERSION', value: '4.0'));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'FN', value: ''));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'FN', value: ['Jan']));
		$this->assertFalse($this->writer->isWrittenVCardProperty(name: 'FN', value: null));
	}//end testIsWrittenVCardProperty()

	/**
	 * A line is upper-cased by name and escaped; N keeps its structural semicolons.
	 *
	 * @return void
	 */
	public function testVCardLine(): void {
		$this->assertSame('ORG:Gemeente A\\, B', $this->writer->vCardLine(name: 'org', value: 'Gemeente A, B'));
		$this->assertSame('N:Jansen\\, sr;Jan;;;', $this->writer->vCardLine(name: 'N', value: 'Jansen, sr;Jan;;;'));
		$this->assertSame('TITLE:a\\;b', $this->writer->vCardLine(name: 'TITLE', value: 'a;b'));
		$this->assertNull($this->writer->vCardLine(name: 'UID', value: 'x'));
	}//end testVCardLine()

	/**
	 * Lines over 75 octets fold with CRLF and a leading space, without splitting a UTF-8 character.
	 *
	 * @return void
	 */
	public function testFoldVCardLine(): void {
		$short = str_repeat('a', 75);
		$this->assertSame($short, $this->writer->foldVCardLine(line: $short));
		$this->assertSame($short . "\r\n a", $this->writer->foldVCardLine(line: $short . 'a'));

		$long = str_repeat('a', 74) . 'é' . str_repeat('b', 80);
		$folded = $this->writer->foldVCardLine(line: $long);
		$parts = explode("\r\n", $folded);

		$this->assertCount(3, $parts);
		$this->assertSame(str_repeat('a', 74), $parts[0]);
		$this->assertStringStartsWith(' é', $parts[1]);
		foreach ($parts as $part) {
			$this->assertLessThanOrEqual(75, strlen($part));
			$this->assertTrue(mb_check_encoding($part, 'UTF-8'));
		}

		$this->assertSame($long, str_replace("\r\n ", '', $folded));
	}//end testFoldVCardLine()

	/**
	 * A new UID is a random version-4 UUID.
	 *
	 * @return void
	 */
	public function testNewUidIsAVersion4Uuid(): void {
		$uid = $this->writer->newUid();

		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', $uid);
		$this->assertNotSame($uid, $this->writer->newUid());
	}//end testNewUidIsAVersion4Uuid()

	/**
	 * A card has BEGIN, VERSION 3.0, the escaped UID, the written properties and END, CRLF-terminated.
	 *
	 * @return void
	 */
	public function testSerialise(): void {
		$card = $this->writer->serialise(
			uid: 'uid;1',
			properties: ['FN' => 'Jan', 'UID' => 'other', 'EMAIL' => '', 'TEL' => '0612345678', 'VERSION' => '4.0']
		);

		$this->assertSame(
			"BEGIN:VCARD\r\nVERSION:3.0\r\nUID:uid\\;1\r\nFN:Jan\r\nTEL:0612345678\r\nEND:VCARD\r\n",
			$card
		);
	}//end testSerialise()
}//end class
