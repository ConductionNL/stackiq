<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://stackiq.app
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMateExportService;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The debug lines the export writes for a view: its node and connection counts, and the traced view.
 */
final class ArchiMateExportViewDiagnosticsTest extends TestCase {

	private const TRACED = 'id-1c197dc3-71e5-40dc-8f5d-a96e983b41af';

	/**
	 * Run the diagnostics and return the debug lines as [message, context] pairs.
	 *
	 * @param array $view     The raw view.
	 * @param array $viewData The extracted view data.
	 *
	 * @return array<int, array{0: string, 1: array}>
	 */
	private function logged(array $view, array $viewData): array {
		$lines  = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context = []) use (&$lines): void {
				$lines[] = [$message, $context];
			}
		);

		$method = new \ReflectionMethod(ArchiMateExportService::class, 'logViewDiagnostics');
		$method->invoke(new ArchiMateExportService(logger: $logger), $view, $viewData);

		return $lines;
	}//end logged()

	/**
	 * Counts are taken from lists only; a missing key or a non-list counts as zero.
	 *
	 * @return void
	 */
	public function testTheCountsComeFromListsOnly(): void {
		$lines = $this->logged(view: [], viewData: ['node' => ['a', 'b', 'c'], 'connection' => 'not a list']);

		$this->assertSame(
			[['Processing view with custom logic', ['has_node' => true, 'node_count' => 3, 'has_connection' => true, 'connection_count' => 0]]],
			$lines
		);
	}//end testTheCountsComeFromListsOnly()

	/**
	 * A view without nodes or connections is reported as having none.
	 *
	 * @return void
	 */
	public function testAViewWithoutNodesOrConnectionsCountsZero(): void {
		$lines = $this->logged(view: [], viewData: ['_identifier' => 'id-other']);

		$this->assertSame(
			[['Processing view with custom logic', ['has_node' => false, 'node_count' => 0, 'has_connection' => false, 'connection_count' => 0]]],
			$lines
		);
	}//end testAViewWithoutNodesOrConnectionsCountsZero()

	/**
	 * The traced view is logged first, with its first node, and then counted like any other.
	 *
	 * @return void
	 */
	public function testTheTracedViewIsLoggedWithItsFirstNode(): void {
		$viewData = ['_identifier' => self::TRACED, 'node' => ['first', 'second']];
		$lines    = $this->logged(view: ['raw' => true], viewData: $viewData);

		$this->assertCount(2, $lines);
		$this->assertSame('Found target view with specific ID', $lines[0][0]);
		$this->assertSame(self::TRACED, $lines[0][1]['identifier']);
		$this->assertSame(['raw' => true], $lines[0][1]['raw_view']);
		$this->assertSame($viewData, $lines[0][1]['extracted_view_data']);
		$this->assertSame(['has_node' => true, 'node_count' => 2, 'node_sample' => 'first'], $lines[0][1]['node_analysis']);
		$this->assertSame(2, $lines[1][1]['node_count']);
	}//end testTheTracedViewIsLoggedWithItsFirstNode()

	/**
	 * The traced view without nodes says so.
	 *
	 * @return void
	 */
	public function testTheTracedViewWithoutNodesSaysSo(): void {
		$lines = $this->logged(view: [], viewData: ['_identifier' => self::TRACED]);

		$this->assertSame(
			['has_node' => false, 'node_count' => 0, 'node_sample' => 'NO FIRST NODE'],
			$lines[0][1]['node_analysis']
		);
	}//end testTheTracedViewWithoutNodesSaysSo()
}//end class
