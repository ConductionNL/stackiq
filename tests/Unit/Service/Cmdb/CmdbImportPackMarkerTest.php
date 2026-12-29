<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbImportPackMarker;
use PHPUnit\Framework\TestCase;

/**
 * Tests that a stored import pack knows whether an admin edited it and whether a newer one ships.
 *
 * @spec openspec/specs/itsm-exchange/spec.md
 */
class CmdbImportPackMarkerTest extends TestCase {
	/**
	 * A shipped pack.
	 *
	 * @param string $version The shipped version.
	 * @param string $label   A value that differs between shipped packs.
	 *
	 * @return array<string, mixed>
	 */
	private function shipped(string $version = '1.0.0', string $label = 'Standard'): array {
		return ['version' => $version, 'label' => $label, 'columns' => [['key' => 'name', 'kind' => 'text'], ['key' => 'host', 'kind' => 'text']]];
	}//end shipped()

	/**
	 * The hash does not depend on the order of keys in an object, but does depend on the order of a list.
	 *
	 * @return void
	 */
	public function testTheHashIgnoresObjectKeyOrderButNotListOrder(): void {
		$marker = new CmdbImportPackMarker();
		$this->assertSame($marker->hash(['a' => 1, 'b' => ['x' => 1, 'y' => 2]]), $marker->hash(['b' => ['y' => 2, 'x' => 1], 'a' => 1]));
		$this->assertNotSame($marker->hash(['l' => [1, 2]]), $marker->hash(['l' => [2, 1]]));
	}//end testTheHashIgnoresObjectKeyOrderButNotListOrder()

	/**
	 * Seeding records the shipped version and the hash of the pack without the marker.
	 *
	 * @return void
	 */
	public function testSeedingRecordsTheVersionAndHash(): void {
		$marker = new CmdbImportPackMarker();
		$seeded = $marker->seed($this->shipped());
		$this->assertSame('1.0.0', $seeded[CmdbImportPackMarker::KEY]['shippedVersion']);
		$this->assertSame($marker->hash($marker->strip($seeded)), $seeded[CmdbImportPackMarker::KEY]['shippedHash']);
		$this->assertSame($marker->strip($seeded), $marker->strip($this->shipped()));
	}//end testSeedingRecordsTheVersionAndHash()

	/**
	 * A seeded pack that was not touched is not edited; a changed one is; one without a marker is unknown.
	 *
	 * @return void
	 */
	public function testEditedTellsTouchedFromUntouchedAndUnknown(): void {
		$marker = new CmdbImportPackMarker();
		$seeded = $marker->seed($this->shipped());
		$this->assertFalse($marker->isEdited($seeded));

		$edited          = $seeded;
		$edited['label'] = 'Our own label';
		$this->assertTrue($marker->isEdited($edited));

		$this->assertNull($marker->isEdited($this->shipped()));
		$this->assertNull($marker->isEdited([CmdbImportPackMarker::KEY => ['shippedHash' => '']]));
	}//end testEditedTellsTouchedFromUntouchedAndUnknown()

	/**
	 * An untouched pack is outdated when a different pack ships, and not when the same one does.
	 *
	 * @return void
	 */
	public function testAnUntouchedPackIsOutdatedOnlyWhenAnotherShips(): void {
		$marker = new CmdbImportPackMarker();
		$seeded = $marker->seed($this->shipped());
		$this->assertFalse($marker->isOutdated($seeded, $this->shipped()));
		$this->assertTrue($marker->isOutdated($seeded, $this->shipped('1.1.0', 'Standard 2')));
		$this->assertFalse($marker->isNewerShipped($seeded, $this->shipped('1.1.0', 'Standard 2')));
	}//end testAnUntouchedPackIsOutdatedOnlyWhenAnotherShips()

	/**
	 * An edited pack is never outdated (it is not overwritten); it reports a newer shipped pack instead.
	 *
	 * @return void
	 */
	public function testAnEditedPackReportsANewerShippedPackAndIsNotOutdated(): void {
		$marker          = new CmdbImportPackMarker();
		$edited          = $marker->seed($this->shipped());
		$edited['label'] = 'Our own label';
		$newer           = $this->shipped('1.1.0', 'Standard 2');
		$this->assertFalse($marker->isOutdated($edited, $newer));
		$this->assertTrue($marker->isNewerShipped($edited, $newer));
		$this->assertFalse($marker->isNewerShipped($edited, $this->shipped()));
	}//end testAnEditedPackReportsANewerShippedPackAndIsNotOutdated()

	/**
	 * Stripping removes only the marker.
	 *
	 * @return void
	 */
	public function testStripRemovesOnlyTheMarker(): void {
		$marker = new CmdbImportPackMarker();
		$this->assertSame(['label' => 'x'], $marker->strip(['label' => 'x', CmdbImportPackMarker::KEY => ['shippedHash' => 'h']]));
	}//end testStripRemovesOnlyTheMarker()
}//end class
