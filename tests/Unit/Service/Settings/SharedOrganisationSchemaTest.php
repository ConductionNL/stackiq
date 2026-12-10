<?php

/**
 * Where organisations resolve once an instance moves to the shared organisation.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\SharedOrganisationSchema;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * SharedOrganisationSchema.
 */
class SharedOrganisationSchemaTest extends TestCase {

	/**
	 * App config values written during a test.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * Build the helper over an OpenRegister whose shared projection has id 777
	 * and where schema 39 no longer exists.
	 *
	 * @param array<string, string> $config      App config values.
	 * @param bool                  $openRegister Whether OpenRegister is installed.
	 *
	 * @return SharedOrganisationSchema The helper under test.
	 */
	private function makeHelper(array $config=[], bool $openRegister=true): SharedOrganisationSchema {
		$this->stored = $config;

		$appConfig = $this->createMock(originalClassName: IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default=''): string {
				return ($this->stored[$key] ?? $default);
			}
		);
		$appConfig->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);

		$mapper = new class {
			/**
			 * Find a schema by id or slug.
			 *
			 * @param int|string $id The id or slug.
			 *
			 * @return object The schema.
			 */
			public function find(int|string $id): object {
				if ($id === 39) {
					throw new DoesNotExistException('gone');
				}

				return new class {
					/**
					 * The schema id.
					 *
					 * @return int The id.
					 */
					public function getId(): int {
						return 777;
					}
				};
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($mapper);

		$locator = $this->createMock(originalClassName: CatalogueLocator::class);
		$locator->method('isOpenRegisterInstalled')->willReturn($openRegister);

		return new SharedOrganisationSchema(
			locator: $locator,
			config: $appConfig,
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end makeHelper()

	/**
	 * A configured schema that still exists is kept, and nothing is marked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function testAnExistingSchemaIsKept(): void {
		$helper = $this->makeHelper();

		$this->assertSame(expected: 12, actual: $helper->resolve(configured: 12));
		$this->assertFalse(condition: $helper->isRetired());
	}//end testAnExistingSchemaIsKept()

	/**
	 * A gone schema switches to the projection and records the retirement.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function testAGoneSchemaSwitchesAndMarks(): void {
		$helper = $this->makeHelper();

		$this->assertSame(expected: 777, actual: $helper->resolve(configured: 39));
		$this->assertTrue(condition: $helper->isRetired());
	}//end testAGoneSchemaSwitchesAndMarks()

	/**
	 * Once retired, the projection wins over a re-created local schema and over nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function testRetiredResolvesToTheProjection(): void {
		$helper = $this->makeHelper(config: [SharedOrganisationSchema::RETIRED_KEY => 'true']);

		$this->assertSame(expected: 777, actual: $helper->resolve(configured: 55));
		$this->assertSame(expected: 777, actual: $helper->resolve(configured: null));
	}//end testRetiredResolvesToTheProjection()

	/**
	 * Without OpenRegister nothing switches and nothing is marked.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function testWithoutOpenRegisterNothingSwitches(): void {
		$helper = $this->makeHelper(openRegister: false);

		$this->assertSame(expected: 39, actual: $helper->resolve(configured: 39));
		$this->assertNull(actual: $helper->schemaId());
		$this->assertFalse(condition: $helper->retired(amefSchemaId: null, voorzieningenConfig: ['organisatie_schema' => '39']));
	}//end testWithoutOpenRegisterNothingSwitches()

	/**
	 * The legacy `organization_schema` key is read when nothing newer names a schema.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-a-register-import-keeps-a-migrated-instance-on-the-shared-organisation-req-sso-105
	 */
	public function testRetiredReadsTheLegacyKey(): void {
		$helper = $this->makeHelper(config: ['organization_schema' => '39']);

		$this->assertTrue(condition: $helper->retired(amefSchemaId: null, voorzieningenConfig: []));
		$this->assertSame(expected: 'true', actual: $this->stored[SharedOrganisationSchema::RETIRED_KEY]);
	}//end testRetiredReadsTheLegacyKey()

	/**
	 * The configured voorzieningen schema wins; with none, the projection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function testConfiguredOrShared(): void {
		$helper = $this->makeHelper();

		$this->assertSame(expected: 12, actual: $helper->configuredOrShared(voorzieningenConfig: ['organisatie_schema' => '12']));
		$this->assertSame(expected: 777, actual: $helper->configuredOrShared(voorzieningenConfig: []));
	}//end testConfiguredOrShared()

	/**
	 * A mapper that answers no schema for the projection slug leaves the id unresolved.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function testAMapperAnsweringNoSchemaYieldsNull(): void {
		$mapper = new class {
			/**
			 * The slug asked for.
			 *
			 * @var string|null
			 */
			public ?string $asked = null;

			/**
			 * No such schema.
			 *
			 * @param int|string $id The id or slug.
			 *
			 * @return null
			 */
			public function find(int|string $id) {
				$this->asked = (string)$id;
				return null;
			}
		};

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->expects($this->once())->method('get')->with('OCA\\OpenRegister\\Db\\SchemaMapper')->willReturn($mapper);

		$locator = $this->createMock(originalClassName: CatalogueLocator::class);
		$locator->method('isOpenRegisterInstalled')->willReturn(true);

		$helper = new SharedOrganisationSchema(
			locator: $locator,
			config: $this->createMock(originalClassName: IAppConfig::class),
			container: $container,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$this->assertNull(actual: $helper->schemaId());
		$this->assertSame(expected: SharedOrganisationSchema::SLUG, actual: $mapper->asked);
	}//end testAMapperAnsweringNoSchemaYieldsNull()
}//end class
