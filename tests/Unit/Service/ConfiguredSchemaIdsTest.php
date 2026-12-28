<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\ConfiguredSchemaIds;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reading schema ids from the AMEF JSON config and from the voorzieningen config.
 */
#[CoversClass(\OCA\Stackiq\Service\Settings\ConfiguredSchemaIds::class)]
final class ConfiguredSchemaIdsTest extends TestCase {

	/**
	 * Build the reader over a stored AMEF config value.
	 *
	 * @param string $amefConfig The stored amef_config value.
	 *
	 * @return ConfiguredSchemaIds
	 */
	private function ids(string $amefConfig): ConfiguredSchemaIds {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($amefConfig);

		return new ConfiguredSchemaIds($config, $this->createMock(LoggerInterface::class));
	}//end ids()

	/**
	 * An empty or default config has no id.
	 *
	 * @return void
	 */
	public function testAnEmptyAmefConfigHasNoId(): void {
		self::assertNull($this->ids('{}')->fromAmef('model'));
		self::assertNull($this->ids('')->fromAmef('model'));
	}//end testAnEmptyAmefConfigHasNoId()

	/**
	 * A value that is not a JSON object has no id.
	 *
	 * @return void
	 */
	public function testInvalidJsonHasNoId(): void {
		self::assertNull($this->ids('not json')->fromAmef('model'));
	}//end testInvalidJsonHasNoId()

	/**
	 * An unknown type, a missing key or an empty id gives null.
	 *
	 * @return void
	 */
	public function testUnknownMissingAndEmptyKeysHaveNoId(): void {
		$ids = $this->ids('{"model_schema":"12","view_schema":""}');

		self::assertNull($ids->fromAmef('nothing'));
		self::assertNull($ids->fromAmef('element'));
		self::assertNull($ids->fromAmef('view'));
	}//end testUnknownMissingAndEmptyKeysHaveNoId()

	/**
	 * A configured key gives its id as an integer.
	 *
	 * @return void
	 */
	public function testAConfiguredKeyGivesItsId(): void {
		self::assertSame(12, $this->ids('{"model_schema":"12"}')->fromAmef('model'));
	}//end testAConfiguredKeyGivesItsId()

	/**
	 * The voorzieningen lookup maps a type to its key and skips unknown or empty ones.
	 *
	 * @return void
	 */
	public function testVoorzieningenLookup(): void {
		$ids = $this->ids('{}');

		self::assertNull($ids->fromVoorzieningen('nothing', ['module_schema' => '5']));
		self::assertNull($ids->fromVoorzieningen('module', []));
		self::assertNull($ids->fromVoorzieningen('module', ['module_schema' => '']));
		self::assertSame(5, $ids->fromVoorzieningen('module', ['module_schema' => '5']));
	}//end testVoorzieningenLookup()
}//end class
