<?php

/**
 * Tests for more XML builders of ArchiMateExportService: properties in every
 * shape the import service stores them, objects carrying their XML as stored
 * xml_data, the property definitions folder, and organisation items whose
 * identifier and labels come in their less common forms.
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
 * Pins the XML written for properties, stored xml_data and organisation items.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateExportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttribute::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttributeRun::class)]
final class ArchiMateExportPropertiesXmlTest extends TestCase {

	private const XML_NS = 'http://www.w3.org/XML/1998/namespace';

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
	 * An empty element in the ArchiMate namespace.
	 *
	 * @param string $name The element name.
	 *
	 * @return \SimpleXMLElement
	 */
	private static function element(string $name): \SimpleXMLElement {
		return new \SimpleXMLElement('<' . $name . ' xmlns="http://www.opengroup.org/xsd/archimate/3.0/"/>');
	}//end element()

	/**
	 * The properties of a node as [ref, value, lang].
	 *
	 * @param \SimpleXMLElement $node The node.
	 *
	 * @return array<int, array{0: string, 1: string, 2: string}>
	 */
	private static function properties(\SimpleXMLElement $node): array {
		$out = [];
		foreach ($node->properties->property as $property) {
			$out[] = [(string) $property['propertyDefinitionRef'], (string) $property->value, (string) $property->value->attributes(self::XML_NS)['lang']];
		}

		return $out;
	}//end properties()

	/**
	 * A list of properties is written in order, whichever key carries the reference, and non-arrays are skipped.
	 *
	 * @return void
	 */
	public function testAListOfPropertiesIsWrittenWithEveryReferenceForm(): void {
		$node = self::element('element');

		self::call(
			'addPropertiesToXml',
			[
				'node' => $node,
				'properties' => [
					['_propertyDefinitionRef' => 'pd-1', 'value' => 'Acme'],
					'not a property',
					['_attributes' => ['propertyDefinitionRef' => 'pd-2', ':propertyDefinitionRef' => 'x', ':bad' => 'y'], 'value' => ['value' => 'Twee', 'xml_lang' => 'nl']],
					['value' => ['_value' => 'Zonder ref', '_xml__lang' => 'en']],
				],
			]
		);

		$this->assertSame(
			[['pd-1', 'Acme', ''], ['pd-2', 'Twee', 'nl'], ['', 'Zonder ref', 'en']],
			self::properties($node)
		);
	}//end testAListOfPropertiesIsWrittenWithEveryReferenceForm()

	/**
	 * A single property object, bare or under `property`, is written as one property; none writes nothing.
	 *
	 * @return void
	 */
	public function testASinglePropertyIsWrittenAndNoneWritesNothing(): void {
		$bare = self::element('element');
		self::call('addPropertiesToXml', ['node' => $bare, 'properties' => ['propertyDefinitionRef' => 'pd-3', 'value' => 7]]);

		$wrapped = self::element('element');
		self::call('addPropertiesToXml', ['node' => $wrapped, 'properties' => ['property' => ['___propertyDefinitionRef' => 'pd-4', 'value' => 'Vier']]]);

		$empty = self::element('element');
		self::call('addPropertiesToXml', ['node' => $empty, 'properties' => []]);

		$this->assertSame([['pd-3', '7', '']], self::properties($bare));
		$this->assertSame([['pd-4', 'Vier', '']], self::properties($wrapped));
		$this->assertCount(0, $empty->children());
	}//end testASinglePropertyIsWrittenAndNoneWritesNothing()

	/**
	 * Stored xml_data, as a JSON string or an array, at the root or under properties, becomes the object's XML.
	 *
	 * @return void
	 */
	public function testStoredXmlDataBecomesTheObjectsXml(): void {
		$folder = self::element('item');

		self::call('addObjectToFolder', ['folder' => $folder, 'object' => ['properties' => ['xml_data' => '{"_identifier":"e-1"}']]]);
		self::call('addObjectToFolder', ['folder' => $folder, 'object' => ['properties' => ['xml_data' => ['_identifier' => 'e-2']]]]);
		self::call('addObjectToFolder', ['folder' => $folder, 'object' => ['xml_data' => '{"_identifier":"e-3"}']]);
		self::call('addObjectToFolder', ['folder' => $folder, 'object' => ['xml_data' => ['_identifier' => 'e-4']]]);
		self::call('addObjectToFolder', ['folder' => $folder, 'object' => ['xml_data' => 'not json']]);

		$identifiers = [];
		foreach ($folder->element as $element) {
			$identifiers[] = (string) $element['identifier'];
		}

		$this->assertSame(['e-1', 'e-2', 'e-3', 'e-4', ''], $identifiers);
	}//end testStoredXmlDataBecomesTheObjectsXml()

	/**
	 * Property definitions are written into their own folder as propertyDefinition children.
	 *
	 * @return void
	 */
	public function testPropertyDefinitionsGetTheirOwnFolder(): void {
		$model = self::element('model');

		(new ArchiMateExportService(logger: new NullLogger()))->addPropertyDefinitionsToXml(
			xml: $model,
			propertyDefinitions: [['_identifier' => 'pd-1']]
		);

		$xml = (string) $model->asXML();
		$this->assertStringContainsString('<propertyDefinition identifier="pd-1"', $xml);
		$this->assertStringContainsString('Property Definitions', $xml);
	}//end testPropertyDefinitionsGetTheirOwnFolder()

	/**
	 * An organisation item takes its identifierRef from _attributes and its labels as strings or a list of strings.
	 *
	 * @return void
	 */
	public function testOrganisationItemLabelsAsStrings(): void {
		$single = self::element('item');
		self::call('addOrganizationItemToXml', ['itemNode' => $single, 'itemData' => ['_attributes' => ['identifierRef' => 'e-1'], 'label' => 'Gemeente']]);

		$list = self::element('item');
		self::call('addOrganizationItemToXml', ['itemNode' => $list, 'itemData' => ['label' => ['Een', 'Twee', 3]]]);

		$this->assertSame('e-1', (string) $single['identifierRef']);
		$this->assertSame(['Gemeente'], array_map('strval', iterator_to_array($single->label, false)));
		$this->assertSame(['Een', 'Twee'], array_map('strval', iterator_to_array($list->label, false)));
	}//end testOrganisationItemLabelsAsStrings()
}//end class
