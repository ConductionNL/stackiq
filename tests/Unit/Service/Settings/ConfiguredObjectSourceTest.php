<?php

/**
 * Unit tests for ConfiguredObjectSource: the register, schema and object
 * service of an object type, or a RuntimeException naming what is missing.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\ConfiguredObjectSource;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Tests for ConfiguredObjectSource.
 */
class ConfiguredObjectSourceTest extends TestCase {

	/**
	 * A reader configured with the given ids and object service.
	 *
	 * @param int|null                    $register      The register id.
	 * @param int|null                    $schema        The schema id.
	 * @param ObjectServiceInterface|null $objectService The object service.
	 *
	 * @return RegisterConfigReaderInterface
	 */
	private function config(?int $register, ?int $schema, ?ObjectServiceInterface $objectService): RegisterConfigReaderInterface {
		$config = $this->createMock(RegisterConfigReaderInterface::class);
		$config->method('getRegisterIdForObjectType')->with('contactPerson')->willReturn($register);
		$config->method('getSchemaIdForObjectType')->with('contactPerson')->willReturn($schema);
		$config->method('getObjectService')->willReturn($objectService);

		return $config;
	}//end config()

	/**
	 * All three configured: returned as they are.
	 *
	 * @return void
	 */
	public function testReturnsTheConfiguredSource(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);

		$source = ConfiguredObjectSource::forObjectType(
			config: $this->config(register: 3, schema: 7, objectService: $objectService),
			objectType: 'contactPerson',
			label: 'contact person'
		);

		$this->assertSame(['register' => 3, 'schema' => 7, 'objectService' => $objectService], $source);
	}//end testReturnsTheConfiguredSource()

	/**
	 * The three ways one part can be missing.
	 *
	 * @return array<string, array{bool, bool, bool}>
	 */
	public static function missingParts(): array {
		return [
			'no register'       => [false, true, true],
			'no schema'         => [true, false, true],
			'no object service' => [true, true, false],
		];
	}//end missingParts()

	/**
	 * Any missing part throws, and the message names the object type by its label.
	 *
	 * @param bool $hasRegister      Whether the register is configured.
	 * @param bool $hasSchema        Whether the schema is configured.
	 * @param bool $hasObjectService Whether the object service is available.
	 *
	 * @return void
	 */
	#[DataProvider('missingParts')]
	public function testThrowsWhenAPartIsMissing(bool $hasRegister, bool $hasSchema, bool $hasObjectService): void {
		$objectService = null;
		if ($hasObjectService === true) {
			$objectService = $this->createMock(ObjectServiceInterface::class);
		}

		$config = $this->config(
			register: $hasRegister === true ? 3 : null,
			schema: $hasSchema === true ? 7 : null,
			objectService: $objectService
		);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The contact person register or schema is not configured.');

		ConfiguredObjectSource::forObjectType(config: $config, objectType: 'contactPerson', label: 'contact person');
	}//end testThrowsWhenAPartIsMissing()
}//end class
