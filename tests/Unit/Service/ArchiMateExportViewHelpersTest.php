<?php

/**
 * Tests for the model and view helpers of ArchiMateExportService: plain-text
 * long-text children, model metadata from serialisable objects and as flat
 * strings, the existing "Bron" property definition, the SWC view title and
 * view name fallbacks, and the source property added to every property shape.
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
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * Pins the model and view helpers of the export.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateExportService::class)]
final class ArchiMateExportViewHelpersTest extends TestCase {

	private const XML_NS = 'http://www.w3.org/XML/1998/namespace';

	/**
	 * Call a private method of a fresh service.
	 *
	 * @param string $method The method.
	 * @param array  $args   Arguments, by reference where the method takes them so.
	 *
	 * @return mixed
	 */
	private static function call(string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(ArchiMateExportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs(new ArchiMateExportService(logger: new NullLogger()), $args);
	}//end call()

	/**
	 * A serialisable object.
	 *
	 * @param array $data What it serialises to.
	 *
	 * @return object
	 */
	private static function serialisable(array $data): object {
		return new class($data) implements \JsonSerializable {
			/**
			 * Build the object.
			 *
			 * @param array $data The data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * @return array
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end serialisable()

	/**
	 * A plain string becomes a text child; an empty string adds nothing.
	 *
	 * @return void
	 */
	public function testAPlainStringBecomesALongTextChild(): void {
		$parent = new \SimpleXMLElement('<element/>');

		self::call('addLongTextChild', [$parent, 'documentation', 'Beschrijving']);
		self::call('addLongTextChild', [$parent, 'name', '']);

		$this->assertSame('Beschrijving', (string) $parent->documentation);
		$this->assertCount(0, $parent->name);
	}//end testAPlainStringBecomesALongTextChild()

	/**
	 * Model metadata is found in a serialisable object; none answers an empty array.
	 *
	 * @return void
	 */
	public function testModelMetadataComesFromASerialisableObject(): void {
		$model = ['section' => 'model', 'name' => 'GEMMA'];

		$this->assertSame($model, self::call('extractModelMetadata', [[self::serialisable(['section' => 'element']), self::serialisable($model)]]));
		$this->assertSame([], self::call('extractModelMetadata', [[['section' => 'view']]]));
	}//end testModelMetadataComesFromASerialisableObject()

	/**
	 * A flat name and documentation are written as text; a documentation with a language keeps it.
	 *
	 * @return void
	 */
	public function testModelNameAndDocumentationAsTextOrWithLanguage(): void {
		$flat = new \SimpleXMLElement('<model/>');
		self::call('addModelMetadataToXml', [$flat, ['name' => 'GEMMA', 'documentation' => 'Referentiearchitectuur']]);

		$lang = new \SimpleXMLElement('<model/>');
		self::call('addModelMetadataToXml', [$lang, ['xml' => ['documentation' => ['_value' => 'Reference', 'xml_lang' => 'en']]]]);

		$this->assertSame('GEMMA', (string) $flat->name);
		$this->assertSame('Referentiearchitectuur', (string) $flat->documentation);
		$this->assertSame('Reference', (string) $lang->documentation);
		$this->assertSame('en', (string) $lang->documentation->attributes(self::XML_NS)['lang']);
	}//end testModelNameAndDocumentationAsTextOrWithLanguage()

	/**
	 * The xml field wins over the flat field, the first language key the import writes wins,
	 * and a text array without a value leaves its node empty.
	 *
	 * @return void
	 */
	public function testModelNamePrefersTheXmlFieldAndItsFirstLanguageKey(): void {
		$xml = new \SimpleXMLElement(data: '<model/>');
		self::call(
			method: 'addModelMetadataToXml',
			args: [
				$xml,
				[
					'name' => 'Flat',
					'documentation' => 'Flat doc',
					'xml' => [
						'name' => ['_value' => 'GEMMA', 'xml_lang' => 'en', '_xml__lang' => 'nl'],
						'documentation' => ['lang' => 'nl'],
					],
				],
			]
		);

		$this->assertSame(expected: 'GEMMA', actual: (string) $xml->name);
		$this->assertSame(expected: 'nl', actual: (string) $xml->name->attributes(self::XML_NS)['lang']);
		$this->assertSame(expected: 1, actual: $xml->documentation->count());
		$this->assertSame(expected: '', actual: (string) $xml->documentation);
		$this->assertSame(expected: 0, actual: $xml->documentation->attributes(self::XML_NS)->count());
	}//end testModelNamePrefersTheXmlFieldAndItsFirstLanguageKey()

	/**
	 * An existing "Bron" property definition is reused by its identifier; otherwise the fixed id is answered.
	 *
	 * @return void
	 */
	public function testAnExistingSourceDefinitionIsReused(): void {
		$existing = [
			self::serialisable(['section' => 'property_definition', 'xml' => ['name' => ['_value' => 'Andere']]]),
			self::serialisable(['section' => 'property_definition', 'identifier' => 'pd-bron', 'xml' => ['name' => 'Bron']]),
		];
		$none = [['section' => 'property_definition', 'xml' => ['name' => 'Bron']]];

		$this->assertSame('pd-bron', self::call('ensureSourcePropertyDefinition', [&$existing]));
		$this->assertSame('id-swc-propdef-bron', self::call('ensureSourcePropertyDefinition', [&$none]));
	}//end testAnExistingSourceDefinitionIsReused()

	/**
	 * The SWC title is a string property named "Titel view SWC"; other shapes have none.
	 *
	 * @return void
	 */
	public function testTheSwcViewTitle(): void {
		$titled = ['properties' => ['property' => ['_propertyDefinitionRef' => 'pd-1', 'name' => 'Titel view SWC', 'value' => ['_value' => 'Zaken']]]];
		$arrayValue = ['properties' => [['name' => 'Titel view SWC', 'value' => ['nested' => true]], 'skip']];

		$this->assertSame('Zaken', self::call('getViewSwcTitle', [$titled]));
		$this->assertNull(self::call('getViewSwcTitle', [$arrayValue]));
		$this->assertNull(self::call('getViewSwcTitle', [['properties' => 'none']]));
		$this->assertNull(self::call('getViewSwcTitle', [['properties' => [['name' => 'Iets anders', 'value' => 'x']]]]));
	}//end testTheSwcViewTitle()

	/**
	 * A matching property without a value is passed over for the next one, and the name matches in any case.
	 *
	 * @return void
	 */
	public function testTheSwcViewTitleSkipsAPropertyWithoutValue(): void {
		$view = ['properties' => [['name' => 'Titel view SWC'], ['_name' => 'titel VIEW swc', 'value' => 'Later']]];

		$this->assertSame(expected: 'Later', actual: self::call(method: 'getViewSwcTitle', args: [$view]));
	}//end testTheSwcViewTitleSkipsAPropertyWithoutValue()

	/**
	 * The written attributes: the identifier, the relationship attributes by name, type as xsi:type
	 * outside a property definition, and nothing for other keys.
	 *
	 * @return void
	 */
	public function testTheDeclaredAttributesOfARelationship(): void {
		$data = [
			'identifier' => 'id-r1',
			'_attributes' => ['isDirected' => 'true', 'accessType' => 'Read', 'name' => 'not written', 'type' => 'Flow'],
		];

		$this->assertSame(
			expected: ['identifier' => 'id-r1', 'isDirected' => 'true', 'accessType' => 'Read', 'xsi:type' => 'Flow'],
			actual: self::call(method: 'declaredAttributes', args: [$data, false])
		);
		$this->assertSame(
			expected: ['type' => 'string'],
			actual: self::call(method: 'declaredAttributes', args: [['_attributes' => ['xsi:type' => 'string']], true])
		);
	}//end testTheDeclaredAttributesOfARelationship()

	/**
	 * A view is named by its value, its plain name, or "View".
	 *
	 * @return void
	 */
	public function testViewNameFallbacks(): void {
		$this->assertSame('Landschap', self::call('getViewName', [['name' => ['_value' => 'Landschap']]]));
		$this->assertSame('Plat', self::call('getViewName', [['name' => 'Plat']]));
		$this->assertSame('View', self::call('getViewName', [['name' => ['x' => 1]]]));
	}//end testViewNameFallbacks()

	/**
	 * The source property is appended to a single property, a property list, or a properties block without one.
	 *
	 * @return void
	 */
	public function testTheSourcePropertyJoinsEveryPropertyShape(): void {
		$single = self::call('addSourceProperty', [['properties' => ['property' => ['_propertyDefinitionRef' => 'pd-1']]], 'pd-bron']);
		$list = self::call('addSourceProperty', [['properties' => ['property' => [['_propertyDefinitionRef' => 'pd-1'], ['_propertyDefinitionRef' => 'pd-2']]]], 'pd-bron']);
		$other = self::call('addSourceProperty', [['properties' => ['x' => 1]], 'pd-bron']);

		$this->assertSame(['pd-1', 'pd-bron'], array_column($single['properties']['property'], '_propertyDefinitionRef'));
		$this->assertSame(['pd-1', 'pd-2', 'pd-bron'], array_column($list['properties']['property'], '_propertyDefinitionRef'));
		$this->assertSame(['pd-bron'], array_column($other['properties']['property'], '_propertyDefinitionRef'));
	}//end testTheSourcePropertyJoinsEveryPropertyShape()

	/**
	 * A reference component's entries carry the application's partner, and 'Module' and own
	 * for an application without a name or kind, also one that is not among the elements.
	 *
	 * @return void
	 */
	public function testTheReferenceComponentEntriesFallBackToModuleAndOwn(): void {
		$entries = self::call(
			method: 'buildRefCompApps',
			args: [
				[['identifier' => 'id-a', 'kind' => 'shared', 'partner' => 'Gemeente A', 'moduleId' => 'm2']],
				[
					['identifier' => 'id-swc-rel-1', 'source' => 'id-a', 'target' => 'id-rc'],
					['identifier' => 'id-swc-rel-2', 'source' => 'id-unknown', 'target' => 'id-rc'],
				],
			]
		);

		$this->assertSame(
			expected: [
				'id-rc' => [
					['appIdentifier' => 'id-a', 'relIdentifier' => 'id-swc-rel-1', 'name' => 'Module', 'kind' => 'shared', 'partner' => 'Gemeente A'],
					['appIdentifier' => 'id-unknown', 'relIdentifier' => 'id-swc-rel-2', 'name' => 'Module', 'kind' => 'own', 'partner' => null],
				],
			],
			actual: $entries
		);
	}//end testTheReferenceComponentEntriesFallBackToModuleAndOwn()
}//end class
