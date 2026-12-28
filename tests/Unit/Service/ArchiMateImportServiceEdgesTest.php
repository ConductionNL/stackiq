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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the import's missing-file answer and the connection helpers.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateImportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefConfigReader::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefRegisterId::class)]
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

	/**
	 * A section is found under its own name first, then under its alternative spellings.
	 *
	 * @return void
	 */
	public function testSectionsAreFoundUnderTheirAlternativeNames(): void {
		$this->assertSame(['a'], $this->call('findSectionData', ['xmlData' => ['diagrams' => ['a']], 'sectionName' => 'views']));
		$this->assertSame(['b'], $this->call('findSectionData', ['xmlData' => ['organisation' => ['b']], 'sectionName' => 'organizations']));
		$this->assertSame(['c'], $this->call('findSectionData', ['xmlData' => ['propertydefinitions' => ['c']], 'sectionName' => 'property_definitions']));
		$this->assertSame(['own'], $this->call('findSectionData', ['xmlData' => ['views' => ['own'], 'diagrams' => ['x']], 'sectionName' => 'views']));
		$this->assertSame([], $this->call('findSectionData', ['xmlData' => ['diagrams' => ['a']], 'sectionName' => 'elements']));
	}//end testSectionsAreFoundUnderTheirAlternativeNames()

	/**
	 * A configured schema id maps back to the XML section its objects are imported from.
	 *
	 * @return void
	 */
	public function testASchemaIdMapsToItsSection(): void {
		$service = $this->service();
		$config = new \ReflectionProperty(ArchiMateImportService::class, 'cachedConfig');
		$config->setAccessible(true);
		$config->setValue(
			$service,
			['schemaIds' => ['model' => 1, 'element' => 2, 'relationship' => 3, 'view' => 4, 'organization' => 5, 'property_definition' => 6]]
		);
		$section = new \ReflectionMethod(ArchiMateImportService::class, 'sectionOfSchema');
		$section->setAccessible(true);

		$this->assertSame('elements', $section->invoke($service, 1));
		$this->assertSame('elements', $section->invoke($service, 2));
		$this->assertSame('relationships', $section->invoke($service, 3));
		$this->assertSame('views', $section->invoke($service, 4));
		$this->assertSame('organizations', $section->invoke($service, 5));
		$this->assertSame('property_definitions', $section->invoke($service, 6));
		$this->assertNull($section->invoke($service, 99));
		$this->assertNull($section->invoke($service, null));
	}//end testASchemaIdMapsToItsSection()

	/**
	 * A view node keeps its own label and a specific type, takes the element's name, type and
	 * documentation otherwise, and copies the element fields it stores.
	 *
	 * @return void
	 */
	public function testAViewNodeIsEnrichedFromItsElement(): void {
		$element  = ['name' => 'Elem', 'documentation' => 'Doc', 'gemmaType' => 'Applicatie', 'section' => 'element', 'objectId' => 'o-1'];
		$labelled = ['name' => 'Label', 'type' => 'element', 'font' => []];
		$this->call(method: 'enrichViewNodeFromElement', args: ['viewNode' => &$labelled, 'element' => $element]);

		$this->assertSame(expected: 'Label', actual: $labelled['name']);
		$this->assertSame(expected: 'applicatie', actual: $labelled['type']);
		$this->assertSame(expected: 'Doc', actual: $labelled['description']);
		$this->assertSame(expected: 'element', actual: $labelled['elementSection']);
		$this->assertSame(expected: 'o-1', actual: $labelled['objectId']);

		$typed = ['name' => null, 'type' => 'businessactor'];
		$this->call(method: 'enrichViewNodeFromElement', args: ['viewNode' => &$typed, 'element' => $element]);

		$this->assertSame(expected: 'Elem', actual: $typed['name']);
		$this->assertSame(expected: 'businessactor', actual: $typed['type']);
	}//end testAViewNodeIsEnrichedFromItsElement()
}//end class
