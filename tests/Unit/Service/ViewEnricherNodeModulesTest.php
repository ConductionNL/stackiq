<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\ViewEnricher;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * The modules of a view node: the one the node points at, and a debug line that says which.
 *
 * @spec openspec/specs/view-enrichment-api/spec.md
 */
#[CoversClass(ViewEnricher::class)]
final class ViewEnricherNodeModulesTest extends TestCase {
	/**
	 * Ask a view enricher for the modules of a node.
	 *
	 * @param LoggerInterface $logger  The logger.
	 * @param string          $node    The node's elementRef.
	 * @param array           $modules The modules, by elementRef.
	 *
	 * @return array The modules of the node.
	 */
	private function nodeModules(LoggerInterface $logger, string $node, array $modules): array {
		$enricher = new ViewEnricher(
			$logger,
			$this->createMock(RegisterConfigReaderInterface::class),
			$this->createMock(ViewOpenRegisterAccess::class)
		);

		return (new ReflectionMethod($enricher, 'getNodeModules'))->invoke($enricher, $node, $modules);
	}

	public function testTheModuleOfTheNodeIsReturnedAndNamedInTheLog(): void {
		$logged = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context = []) use (&$logged): void {
				$logged[] = [$message, $context];
			}
		);

		$modules = $this->nodeModules($logger, 'el-1', ['el-1' => ['id' => 'm-1', 'name' => 'Topdesk']]);

		$this->assertSame([['id' => 'm-1', 'name' => 'Topdesk']], $modules);
		$this->assertSame(
			['Found module for node', ['model_node_id' => 'el-1', 'module_id' => 'm-1', 'module_name' => 'Topdesk']],
			end($logged)
		);
	}

	public function testANodeWithoutAModuleHasNone(): void {
		$this->assertSame([], $this->nodeModules($this->createMock(LoggerInterface::class), 'el-2', ['el-1' => ['id' => 'm-1']]));
	}
}
