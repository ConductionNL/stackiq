<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\CsvRowReader;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests that a CSV file is read into rows of cells with the delimiter its header uses.
 *
 * @spec openspec/specs/itsm-exchange/spec.md#requirement-req-itx-006-a-file-feeds-the-same-import
 */
class CsvRowReaderTest extends TestCase {
	/**
	 * Files this test wrote.
	 *
	 * @var array<int, string>
	 */
	private array $files = [];

	/**
	 * Remove the files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->files as $file) {
			@unlink($file);
		}
	}//end tearDown()

	/**
	 * Write a file with the given content and read it.
	 *
	 * @param string $content The file content.
	 *
	 * @return array<int, array<int, string>> The rows.
	 */
	private function read(string $content): array {
		$path = tempnam(sys_get_temp_dir(), 'csv');
		file_put_contents($path, $content);
		$this->files[] = $path;
		return iterator_to_array((new CsvRowReader())->rows($path), false);
	}//end read()

	/**
	 * A comma header gives comma-separated cells, row by row.
	 *
	 * @return void
	 */
	public function testACommaFileIsReadRowByRow(): void {
		$this->assertSame([['name', 'host'], ['alpha', 'a.example'], ['beta', 'b.example']], $this->read("name,host\nalpha,a.example\nbeta,b.example\n"));
	}//end testACommaFileIsReadRowByRow()

	/**
	 * A header with more semicolons than commas switches the whole file to semicolons.
	 *
	 * @return void
	 */
	public function testASemicolonHeaderSwitchesTheDelimiter(): void {
		$this->assertSame([['name', 'host'], ['alpha, one', 'a.example']], $this->read("name;host\n\"alpha, one\";a.example\n"));
	}//end testASemicolonHeaderSwitchesTheDelimiter()

	/**
	 * Equal counts keep the comma.
	 *
	 * @return void
	 */
	public function testAnEqualCountKeepsTheComma(): void {
		$this->assertSame([['a;b', 'c']], $this->read("a;b,c\n"));
	}//end testAnEqualCountKeepsTheComma()

	/**
	 * A byte order mark before the first cell is dropped, and only there.
	 *
	 * @return void
	 */
	public function testTheByteOrderMarkIsRemovedFromTheFirstCellOnly(): void {
		$rows = $this->read("\xEF\xBB\xBFname,host\n\xEF\xBB\xBFx,y\n");
		$this->assertSame('name', $rows[0][0]);
		$this->assertSame("\xEF\xBB\xBFx", $rows[1][0]);
	}//end testTheByteOrderMarkIsRemovedFromTheFirstCellOnly()

	/**
	 * Quoted cells keep their commas and doubled quotes become one quote.
	 *
	 * @return void
	 */
	public function testQuotedCellsKeepTheirDelimiter(): void {
		$this->assertSame([['h1', 'h2'], ['say "hi", please', 'x']], $this->read("h1,h2\n\"say \"\"hi\"\", please\",x\n"));
	}//end testQuotedCellsKeepTheirDelimiter()

	/**
	 * An empty file has no rows.
	 *
	 * @return void
	 */
	public function testAnEmptyFileHasNoRows(): void {
		$this->assertSame([], $this->read(''));
	}//end testAnEmptyFileHasNoRows()

	/**
	 * A file that is not there is refused with an exception instead of a warning.
	 *
	 * @return void
	 */
	public function testAMissingFileIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('cannot open the uploaded file');
		iterator_to_array((new CsvRowReader())->rows(sys_get_temp_dir() . '/no-such-file-' . uniqid()));
	}//end testAMissingFileIsRefused()
}//end class
