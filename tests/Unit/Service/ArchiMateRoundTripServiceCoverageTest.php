<?php

/**
 * Coverage tests for the round-trip check failure paths.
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

use InvalidArgumentException;
use OCA\Stackiq\Service\ArchiMateExportService;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ArchiMateRoundTripService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The round-trip check refuses a cancelled conversion and an unreadable file.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateRoundTripService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMateModelComparator::class)]
class ArchiMateRoundTripServiceCoverageTest extends TestCase {

	/**
	 * A cancelled conversion stops the check before anything is generated.
	 *
	 * @return void
	 */
	public function testCancelledConversionThrows(): void {
		$import = $this->createMock(ArchiMateImportService::class);
		$import->expects($this->once())->method('convertFileToObjects')->with('/no/file.xml')->willReturn(null);
		$export = $this->createMock(ArchiMateExportService::class);
		$export->expects($this->never())->method('generateXmlFromObjects');

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The conversion of the file was cancelled.');

		(new ArchiMateRoundTripService(importService: $import, exportService: $export))->checkBeforeImport(filePath: '/no/file.xml');
	}//end testCancelledConversionThrows()

	/**
	 * A file that is not there cannot be compared.
	 *
	 * @return void
	 */
	public function testUnreadableFileThrows(): void {
		$import = $this->createMock(ArchiMateImportService::class);
		$import->method('convertFileToObjects')->willReturn(['objects' => [], 'modelIdentifier' => 'id-m']);
		$export = $this->createMock(ArchiMateExportService::class);
		$export->expects($this->once())->method('generateXmlFromObjects')->with([])->willReturn('<model/>');

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('The exchange file cannot be read.');

		(new ArchiMateRoundTripService(importService: $import, exportService: $export))->checkBeforeImport(filePath: sys_get_temp_dir() . '/stackiq-missing-' . uniqid() . '.xml');
	}//end testUnreadableFileThrows()
}//end class
