<?php

/**
 * Tests for the CMDB workbook reader's temporary-copy failure branches.
 *
 * tempnam(), rename() and a ZipArchive close() do not fail on a healthy temp
 * directory, so these tests reach those branches through the namespaced
 * function shadows (tests/Unit/Support/function-shadows.php).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbCellReader;
use OCA\Stackiq\Service\Cmdb\CmdbWorkbookArchive;
use OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use ZipArchive;

/**
 * @covers \OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader
 */
#[CoversClass(CmdbWorkbookReader::class)]
#[UsesClass(CmdbImportException::class)]
#[UsesClass(CmdbWorkbookArchive::class)]
#[UsesClass(CmdbCellReader::class)]
class CmdbWorkbookReaderCopyFailureTest extends TestCase {

	/**
	 * The scratch directory of this test.
	 *
	 * @var string
	 */
	private string $dir;

	/**
	 * A scratch directory with a small xlsx-shaped package in it.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->dir = sys_get_temp_dir() . '/stackiq-copy-failure-' . bin2hex(random_bytes(4));
		mkdir($this->dir);
		$zip = new ZipArchive();
		$zip->open($this->dir . '/book.xlsx', ZipArchive::CREATE);
		$zip->addFromString('xl/worksheets/sheet1.xml', '<worksheet/>');
		$zip->addFromString('xl/workbook.xml', '<workbook/>');
		$zip->close();
	}//end setUp()

	/**
	 * Drop the overrides and the scratch directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		chmod($this->dir, 0755);
		foreach ((glob($this->dir . '/*') ?: []) as $file) {
			unlink($file);
		}

		rmdir($this->dir);
		parent::tearDown();
	}//end tearDown()

	/**
	 * Run one of the archive's private helpers.
	 *
	 * @param string $method The helper.
	 * @param array<string, mixed> $args Its named arguments.
	 *
	 * @return mixed
	 */
	private static function helper(string $method, array $args): mixed {
		return (new ReflectionMethod(CmdbWorkbookArchive::class, $method))->invoke(new CmdbWorkbookArchive(), ...$args);
	}//end helper()

	/**
	 * The CmdbImportException a helper call throws.
	 *
	 * @param string $method The helper.
	 * @param array<string, mixed> $args Its named arguments.
	 *
	 * @return CmdbImportException
	 */
	private static function refusal(string $method, array $args): CmdbImportException {
		try {
			self::helper(method: $method, args: $args);
		} catch (CmdbImportException $e) {
			return $e;
		}

		self::fail($method . ' did not refuse');
	}//end refusal()

	/**
	 * No temporary name: the copy is refused as NOT_XLSX before anything is written.
	 *
	 * @return void
	 */
	public function testNoTemporaryNameRefusesTheCopy(): void {
		FunctionShadow::override('tempnam', static fn (array $args, callable $real): bool => false);
		$renamed = false;
		FunctionShadow::override('rename', static function (array $args, callable $real) use (&$renamed): bool {
			$renamed = true;
			return $real(...$args);
		});

		$e = self::refusal(method: 'temporaryCopy', args: ['path' => $this->dir . '/book.xlsx']);

		self::assertSame(CmdbImportException::NOT_XLSX, $e->getErrorCode());
		self::assertSame('The workbook cannot be copied for reading', $e->getMessage());
		self::assertFalse($renamed, 'Nothing is renamed without a temporary name');
	}//end testNoTemporaryNameRefusesTheCopy()

	/**
	 * The temporary file cannot get its .xlsx name: it is removed and the copy refused.
	 *
	 * @return void
	 */
	public function testAFailedRenameRemovesTheTemporaryFile(): void {
		$base = $this->dir . '/base';
		FunctionShadow::override('tempnam', static function (array $args, callable $real) use ($base): string {
			touch($base);
			return $base;
		});
		FunctionShadow::override('rename', static fn (array $args, callable $real): bool => false);

		$e = self::refusal(method: 'temporaryCopy', args: ['path' => $this->dir . '/book.xlsx']);

		self::assertSame(CmdbImportException::NOT_XLSX, $e->getErrorCode());
		self::assertSame('The workbook cannot be copied for reading', $e->getMessage());
		self::assertFileDoesNotExist($base);
	}//end testAFailedRenameRemovesTheTemporaryFile()

	/**
	 * The shutdown function removes a copy the request left behind, and only that copy.
	 *
	 * @return void
	 */
	public function testTheShutdownFunctionRemovesALeftoverCopy(): void {
		$base = $this->dir . '/left';
		FunctionShadow::override('tempnam', static function (array $args, callable $real) use ($base): string {
			touch($base);
			return $base;
		});
		$shutdown = [];
		FunctionShadow::override(
			'register_shutdown_function',
			static function (array $args, callable $real) use (&$shutdown): void {
				$shutdown[] = $args[0];
			}
		);

		$copy = self::helper(method: 'temporaryCopy', args: ['path' => $this->dir . '/book.xlsx']);

		self::assertSame($base . '.xlsx', $copy);
		self::assertFileEquals($this->dir . '/book.xlsx', $copy);
		self::assertCount(1, $shutdown);
		($shutdown[0])();
		self::assertFileDoesNotExist($copy);
		self::assertFileExists($this->dir . '/book.xlsx');
	}//end testTheShutdownFunctionRemovesALeftoverCopy()

	/**
	 * The blanked copy cannot be written back: it is removed and refused as NOT_XLSX.
	 *
	 * The copy's directory turns read-only after the copy is made, so libzip
	 * cannot write its temporary file when the package closes.
	 *
	 * @return void
	 */
	public function testABlankedCopyThatCannotBeWrittenIsRemovedAndRefused(): void {
		if (function_exists('posix_geteuid') === true && posix_geteuid() === 0) {
			self::markTestSkipped('root writes into a read-only directory');
		}

		$base = $this->dir . '/blank';
		$dir = $this->dir;
		FunctionShadow::override('tempnam', static function (array $args, callable $real) use ($base): string {
			touch($base);
			return $base;
		});
		FunctionShadow::override(
			'register_shutdown_function',
			static fn (array $args, callable $real): null => null
		);
		FunctionShadow::override('copy', static function (array $args, callable $real) use ($dir): bool {
			$copied = $real(...$args);
			chmod($dir, 0555);
			return $copied;
		});

		set_error_handler(static fn (): bool => true);
		try {
			$e = self::refusal(
				method: 'blankedCopy',
				args: ['path' => $this->dir . '/book.xlsx', 'parts' => ['xl/worksheets/sheet1.xml']]
			);
		} finally {
			restore_error_handler();
		}

		self::assertSame(CmdbImportException::NOT_XLSX, $e->getErrorCode());
		self::assertSame('The workbook cannot be copied for reading', $e->getMessage());
	}//end testABlankedCopyThatCannotBeWrittenIsRemovedAndRefused()
}//end class
