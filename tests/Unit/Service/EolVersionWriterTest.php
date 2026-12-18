<?php

/**
 * Unit tests for EolVersionWriter.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\EolVersionWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A stamped version is saved by uuid; a missing uuid or a failed save is skipped with a warning.
 */
#[CoversClass(EolVersionWriter::class)]
final class EolVersionWriterTest extends TestCase {

	/**
	 * A version with an uuid is saved and reported as saved.
	 *
	 * @return void
	 */
	public function testSavesAVersionWithAnUuid(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('saveObject');

		$saved = (new EolVersionWriter(logger: $this->createMock(LoggerInterface::class)))->save(
			objectService: $objectService,
			moduleRegisterId: 1,
			versionSchemaId: 2,
			stampedVersion: ['id' => 'v-1']
		);

		$this->assertTrue($saved);
	}//end testSavesAVersionWithAnUuid()

	/**
	 * A version without an uuid is skipped and a warning is logged.
	 *
	 * @return void
	 */
	public function testSkipsAVersionWithoutAnUuid(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('saveObject');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$saved = (new EolVersionWriter(logger: $logger))->save(
			objectService: $objectService,
			moduleRegisterId: 1,
			versionSchemaId: 2,
			stampedVersion: []
		);

		$this->assertFalse($saved);
	}//end testSkipsAVersionWithoutAnUuid()

	/**
	 * A failing save is logged and reported as not saved.
	 *
	 * @return void
	 */
	public function testReportsAFailedSave(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('saveObject')->willThrowException(new RuntimeException('boom'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$saved = (new EolVersionWriter(logger: $logger))->save(
			objectService: $objectService,
			moduleRegisterId: 1,
			versionSchemaId: 2,
			stampedVersion: ['id' => 'v-1']
		);

		$this->assertFalse($saved);
	}//end testReportsAFailedSave()
}//end class
