<?php

/**
 * The organisation lookup falls back to OpenRegister's shared projection.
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
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Locks the ORDER of the organisation lookup, which is the whole change.
 *
 * `organization` was the fleet's most persistent slug collision: a schema slug
 * is global per organisation, so this app and opencatalogi both declaring one
 * meant `SchemaMapper::find()` returned whichever row it reached first.
 * OpenRegister's `nc-organisation` projection is the single owner.
 *
 * It resolves LAST. Putting it first was the obvious shape and the wrong one:
 * the projection always exists once OpenRegister ships it, so it would win on
 * an instance that has not yet run `openregister:organisations:adopt`, and that
 * instance's rows still live in the local schema. Every organisation picker
 * would come back empty, with nothing reporting why. The first two tests below
 * are the same lookup with and without a local schema, which is the only way to
 * tell "resolves last" from "resolves at all".
 */
class CatalogueLocatorSharedOrganisationTest extends TestCase {

	/**
	 * App-config values the service under test wrote.
	 *
	 * @var array<string, string>
	 */
	private array $stored = [];

	/**
	 * Build a CatalogueLocator whose config carries the given organisation
	 * schema id, and whose container answers with a schema mapper (or throws).
	 *
	 * @param string|null $localSchemaId The configured `organisatie_schema`, or
	 *                                   null to configure none.
	 * @param int|null    $projectionId  The id the schema mapper returns for
	 *                                   `nc-organisation`, or null for a mapper
	 *                                   that throws (no such schema).
	 * @param bool        $openRegister  Whether OpenRegister is installed.
	 * @param int|null    $directoryId   The id of OpenRegister's `directory`
	 *                                   register, or null for a register
	 *                                   mapper that throws.
	 * @param string|null $prunedId      A configured schema id that no
	 *                                   longer exists, or null.
	 * @param bool        $retired       Whether the instance is already
	 *                                   recorded as migrated.
	 *
	 * @return CatalogueLocator The service under test.
	 */
	private function makeService(
		?string $localSchemaId,
		?int $projectionId,
		bool $openRegister=true,
		?int $directoryId=null,
		?string $prunedId=null,
		bool $retired=false
	): CatalogueLocator {
		$voorzieningen = ['register' => '11'];
		if ($localSchemaId !== null) {
			$voorzieningen['organisatie_schema'] = $localSchemaId;
		}

		$this->stored = [];
		if ($retired === true) {
			$this->stored[SharedOrganisationSchema::RETIRED_KEY] = 'true';
		}

		$config = $this->createMock(IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->stored[$key] = $value;
				return true;
			}
		);
		$config->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default='') use ($voorzieningen): string {
				if ($key === 'voorzieningen_config') {
					return json_encode($voorzieningen);
				}

				if (array_key_exists(key: $key, array: $this->stored) === true) {
					return $this->stored[$key];
				}

				return $default;
			}
		);
		$config->method('hasKey')->willReturn(true);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(
			$openRegister === true ? ['openregister'] : []
		);
		$appManager->method('isInstalled')->willReturn($openRegister);
		// Comfortably above MIN_OPENREGISTER_VERSION, so the version compare in
		// isOpenRegisterInstalled() is not what these tests are measuring.
		$appManager->method('getAppVersion')->willReturn('99.0.0');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($projectionId, $directoryId, $prunedId): object {
				if ($id === 'OCA\OpenRegister\Db\RegisterMapper') {
					return $this->registerMapper(directoryId: $directoryId);
				}

				if ($id !== 'OCA\OpenRegister\Db\SchemaMapper') {
					throw new \RuntimeException('unexpected service '.$id);
				}

				if ($projectionId === null) {
					// What an OpenRegister with no such schema actually does:
					// `find()` throws rather than returning null.
					throw new \RuntimeException('schema not found');
				}

				$schema = new class($projectionId) {

					/**
					 * @param int $id The schema id.
					 */
					public function __construct(private int $id) {
					}

					/**
					 * @return int The schema id.
					 */
					public function getId(): int {
						return $this->id;
					}
				};

				return new class($schema, $prunedId) {

					/**
					 * @param object      $schema   The schema to answer with.
					 * @param string|null $prunedId An id that no longer exists, or null.
					 */
					public function __construct(private object $schema, private ?string $prunedId) {
					}

					/**
					 * @param int|string $slug The id or slug looked up.
					 *
					 * @return object The schema.
					 */
					public function find(int|string $slug): object {
						if ($this->prunedId !== null && (string)$slug === $this->prunedId) {
							throw new \OCP\AppFramework\Db\DoesNotExistException('no such schema');
						}

						return $this->schema;
					}
				};
			}
		);

		return new CatalogueLocator(
			config: $config,
			appManager: $appManager,
			container: $container,
			logger: $this->createMock(LoggerInterface::class)
		);

	}//end makeService()

	/**
	 * A register mapper that answers `directory` with an id, or throws.
	 *
	 * @param int|null $directoryId The id, or null to throw.
	 *
	 * @return object The mapper.
	 */
	private function registerMapper(?int $directoryId): object {
		return new class($directoryId) {

			/**
			 * @param int|null $directoryId The id, or null to throw.
			 */
			public function __construct(private ?int $directoryId) {
			}

			/**
			 * @param string $slug The slug looked up.
			 *
			 * @return object The register.
			 */
			public function find(string $slug): object {
				if ($this->directoryId === null || $slug !== 'directory') {
					throw new \RuntimeException('register not found');
				}

				return new class($this->directoryId) {

					/**
					 * @param int $id The register id.
					 */
					public function __construct(private int $id) {
					}

					/**
					 * @return int The register id.
					 */
					public function getId(): int {
						return $this->id;
					}
				};
			}
		};

	}//end registerMapper()

	/**
	 * On the shared projection an organisation lives in OpenRegister's
	 * `directory` register: pairing this app's register with the projection's
	 * schema finds nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-finds-a-shared-organisation-in-the-register-that-serves-it
	 */
	public function testOnTheProjectionTheRegisterIsTheDirectory(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: 777, directoryId: 5);

		$this->assertSame(expected: 5, actual: $service->getRegisterIdForObjectType(objectType: 'organization'));

	}//end testOnTheProjectionTheRegisterIsTheDirectory()

	/**
	 * With a local schema the register stays this app's.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-finds-a-shared-organisation-in-the-register-that-serves-it
	 */
	public function testWithALocalSchemaTheRegisterStaysThisApps(): void {
		$service = $this->makeService(localSchemaId: '39', projectionId: 777, directoryId: 5);

		$this->assertSame(expected: 11, actual: $service->getRegisterIdForObjectType(objectType: 'organization'));

	}//end testWithALocalSchemaTheRegisterStaysThisApps()

	/**
	 * Without a `directory` register the lookup answers as it did before.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-finds-a-shared-organisation-in-the-register-that-serves-it
	 */
	public function testWithoutTheDirectoryTheLookupAnswersAsBefore(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: 777);

		$this->assertSame(expected: 11, actual: $service->getRegisterIdForObjectType(objectType: 'organization'));

	}//end testWithoutTheDirectoryTheLookupAnswersAsBefore()

	/**
	 * The voorzieningen register falls back to the catalogue register, never to
	 * the one serving the shared projection: every catalogue object lives there.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-finds-a-shared-organisation-in-the-register-that-serves-it
	 */
	public function testTheVoorzieningenRegisterStaysTheCatalogueOne(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: 777, directoryId: 5);

		$this->assertSame(expected: 5, actual: $service->getRegisterIdForObjectType(objectType: 'organization'));
		$this->assertSame(expected: 11, actual: $service->getVoorzieningenRegisterId());

	}//end testTheVoorzieningenRegisterStaysTheCatalogueOne()

	/**
	 * The voorzieningen register asked first still answers the catalogue register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-finds-a-shared-organisation-in-the-register-that-serves-it
	 */
	public function testTheVoorzieningenRegisterAskedFirstIsTheCatalogueOne(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: 777, directoryId: 5);

		$this->assertSame(expected: 11, actual: $service->getVoorzieningenRegisterId());

	}//end testTheVoorzieningenRegisterAskedFirstIsTheCatalogueOne()

	/**
	 * Another object type never gets the directory register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-reader-finds-a-shared-organisation-in-the-register-that-serves-it
	 */
	public function testAnotherTypeNeverGetsTheDirectory(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: 777, directoryId: 5);

		$this->assertNotSame(expected: 5, actual: $service->getRegisterIdForObjectType(objectType: 'contactPerson'));

	}//end testAnotherTypeNeverGetsTheDirectory()

	/**
	 * An instance that still has its own organisation schema keeps resolving to
	 * it. Its rows live there, and the projection cannot see them.
	 *
	 * @return void
	 */
	public function testALocalSchemaWinsOverTheProjection(): void {
		$service = $this->makeService(localSchemaId: '39', projectionId: 777);

		$this->assertSame(
			39,
			$service->getSchemaIdForObjectType('organization'),
			'the local schema must win while it exists'
		);

	}//end testALocalSchemaWinsOverTheProjection()

	/**
	 * After `prune-retired` the local schema is gone but its id is still in the
	 * config; the lookup then lands on the shared projection, not on the
	 * deleted id.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-organisation-is-openregisters-req-sso-101
	 */
	public function testAPrunedLocalSchemaResolvesToTheProjection(): void {
		$service = $this->makeService(localSchemaId: '39', projectionId: 777, prunedId: '39');

		$this->assertSame(
			expected: 777,
			actual: $service->getSchemaIdForObjectType(objectType: 'organization'),
			message: 'a configured schema that no longer exists must give way to the projection'
		);

	}//end testAPrunedLocalSchemaResolvesToTheProjection()

	/**
	 * With no local schema configured, which is a fresh install or one whose
	 * local schema has been pruned after adoption, the lookup lands on the
	 * shared projection instead of reading as "not configured".
	 *
	 * @return void
	 */
	public function testWithNoLocalSchemaItResolvesToTheProjection(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: 777);

		$this->assertSame(
			777,
			$service->getSchemaIdForObjectType('organization'),
			'with nothing local, the projection answers'
		);

	}//end testWithNoLocalSchemaItResolvesToTheProjection()

	/**
	 * An OpenRegister too old to carry the projection resolves to null rather
	 * than to a fabricated id, so the caller reports "not configured" the way it
	 * did before this fallback existed.
	 *
	 * @return void
	 */
	public function testAMissingProjectionResolvesToNullNotAnError(): void {
		$service = $this->makeService(localSchemaId: null, projectionId: null);

		$this->assertNull(
			$service->getSchemaIdForObjectType('organization'),
			'a missing projection resolves to null'
		);

	}//end testAMissingProjectionResolvesToNullNotAnError()

	/**
	 * Without OpenRegister the projection is not even asked for. The container
	 * mock throws on any other service id, so a lookup that reached it would
	 * surface as an error rather than as this assertion.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheProjectionIsNotConsulted(): void {
		$service = $this->makeService(
			localSchemaId: null,
			projectionId: 777,
			openRegister: false
		);

		$this->assertNull(
			$service->getSchemaIdForObjectType('organization'),
			'no OpenRegister, no projection'
		);

	}//end testWithoutOpenRegisterTheProjectionIsNotConsulted()

	/**
	 * The organisation pages read the shared organisation's register and schema
	 * once organisations resolve to it, and nothing while they are local.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function testThePagesSourceIsTheSharedOrganisationOnlyOnceOrganisationsAreShared(): void {
		$shared = $this->makeService(localSchemaId: null, projectionId: 777, directoryId: 5);
		$this->assertSame(expected: ['register' => 5, 'schema' => 777], actual: $shared->sharedOrganisationSource());

		$local = $this->makeService(localSchemaId: '39', projectionId: 777, directoryId: 5);
		$this->assertNull(actual: $local->sharedOrganisationSource(), message: 'a local schema keeps the pages on this app');

		$noDirectory = $this->makeService(localSchemaId: null, projectionId: 777);
		$this->assertNull(actual: $noDirectory->sharedOrganisationSource(), message: 'no register serves the projection');

	}//end testThePagesSourceIsTheSharedOrganisationOnlyOnceOrganisationsAreShared()


	/**
	 * The first lookup that finds the configured schema gone records the
	 * instance as migrated.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-pruned-schema-marks-the-instance-as-migrated
	 */
	public function testAPrunedSchemaMarksTheInstanceAsMigrated(): void {
		$service = $this->makeService(localSchemaId: '39', projectionId: 777, prunedId: '39');

		$this->assertSame(expected: 777, actual: $service->getSchemaIdForObjectType('organization'));
		$this->assertSame(expected: 'true', actual: ($this->stored[SharedOrganisationSchema::RETIRED_KEY] ?? null));

	}//end testAPrunedSchemaMarksTheInstanceAsMigrated()

	/**
	 * A register import asks before it runs: a pruned schema answers migrated
	 * even when no lookup ran first.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-pruned-schema-marks-the-instance-as-migrated
	 */
	public function testTheImportSeesAPrunedSchemaAsMigrated(): void {
		$service = $this->makeService(localSchemaId: '39', projectionId: 777, prunedId: '39');

		$this->assertTrue(condition: $service->organisationRetired());
		$this->assertSame(expected: 'true', actual: ($this->stored[SharedOrganisationSchema::RETIRED_KEY] ?? null));

	}//end testTheImportSeesAPrunedSchemaAsMigrated()

	/**
	 * After a register import re-created the local schema (id 41, which
	 * exists) and repointed the config, a migrated instance stays on the
	 * projection.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-re-created-local-schema-does-not-take-organisations-back
	 */
	public function testARecreatedLocalSchemaDoesNotTakeOrganisationsBack(): void {
		$service = $this->makeService(localSchemaId: '41', projectionId: 777, retired: true);

		$this->assertTrue(condition: $service->organisationRetired());
		$this->assertSame(expected: 777, actual: $service->getSchemaIdForObjectType('organization'));

	}//end testARecreatedLocalSchemaDoesNotTakeOrganisationsBack()

	/**
	 * An existing local schema, or none at all, is not a migration.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-fresh-or-un-migrated-instance-is-unchanged
	 */
	public function testAFreshOrUnmigratedInstanceIsNotMigrated(): void {
		$unmigrated = $this->makeService(localSchemaId: '39', projectionId: 777);
		$this->assertFalse(condition: $unmigrated->organisationRetired());
		$this->assertSame(expected: 39, actual: $unmigrated->getSchemaIdForObjectType('organization'));
		$this->assertArrayNotHasKey(key: SharedOrganisationSchema::RETIRED_KEY, array: $this->stored);

		$fresh = $this->makeService(localSchemaId: null, projectionId: 777);
		$this->assertFalse(condition: $fresh->organisationRetired());
		$this->assertArrayNotHasKey(key: SharedOrganisationSchema::RETIRED_KEY, array: $this->stored);

	}//end testAFreshOrUnmigratedInstanceIsNotMigrated()

	/**
	 * Without the projection a gone schema is not a migration: nothing to move to.
	 *
	 * @return void
	 */
	public function testWithoutTheProjectionAGoneSchemaIsNotAMigration(): void {
		$service = $this->makeService(localSchemaId: '39', projectionId: null);

		$this->assertFalse(condition: $service->organisationRetired());
		$this->assertArrayNotHasKey(key: SharedOrganisationSchema::RETIRED_KEY, array: $this->stored);

	}//end testWithoutTheProjectionAGoneSchemaIsNotAMigration()

}//end class
