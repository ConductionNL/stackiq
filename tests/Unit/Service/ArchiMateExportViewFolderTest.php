<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMate\XmlAttribute;
use OCA\Stackiq\Service\ArchiMate\XmlAttributeRun;
use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionClass;

/**
 * Pins how a view lands in the Views folder of the AMEF export: its
 * attributes written once (the xsi type namespaced), its nodes and
 * connections as child elements, and a view without readable data left empty.
 *
 * @spec openspec/specs/archimate-export/spec.md
 */
#[CoversClass(ArchiMateExportService::class)]
#[UsesClass(XmlAttribute::class)]
#[UsesClass(XmlAttributeRun::class)]
final class ArchiMateExportViewFolderTest extends TestCase {

	private const XSI = 'http://www.w3.org/2001/XMLSchema-instance';

	/**
	 * PHP warnings raised while exporting.
	 *
	 * @var list<string>
	 */
	private array $warnings = [];

	/**
	 * Collect PHP warnings, so a duplicate attribute write fails the test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		set_error_handler(
			function (int $errno, string $message): bool {
				$this->warnings[] = $message;
				return true;
			},
			E_WARNING
		);
	}

	/**
	 * Restore the error handler.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		restore_error_handler();
	}

	/**
	 * Build the service without its constructor, with the given logger.
	 *
	 * @param LoggerInterface|null $logger The logger, a silent one by default.
	 *
	 * @return ArchiMateExportService
	 */
	private function makeService(?LoggerInterface $logger = null): ArchiMateExportService {
		$reflection = new ReflectionClass(ArchiMateExportService::class);
		$service    = $reflection->newInstanceWithoutConstructor();
		$property   = $reflection->getProperty('logger');
		$property->setAccessible(true);
		$property->setValue($service, $logger ?? new NullLogger());
		return $service;
	}

	/**
	 * An export root that declares the xsi namespace, as the real export does.
	 *
	 * @return \SimpleXMLElement
	 */
	private function root(): \SimpleXMLElement {
		return new \SimpleXMLElement(
			'<model xmlns="http://www.opengroup.org/xsd/archimate/3.0/" xmlns:xsi="' . self::XSI . '"/>'
		);
	}

	/**
	 * Export the given views and return the single view element.
	 *
	 * @param array                $view    The view as stored.
	 * @param LoggerInterface|null $logger  The logger.
	 *
	 * @return \SimpleXMLElement
	 */
	private function exportOne(array $view, ?LoggerInterface $logger = null): \SimpleXMLElement {
		$xml = $this->root();
		$this->makeService(logger: $logger)->addViewsToXml($xml, [$view]);

		$this->assertCount(1, $xml->folder);
		$this->assertCount(1, $xml->folder[0]->view);
		return $xml->folder[0]->view[0];
	}

	/**
	 * A typed view stored as JSON keeps each attribute once, the xsi type in the
	 * xsi namespace and no stray plain `type` attribute; colon-prefixed parser
	 * artifacts are dropped; its nodes and connections become child elements.
	 *
	 * @return void
	 */
	public function testATypedViewIsWrittenWithEachAttributeOnceAndItsNodesAndConnections(): void {
		$view = $this->exportOne(
			[
				'xml_data' => json_encode(
					[
						'_identifier' => 'id-view-1',
						'_xsi__type'  => 'Diagram',
						'_attributes' => ['viewpoint' => 'Layered', ':viewpoint' => 'Layered', 'identifier' => 'id-view-1'],
						'name'        => 'Applicatielandschap',
						'node'        => [
							['_identifier' => 'n1', '_xsi__type' => 'Element', '_elementRef' => 'e1', '_x' => '10'],
							['_identifier' => 'n2', '_xsi__type' => 'Element', '_elementRef' => 'e2'],
						],
						'connection'  => [
							['_identifier' => 'c1', '_xsi__type' => 'Relationship', '_source' => 'n1', '_target' => 'n2'],
						],
					]
				),
			]
		);

		$this->assertSame([], $this->warnings, 'No attribute is written twice.');
		$this->assertSame(['identifier' => 'id-view-1', 'viewpoint' => 'Layered'], $this->attributes($view));
		$this->assertSame(['type' => 'Diagram'], $this->attributes($view, self::XSI));
		$this->assertSame('Applicatielandschap', (string)$view->name);

		$this->assertCount(2, $view->node);
		$this->assertSame(['identifier' => 'n1', 'elementRef' => 'e1', 'x' => '10'], $this->attributes($view->node[0]));
		$this->assertSame(['type' => 'Element'], $this->attributes($view->node[0], self::XSI));
		$this->assertSame('n2', (string)$view->node[1]['identifier']);

		$this->assertCount(1, $view->connection);
		$this->assertSame(['identifier' => 'c1', 'source' => 'n1', 'target' => 'n2'], $this->attributes($view->connection[0]));
	}

	/**
	 * Plain `identifier` and `xsi:type` keys become attributes too, once, and
	 * the identifier is not also written as a child element.
	 *
	 * @return void
	 */
	public function testPlainIdentifierAndTypeKeysBecomeAttributes(): void {
		$view = $this->exportOne(['properties' => ['xml_data' => ['identifier' => 'id-view-2', 'xsi:type' => 'Diagram', 'name' => 'Plain']]]);

		$this->assertSame([], $this->warnings);
		$this->assertSame(['identifier' => 'id-view-2'], $this->attributes($view));
		$this->assertSame(['type' => 'Diagram'], $this->attributes($view, self::XSI));
		$this->assertCount(0, $view->identifier);
		$this->assertSame('Plain', (string)$view->name);
	}

	/**
	 * When both spellings are present the underscored one wins.
	 *
	 * @return void
	 */
	public function testTheUnderscoredSpellingWinsOverThePlainOne(): void {
		$view = $this->exportOne(
			['_identifier' => 'id-underscored', 'identifier' => 'id-plain', '_xsi__type' => 'Diagram', 'xsi:type' => 'Other']
		);

		$this->assertSame([], $this->warnings);
		$this->assertSame(['identifier' => 'id-underscored'], $this->attributes($view));
		$this->assertSame(['type' => 'Diagram'], $this->attributes($view, self::XSI));
	}

	/**
	 * The view the old debug trace watched for exports like any other view.
	 *
	 * @return void
	 */
	public function testTheTracedViewExportsLikeAnyOther(): void {
		$view = $this->exportOne(
			['xml_data' => ['_identifier' => 'id-1c197dc3-71e5-40dc-8f5d-a96e983b41af', 'node' => [['_identifier' => 'n1']]]]
		);

		$this->assertSame('id-1c197dc3-71e5-40dc-8f5d-a96e983b41af', (string)$view['identifier']);
		$this->assertCount(1, $view->node);
		$this->assertCount(0, $view->connection);
	}

	/**
	 * A view whose stored data is not an array is logged and left as an empty
	 * view element.
	 *
	 * @return void
	 */
	public function testAViewWithoutReadableDataIsLoggedAndLeftEmpty(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'No valid view data found',
			$this->callback(static fn (array $context): bool => $context['view_keys'] === ['xml_data'])
		);

		$view = $this->exportOne(['xml_data' => '"just text"'], $logger);

		$this->assertSame([], $this->attributes($view));
		$this->assertSame(0, $view->count());
	}

	/**
	 * The attributes of an element, in document order.
	 *
	 * @param \SimpleXMLElement $element   The element.
	 * @param string|null       $namespace The namespace URI, null for unqualified attributes.
	 *
	 * @return array<string, string>
	 */
	private function attributes(\SimpleXMLElement $element, ?string $namespace = null): array {
		$attributes = [];
		foreach ($element->attributes($namespace) as $name => $value) {
			$attributes[$name] = (string)$value;
		}

		return $attributes;
	}
}
