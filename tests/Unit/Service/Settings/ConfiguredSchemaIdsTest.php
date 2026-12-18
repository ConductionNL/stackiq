<?php

/**
 * Unit tests for ConfiguredSchemaIds
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\Stackiq\Service\Settings\ConfiguredSchemaIds;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Reads the schema id an object type has in the AMEF or voorzieningen configuration.
 *
 * @covers \OCA\Stackiq\Service\Settings\ConfiguredSchemaIds
 */
final class ConfiguredSchemaIdsTest extends TestCase {

	/**
	 * Build the reader over an AMEF config string.
	 *
	 * @param string $amefConfig The stored amef_config value.
	 *
	 * @return ConfiguredSchemaIds The reader.
	 */
	private function reader(string $amefConfig): ConfiguredSchemaIds {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn($amefConfig);

		return new ConfiguredSchemaIds($config, $this->createMock(LoggerInterface::class));
	}//end reader()

	/**
	 * A mapped object type resolves to its configured id as an integer.
	 *
	 * @return void
	 */
	public function testAmefReturnsTheConfiguredIdForAMappedType(): void {
		$reader = $this->reader('{"model_schema":"41","view_schema":42}');

		self::assertSame(41, $reader->fromAmef('model'));
		self::assertSame(42, $reader->fromAmef('view'));
	}//end testAmefReturnsTheConfiguredIdForAMappedType()

	/**
	 * An empty, missing or unreadable AMEF config yields null.
	 *
	 * @return void
	 */
	public function testAmefReturnsNullWithoutUsableConfig(): void {
		self::assertNull($this->reader('{}')->fromAmef('model'));
		self::assertNull($this->reader('')->fromAmef('model'));
		self::assertNull($this->reader('not json')->fromAmef('model'));
	}//end testAmefReturnsNullWithoutUsableConfig()

	/**
	 * An unmapped type, an absent key and an empty id all yield null.
	 *
	 * @return void
	 */
	public function testAmefReturnsNullForUnmappedAbsentOrEmptyIds(): void {
		$reader = $this->reader('{"model_schema":"","view_schema":7}');

		self::assertNull($reader->fromAmef('unknown-type'));
		self::assertNull($reader->fromAmef('element'));
		self::assertNull($reader->fromAmef('model'));
	}//end testAmefReturnsNullForUnmappedAbsentOrEmptyIds()

	/**
	 * A voorzieningen type resolves through its stored config key.
	 *
	 * @return void
	 */
	public function testVoorzieningenResolvesMappedTypes(): void {
		$reader = $this->reader('{}');
		$config = ['beoordeeling_schema' => '9', 'gebruik_schema' => 12, 'suite_schema' => ''];

		self::assertSame(9, $reader->fromVoorzieningen('software-review', $config));
		self::assertSame(12, $reader->fromVoorzieningen('usage', $config));
		self::assertNull($reader->fromVoorzieningen('suite', $config));
		self::assertNull($reader->fromVoorzieningen('sector', $config));
		self::assertNull($reader->fromVoorzieningen('not-a-type', $config));
	}//end testVoorzieningenResolvesMappedTypes()
}//end class
