<?php

/**
 * Tests for ModuleComplianceService when OpenRegister's object service cannot
 * be built: reading a module's compliance objects and writing its standards
 * both log the failure and rethrow, so the caller never syncs half a module.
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

use OCA\Stackiq\Service\ModuleComplianceService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;

/**
 * Pins the missing-object-service paths of the compliance sync.
 */
#[CoversClass(\OCA\Stackiq\Service\ModuleComplianceService::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleCompliance\BulkSyncResults::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleCompliance\ModuleStandardsWriter::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleCompliance\StandardVersionCollector::class)]
final class ModuleComplianceServiceNoObjectServiceTest extends TestCase {

	/**
	 * Every log line as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build the service over a container that cannot build the object service.
	 *
	 * @return ModuleComplianceService
	 */
	private function service(): ModuleComplianceService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no openregister'));

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getSchemaIdForObjectType')->willReturn(7);
		$settings->method('getRegisterIdForObjectType')->with('compliancy')->willReturn(3);
		$settings->expects($this->never())->method('getVoorzieningenConfig');

		$logged = &$this->logged;
		$logger = new class($logged) extends AbstractLogger {
			/**
			 * Build the logger.
			 *
			 * @param array $logged The shared log.
			 */
			public function __construct(private array &$logged) {
			}

			/**
			 * Record a log line.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context=[]): void {
				$this->logged[] = [(string) $level, (string) $message, $context['exception'] ?? null];
			}
		};

		return new ModuleComplianceService(container: $container, settingsService: $settings, logger: $logger);
	}//end service()

	/**
	 * Reading compliance objects without an object service logs and rethrows.
	 *
	 * @return void
	 */
	public function testReadingComplianceWithoutAnObjectServiceRethrows(): void {
		$read = new \ReflectionMethod(ModuleComplianceService::class, 'getComplianceObjectsForModule');
		$read->setAccessible(true);

		try {
			$read->invoke($this->service(), 'module-1');
			$this->fail('Expected the read to throw.');
		} catch (\RuntimeException $e) {
			$this->assertSame('ObjectService not available', $e->getMessage());
		}

		$this->assertSame(
			[
				['error', 'ModuleComplianceService: Failed to get ObjectService', 'no openregister'],
				['error', 'ModuleComplianceService: Failed to get compliance objects for module', 'ObjectService not available'],
			],
			$this->logged
		);
	}//end testReadingComplianceWithoutAnObjectServiceRethrows()

	/**
	 * Writing a module's standards without an object service logs and rethrows before reading the module.
	 *
	 * @return void
	 */
	public function testWritingStandardsWithoutAnObjectServiceRethrows(): void {
		$module = new class {
			/**
			 * Reads of the payload.
			 *
			 * @var int
			 */
			public int $reads = 0;

			/**
			 * The module id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 42;
			}

			/**
			 * The module payload.
			 *
			 * @return array
			 */
			public function getObject(): array {
				$this->reads++;
				return [];
			}
		};

		$write = new \ReflectionMethod(ModuleComplianceService::class, 'updateModuleStandards');
		$write->setAccessible(true);

		try {
			$write->invoke($this->service(), $module, ['sv-1']);
			$this->fail('Expected the write to throw.');
		} catch (\RuntimeException $e) {
			$this->assertSame('ObjectService not available', $e->getMessage());
		}

		$this->assertSame(0, $module->reads);
		$this->assertSame(
			['error', 'ModuleComplianceService: Failed to update module standaarden', 'ObjectService not available'],
			$this->logged[1]
		);
	}//end testWritingStandardsWithoutAnObjectServiceRethrows()
}//end class
