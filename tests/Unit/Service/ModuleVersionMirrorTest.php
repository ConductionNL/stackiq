<?php

/**
 * Unit tests for ModuleVersionMirror.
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

use OCA\Stackiq\Service\ModuleVersionMirror;
use PHPUnit\Framework\TestCase;

/**
 * A version mirrors its module's publication date and supplier; only a past publication date makes it public.
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 */
final class ModuleVersionMirrorTest extends TestCase {

	/**
	 * The mirror under test.
	 *
	 * @var ModuleVersionMirror
	 */
	private ModuleVersionMirror $mirror;

	/**
	 * Set up the mirror.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->mirror = new ModuleVersionMirror();
	}//end setUp()

	/**
	 * Only a non-empty string is text.
	 *
	 * @return void
	 */
	public function testText(): void {
		$this->assertSame('abc', $this->mirror->text(value: 'abc'));
		$this->assertNull($this->mirror->text(value: ''));
		$this->assertNull($this->mirror->text(value: null));
		$this->assertNull($this->mirror->text(value: 5));
		$this->assertNull($this->mirror->text(value: ['abc']));
	}//end testText()

	/**
	 * A past or present publication date is public; a future, missing, empty or unreadable one is not.
	 *
	 * @return void
	 */
	public function testIsPublicNow(): void {
		$this->assertTrue($this->mirror->isPublicNow(mirror: ['modulePublicationDate' => '2020-01-01']));
		$this->assertTrue($this->mirror->isPublicNow(mirror: ['modulePublicationDate' => date('c')]));
		$this->assertFalse($this->mirror->isPublicNow(mirror: ['modulePublicationDate' => date('c', time() + 86400)]));
		$this->assertFalse($this->mirror->isPublicNow(mirror: []));
		$this->assertFalse($this->mirror->isPublicNow(mirror: ['modulePublicationDate' => '']));
		$this->assertFalse($this->mirror->isPublicNow(mirror: ['modulePublicationDate' => 20200101]));
		$this->assertFalse($this->mirror->isPublicNow(mirror: ['modulePublicationDate' => 'not a date']));
		$this->assertFalse(
			$this->mirror->isPublicNow(mirror: ['modulePublicationDate' => null, 'moduleRegisteredBy' => 'org-1'])
		);
	}//end testIsPublicNow()

	/**
	 * A reference is a string, or an object's id, else its uuid.
	 *
	 * @return void
	 */
	public function testReferenceOf(): void {
		$this->assertSame('u-1', $this->mirror->referenceOf(value: 'u-1'));
		$this->assertSame('id-1', $this->mirror->referenceOf(value: ['id' => 'id-1', 'uuid' => 'uuid-1']));
		$this->assertSame('uuid-1', $this->mirror->referenceOf(value: ['uuid' => 'uuid-1']));
		$this->assertNull($this->mirror->referenceOf(value: []));
		$this->assertNull($this->mirror->referenceOf(value: ''));
		$this->assertNull($this->mirror->referenceOf(value: 12));
	}//end testReferenceOf()

	/**
	 * The mirror copies the module's publication date and supplier, null when absent.
	 *
	 * @return void
	 */
	public function testMirrorOf(): void {
		$this->assertSame(
			['modulePublicationDate' => '2026-01-01', 'moduleRegisteredBy' => 'org-1'],
			$this->mirror->mirrorOf(module: ['publicationDate' => '2026-01-01', 'registeredBy' => 'org-1', 'name' => 'x'])
		);
		$this->assertSame(
			['modulePublicationDate' => null, 'moduleRegisteredBy' => null],
			$this->mirror->mirrorOf(module: ['publicationDate' => '', 'registeredBy' => ['id' => 'org-1']])
		);
	}//end testMirrorOf()
}//end class
