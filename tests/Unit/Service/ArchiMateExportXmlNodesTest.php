<?php

/**
 * Tests for the XML node builders of ArchiMateExportService that the export
 * golden files do not reach: view nodes with extra (namespaced) attributes, a
 * plain-text label and a view reference; element attributes taken from root
 * fields; and properties written from root fields through the property
 * definition map.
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

use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins the XML the export writes for view nodes and element attributes.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateExportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttribute::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttributeRun::class)]
final class ArchiMateExportXmlNodesTest extends TestCase {

	private const NS = 'http://www.opengroup.org/xsd/archimate/3.0/';

	/**
	 * Call a private method of a fresh service.
	 *
	 * @param string $method The method.
	 * @param array  $args   Named arguments.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(ArchiMateExportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs(new ArchiMateExportService(logger: new NullLogger()), $args);
	}//end call()

	/**
	 * A root element in the ArchiMate namespace with the xsi and xml namespaces declared.
	 *
	 * @param string $name The element name.
	 *
	 * @return \SimpleXMLElement
	 */
	private static function element(string $name): \SimpleXMLElement {
		return new \SimpleXMLElement(
			'<' . $name . ' xmlns="' . self::NS . '" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance"/>'
		);
	}//end element()

	/**
	 * Extra node attributes are written once, namespaced ones in their namespace; a text label and a view reference are kept.
	 *
	 * @return void
	 */
	public function testAViewNodeKeepsExtraAttributesATextLabelAndAViewReference(): void {
		$node = self::element('node');

		self::call(
			'addNodeDataToXmlElement',
			[
				'nodeElement' => $node,
				'nodeData' => [
					'_identifier' => 'n-1',
					'_x' => '10',
					'_attributes' => [
						'identifier' => 'n-1',
						':internal' => 'skip',
						'xml:lang' => 'nl',
						'custom' => 'kept',
					],
					'label' => 'Gemeente',
					'viewRef' => ['_ref' => 'view-2'],
				],
			]
		);

		$attributes = iterator_to_array($node->attributes());
		$this->assertSame(['identifier' => 'n-1', 'x' => '10', 'custom' => 'kept'], array_map('strval', $attributes));
		$this->assertSame('nl', (string) $node->attributes('http://www.w3.org/XML/1998/namespace')['lang']);
		$this->assertSame('Gemeente', (string) $node->label);
		$this->assertSame('view-2', (string) $node->viewRef['ref']);
	}//end testAViewNodeKeepsExtraAttributesATextLabelAndAViewReference()

	/**
	 * The style children come out in the XSD order, a label array becomes a structure, and a single nested node is written like a list.
	 *
	 * @return void
	 */
	public function testStyleChildrenFollowTheXsdOrderAndANestedNodeIsWritten(): void {
		$node = self::element('node');

		self::call(
			'addNodeDataToXmlElement',
			[
				'nodeElement' => $node,
				'nodeData' => [
					'_identifier' => 'n-1',
					'label' => ['_value' => 'Gemeente'],
					'style' => [
						'font' => ['_name' => 'Arial'],
						'fillColor' => ['_r' => '1'],
						'lineColor' => ['_r' => '2'],
						'ignored' => ['_r' => '3'],
					],
					'node' => ['_identifier' => 'n-2'],
				],
			]
		);

		$children = [];
		foreach ($node->style->children(self::NS) as $child) {
			$children[] = $child->getName();
		}

		$this->assertSame(['lineColor', 'fillColor', 'font'], $children);
		$this->assertSame('Gemeente', trim((string) $node->label));
		$this->assertSame('n-2', (string) $node->node['identifier']);
	}//end testStyleChildrenFollowTheXsdOrderAndANestedNodeIsWritten()

	/**
	 * A node writes its xsi:type in the xsi namespace, skips a view reference that is not a structure, and writes each nested node of a list once.
	 *
	 * @return void
	 */
	public function testANodeTypeIsNamespacedAndOnlyStructuredPartsAreNested(): void {
		$node = self::element('node');

		self::call(
			'addNodeDataToXmlElement',
			[
				'nodeElement' => $node,
				'nodeData' => [
					'_xsi__type' => 'Label',
					'viewRef' => 'not-a-structure',
					'node' => [['_identifier' => 'n-2'], 'skipped', ['_identifier' => 'n-3']],
				],
			]
		);

		$this->assertSame('Label', (string) $node->attributes('http://www.w3.org/2001/XMLSchema-instance')['type']);
		$this->assertCount(0, $node->viewRef);
		$this->assertCount(2, $node->node);
		$this->assertSame('n-3', (string) $node->node[1]['identifier']);
	}//end testANodeTypeIsNamespacedAndOnlyStructuredPartsAreNested()

	/**
	 * A view takes its identifier and its xsi:type from the import service's keys, and the declared attributes are not repeated.
	 *
	 * @return void
	 */
	public function testAViewTakesItsIdentifierAndTypeFromTheImportKeys(): void {
		$view = self::element('view');

		self::call(
			'addViewDataToXmlNode',
			[
				'viewNode' => $view,
				'viewData' => [
					'_attributes' => ['viewpoint' => 'layered', ':skip' => 'x'],
					'_identifier' => 'v-1',
					'_xsi__type' => 'Diagram',
					'name' => 'Overzicht',
					'connection' => ['_identifier' => 'c-1'],
				],
			]
		);

		$this->assertSame('v-1', (string) $view['identifier']);
		$this->assertSame('layered', (string) $view['viewpoint']);
		$this->assertSame('Diagram', (string) $view->attributes('http://www.w3.org/2001/XMLSchema-instance')['type']);
		$this->assertSame('c-1', (string) $view->connection['identifier']);
		$this->assertCount(3, iterator_to_array($view->attributes()) + iterator_to_array($view->attributes('http://www.w3.org/2001/XMLSchema-instance')));
	}//end testAViewTakesItsIdentifierAndTypeFromTheImportKeys()

	/**
	 * Parsing duplicates leave the data: keys with several underscores, and an underscore key whose clean name exists; the others stay.
	 *
	 * @return void
	 */
	public function testParsingDuplicatesAreCleanedOutOfAnObject(): void {
		$clean = self::call(
			'cleanObjectDataForXml',
			[
				'object' => [
					'section' => 'element',
					'identifier' => 'id-1',
					'name' => 'Kopie',
					'_name' => 'Kopie',
					'_only' => 'kept',
					'_attributes' => ['x' => '1'],
					'_value' => 'v',
					'___identifier' => 'id-1',
					'Status' => 'Actief',
				],
				'propDefMap' => ['propid-1' => 'Status'],
			]
		);

		$this->assertSame(['name' => 'Kopie', '_only' => 'kept', '_attributes' => ['x' => '1'], '_value' => 'v'], $clean);
	}//end testParsingDuplicatesAreCleanedOutOfAnObject()

	/**
	 * Applications are stacked from the bottom of a reference component node, below the children it has, never above the top margin.
	 *
	 * @return void
	 */
	public function testApplicationsAreStackedInsideAReferenceComponentNode(): void {
		$apps = [
			['appIdentifier' => 'id-a1', 'relIdentifier' => 'id-swc-rel-1', 'kind' => 'own'],
			['appIdentifier' => 'id-a2', 'relIdentifier' => 'id-swc-rel-2', 'kind' => 'own'],
		];
		$connections = [];

		$nodes = self::call(
			'processNodesForInjection',
			[
				'nodes' => [
					['_identifier' => 'id-big', '_elementRef' => 'id-rc', '_w' => '100', '_h' => '80'],
					['_identifier' => 'id-small', '_elementRef' => 'id-rc', '_w' => '50', '_h' => '40'],
					['_identifier' => 'id-busy', '_elementRef' => 'id-rc', '_w' => '100', '_h' => '80', 'node' => [['_identifier' => 'id-existing']]],
				],
				'refCompApps' => ['id-rc' => $apps],
				'newConnections' => &$connections,
			]
		);

		$geometry = static fn (array $node): array => array_map(
			static fn (array $child): array => [$child['_x'], $child['_y'], $child['_w'], $child['_h']],
			$node['node']
		);

		$this->assertSame([['10', '55', '80', '18'], ['10', '35', '80', '18']], $geometry($nodes[0]));
		$this->assertSame([['10', '20', '40', '18'], ['10', '40', '40', '18']], $geometry($nodes[1]));
		$this->assertSame('id-existing', $nodes[2]['node'][0]['_identifier']);
		$busy = $nodes[2];
		$busy['node'] = array_slice($busy['node'], 1);
		$this->assertSame([['10', '35', '80', '18'], ['10', '60', '80', '18']], $geometry($busy));
		$this->assertCount(6, $connections);
		$this->assertSame('id-swc-conn-1', $connections[0]['_identifier']);
		$this->assertSame('id-big', $connections[0]['_target']);
	}//end testApplicationsAreStackedInsideAReferenceComponentNode()

	/**
	 * Three applications in one reference component become three child nodes, inside the parent and stacked without overlap, each with its own connection identifier.
	 *
	 * @return void
	 */
	public function testThreeApplicationsStackInsideTheParentWithoutOverlap(): void {
		$apps = [
			['appIdentifier' => 'id-a1', 'relIdentifier' => 'id-swc-rel-1', 'kind' => 'own'],
			['appIdentifier' => 'id-a2', 'relIdentifier' => 'id-swc-rel-2', 'kind' => 'own'],
			['appIdentifier' => 'id-a3', 'relIdentifier' => 'id-swc-rel-3', 'kind' => 'own'],
		];
		$connections = [];

		$nodes = self::call(
			'processNodesForInjection',
			[
				'nodes'       => [['_identifier' => 'id-parent', '_elementRef' => 'id-rc', '_w' => '100', '_h' => '120']],
				'refCompApps' => ['id-rc' => $apps],
				'newConnections' => &$connections,
			]
		);

		$children = $nodes[0]['node'];
		$this->assertCount(3, $children);

		$boxes = array_map(
			static fn (array $child): array => [(int)$child['_x'], (int)$child['_y'], (int)$child['_w'], (int)$child['_h']],
			$children
		);
		foreach ($boxes as [$x, $y, $w, $h]) {
			$this->assertGreaterThanOrEqual(0, $x);
			$this->assertGreaterThanOrEqual(0, $y);
			$this->assertLessThanOrEqual(100, $x + $w, 'child fits the parent width');
			$this->assertLessThanOrEqual(120, $y + $h, 'child fits the parent height');
		}

		usort($boxes, static fn (array $a, array $b): int => $a[1] <=> $b[1]);
		for ($i = 1; $i < count($boxes); $i++) {
			$this->assertGreaterThanOrEqual($boxes[($i - 1)][1] + $boxes[($i - 1)][3], $boxes[$i][1], 'children do not overlap vertically');
		}

		$identifiers = array_column($connections, '_identifier');
		$this->assertCount(3, $identifiers);
		$this->assertSame($identifiers, array_values(array_unique($identifiers)), 'connection identifiers are unique');
	}//end testThreeApplicationsStackInsideTheParentWithoutOverlap()

	/**
	 * A reference component nested as a single child is found and gets its application, with a
	 * connection from the application node to it; a reference component without an identifier
	 * gets the node but no connection.
	 *
	 * @return void
	 */
	public function testApplicationsAreInjectedIntoNestedNodes(): void {
		$apps        = ['id-rc' => [['appIdentifier' => 'id-a1', 'relIdentifier' => 'id-swc-rel-7', 'kind' => 'own']]];
		$connections = [];

		$nodes = self::call(
			method: 'processNodesForInjection',
			args: [
				'nodes' => [
					['_identifier' => 'id-group', 'node' => ['_identifier' => 'id-inner', '_elementRef' => 'id-rc']],
					['_attributes' => ['elementRef' => 'id-rc']],
				],
				'refCompApps' => $apps,
				'newConnections' => &$connections,
			]
		);

		$inner = $nodes[0]['node'][0];
		$this->assertSame(expected: 'id-inner', actual: $inner['_identifier']);
		$this->assertSame(expected: 'id-swc-node-id-a1-rc', actual: $inner['node'][0]['_identifier']);
		$this->assertSame(expected: 'id-a1', actual: $nodes[1]['node'][0]['_elementRef']);
		$this->assertSame(
			expected: [
				[
					'_identifier' => 'id-swc-conn-7',
					'_relationshipRef' => 'id-swc-rel-7',
					'_source' => 'id-swc-node-id-a1-rc',
					'_target' => 'id-inner',
					'_xsi__type' => 'Relationship',
				],
			],
			actual: $connections
		);
	}//end testApplicationsAreInjectedIntoNestedNodes()

	/**
	 * Root source/target/accessType fields become attributes and a root type becomes the xsi:type.
	 *
	 * @return void
	 */
	public function testRootFieldsBecomeRelationshipAttributes(): void {
		$relationship = self::element('relationship');

		self::call(
			'addCleanDataToXmlNode',
			[
				'node' => $relationship,
				'data' => ['identifier' => 'r-1', 'source' => 'e-1', 'target' => 'e-2', 'accessType' => 'Read', 'type' => 'Access'],
				'sectionName' => 'relationships',
			]
		);

		$this->assertSame(
			['identifier' => 'r-1', 'source' => 'e-1', 'target' => 'e-2', 'accessType' => 'Read'],
			array_map('strval', iterator_to_array($relationship->attributes()))
		);
		$this->assertSame('Access', (string) $relationship->attributes('http://www.w3.org/2001/XMLSchema-instance')['type']);
	}//end testRootFieldsBecomeRelationshipAttributes()

	/**
	 * A property definition takes its root type as a plain type attribute, not an xsi:type.
	 *
	 * @return void
	 */
	public function testAPropertyDefinitionTypeIsAPlainAttribute(): void {
		$definition = self::element('propertyDefinition');

		self::call(
			'addCleanDataToXmlNode',
			['node' => $definition, 'data' => ['identifier' => 'pd-1', 'type' => 'string'], 'sectionName' => 'property_definitions']
		);

		$this->assertSame('string', (string) $definition['type']);
		$this->assertCount(0, $definition->attributes('http://www.w3.org/2001/XMLSchema-instance'));
	}//end testAPropertyDefinitionTypeIsAPlainAttribute()

	/**
	 * An xsi:type declared in `_attributes` wins over the type key and the root type field.
	 *
	 * @return void
	 */
	public function testADeclaredXsiTypeWinsOverTypeKeysAndRootType(): void {
		$element = self::element('element');

		self::call(
			'addCleanDataToXmlNode',
			[
				'node' => $element,
				'data' => ['_attributes' => ['xsi:type' => 'BusinessActor'], 'xsi_type' => 'Other', 'type' => 'Third'],
				'sectionName' => 'elements',
			]
		);

		$this->assertSame('BusinessActor', (string) $element->attributes('http://www.w3.org/2001/XMLSchema-instance')['type']);
	}//end testADeclaredXsiTypeWinsOverTypeKeysAndRootType()

	/**
	 * Without a properties list, root fields named in the definition map are written as properties.
	 *
	 * @return void
	 */
	public function testRootFieldsInTheDefinitionMapAreWrittenAsProperties(): void {
		$element = self::element('element');

		self::call(
			'addCleanDataToXmlNode',
			[
				'node' => $element,
				'data' => ['identifier' => 'e-1', 'leverancier' => 'Acme', 'versie' => 3],
				'sectionName' => 'elements',
				'propertyDefinitionMap' => ['pd-1' => 'leverancier', 'pd-2' => 'versie', 'pd-3' => 'ontbreekt'],
			]
		);

		$written = [];
		foreach ($element->properties->property as $property) {
			$written[(string) $property['propertyDefinitionRef']] = (string) $property->value;
		}

		$this->assertSame(['pd-1' => 'Acme', 'pd-2' => '3'], $written);
	}//end testRootFieldsInTheDefinitionMapAreWrittenAsProperties()
}//end class
