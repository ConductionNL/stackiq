<?php

/**
 * Coverage tests for ArchiMateExportService: entity input and small XML helpers.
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

use JsonSerializable;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;
use SimpleXMLElement;

/**
 * Stored objects given as serialisable entities export exactly like arrays,
 * and the XML helpers handle single items, attribute types and bad input.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateExportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ConnectionFlows::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttribute::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttributeRun::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewOrigin::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
class ArchiMateExportServiceCoverageTest extends TestCase {

	/**
	 * The schema id => section map the golden import used.
	 *
	 * @var array<int, string>
	 */
	private array $schemaIdMap = [];

	/**
	 * The stored objects per schema id.
	 *
	 * @var array<int, list<array<string, mixed>>>
	 */
	private array $stored = [];

	/**
	 * Load the objects the golden import saved.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$golden = json_decode((string) file_get_contents(__DIR__ . '/golden/archiMateImport.json'), true);
		foreach ($golden['optimized archimate_golden.xml []']['calls'] as $call) {
			if ($call[0] !== 'objects.saveObjects') {
				continue;
			}

			foreach ($call[1]['objects'] as $object) {
				$this->stored[$object['@self']['schema']][] = $object;
				$this->schemaIdMap[$object['@self']['schema']] = $object['section'];
			}
		}
	}//end setUp()

	/**
	 * A serialisable entity holding the given data.
	 *
	 * @param array<string, mixed> $data The data.
	 *
	 * @return JsonSerializable
	 */
	private static function entity(array $data): JsonSerializable {
		return new class ($data) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param array<string, mixed> $data The data.
			 */
			public function __construct(private array $data) {
			}//end __construct()

			/**
			 * The data.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}//end jsonSerialize()
		};
	}//end entity()

	/**
	 * Call a private method.
	 *
	 * @param string $method The method.
	 * @param array  $args   The arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $args): mixed {
		$reflection = new ReflectionMethod(ArchiMateExportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs(new ArchiMateExportService(logger: new NullLogger()), $args);
	}//end call()

	/**
	 * The organisation export of the golden model, with the stored objects as arrays or as entities.
	 *
	 * @param bool $asEntities Whether the object service answers entities.
	 *
	 * @return string The XML.
	 */
	private function orgExport(bool $asEntities): string {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query) use ($asEntities): array {
				$rows = $this->stored[$query['@self']['schema'] ?? null] ?? [];
				if ($asEntities === true) {
					$rows = array_map(fn (array $row): JsonSerializable => self::entity($row), $rows);
				}

				return $rows;
			}
		);

		$xml = (new ArchiMateExportService(logger: new NullLogger()))->exportOrganizationArchiMateXml(
			objectService: $objects,
			registerId: 7,
			schemaIdMap: $this->schemaIdMap,
			orgName: 'Gemeente Test',
			orgUuid: 'org-uuid',
			gebruikData: [
				['module' => 'm-1', 'usedForReferenceComponents' => ['el-1']],
				['module' => 'm-2', 'usedForReferenceComponents' => ['el-2']],
			],
			modulesData: [['id' => 'm-1', 'name' => 'Zaak Pro'], ['id' => 'm-2', 'name' => 'Archief Plus']],
			deelnamesData: [],
			options: ['modules' => true],
			connectionsData: []
		);

		// The export stamps the time; remove it so two runs compare.
		return (string) preg_replace('/\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[^<"]*/', 'TIME', $xml);
	}//end orgExport()

	/**
	 * The organisation export reads entities exactly as it reads arrays.
	 *
	 * @return void
	 */
	public function testOrganisationExportOfEntitiesEqualsExportOfArrays(): void {
		$fromArrays = $this->orgExport(asEntities: false);

		$this->assertStringContainsString('Stackiq Gemeente Test', $fromArrays);
		$this->assertSame($fromArrays, $this->orgExport(asEntities: true));
	}//end testOrganisationExportOfEntitiesEqualsExportOfArrays()

	/**
	 * The plain export reads entities exactly as arrays, and leaves out objects without a section.
	 *
	 * @return void
	 */
	public function testGenerateFromEntitiesEqualsArraysAndSkipsSectionless(): void {
		$service = new ArchiMateExportService(logger: new NullLogger());
		$all = array_merge(...array_values($this->stored));

		$fromArrays = $service->generateXmlFromObjects(objects: $all);
		$entities = array_map(fn (array $row): JsonSerializable => self::entity($row), $all);
		$entities[] = ['name' => 'no section'];

		$this->assertStringContainsString('<elements>', $fromArrays);
		$this->assertSame($fromArrays, $service->generateXmlFromObjects(objects: $entities));
		$this->assertStringNotContainsString('no section', $fromArrays);
	}//end testGenerateFromEntitiesEqualsArraysAndSkipsSectionless()

	/**
	 * The generation summary names the section-less objects and counts every object it read.
	 *
	 * @return void
	 */
	public function testGenerationSummaryCountsUnmatchedAndTotal(): void {
		$logger = new class() extends \Psr\Log\AbstractLogger {
			public array $records = [];

			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->records[] = ['message' => (string) $message, 'context' => $context];
			}
		};
		$all = array_merge(...array_values($this->stored));
		$all[] = ['name' => 'no section'];

		(new ArchiMateExportService(logger: $logger))->generateXmlFromObjects(objects: $all);

		$summary = array_values(array_filter(
			$logger->records,
			fn (array $record): bool => $record['message'] === 'Section-based XML generation completed'
		))[0]['context'];
		$this->assertSame(1, $summary['unmatched_objects']);
		$this->assertSame(count($all), $summary['total_objects_processed']);
	}//end testGenerationSummaryCountsUnmatchedAndTotal()

	/**
	 * The sections are written in schema order, each once, with the organisations as one tree.
	 *
	 * @return void
	 */
	public function testSectionsAreWrittenOnceInSchemaOrder(): void {
		$service = new ArchiMateExportService(logger: new NullLogger());
		$doc = new SimpleXMLElement($service->generateXmlFromObjects(objects: array_merge(...array_values($this->stored))));

		$names = [];
		foreach ($doc->children() as $child) {
			$names[] = $child->getName();
		}

		$sections = array_values(array_intersect($names, ['elements', 'relationships', 'organizations', 'propertyDefinitions', 'views']));
		$this->assertSame(array_values(array_unique($sections)), $sections);
		$this->assertLessThan(array_search('relationships', $sections, true), array_search('elements', $sections, true));
		$this->assertLessThan(array_search('views', $sections, true), array_search('relationships', $sections, true));
	}//end testSectionsAreWrittenOnceInSchemaOrder()

	/**
	 * Converting entities reads them through jsonSerialize(), like arrays.
	 *
	 * @return void
	 */
	public function testConvertReadsEntities(): void {
		$result = (new ArchiMateExportService(logger: new NullLogger()))->convertFromOpenRegisterObjects(
			[
				self::entity(['@self' => ['schema' => 'se'], 'xml_data' => json_encode(['name' => 'Elem']), 'identifier' => 'e1']),
				self::entity(['@self' => ['schema' => 'unknown'], 'identifier' => 'x']),
			],
			['se' => 'element']
		);

		$this->assertSame(['e1' => ['name' => 'Elem']], $result['elements']);
	}//end testConvertReadsEntities()

	/**
	 * A single organisation folder (not a list) is still written.
	 *
	 * @return void
	 */
	public function testSingleOrganisationFolderIsWritten(): void {
		$xml = (new ArchiMateExportService(logger: new NullLogger()))->generateXmlFromObjects(
			objects: [
				['section' => 'organization', 'xml' => ['item' => ['label' => ['_value' => 'Enige map']]]],
			]
		);

		$doc = new SimpleXMLElement($xml);
		$this->assertCount(1, $doc->organizations->item);
		$this->assertSame('Enige map', (string) $doc->organizations->item->label);
	}//end testSingleOrganisationFolderIsWritten()

	/**
	 * Without an xml field an object is written from its cleaned data, under the tag of its section.
	 *
	 * @return void
	 */
	public function testObjectWithoutXmlIsWrittenUnderItsSectionTag(): void {
		$folder = new SimpleXMLElement('<folder/>');
		self::call('addObjectDirectlyToXmlWithProperties', [$folder, ['identifier' => 'id-o', '_attributes' => ['identifier' => 'id-o']], 'organizations', []]);
		self::call('addObjectDirectlyToXmlWithProperties', [$folder, ['identifier' => 'id-u', '_attributes' => ['identifier' => 'id-u']], 'unknown', []]);

		$this->assertSame('id-o', (string) $folder->item['identifier']);
		$this->assertSame('id-u', (string) $folder->element['identifier']);
	}//end testObjectWithoutXmlIsWrittenUnderItsSectionTag()

	/**
	 * Attribute types: a property definition's xsi:type becomes type, an element's `type` becomes
	 * xsi:type, and a property definition's _type becomes type.
	 *
	 * @return void
	 */
	public function testAttributeTypesPerSection(): void {
		$definition = new SimpleXMLElement('<propertyDefinition/>');
		self::call('addCleanDataToXmlNode', [$definition, ['_attributes' => ['identifier' => 'propid-1', 'xsi:type' => 'string']], 'property_definitions', []]);
		$this->assertSame('string', (string) $definition['type']);

		$element = new SimpleXMLElement('<element xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"/>');
		self::call('addCleanDataToXmlNode', [$element, ['_attributes' => ['identifier' => 'id-e', 'type' => 'BusinessActor']], 'elements', []]);
		$this->assertSame('BusinessActor', (string) $element->attributes('http://www.w3.org/2001/XMLSchema-instance')['type']);

		$other = new SimpleXMLElement('<propertyDefinition/>');
		self::call('addCleanDataToXmlNode', [$other, ['identifier' => 'propid-2', '_type' => 'number'], 'property_definitions', []]);
		$this->assertSame('number', (string) $other['type']);
	}//end testAttributeTypesPerSection()

	/**
	 * Small helpers on odd input: unparseable XML stays as it is, view data that is not an
	 * array is none, a single view node is a list of one, a non-array title property is skipped.
	 *
	 * @return void
	 */
	public function testHelpersOnOddInput(): void {
		$previous = libxml_use_internal_errors(true);
		$this->assertSame('<not xml', self::call('formatXmlOutput', ['<not xml']));
		libxml_clear_errors();
		libxml_use_internal_errors($previous);
		$this->assertNull(self::call('extractViewData', [['properties' => ['xml_data' => 42]]]));
		$this->assertNull(self::call('getViewSwcTitle', [['properties' => ['property' => ['not-a-property']]]]));

		$view = new SimpleXMLElement('<view/>');
		self::call('addViewDataToXmlNode', [$view, ['node' => ['_identifier' => 'n-1']]]);
		$this->assertCount(1, $view->node);
		$this->assertSame('n-1', (string) $view->node['identifier']);
	}//end testHelpersOnOddInput()

	/**
	 * An element whose Object ID property has no value fails validation.
	 *
	 * @return void
	 */
	public function testObjectIdPropertyWithoutValueFails(): void {
		$xml = new SimpleXMLElement(
			'<model><elements><element identifier="id-e"><properties><property propertyDefinitionRef="propid-2"/></properties></element></elements></model>'
		);

		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage('Element propid-2 missing value: id-e');
		self::call('validateObjectIdProperty', [$xml]);
	}//end testObjectIdPropertyWithoutValueFails()

	/**
	 * Injection keeps a single top-level node, skipping non-array nodes, and view copies skip
	 * non-views, views without XML and views without an identifier.
	 *
	 * @return void
	 */
	public function testInjectionAndViewCopiesOnOddInput(): void {
		$view = self::call('injectApplicationNodesInView', [['node' => ['_attributes' => ['identifier' => 'n-1']]], []]);
		$this->assertSame('n-1', $view['node'][0]['_attributes']['identifier']);

		$connections = [];
		$method = new ReflectionMethod(ArchiMateExportService::class, 'processNodesForInjection');
		$method->setAccessible(true);
		$this->assertSame(['text'], $method->invokeArgs(new ArchiMateExportService(logger: new NullLogger()), [['text'], [], &$connections]));
		$this->assertSame([], $connections);

		$copies = self::call(
			'copyAndEnrichViews',
			[
				[
					'baseObjects'     => [
						self::entity(['section' => 'element']),
						['section' => 'view', 'xml' => []],
						['section' => 'view', 'xml' => ['name' => 'no id']],
					],
					'orgName'         => 'Gemeente Test',
					'appElements'     => [],
					'relationships'   => [],
					'sourcePropDefId' => 'propid-bron',
				],
			]
		);
		$this->assertSame([], $copies);
	}//end testInjectionAndViewCopiesOnOddInput()

	/**
	 * Element identifiers are read from entities too, by object id.
	 *
	 * @return void
	 */
	public function testElementIdentifiersReadEntities(): void {
		$this->assertSame(
			['obj-1' => 'id-e1'],
			self::call(
				'elementIdentifiers',
				[
					[
						self::entity(['id' => 'obj-1', 'section' => 'element', 'xml' => ['_identifier' => 'id-e1']]),
						self::entity(['id' => 'obj-2', 'section' => 'view', 'identifier' => 'id-v']),
					],
				]
			)
		);
	}//end testElementIdentifiersReadEntities()
	/**
	 * An organisation export replaces any model name with "Stackiq <org>", reads entities
	 * among the base objects and writes a single organisation folder that is not a list.
	 *
	 * @return void
	 */
	public function testOrganisationXmlReplacesNameAndReadsEntitiesAndSingleFolder(): void {
		$service = new class(logger: new NullLogger()) extends ArchiMateExportService {
			/**
			 * A base model that already carries a name.
			 *
			 * @param array $modelMetadata The model metadata.
			 *
			 * @return SimpleXMLElement
			 */
			public function createCleanArchiMateXml(array $modelMetadata): SimpleXMLElement {
				$xml = parent::createCleanArchiMateXml(modelMetadata: $modelMetadata);
				$xml->addChild('name', 'Oude naam');
				$xml->addChild('documentation', 'Blijft staan');
				return $xml;
			}//end createCleanArchiMateXml()
		};

		$reflection = new ReflectionMethod(ArchiMateExportService::class, 'assembleOrganizationXml');
		$reflection->setAccessible(true);
		$xml = $reflection->invokeArgs(
			$service,
			[
				[
					'baseObjects'     => [
						self::entity(['section' => 'model', 'identifier' => 'model-1']),
						self::entity(['section' => 'organization', 'xml' => ['item' => ['label' => ['_value' => 'Enige map']]]]),
					],
					'orgName'         => 'Gemeente Test',
					'appElements'     => [],
					'relationships'   => [],
					'viewCopies'      => [],
					'swcFolders'      => [],
					'sourcePropDefId' => 'propid-bron',
				],
			]
		);

		$doc = new SimpleXMLElement($xml);
		$this->assertCount(1, $doc->name);
		$this->assertSame('Stackiq Gemeente Test', (string) $doc->name);
		$this->assertSame('Blijft staan', (string) $doc->documentation);
		$this->assertSame('model-1', (string) $doc['identifier']);
		$this->assertCount(1, $doc->organizations->item);
		$this->assertSame('Enige map', (string) $doc->organizations->item->label);
	}//end testOrganisationXmlReplacesNameAndReadsEntitiesAndSingleFolder()

	/**
	 * An organisation export lists its folders in the schema order, and each view copy
	 * becomes a view in the diagrams folder after the base views.
	 *
	 * @return void
	 */
	public function testOrganisationXmlKeepsFolderOrderAndAppendsViewCopies(): void {
		$reflection = new ReflectionMethod(ArchiMateExportService::class, 'assembleOrganizationXml');
		$reflection->setAccessible(true);
		$xml = $reflection->invokeArgs(
			new ArchiMateExportService(logger: new NullLogger()),
			[
				[
					'baseObjects'     => [self::entity(['section' => 'model', 'identifier' => 'model-1'])],
					'orgName'         => 'Gemeente Test',
					'appElements'     => [],
					'relationships'   => [],
					'viewCopies'      => [
						['xml' => ['_identifier' => 'view-copy-1', 'name' => 'Kopie een']],
						['xml' => ['_identifier' => 'view-copy-2', 'name' => 'Kopie twee']],
					],
					'swcFolders'      => [],
					'sourcePropDefId' => 'propid-bron',
				],
			]
		);

		$doc   = new SimpleXMLElement($xml);
		$names = [];
		foreach ($doc->children() as $child) {
			$names[] = $child->getName();
		}

		$this->assertSame(
			['elements', 'relationships', 'propertyDefinitions', 'organizations', 'views'],
			array_values(array_intersect($names, ['elements', 'relationships', 'propertyDefinitions', 'organizations', 'views']))
		);
		$views = $doc->views->diagrams->view;
		$this->assertCount(2, $views);
		$this->assertSame('view-copy-1', (string) $views[0]['identifier']);
		$this->assertSame('view-copy-2', (string) $views[1]['identifier']);
	}//end testOrganisationXmlKeepsFolderOrderAndAppendsViewCopies()
}//end class
