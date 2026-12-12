<?php

/**
 * Tests for edges of ArchiMateImportService the golden imports do not reach:
 * an import of a file that does not exist, connection label fonts without a
 * size or with a colour, and connection types that are namespaced, plain or
 * only a relationship reference.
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

use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the import's missing-file answer and the connection helpers.
 *
 * @covers \OCA\Stackiq\Service\ArchiMateImportService
 * @uses   \OCA\Stackiq\Service\ArchiMate\AmefConfigReader
 * @uses   \OCA\Stackiq\Service\ArchiMate\AmefRegisterId
 */
final class ArchiMateImportServiceEdgesTest extends TestCase {

	/**
	 * Every error log call as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $errors = [];

	/**
	 * The service.
	 *
	 * @return ArchiMateImportService
	 */
	private function service(): ArchiMateImportService {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->errors[] = [(string) $message, $context];
			}
		);

		return new ArchiMateImportService(
			config: $this->createMock(IAppConfig::class),
			userSession: $this->createMock(IUserSession::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $logger,
			settingsService: $this->createMock(ObjectTypeLocatorInterface::class),
			organisationService: $this->createMock(OrganisationService::class),
			dbConnection: $this->createMock(IDBConnection::class),
			progressTracker: $this->createMock(ProgressTracker::class)
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param string $method The method.
	 * @param array  $args   Named arguments.
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(ArchiMateImportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($this->service(), $args);
	}//end call()

	/**
	 * Importing a file that does not exist answers a failure naming the file and logs it.
	 *
	 * @return void
	 */
	public function testImportingAMissingFileAnswersAFailure(): void {
		$path = sys_get_temp_dir() . '/stackiq-no-such-model-' . uniqid() . '.xml';

		$result = $this->service()->importArchiMateFileFromPath(options: ['filePath' => $path]);

		$this->assertSame(
			[
				'success' => false,
				'message' => 'Import failed: File not found: ' . $path,
				'error' => 'File not found: ' . $path,
				'step_failed' => 'unknown',
			],
			$result
		);
		$this->assertSame('ArchiMate XML import failed', $this->errors[0][0]);
		$this->assertSame($path, $this->errors[0][1]['file_path']);
	}//end testImportingAMissingFileAnswersAFailure()

	/**
	 * Parsing a file that does not exist refuses.
	 *
	 * @return void
	 */
	public function testParsingAMissingFileRefuses(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('File not found: /nonexistent/model.xml');

		$this->call('parseArchiMateXml', ['filePath' => '/nonexistent/model.xml']);
	}//end testParsingAMissingFileRefuses()

	/**
	 * A label font without a size keeps 11; a font colour becomes rgba with alpha 1 by default.
	 *
	 * @return void
	 */
	public function testLabelFontsDefaultTheSizeAndReadTheColour(): void {
		$markup = $this->call(
			'extractLabelMarkup',
			['style' => ['font' => ['_attributes' => ['name' => 'Calibri'], 'color' => ['_attributes' => ['r' => '10', 'g' => '20', 'b' => '30']]]]]
		);

		$this->assertSame('Calibri', $markup['style']['fontFamily']);
		$this->assertSame(11, $markup['style']['fontSize']);
		$this->assertSame('rgba(10, 20, 30, 1)', $markup['style']['fontColor']);
	}//end testLabelFontsDefaultTheSizeAndReadTheColour()

	/**
	 * A namespaced or plain non-relationship type is lowercased; a bare relationship reference is a relationship.
	 *
	 * @return void
	 */
	public function testConnectionTypesFromTheirAttributes(): void {
		$this->assertSame('line', $this->call('extractConnectionType', ['connection' => ['_attributes' => ['xsi:type' => 'archimate:Line']]]));
		$this->assertSame('connection', $this->call('extractConnectionType', ['connection' => ['_attributes' => ['xsi:type' => 'Connection']]]));
		$this->assertSame('serving', $this->call('extractConnectionType', ['connection' => ['_attributes' => ['xsi:type' => 'archimate:ServingRelationship']]]));
		$this->assertSame('relationship', $this->call('extractConnectionType', ['connection' => ['_attributes' => ['relationshipRef' => 'r-1']]]));
	}//end testConnectionTypesFromTheirAttributes()
}//end class
