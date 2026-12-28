<?php

/**
 * Tests for the XLSX side of ItsmFileImportService that runs without
 * PhpSpreadsheet: the refusal when OpenRegister's PhpSpreadsheet is absent,
 * and how one cell becomes text (plain value, cached formula result, rich
 * text, and values that are not text or a number).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-006-a-file-feeds-the-same-import
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Itsm\ItsmFlowGateway;
use OCA\Stackiq\Service\ItsmFileImportService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the XLSX cell reading and the missing-reader refusal.
 */
#[CoversClass(\OCA\Stackiq\Service\ItsmFileImportService::class)]
final class ItsmFileImportServiceCellsTest extends TestCase {

	/**
	 * The service.
	 *
	 * @return ItsmFileImportService
	 */
	private function service(): ItsmFileImportService {
		return new ItsmFileImportService(
			gateway: $this->getMockBuilder(ItsmFlowGateway::class)->disableOriginalConstructor()->getMock(),
			appConfig: $this->createMock(IAppConfig::class),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end service()

	/**
	 * A fake PhpSpreadsheet cell.
	 *
	 * @param mixed  $value  The stored value.
	 * @param string $type   The data type ('f' for a formula).
	 * @param mixed  $cached The value Excel cached for a formula.
	 *
	 * @return object
	 */
	private static function cell(mixed $value, string $type='s', mixed $cached=null): object {
		return new class($value, $type, $cached) {
			/**
			 * Build the cell.
			 *
			 * @param mixed  $value  The stored value.
			 * @param string $type   The data type.
			 * @param mixed  $cached The cached formula value.
			 */
			public function __construct(private mixed $value, private string $type, private mixed $cached) {
			}

			/**
			 * @return mixed
			 */
			public function getValue(): mixed {
				return $this->value;
			}

			/**
			 * @return string
			 */
			public function getDataType(): string {
				return $this->type;
			}

			/**
			 * @return mixed
			 */
			public function getOldCalculatedValue(): mixed {
				return $this->cached;
			}
		};
	}//end cell()

	/**
	 * The text of a cell.
	 *
	 * @param object $cell The cell.
	 *
	 * @return string
	 */
	private static function text(object $cell): string {
		$method = new \ReflectionMethod(ItsmFileImportService::class, 'cellText');
		$method->setAccessible(true);
		return $method->invoke(null, $cell);
	}//end text()

	/**
	 * Without PhpSpreadsheet an XLSX file is refused with the advice to save it as CSV.
	 *
	 * @return void
	 */
	public function testAnXlsxWithoutPhpSpreadsheetIsRefused(): void {
		if (class_exists(ItsmFileImportService::XLSX_READER) === true) {
			$this->markTestSkipped('PhpSpreadsheet is installed, so XLSX files are read.');
		}

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('reading .xlsx needs PhpSpreadsheet');

		$this->service()->readRows(path: '/nonexistent/landscape.xlsx', name: 'Landscape.XLSX');
	}//end testAnXlsxWithoutPhpSpreadsheetIsRefused()

	/**
	 * Plain values become text and a formula gives the value Excel cached.
	 *
	 * @return void
	 */
	public function testValuesAndCachedFormulaResultsBecomeText(): void {
		$this->assertSame('A-1', self::text(self::cell('A-1')));
		$this->assertSame('42', self::text(self::cell(42, 'n')));
		$this->assertSame('1', self::text(self::cell(true, 'b')));
		$this->assertSame('Cached name', self::text(self::cell('=CONCAT("x")', 'f', 'Cached name')));
	}//end testValuesAndCachedFormulaResultsBecomeText()

	/**
	 * Rich text gives its plain text; empty cells, dates as objects and arrays give an empty string.
	 *
	 * @return void
	 */
	public function testRichTextIsPlainAndOtherValuesAreEmpty(): void {
		$richText = new class {
			/**
			 * @return string
			 */
			public function getPlainText(): string {
				return 'Bold name';
			}
		};

		$this->assertSame('Bold name', self::text(self::cell($richText)));
		$this->assertSame('', self::text(self::cell(null)));
		$this->assertSame('', self::text(self::cell(new \DateTimeImmutable('2026-01-01'))));
		$this->assertSame('', self::text(self::cell('=A1', 'f', ['#REF!'])));
	}//end testRichTextIsPlainAndOtherValuesAreEmpty()
}//end class
