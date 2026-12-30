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
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use SimpleXMLElement;

/**
 * What an organisation export keeps of the base model when the organisation has nothing to add.
 *
 * @covers \OCA\Stackiq\Service\ArchiMateExportService
 * @uses \OCA\Stackiq\Service\ArchiMate\XmlAttribute
 * @uses \OCA\Stackiq\Service\ArchiMate\XmlAttributeRun
 * @uses \OCA\Stackiq\Service\ViewOrigin
 * @uses \OCA\Stackiq\Service\SearchBounds
 */
final class ArchiMateOrgExportBaseModelTest extends TestCase {

	private const ARCHIMATE_NS = 'http://www.opengroup.org/xsd/archimate/3.0/';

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
	 * The organisation export of an organisation without mapped modules, as XML text.
	 *
	 * @return string The exported document.
	 */
	private function emptyOrganisationXml(): string {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(
			fn (array $query): array => ($this->stored[($query['@self']['schema'] ?? null)] ?? [])
		);

		return (new ArchiMateExportService(logger: $this->createMock(originalClassName: LoggerInterface::class)))->exportOrganizationArchiMateXml(
			objectService: $objects,
			registerId: 7,
			schemaIdMap: $this->schemaIdMap,
			orgName: 'EmptyOrg',
			orgUuid: 'org-uuid',
			gebruikData: [],
			modulesData: [],
			deelnamesData: [],
			options: ['modules' => true, 'deelnames' => false]
		);
	}//end emptyOrganisationXml()

	/**
	 * The identifiers of one tag, in order.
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
	 * An organisation without mapped modules adds no SWC element, relationship or view copy.
	 *
	 * @return void
	 */
	public function testAnOrganisationWithoutModulesAddsNothingOfItsOwn(): void {
		$xml = $this->emptyOrganisationXml();

		// View copies are made for every view (a view without mapped components is copied unchanged), so views are not counted here.
		foreach (['element', 'relationship', 'node', 'connection'] as $tag) {
			$added = array_filter(self::identifiers(xml: $xml, tag: $tag), static fn (string $id): bool => str_contains($id, 'swc-'));
			$this->assertSame(expected: [], actual: array_values($added), message: $tag);
		}
	}//end testAnOrganisationWithoutModulesAddsNothingOfItsOwn()

	/**
	 * Every base element, relationship, view and property definition survives the organisation export.
	 *
	 * @return void
	 */
	public function testTheBaseModelSurvivesTheOrganisationExport(): void {
		$xml    = $this->emptyOrganisationXml();
		$source = (string) file_get_contents(__DIR__.'/../../data/archimate_golden.xml');

		foreach (['element', 'relationship', 'view', 'propertyDefinition'] as $tag) {
			$kept = self::identifiers(xml: $xml, tag: $tag);
			foreach (self::identifiers(xml: $source, tag: $tag) as $id) {
				$this->assertContains(needle: $id, haystack: $kept, message: $tag);
			}
		}
	}//end testTheBaseModelSurvivesTheOrganisationExport()

	/**
	 * The document parses without errors and declares UTF-8.
	 *
	 * @return void
	 */
	public function testTheExportIsWellFormedUtf8Xml(): void {
		$xml = $this->emptyOrganisationXml();

		$this->assertStringStartsWith(prefix: '<?xml', string: $xml);
		$this->assertMatchesRegularExpression(pattern: '/^<\?xml[^>]*encoding=["\']UTF-8["\']/i', string: $xml);

		$previous = libxml_use_internal_errors(true);
		$parsed   = simplexml_load_string($xml);
		$errors   = libxml_get_errors();
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		$this->assertNotFalse(condition: $parsed);
		$this->assertSame(expected: [], actual: $errors);
	}//end testTheExportIsWellFormedUtf8Xml()
}//end class
