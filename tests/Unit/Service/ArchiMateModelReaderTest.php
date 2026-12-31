<?php

/**
 * Unit tests for ArchiMateModelReader.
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
 *
 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-001-stackiq-shall-compare-two-exchange-files-by-identifier-per-category
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use InvalidArgumentException;
use OCA\Stackiq\Service\ArchiMateModelReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The reader turns an exchange file into the categories the round-trip check compares.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateModelReader::class)]
class ArchiMateModelReaderTest extends TestCase {

	/**
	 * A small model with one of each category.
	 */
	private const MODEL = <<<'XML'
<?xml version="1.0" encoding="UTF-8"?>
<model xmlns="http://www.opengroup.org/xsd/archimate/3.0/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">
  <elements>
    <element identifier="e1" xsi:type="ApplicationComponent">
      <name xml:lang="nl">Zaaksysteem</name>
      <name xml:lang="en">Case system</name>
      <documentation>Handles cases</documentation>
      <properties><property propertyDefinitionRef="pd1"><value>gold</value></property></properties>
    </element>
    <element identifier="e2" xsi:type="DataObject"><name>Case</name></element>
  </elements>
  <relationships>
    <relationship identifier="r1" xsi:type="Access" source="e1" target="e2"><name>reads</name></relationship>
  </relationships>
  <propertyDefinitions>
    <propertyDefinition identifier="pd1" type="string"><name>Tier</name></propertyDefinition>
  </propertyDefinitions>
  <organizations>
    <item><label>Business</label>
      <item><label>Apps</label><item identifierRef="e2"/><item identifierRef="e1"/><item identifierRef="e1"/></item>
    </item>
  </organizations>
  <views>
    <diagrams>
      <view identifier="v1" viewpoint="Layered"><name>Overview</name>
        <node identifier="n1" elementRef="e1" x="10" y="20" w="120" h="55"><label>Zaak</label>
          <node identifier="n2" elementRef="e2" x="1" y="2" w="3" h="4"/>
        </node>
        <connection identifier="c1" relationshipRef="r1"/>
      </view>
    </diagrams>
  </views>
</model>
XML;

	/**
	 * Elements are keyed by identifier, with the type, every language of the name and the custom property by its definition name.
	 *
	 * @return void
	 */
	public function testElementsCarryTypeNamesDocumentationAndProperties(): void {
		$model = (new ArchiMateModelReader())->read(xml: self::MODEL);

		$this->assertSame(expected: ['e1', 'e2'], actual: array_keys($model['elements']));
		$this->assertSame(
			expected: [
				'name' => 'en:Case system | nl:Zaaksysteem',
				'fields' => [
					'type' => 'ApplicationComponent',
					'name' => 'en:Case system | nl:Zaaksysteem',
					'documentation' => 'Handles cases',
					'property:Tier' => 'gold',
				],
			],
			actual: $model['elements']['e1']
		);
		$this->assertSame(expected: 'Case', actual: $model['elements']['e2']['name']);
	}//end testElementsCarryTypeNamesDocumentationAndProperties()

	/**
	 * Relationships and property definitions are read with their own fields.
	 *
	 * @return void
	 */
	public function testRelationshipsAndPropertyDefinitions(): void {
		$model = (new ArchiMateModelReader())->read(xml: self::MODEL);

		$this->assertSame(
			expected: ['type' => 'Access', 'source' => 'e1', 'target' => 'e2', 'name' => 'reads'],
			actual: $model['relationships']['r1']['fields']
		);
		$this->assertSame(
			expected: ['pd1' => ['name' => 'Tier', 'fields' => ['name' => 'Tier', 'type' => 'string']]],
			actual: $model['propertyDefinitions']
		);
	}//end testRelationshipsAndPropertyDefinitions()

	/**
	 * A view lists its node and connection references as sorted sets; nodes keep parent, position and size.
	 *
	 * @return void
	 */
	public function testViewsAndViewNodes(): void {
		$model = (new ArchiMateModelReader())->read(xml: self::MODEL);

		$this->assertSame(
			expected: ['name' => 'Overview', 'viewpoint' => 'Layered', 'nodes' => 'e1,e2', 'connections' => 'r1'],
			actual: $model['views']['v1']['fields']
		);
		$this->assertSame(
			expected: ['view' => 'v1', 'elementRef' => 'e1', 'parent' => '', 'position' => '10,20', 'size' => '120x55'],
			actual: $model['viewNodes']['n1']['fields']
		);
		$this->assertSame(expected: 'Zaak', actual: $model['viewNodes']['n1']['name']);
		$this->assertSame(expected: 'n1', actual: $model['viewNodes']['n2']['fields']['parent']);
		$this->assertSame(expected: 'e2', actual: $model['viewNodes']['n2']['name']);
	}//end testViewsAndViewNodes()

	/**
	 * Organization folders are keyed by their label path and list the items directly under them without doubles.
	 *
	 * @return void
	 */
	public function testOrganizationsAreKeyedByLabelPath(): void {
		$model = (new ArchiMateModelReader())->read(xml: self::MODEL);

		$this->assertSame(expected: ['Business', 'Business / Apps'], actual: array_keys($model['organizations']));
		$this->assertSame(expected: ['items' => 'e1,e2'], actual: $model['organizations']['Business / Apps']['fields']);
		$this->assertSame(expected: ['items' => ''], actual: $model['organizations']['Business']['fields']);
	}//end testOrganizationsAreKeyedByLabelPath()

	/**
	 * The result has every category, in report order, and nothing else.
	 *
	 * @return void
	 */
	public function testEveryCategoryIsPresentInReportOrder(): void {
		$model = (new ArchiMateModelReader())->read(xml: '<model/>');

		$this->assertSame(expected: ArchiMateModelReader::CATEGORIES, actual: array_keys($model));
		foreach ($model as $category) {
			$this->assertSame(expected: [], actual: $category);
		}
	}//end testEveryCategoryIsPresentInReportOrder()

	/**
	 * A property whose definition is unknown keeps the reference as its name.
	 *
	 * @return void
	 */
	public function testAPropertyWithoutDefinitionKeepsItsReference(): void {
		$xml   = '<model xmlns="x"><elements><element identifier="e"><name>A</name>'
			. '<properties><property propertyDefinitionRef="pdX"><value>1</value></property></properties>'
			. '</element></elements></model>';
		$model = (new ArchiMateModelReader())->read(xml: $xml);

		$this->assertSame(expected: '1', actual: $model['elements']['e']['fields']['property:pdX']);
	}//end testAPropertyWithoutDefinitionKeepsItsReference()

	/**
	 * Something that is not XML is refused with the file's label in the message.
	 *
	 * @return void
	 */
	public function testNonXmlIsRefusedWithTheLabel(): void {
		$this->expectException(exception: InvalidArgumentException::class);
		$this->expectExceptionMessage(message: 'The export is not an ArchiMate exchange file.');

		(new ArchiMateModelReader())->read(xml: 'not xml', label: 'export');
	}//end testNonXmlIsRefusedWithTheLabel()

	/**
	 * An empty file is refused the same way.
	 *
	 * @return void
	 */
	public function testEmptyFileIsRefused(): void {
		$this->expectException(exception: InvalidArgumentException::class);

		(new ArchiMateModelReader())->read(xml: "  \n");
	}//end testEmptyFileIsRefused()
}//end class
