<?php

/**
 * Unit tests for the legacy configured id lookup and its deprecation warning.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-adopt-or-abstractions/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\Stackiq\Service\Settings\LegacyConfiguredId;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests for LegacyConfiguredId when the resolver is missing.
 *
 * @spec openspec/specs/softwarecatalog-adopt-or-abstractions/spec.md
 */
class LegacyConfiguredIdTest extends TestCase {

	/**
	 * Without the resolver the legacy id is read and one deprecation warning is logged.
	 *
	 * @return void
	 */
	public function testMissingResolverFallsBackAndWarnsOnce(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('99');

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with($this->stringContains('RegisterResolverService is not available'));

		$locator = new LegacyConfiguredId(config: $config, resolver: static fn (): mixed => null, logger: $logger);

		$this->assertSame(99, $locator->find(configKey: 'a_schema'));
		$this->assertSame(99, $locator->find(configKey: 'b_schema'));
	}//end testMissingResolverFallsBackAndWarnsOnce()

	/**
	 * With a resolver present no warning is logged.
	 *
	 * @return void
	 */
	public function testPresentResolverDoesNotWarn(): void {
		$config = $this->createMock(IAppConfig::class);
		$resolver = new class {
			public function lookupId(object $lookup): string {
				return '5';
			}
		};

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');

		$locator = new LegacyConfiguredId(config: $config, resolver: static fn (): mixed => $resolver, logger: $logger);

		$this->assertSame(5, $locator->find(configKey: 'a_schema'));
	}//end testPresentResolverDoesNotWarn()
}//end class
