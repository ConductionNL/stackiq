<?php

/**
 * Unit tests for LegacyCatalogueOpenRegister's guards.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueOpenRegister;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Who may create usages, and the mapping engine, when OpenRegister cannot answer.
 *
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 */
#[CoversClass(\OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueOpenRegister::class)]
#[UsesClass(\OCA\Stackiq\Exception\CmdbImportException::class)]
final class LegacyCatalogueOpenRegisterTest extends TestCase {

	/**
	 * The service with the given usage schema, OpenRegister presence, container and logger.
	 *
	 * @param int|null             $usageSchema The usage schema id the settings know, or null.
	 * @param bool                 $installed   Whether OpenRegister is installed.
	 * @param ContainerInterface   $container   The container.
	 * @param LoggerInterface|null $logger      The logger; null is a mock nobody checks.
	 *
	 * @return LegacyCatalogueOpenRegister
	 */
	private function openRegister(?int $usageSchema, bool $installed, ContainerInterface $container, ?LoggerInterface $logger = null): LegacyCatalogueOpenRegister {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getSchemaIdForObjectType')->willReturnCallback(
			static fn (string $objectType): ?int => ($objectType === 'usage' ? $usageSchema : null)
		);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('isInstalled')->with('openregister')->willReturn($installed);

		return new LegacyCatalogueOpenRegister(
			container: $container,
			appManager: $apps,
			settingsService: $settings,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end openRegister()

	/**
	 * Without a usage schema, or without OpenRegister, nobody may create usages and OpenRegister is not asked.
	 *
	 * @return void
	 */
	public function testWithoutAUsageSchemaOrOpenRegisterNobodyMayCreateUsages(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertFalse($this->openRegister(usageSchema: null, installed: true, container: $container)->mayCreateUsages());
		$this->assertFalse($this->openRegister(usageSchema: 0, installed: true, container: $container)->mayCreateUsages());
		$this->assertFalse($this->openRegister(usageSchema: 14, installed: false, container: $container)->mayCreateUsages());
	}//end testWithoutAUsageSchemaOrOpenRegisterNobodyMayCreateUsages()

	/**
	 * A permission check that fails answers no, and is logged with its message.
	 *
	 * @return void
	 */
	public function testAFailingPermissionCheckAnswersNo(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())
			->method('get')
			->with(LegacyCatalogueOpenRegister::SCHEMA_MAPPER)
			->willThrowException(new RuntimeException('schema 14 not found'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('warning')
			->with('LegacyCatalogueOpenRegister: the permission check failed', ['exception' => 'schema 14 not found']);

		$this->assertFalse($this->openRegister(usageSchema: 14, installed: true, container: $container, logger: $logger)->mayCreateUsages());
	}//end testAFailingPermissionCheckAnswersNo()

	/**
	 * Without OpenRegister there is no mapping engine: MAPPING_UNAVAILABLE, a 503.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheMappingIsUnavailable(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		try {
			$this->openRegister(usageSchema: 14, installed: false, container: $container)->engine();
			$this->fail('an engine without OpenRegister');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::MAPPING_UNAVAILABLE, $e->getErrorCode());
			$this->assertSame(503, $e->getHttpStatus());
		}
	}//end testWithoutOpenRegisterTheMappingIsUnavailable()
}//end class
