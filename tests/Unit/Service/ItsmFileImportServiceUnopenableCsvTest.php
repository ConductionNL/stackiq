<?php

/**
 * Tests for the ITSM file import when a readable CSV cannot be opened.
 *
 * The call that fails here does not fail on a healthy disk, so the test
 * reaches the branch through the namespaced function shadows
 * (tests/Unit/Support/function-shadows.php).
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

use OCA\Stackiq\Service\CsvRowReader;
use OCA\Stackiq\Service\ItsmFileImportService;
use OCA\Stackiq\Service\Itsm\ItsmFlowGateway;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Stackiq\Service\ItsmFileImportService::class)]
#[CoversClass(\ItsmFileImportService::class)]
#[UsesClass(\CsvRowReader::class)]
final class ItsmFileImportServiceUnopenableCsvTest extends TestCase {

	/**
	 * The uploaded CSV.
	 *
	 * @var string
	 */
	private string $path;

	/**
	 * A readable CSV upload.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->path = (string) tempnam(sys_get_temp_dir(), 'stackiq-itsm-');
		file_put_contents($this->path, "naam,status\nKlantportaal,actief\n");
	}//end setUp()

	/**
	 * Drop the overrides and the upload.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		unlink($this->path);
		parent::tearDown();
	}//end tearDown()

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
	 * The same readable file is read when it opens, and refused when it does not.
	 *
	 * @return void
	 */
	public function testAReadableCsvThatCannotBeOpenedIsRefused(): void {
		self::assertSame([['naam' => 'Klantportaal', 'status' => 'actief']], $this->service()->readRows($this->path, 'export.csv'));

		$path = $this->path;
		FunctionShadow::override(
			'fopen',
			static fn (array $args, callable $real): mixed => ($args[0] === $path) ? false : $real(...$args)
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('cannot open the uploaded file');
		$this->service()->readRows($this->path, 'export.csv');
	}//end testAReadableCsvThatCannotBeOpenedIsRefused()
}//end class
