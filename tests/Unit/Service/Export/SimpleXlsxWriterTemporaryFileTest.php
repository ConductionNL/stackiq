<?php

/**
 * Tests for the xlsx writer when its temporary file cannot be made or opened.
 *
 * The call that fails here does not fail on a healthy disk, so the test
 * reaches the branch through the namespaced function shadows
 * (tests/Unit/Support/function-shadows.php).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Export
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Export;

use OCA\Stackiq\Service\Export\SimpleXlsxWriter;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(\OCA\Stackiq\Service\Export\SimpleXlsxWriter::class)]
#[CoversClass(\SimpleXlsxWriter::class)]
class SimpleXlsxWriterTemporaryFileTest extends TestCase {

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * No temporary file: the export is refused with its own message.
	 *
	 * @return void
	 */
	public function testNoTemporaryFileRefusesTheWorkbook(): void {
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): bool => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('No temporary file for the workbook');

		(new SimpleXlsxWriter())->write(sheetName: 'Gebruik', rows: [['a']]);
	}//end testNoTemporaryFileRefusesTheWorkbook()

	/**
	 * A temporary path the zip cannot be opened on: refused, and no workbook bytes come back.
	 *
	 * @return void
	 */
	public function testATemporaryPathThatCannotBeOpenedRefusesTheWorkbook(): void {
		$missing = sys_get_temp_dir() . '/stackiq-no-such-dir-' . bin2hex(random_bytes(4)) . '/book.xlsx';
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): string => $missing);

		try {
			(new SimpleXlsxWriter())->write(sheetName: 'Gebruik', rows: [['a']]);
			self::fail('The workbook was written to a path that cannot be opened');
		} catch (RuntimeException $e) {
			self::assertSame('The workbook could not be opened for writing', $e->getMessage());
		}

		self::assertFileDoesNotExist($missing);
	}//end testATemporaryPathThatCannotBeOpenedRefusesTheWorkbook()
}//end class
