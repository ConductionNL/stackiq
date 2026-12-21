<?php

/**
 * Unit tests for UsageSource: the catalogue register with its usage and
 * module schemas, refused without OpenRegister or without a register and
 * usage schema.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use Exception;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Settings\UsageSource;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests for UsageSource.
 */
class UsageSourceTest extends TestCase {

	/**
	 * An app manager that reports the given apps as installed.
	 *
	 * @param array<int, string> $apps The installed apps.
	 *
	 * @return IAppManager
	 */
	private function apps(array $apps): IAppManager {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($apps);

		return $appManager;
	}//end apps()

	/**
	 * A configuration reader returning the given voorzieningen config.
	 *
	 * @param array<string, mixed> $voorzieningen The voorzieningen config.
	 *
	 * @return RegisterConfigReaderInterface
	 */
	private function config(array $voorzieningen): RegisterConfigReaderInterface {
		$config = $this->createMock(RegisterConfigReaderInterface::class);
		$config->method('getVoorzieningenConfig')->willReturn($voorzieningen);

		return $config;
	}//end config()

	/**
	 * The ids come back as integers; an unset module schema reads 0.
	 *
	 * @return void
	 */
	public function testReturnsTheIdsAsIntegers(): void {
		$this->assertSame(
			['register' => 4, 'usage' => 9, 'module' => 11],
			UsageSource::fromConfig(
				appManager: $this->apps(['files', 'openregister']),
				config: $this->config(['register' => '4', 'gebruik_schema' => 9, 'module_schema' => '11'])
			)
		);
		$this->assertSame(
			['register' => 4, 'usage' => 9, 'module' => 0],
			UsageSource::fromConfig(
				appManager: $this->apps(['openregister']),
				config: $this->config(['register' => 4, 'gebruik_schema' => 9])
			)
		);
	}//end testReturnsTheIdsAsIntegers()

	/**
	 * Without OpenRegister nothing is read.
	 *
	 * @return void
	 */
	public function testRefusesWithoutOpenRegister(): void {
		$config = $this->createMock(RegisterConfigReaderInterface::class);
		$config->expects($this->never())->method('getVoorzieningenConfig');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('OpenRegister app is not installed');

		UsageSource::fromConfig(appManager: $this->apps(['files']), config: $config);
	}//end testRefusesWithoutOpenRegister()

	/**
	 * The configs that lack the register or the usage schema.
	 *
	 * @return array<string, array{array<string, mixed>}>
	 */
	public static function incompleteConfigs(): array {
		return [
			'no register'     => [['gebruik_schema' => 9, 'module_schema' => 11]],
			'no usage schema' => [['register' => 4, 'module_schema' => 11]],
			'nothing'         => [[]],
		];
	}//end incompleteConfigs()

	/**
	 * Without a register or usage schema the configuration is reported missing.
	 *
	 * @param array<string, mixed> $voorzieningen The voorzieningen config.
	 *
	 * @return void
	 */
	#[DataProvider('incompleteConfigs')]
	public function testRefusesAnIncompleteConfiguration(array $voorzieningen): void {
		$this->expectException(Exception::class);
		$this->expectExceptionMessage(UsageSource::NOT_CONFIGURED);

		UsageSource::fromConfig(appManager: $this->apps(['openregister']), config: $this->config($voorzieningen));
	}//end testRefusesAnIncompleteConfiguration()
}//end class
