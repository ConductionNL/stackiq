<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbImportReport;
use OCA\Stackiq\Service\Cmdb\CmdbImportRun;
use PHPUnit\Framework\TestCase;

/**
 * Tests that an import run holds its settings in their declared types.
 *
 * @spec openspec/specs/itsm-exchange/spec.md
 */
class CmdbImportRunTest extends TestCase {
	/**
	 * The settings of a run, with loosely typed values as a request delivers them.
	 *
	 * @param array<string, mixed> $override Values that replace the defaults.
	 *
	 * @return array<string, mixed>
	 */
	private function settings(array $override = []): array {
		return ($override + [
			'municipality' => ['uuid' => 'mun-1', 'name' => 'Utrecht'],
			'archive' => ['uuid' => 'arch-1'],
			'operationId' => 42,
			'missingRecords' => 'keep',
			'updateExisting' => 1,
			'publicationDate' => '2026-12-01',
			'date1904' => 0,
		]);
	}//end settings()

	/**
	 * The settings are kept, with the operation id as text and the two flags as booleans.
	 *
	 * @return void
	 */
	public function testSettingsAreHeldInTheirDeclaredTypes(): void {
		$report = new CmdbImportReport('op-1', 3);
		$run    = new CmdbImportRun($report, $this->settings());
		$this->assertSame($report, $run->report);
		$this->assertSame('42', $run->operationId);
		$this->assertSame('keep', $run->missingRecords);
		$this->assertTrue($run->updateExisting);
		$this->assertFalse($run->date1904);
		$this->assertSame('2026-12-01', $run->publicationDate);
		$this->assertSame(['uuid' => 'arch-1'], $run->archive);
	}//end testSettingsAreHeldInTheirDeclaredTypes()

	/**
	 * The municipality's uuid is answered, and an absent publication date stays null.
	 *
	 * @return void
	 */
	public function testTheMunicipalityUuidIsAnsweredAndAnAbsentDateStaysNull(): void {
		$run = new CmdbImportRun(new CmdbImportReport('op-1', 0), $this->settings(['publicationDate' => null, 'date1904' => true]));
		$this->assertSame('mun-1', $run->municipalityUuid());
		$this->assertNull($run->publicationDate);
		$this->assertTrue($run->date1904);
	}//end testTheMunicipalityUuidIsAnsweredAndAnAbsentDateStaysNull()
}//end class
