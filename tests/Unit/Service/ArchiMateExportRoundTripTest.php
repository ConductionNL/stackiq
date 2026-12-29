<?php

/**
 * The ArchiMate export of the objects an import stored, and the organisation-enriched export.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SimpleXMLElement;

/**
 * Feeds the objects the golden import of tests/data/archimate_golden.xml saved
 * (pinned in golden/archiMateImport.json) back through the export, and checks
 * the model that comes out against the source document.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateExportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttribute::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttributeRun::class)]
#[UsesClass(\OCA\Stackiq\Service\ViewOrigin::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class ArchiMateExportRoundTripTest extends TestCase {

	private const ARCHIMATE_NS = 'http://www.opengroup.org/xsd/archimate/3.0/';

	private const XSI_NS = 'http://www.w3.org/2001/XMLSchema-instance';

	/**
	 * The schema id => schema type map the import used.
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
	 * The queries the export sent.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $queries = [];

	/**
	 * The warnings logged, by message.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * Load the objects the golden import saved, grouped by the schema they were saved under.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$golden = json_decode((string) file_get_contents(__DIR__.'/golden/archiMateImport.json'), true);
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
	 * An export service whose logger records the warnings.
	 *
	 * @return ArchiMateExportService
	 */
	private function service(): ArchiMateExportService {
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string|\Stringable $message): void {
				$this->warnings[] = (string) $message;
			}
		);

		return new ArchiMateExportService(logger: $logger);
	}//end service()

	/**
	 * An object service answering the stored objects of the queried schema, or throwing for the failing ones.
	 *
	 * @param list<int> $failing Schema ids whose query throws.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objects(array $failing = []): ObjectServiceInterface {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query) use ($failing): array {
				$this->queries[] = $query;
				$schema = $query['@self']['schema'] ?? null;
				if (in_array(needle: $schema, haystack: $failing, strict: true) === true) {
					throw new RuntimeException('table missing');
				}

				return $this->stored[$schema] ?? [];
			}
		);

		return $objects;
	}//end objects()

	/**
	 * The identifiers of one tag in a document, in order.
	 *
	 * @param string $xml The document.
	 * @param string $tag The local tag name.
	 *
	 * @return list<string>
	 */
	private static function identifiers(string $xml, string $tag): array {
		$doc = new SimpleXMLElement($xml);
		$doc->registerXPathNamespace('a', self::ARCHIMATE_NS);

		return array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:'.$tag.'[@identifier]'));
	}//end identifiers()

	/**
	 * Every element, relationship, view, node, connection and property definition of the source comes back.
	 *
	 * @return void
	 */
	public function testTheExportGivesBackEveryIdentifierOfTheSource(): void {
		$xml    = $this->service()->exportArchiMateXml(objectService: $this->objects(), registerId: 7, schemaIdMap: $this->schemaIdMap);
		$source = (string) file_get_contents(__DIR__.'/../../data/archimate_golden.xml');

		foreach (['element', 'relationship', 'view', 'node', 'connection', 'propertyDefinition'] as $tag) {
			$this->assertSame(expected: self::identifiers(xml: $source, tag: $tag), actual: self::identifiers(xml: $xml, tag: $tag), message: $tag);
		}

		$this->assertSame(expected: [], actual: $this->warnings);
	}//end testTheExportGivesBackEveryIdentifierOfTheSource()

	/**
	 * Each schema is queried on its own, unfiltered by RBAC, within the register.
	 *
	 * @return void
	 */
	public function testEachSchemaIsQueriedOnItsOwn(): void {
		$this->service()->exportArchiMateXml(objectService: $this->objects(), registerId: 7, schemaIdMap: $this->schemaIdMap);

		$this->assertSame(
			expected: array_map(static fn (int $schema): array => ['@self' => ['register' => 7, 'schema' => $schema], '_limit' => 10000], array_keys($this->schemaIdMap)),
			actual: $this->queries
		);
	}//end testEachSchemaIsQueriedOnItsOwn()

	/**
	 * The model carries its name, documentation and properties, and elements their type, names and resolved properties.
	 *
	 * @return void
	 */
	public function testTheModelAndItsElementsKeepTheirContent(): void {
		$doc = new SimpleXMLElement($this->service()->exportArchiMateXml(objectService: $this->objects(), registerId: 7, schemaIdMap: $this->schemaIdMap));

		$this->assertSame(expected: 'model', actual: $doc->getName());
		$this->assertSame(expected: 'id-model-golden', actual: (string) $doc['identifier']);
		$this->assertSame(expected: 'Golden model', actual: (string) $doc->name);
		$this->assertSame(expected: 'Model used to pin the import output', actual: (string) $doc->documentation);
		$this->assertSame(expected: 'Model unit', actual: (string) $doc->properties->property->value);

		$element = $doc->elements->element[0];
		$this->assertSame(expected: 'ApplicationComponent', actual: (string) $element->attributes(self::XSI_NS)['type']);
		$this->assertSame(expected: 'Zaaksysteem', actual: (string) $element->name);
		$this->assertSame(expected: 'nl', actual: (string) $element->name->attributes('xml', true)['lang']);
		$this->assertSame(expected: 'Handles cases', actual: (string) $element->documentation);
		$this->assertSame(expected: 'uuid-el-1', actual: (string) $element->properties->property[0]->value);
		$this->assertSame(expected: 'propid-1', actual: (string) $element->properties->property[0]['propertyDefinitionRef']);

		$relationship = $doc->relationships->relationship[0];
		$this->assertSame(
			expected: ['Serving', 'id-el-1', 'id-el-2', 'serves'],
			actual: [(string) $relationship->attributes(self::XSI_NS)['type'], (string) $relationship['source'], (string) $relationship['target'], (string) $relationship->name]
		);
		$this->assertSame(expected: 'Object ID', actual: (string) $doc->propertyDefinitions->propertyDefinition[0]->name);
	}//end testTheModelAndItsElementsKeepTheirContent()

	/**
	 * The organisation tree is written as nested items, and views keep their nodes, styles and connections.
	 *
	 * @return void
	 */
	public function testTheOrganisationTreeAndViewsAreRebuilt(): void {
		$doc = new SimpleXMLElement($this->service()->exportArchiMateXml(objectService: $this->objects(), registerId: 7, schemaIdMap: $this->schemaIdMap));

		$business = $doc->organizations->item[0];
		$this->assertSame(expected: 'Business', actual: (string) $business->label);
		$this->assertSame(expected: 'id-el-1', actual: (string) $business->item[0]['identifierRef']);
		$this->assertSame(expected: 'Nested', actual: (string) $business->item[1]->label);
		$this->assertSame(expected: 'id-el-2', actual: (string) $business->item[1]->item['identifierRef']);

		$view = $doc->views->diagrams->view[0];
		$this->assertSame(expected: ['Overview', 'Layered'], actual: [(string) $view->name, (string) $view['viewpoint']]);
		$node = $view->node[0];
		$this->assertSame(expected: ['10', '20', '120', '55', 'id-el-1'], actual: [(string) $node['x'], (string) $node['y'], (string) $node['w'], (string) $node['h'], (string) $node['elementRef']]);
		$this->assertSame(expected: '181', actual: (string) $node->style->fillColor['b']);
		$this->assertSame(expected: 'id-node-2', actual: (string) $node->node['identifier']);
		$this->assertSame(expected: 'A note', actual: (string) $view->node[1]->label);
		$this->assertSame(expected: ['id-rel-1', '50'], actual: [(string) $view->connection['relationshipRef'], (string) $view->connection->bendpoint['x']]);
	}//end testTheOrganisationTreeAndViewsAreRebuilt()

	/**
	 * A schema whose query fails is logged and left out; the others still export.
	 *
	 * @return void
	 */
	public function testAFailingSchemaIsLeftOut(): void {
		$relationshipSchema = (int) array_search(needle: 'relationship', haystack: $this->schemaIdMap, strict: true);
		$xml = $this->service()->exportArchiMateXml(objectService: $this->objects(failing: [$relationshipSchema]), registerId: 7, schemaIdMap: $this->schemaIdMap);

		$this->assertSame(expected: [], actual: self::identifiers(xml: $xml, tag: 'relationship'));
		$this->assertSame(expected: ['id-el-1', 'id-el-2', 'el-3', 'id-el-4', 'id-el-5'], actual: self::identifiers(xml: $xml, tag: 'element'));
		$this->assertContains(needle: 'Failed to retrieve objects for schema', haystack: $this->warnings);
	}//end testAFailingSchemaIsLeftOut()

	/**
	 * Without a schema map the register is read whole; a failure there aborts the export.
	 *
	 * @return void
	 */
	public function testWithoutASchemaMapTheRegisterIsReadWhole(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjects')
			->with(['@self' => ['register' => 7], '_limit' => 10000], false, false)
			->willReturn([['identifier' => 'whole-register', 'section' => 'element']]);
		$this->assertSame(
			expected: [['identifier' => 'whole-register', 'section' => 'element']],
			actual: $this->service()->getObjectsFromDatabase(objectService: $objects, registerId: 7)
		);

		$failing = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$failing->method('searchObjects')->willThrowException(new RuntimeException('register gone'));
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to retrieve objects from database: register gone');
		$this->service()->getObjectsFromDatabase(objectService: $failing, registerId: 7);
	}//end testWithoutASchemaMapTheRegisterIsReadWhole()

	/**
	 * The organisation export adds an application per used module and per participation, specialising the referenced components.
	 *
	 * @return void
	 */
	public function testTheOrganisationExportAddsItsApplications(): void {
		$doc = new SimpleXMLElement(
			$this->service()->exportOrganizationArchiMateXml(
				objectService: $this->objects(),
				registerId: 7,
				schemaIdMap: $this->schemaIdMap,
				orgName: 'Gemeente Test',
				orgUuid: 'org-uuid',
				gebruikData: [
					['module' => 'm-1', 'usedForReferenceComponents' => ['el-1', ['id' => 'el-2']]],
					['module' => 'm-2', 'moduleName' => 'Losse module', 'usedForReferenceComponents' => [['uuid' => 'el-4']]],
					['module' => null],
				],
				modulesData: [['id' => 'm-1', 'name' => 'Zaak Pro']],
				deelnamesData: [['module' => 'm-3', 'usedForReferenceComponents' => ['el-1']]],
				options: ['modules' => true, 'deelnames' => true]
			)
		);
		$xml = (string) $doc->asXML();

		$this->assertSame(
			expected: ['id-el-1', 'id-el-2', 'el-3', 'id-el-4', 'id-el-5', 'id-swc-app-m-1', 'id-swc-app-m-2', 'deelname-app-m-3'],
			actual: self::identifiers(xml: $xml, tag: 'element')
		);
		$app = $doc->elements->element[5];
		$this->assertSame(expected: ['ApplicationComponent', 'Zaak Pro'], actual: [(string) $app->attributes(self::XSI_NS)['type'], (string) $app->name]);
		$this->assertSame(expected: 'Losse module', actual: (string) $doc->elements->element[6]->name);

		$this->assertSame(
			expected: ['id-rel-1', 'rel-2', 'id-swc-rel-m-1-el-1', 'id-swc-rel-m-1-el-2', 'id-swc-rel-m-2-el-4', 'deelname-rel-m-3-el-1'],
			actual: self::identifiers(xml: $xml, tag: 'relationship')
		);
		$specialisation = $doc->relationships->relationship[2];
		$this->assertSame(
			expected: ['id-swc-app-m-1', 'id-el-1'],
			actual: [(string) $specialisation['source'], (string) $specialisation['target']]
		);
		$this->assertContains(needle: 'id-swc-propdef-bron', haystack: self::identifiers(xml: $xml, tag: 'propertyDefinition'));
	}//end testTheOrganisationExportAddsItsApplications()

	/**
	 * The organisation gets its own folder of applications, participations, relations and view copies, named after it.
	 *
	 * @return void
	 */
	public function testTheOrganisationGetsItsOwnFolder(): void {
		$doc = new SimpleXMLElement(
			$this->service()->exportOrganizationArchiMateXml(
				objectService: $this->objects(),
				registerId: 7,
				schemaIdMap: $this->schemaIdMap,
				orgName: 'Gemeente Test',
				orgUuid: 'org-uuid',
				gebruikData: [['module' => 'm-1', 'usedForReferenceComponents' => ['el-1']]],
				modulesData: [],
				deelnamesData: [['module' => 'm-3', 'usedForReferenceComponents' => ['el-2']]],
				options: ['deelnames' => true]
			)
		);

		$folder = $doc->organizations->item[2];
		$this->assertSame(expected: 'Gemeente Test', actual: (string) $folder->label);
		$sections = [];
		foreach ($folder->item as $section) {
			$sections[(string) $section->label] = array_map(static fn (SimpleXMLElement $item): string => (string) $item['identifierRef'], iterator_to_array($section->item, false));
		}

		$this->assertSame(
			expected: [
				'Gebruikt (Stackiq)'  => ['id-swc-app-m-1'],
				'Deelnames (Stackiq)' => ['deelname-app-m-3'],
				'Relaties (Stackiq)'  => ['id-swc-rel-m-1-el-1', 'deelname-rel-m-3-el-2'],
				'Views (Stackiq)'     => ['id-swc-view-view-1', 'id-swc-view-view-2'],
			],
			actual: $sections
		);

		$copy = $doc->views->diagrams->view[2];
		$this->assertSame(expected: ['id-swc-view-view-1', 'Overview Gemeente Test'], actual: [(string) $copy['identifier'], (string) $copy->name]);
		$this->assertSame(expected: 'id-swc-propdef-bron', actual: (string) $copy->properties->property[1]['propertyDefinitionRef']);
		$this->assertSame(expected: 'Stackiq', actual: (string) $copy->properties->property[1]->value);
	}//end testTheOrganisationGetsItsOwnFolder()

	/**
	 * Export an organisation with one used module and one deelname.
	 *
	 * @return SimpleXMLElement The exported model.
	 */
	private function organisationExport(): SimpleXMLElement {
		$doc = new SimpleXMLElement(
			$this->service()->exportOrganizationArchiMateXml(
				objectService: $this->objects(),
				registerId: 7,
				schemaIdMap: $this->schemaIdMap,
				orgName: 'Gemeente Test',
				orgUuid: 'org-uuid',
				gebruikData: [['module' => 'm-1', 'usedForReferenceComponents' => ['el-1']]],
				modulesData: [],
				deelnamesData: [['module' => 'm-3', 'usedForReferenceComponents' => ['el-2']]],
				options: ['modules' => true, 'deelnames' => true]
			)
		);
		$doc->registerXPathNamespace('a', self::ARCHIMATE_NS);

		return $doc;
	}//end organisationExport()

	/**
	 * A model without a "Bron" definition gets one, named Bron, under the fixed identifier.
	 *
	 * @return void
	 */
	public function testAModelWithoutABronDefinitionGetsOne(): void {
		$doc = $this->organisationExport();

		$added = $doc->xpath('//a:propertyDefinition[@identifier="id-swc-propdef-bron"]');
		$this->assertCount(expectedCount: 1, haystack: $added);
		$this->assertSame(expected: 'Bron', actual: (string) $added[0]->name);
	}//end testAModelWithoutABronDefinitionGetsOne()

	/**
	 * A model that has a "Bron" definition keeps it: it is referenced and no second one is added.
	 *
	 * @return void
	 */
	public function testAnExistingBronDefinitionIsReusedNotDuplicated(): void {
		$schema = array_search(needle: 'property_definition', haystack: $this->schemaIdMap, strict: true);
		$this->stored[$schema][] = [
			'@self'      => ['schema' => $schema, 'id' => 'pd-bron-own'],
			'identifier' => 'pd-bron-own',
			'section'    => 'property_definition',
			'xml'        => ['_attributes' => ['identifier' => 'pd-bron-own', 'type' => 'string'], '_identifier' => 'pd-bron-own', 'name' => ['_value' => 'Bron']],
		];

		$doc = $this->organisationExport();

		$this->assertCount(expectedCount: 0, haystack: $doc->xpath('//a:propertyDefinition[@identifier="id-swc-propdef-bron"]'));
		$this->assertCount(expectedCount: 1, haystack: $doc->xpath('//a:propertyDefinition[a:name="Bron"]'));
		$copy = $doc->views->diagrams->view[2];
		$this->assertSame(expected: 'pd-bron-own', actual: (string) $copy->properties->property[1]['propertyDefinitionRef']);
	}//end testAnExistingBronDefinitionIsReusedNotDuplicated()

	/**
	 * Every Bron property the export adds points at a property definition the model holds.
	 *
	 * @return void
	 */
	public function testEveryPropertyReferenceHasItsDefinition(): void {
		$doc = $this->organisationExport();

		$definitions = array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:propertyDefinition'));
		$references  = array_map(static fn (SimpleXMLElement $node): string => (string) $node['propertyDefinitionRef'], $doc->xpath('//a:property[a:value="Stackiq"]'));

		$this->assertNotSame(expected: [], actual: $references);
		$this->assertSame(expected: [], actual: array_values(array_diff($references, $definitions)));
	}//end testEveryPropertyReferenceHasItsDefinition()

	/**
	 * Export an organisation with the given usage and options.
	 *
	 * @param array $gebruik   The organisation's own usage.
	 * @param array $modules   The modules it uses.
	 * @param array $deelnames The usage it takes part in.
	 * @param array $options   The data layers asked for.
	 *
	 * @return SimpleXMLElement The exported model.
	 */
	private function exportWith(array $gebruik, array $modules, array $deelnames, array $options): SimpleXMLElement {
		$doc = new SimpleXMLElement(
			$this->service()->exportOrganizationArchiMateXml(
				objectService: $this->objects(),
				registerId: 7,
				schemaIdMap: $this->schemaIdMap,
				orgName: 'Zeist',
				orgUuid: 'org-uuid',
				gebruikData: $gebruik,
				modulesData: $modules,
				deelnamesData: $deelnames,
				options: $options
			)
		);
		$doc->registerXPathNamespace('a', self::ARCHIMATE_NS);

		return $doc;
	}//end exportWith()

	/**
	 * The identifiers of the elements and relationships the export added for the participations.
	 *
	 * @param SimpleXMLElement $doc The exported model.
	 * @param string           $tag The element or relationship tag.
	 *
	 * @return list<string> The identifiers that start with "deelname-".
	 */
	private static function deelnameIds(SimpleXMLElement $doc, string $tag): array {
		$ids = array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:'.$tag.'[@identifier]'));

		return array_values(array_filter($ids, static fn (string $id): bool => str_starts_with($id, 'deelname-')));
	}//end deelnameIds()

	/**
	 * Each participation becomes an application that specialises its component, in the Deelnames folder.
	 *
	 * @return void
	 */
	public function testParticipationsBecomeApplicationsInTheDeelnamesFolder(): void {
		$doc = $this->exportWith(
			gebruik: [],
			modules: [],
			deelnames: [
				['module' => 'm-3', 'usedForReferenceComponents' => ['el-1']],
				['module' => 'm-4', 'usedForReferenceComponents' => ['el-2']],
			],
			options: ['deelnames' => true]
		);

		$this->assertSame(expected: ['deelname-app-m-3', 'deelname-app-m-4'], actual: self::deelnameIds($doc, 'element'));
		$specialisation = $doc->xpath('//a:relationship[@identifier="deelname-rel-m-3-el-1"]')[0];
		$this->assertSame(expected: ['deelname-app-m-3', 'id-el-1'], actual: [(string) $specialisation['source'], (string) $specialisation['target']]);

		$folder = $doc->xpath('//a:organizations//a:item[a:label="Deelnames (Stackiq)"]')[0];
		$refs   = array_map(static fn (SimpleXMLElement $item): string => (string) $item['identifierRef'], iterator_to_array($folder->item, false));
		$this->assertSame(expected: ['deelname-app-m-3', 'deelname-app-m-4'], actual: $refs);
	}//end testParticipationsBecomeApplicationsInTheDeelnamesFolder()

	/**
	 * An organisation that takes part in nothing still gets a valid export, without a Deelnames folder.
	 *
	 * @return void
	 */
	public function testWithoutParticipationsThereIsNoDeelnamesFolder(): void {
		$doc = $this->exportWith(gebruik: [], modules: [], deelnames: [], options: ['deelnames' => true]);

		$this->assertSame(expected: [], actual: self::deelnameIds($doc, 'element'));
		$this->assertCount(expectedCount: 0, haystack: $doc->xpath('//a:item[a:label="Deelnames (Stackiq)"]'));
	}//end testWithoutParticipationsThereIsNoDeelnamesFolder()

	/**
	 * Participations the export was not asked for are left out.
	 *
	 * @return void
	 */
	public function testParticipationsAreLeftOutWithoutTheOption(): void {
		$doc = $this->exportWith(
			gebruik: [['module' => 'm-1', 'usedForReferenceComponents' => ['el-1']]],
			modules: [],
			deelnames: [['module' => 'm-3', 'usedForReferenceComponents' => ['el-1']]],
			options: ['modules' => true, 'deelnames' => false]
		);

		$this->assertSame(expected: [], actual: self::deelnameIds($doc, 'element'));
		$this->assertSame(expected: [], actual: self::deelnameIds($doc, 'relationship'));
		$this->assertCount(expectedCount: 1, haystack: $doc->xpath('//a:element[@identifier="id-swc-app-m-1"]'));
	}//end testParticipationsAreLeftOutWithoutTheOption()

	/**
	 * Only the participations: the organisation's own modules are not in the export.
	 *
	 * @return void
	 */
	public function testOnlyDeelnamesLeavesTheOwnModulesOut(): void {
		$doc = $this->exportWith(
			gebruik: [['module' => 'm-1', 'usedForReferenceComponents' => ['el-1']]],
			modules: [],
			deelnames: [['module' => 'm-3', 'usedForReferenceComponents' => ['el-1']]],
			options: ['modules' => false, 'deelnames' => true]
		);

		$this->assertSame(expected: ['deelname-app-m-3'], actual: self::deelnameIds($doc, 'element'));
		$this->assertCount(expectedCount: 0, haystack: $doc->xpath('//a:element[@identifier="id-swc-app-m-1"]'));
		$this->assertCount(expectedCount: 0, haystack: $doc->xpath('//a:item[a:label="Gebruikt (Stackiq)"]'));
	}//end testOnlyDeelnamesLeavesTheOwnModulesOut()

	/**
	 * An own module and a participation with the same name are two elements with two identifiers.
	 *
	 * @return void
	 */
	public function testAnOwnAndAParticipationModuleOfTheSameNameStayDistinct(): void {
		$doc = $this->exportWith(
			gebruik: [['module' => 'm-1', 'moduleName' => 'Topdesk', 'usedForReferenceComponents' => ['el-1']]],
			modules: [],
			deelnames: [['module' => 'm-3', 'moduleName' => 'Topdesk', 'usedForReferenceComponents' => ['el-1']]],
			options: ['modules' => true, 'deelnames' => true]
		);

		$own  = $doc->xpath('//a:element[@identifier="id-swc-app-m-1"]');
		$part = $doc->xpath('//a:element[@identifier="deelname-app-m-3"]');
		$this->assertCount(expectedCount: 1, haystack: $own);
		$this->assertCount(expectedCount: 1, haystack: $part);
		$this->assertSame(expected: ['Topdesk', 'Topdesk'], actual: [(string) $own[0]->name, (string) $part[0]->name]);
	}//end testAnOwnAndAParticipationModuleOfTheSameNameStayDistinct()

	/**
	 * Export two modules, one mapped to two components, with a name that needs XML escaping.
	 *
	 * @return SimpleXMLElement The exported model.
	 */
	private function twoModuleExport(): SimpleXMLElement {
		return $this->exportWith(
			gebruik: [
				['module' => 'm-1', 'moduleName' => 'Zaak & <Pro> "x"', 'usedForReferenceComponents' => ['el-1', 'el-2']],
				['module' => 'm-2', 'moduleName' => 'Losse module', 'usedForReferenceComponents' => ['el-4']],
			],
			modules: [],
			deelnames: [],
			options: ['modules' => true]
		);
	}//end twoModuleExport()

	/**
	 * Each application is an ApplicationComponent with its own identifier, and a name with markup characters survives.
	 *
	 * @return void
	 */
	public function testApplicationElementsAreUniqueComponentsWithEscapedNames(): void {
		$doc = $this->twoModuleExport();

		$apps = $doc->xpath('//a:element[starts-with(@identifier, "id-swc-app-")]');
		$this->assertSame(expected: ['id-swc-app-m-1', 'id-swc-app-m-2'], actual: array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $apps));
		$this->assertSame(expected: ['ApplicationComponent', 'ApplicationComponent'], actual: array_map(static fn (SimpleXMLElement $node): string => (string) $node->attributes(self::XSI_NS)['type'], $apps));
		$this->assertSame(expected: 'Zaak & <Pro> "x"', actual: (string) $apps[0]->name);

		$all = array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:element[@identifier]'));
		$this->assertSame(expected: $all, actual: array_values(array_unique($all)));
	}//end testApplicationElementsAreUniqueComponentsWithEscapedNames()

	/**
	 * The same input gives the same application and relationship identifiers on every export.
	 *
	 * @return void
	 */
	public function testIdentifiersDoNotChangeBetweenExports(): void {
		$ids = static fn (SimpleXMLElement $doc): array => array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:element[@identifier] | //a:relationship[@identifier]'));

		$this->assertSame(expected: $ids($this->twoModuleExport()), actual: $ids($this->twoModuleExport()));
	}//end testIdentifiersDoNotChangeBetweenExports()

	/**
	 * An application specialises one relation per component it is mapped to, from the application to the component.
	 *
	 * @return void
	 */
	public function testAnApplicationSpecialisesEachComponentItIsMappedTo(): void {
		$doc = $this->twoModuleExport();

		$pairs = [];
		foreach ($doc->xpath('//a:relationship[starts-with(@identifier, "id-swc-rel-")]') as $relationship) {
			$pairs[(string) $relationship['identifier']] = [(string) $relationship['source'], (string) $relationship['target']];
		}

		$this->assertSame(
			expected: [
				'id-swc-rel-m-1-el-1' => ['id-swc-app-m-1', 'id-el-1'],
				'id-swc-rel-m-1-el-2' => ['id-swc-app-m-1', 'id-el-2'],
				'id-swc-rel-m-2-el-4' => ['id-swc-app-m-2', 'id-el-4'],
			],
			actual: $pairs
		);
	}//end testAnApplicationSpecialisesEachComponentItIsMappedTo()

	/**
	 * Both ends of every relationship the export adds are elements the model holds.
	 *
	 * @return void
	 */
	public function testRelationshipEndsAreElementsOfTheModel(): void {
		$doc = $this->twoModuleExport();

		$elements = array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:element[@identifier]'));
		$added    = $doc->xpath('//a:relationship[starts-with(@identifier, "id-swc-rel-")]');
		$this->assertNotSame(expected: [], actual: $added);
		foreach ($added as $relationship) {
			$this->assertContains(needle: (string) $relationship['source'], haystack: $elements);
			$this->assertContains(needle: (string) $relationship['target'], haystack: $elements);
		}
	}//end testRelationshipEndsAreElementsOfTheModel()

	/**
	 * The child nodes of a node in a view, by the element they show.
	 *
	 * @param SimpleXMLElement $doc  The exported model.
	 * @param string           $view The view identifier.
	 * @param string           $node The parent node identifier.
	 *
	 * @return list<SimpleXMLElement> The child nodes that show an application.
	 */
	private static function applicationNodes(SimpleXMLElement $doc, string $view, string $node): array {
		return $doc->xpath('//a:view[@identifier="'.$view.'"]//a:node[@identifier="'.$node.'"]/a:node[starts-with(@elementRef, "id-swc-app-")]');
	}//end applicationNodes()

	/**
	 * The view copy shows the application inside the node of its component, joined to it by a connection.
	 *
	 * @return void
	 */
	public function testAViewCopyPlotsTheApplicationInsideItsComponentNode(): void {
		$doc = $this->twoModuleExport();

		$nodes = self::applicationNodes($doc, 'id-swc-view-view-1', 'id-node-1');
		$this->assertCount(expectedCount: 1, haystack: $nodes);
		$this->assertSame(expected: 'id-swc-app-m-1', actual: (string) $nodes[0]['elementRef']);

		$connection = $doc->xpath('//a:view[@identifier="id-swc-view-view-1"]//a:connection[@relationshipRef="id-swc-rel-m-1-el-1"]')[0];
		$this->assertSame(expected: [(string) $nodes[0]['identifier'], 'id-node-1'], actual: [(string) $connection['source'], (string) $connection['target']]);
	}//end testAViewCopyPlotsTheApplicationInsideItsComponentNode()

	/**
	 * An application mapped to two components appears inside each component's node, each node with its own identifier.
	 *
	 * @return void
	 */
	public function testAnApplicationAppearsInEveryMappedComponentOfTheView(): void {
		$doc = $this->twoModuleExport();

		$first  = self::applicationNodes($doc, 'id-swc-view-view-1', 'id-node-1');
		$second = self::applicationNodes($doc, 'id-swc-view-view-1', 'id-node-2');
		$this->assertCount(expectedCount: 1, haystack: $second);
		$this->assertNotSame(expected: (string) $first[0]['identifier'], actual: (string) $second[0]['identifier']);

		$nodeIds = array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:view[@identifier="id-swc-view-view-1"]//a:node[@identifier]'));
		$this->assertSame(expected: $nodeIds, actual: array_values(array_unique($nodeIds)));
	}//end testAnApplicationAppearsInEveryMappedComponentOfTheView()

	/**
	 * A view with nothing mapped is copied as it was, under its own new identifier and name.
	 *
	 * @return void
	 */
	public function testAViewWithoutMappedComponentsIsCopiedUnchanged(): void {
		$doc = $this->twoModuleExport();

		$copy = $doc->xpath('//a:view[@identifier="id-swc-view-view-2"]')[0];
		$this->assertSame(expected: 'Empty view Zeist', actual: (string) $copy->name);
		$this->assertCount(expectedCount: 0, haystack: $doc->xpath('//a:view[@identifier="id-swc-view-view-2"]//a:node | //a:view[@identifier="id-swc-view-view-2"]//a:connection'));
	}//end testAViewWithoutMappedComponentsIsCopiedUnchanged()

	/**
	 * The original views stay in the model untouched, next to their copies.
	 *
	 * @return void
	 */
	public function testTheOriginalViewsStayNextToTheirCopies(): void {
		$doc = $this->twoModuleExport();

		$ids = array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:view[@identifier]'));
		$this->assertSame(expected: ['id-view-1', 'view-2', 'id-swc-view-view-1', 'id-swc-view-view-2'], actual: $ids);
		$original = $doc->xpath('//a:view[@identifier="id-view-1"]')[0];
		$this->assertCount(expectedCount: 0, haystack: $doc->xpath('//a:view[@identifier="id-view-1"]//a:node[starts-with(@identifier, "id-swc-")]'));
		$this->assertSame(expected: 'Overview', actual: (string) $original->name);
	}//end testTheOriginalViewsStayNextToTheirCopies()

	/**
	 * Every connection the export adds has its own identifier, and the same ones come back on the next export.
	 *
	 * @return void
	 */
	public function testAddedConnectionIdentifiersAreUniqueAndStable(): void {
		$ids = static fn (SimpleXMLElement $doc): array => array_map(static fn (SimpleXMLElement $node): string => (string) $node['identifier'], $doc->xpath('//a:connection[starts-with(@identifier, "id-swc-conn-")]'));

		$first = $ids($this->twoModuleExport());
		$this->assertContains(needle: 'id-swc-conn-m-1-el-1', haystack: $first);
		$this->assertSame(expected: $first, actual: array_values(array_unique($first)));
		$this->assertSame(expected: $first, actual: $ids($this->twoModuleExport()));
	}//end testAddedConnectionIdentifiersAreUniqueAndStable()

	/**
	 * Without the module option and without participations the export adds no applications.
	 *
	 * @return void
	 */
	public function testNoOptionsAddNoApplications(): void {
		$xml = $this->service()->exportOrganizationArchiMateXml(
			objectService: $this->objects(),
			registerId: 7,
			schemaIdMap: $this->schemaIdMap,
			orgName: 'Gemeente Test',
			orgUuid: 'org-uuid',
			gebruikData: [['module' => 'm-1', 'usedForReferenceComponents' => ['el-1']]],
			modulesData: [],
			deelnamesData: [],
			options: ['modules' => false, 'deelnames' => true]
		);

		$this->assertSame(expected: ['id-el-1', 'id-el-2', 'el-3', 'id-el-4', 'id-el-5'], actual: self::identifiers(xml: $xml, tag: 'element'));
		$this->assertSame(expected: ['id-rel-1', 'rel-2'], actual: self::identifiers(xml: $xml, tag: 'relationship'));
	}//end testNoOptionsAddNoApplications()
}//end class
