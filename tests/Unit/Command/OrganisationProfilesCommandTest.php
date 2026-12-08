<?php

/**
 * Tests for the organisation profiles command.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Command
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Command;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Command\OrganisationProfilesCommand;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;
use RuntimeException;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * `occ stackiq:organisations:profiles` over fake OpenRegister services.
 *
 * @covers \OCA\Stackiq\Command\OrganisationProfilesCommand
 * @uses \OCA\Stackiq\Command\ObjectPages
 * @uses \OCA\Stackiq\Service\Organisation\OrganisationProfilePlan
 */
class OrganisationProfilesCommandTest extends TestCase {

	/**
	 * Rows per schema id.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	public array $rows = [];

	/**
	 * The saves made: object, schema, uuid and the RBAC flags.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public array $saves = [];

	/**
	 * Whether saves throw.
	 *
	 * @var bool
	 */
	public bool $failSaves = false;

	/**
	 * The slug the local organisation schema id resolves to.
	 *
	 * @var string
	 */
	public string $localSlug = 'organization';

	/**
	 * Whether the profile schema is imported.
	 *
	 * @var bool
	 */
	public bool $profileImported = true;

	/**
	 * Whether the schemas belong to an organisation, so a lookup with the
	 * organisation filter on (as from occ, no active organisation) misses them.
	 *
	 * @var bool
	 */
	public bool $schemasOwnedByOrganisation = false;

	/**
	 * The organisation filter flags the schema lookups were made with.
	 *
	 * @var array<int, bool>
	 */
	public array $lookupFilters = [];

	/**
	 * Whether OpenRegister is installed.
	 *
	 * @var bool
	 */
	public bool $openRegisterInstalled = true;

	/**
	 * OpenRegister's historic-import scope, or null when the contract is absent.
	 *
	 * @var object|null
	 */
	public ?object $keeper = null;

	/**
	 * How many writes ran inside that scope.
	 *
	 * @var int
	 */
	public int $keptWrites = 0;

	/**
	 * Seed one local organisation without a profile and one with a partial profile.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->rows = [
			'7' => [
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente Duin', 'status' => 'Active', 'contactsUid' => 'uid-1'],
				['@self' => ['id' => 'org-2'], 'name' => 'Leverancier BV', 'status' => 'Active', 'registeredBy' => 'Supplier'],
			],
			'9' => [
				['@self' => ['id' => 'prof-2'], 'organization' => 'org-2', 'status' => 'Inactive', 'legacyId' => '5'],
			],
		];
	}//end setUp()

	/**
	 * A dry run reports the writes and saves nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-dry-run-writes-nothing
	 */
	public function testADryRunReportsAndSavesNothing(): void {
		$tester = $this->tester();
		$tester->execute([]);

		self::assertSame(expected: [], actual: $this->saves);
		self::assertStringContainsString(needle: '2 organisations read, 1 profiles to create, 1 to fill (dry run', haystack: $tester->getDisplay());
		self::assertSame(expected: 0, actual: $tester->getStatusCode());
	}//end testADryRunReportsAndSavesNothing()

	/**
	 * From occ no organisation is active: schemas the register import gave an
	 * organisation are still found, because the lookups skip the filter.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function testSchemasOwnedByAnOrganisationAreFoundFromOcc(): void {
		$this->schemasOwnedByOrganisation = true;
		$tester = $this->tester();
		$tester->execute([]);

		self::assertStringNotContainsString(needle: 'is not imported yet', haystack: $tester->getDisplay());
		self::assertStringContainsString(needle: '2 organisations read, 1 profiles to create, 1 to fill (dry run', haystack: $tester->getDisplay());
		self::assertSame(expected: [false, false], actual: $this->lookupFilters);
		self::assertSame(expected: 0, actual: $tester->getStatusCode());
	}//end testSchemasOwnedByAnOrganisationAreFoundFromOcc()

	/**
	 * With --apply the new profile is created and the existing one keeps its values.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-profile-value-is-never-overwritten
	 */
	public function testApplyCreatesAndFillsWithoutRbac(): void {
		$tester = $this->tester();
		$tester->execute(['--apply' => true]);

		self::assertSame(
			expected: [
				[
					'object' => ['organization' => 'org-1', 'contactsUid' => 'uid-1', 'status' => 'Active'],
					'schema' => 9,
					'uuid' => null,
					'rbac' => false,
					'multitenancy' => false,
				],
				[
					'object' => ['organization' => 'org-2', 'status' => 'Inactive', 'legacyId' => '5', 'registeredBy' => 'Supplier'],
					'schema' => 9,
					'uuid' => 'prof-2',
					'rbac' => false,
					'multitenancy' => false,
				],
			],
			actual: $this->saves
		);
		self::assertStringContainsString(needle: '2 written, 0 failed', haystack: $tester->getDisplay());
		self::assertSame(expected: 0, actual: $tester->getStatusCode());
	}//end testApplyCreatesAndFillsWithoutRbac()

	/**
	 * Each write runs in OpenRegister's historic-import scope, so the copied status
	 * (Active) is kept instead of refused by the profile's lifecycle on create.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function testEachWriteKeepsTheStatusItCopies(): void {
		$test         = $this;
		$this->keeper = new class($test) {
			/**
			 * @param OrganisationProfilesCommandTest $test The test that counts.
			 */
			public function __construct(private OrganisationProfilesCommandTest $test) {
			}

			/**
			 * @param callable $operation The write.
			 *
			 * @return mixed What it returned.
			 */
			public function keepingStates(callable $operation): mixed {
				$this->test->keptWrites++;
				return $operation();
			}
		};

		$tester = $this->tester();
		$tester->execute(['--apply' => true]);

		self::assertSame(expected: 2, actual: $this->keptWrites);
		self::assertCount(expectedCount: 2, haystack: $this->saves);
		self::assertSame(expected: 'Active', actual: $this->saves[0]['object']['status']);
		self::assertStringContainsString(needle: '2 written, 0 failed', haystack: $tester->getDisplay());
	}//end testEachWriteKeepsTheStatusItCopies()

	/**
	 * A failed save is counted and fails the run.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function testAFailedSaveFailsTheRun(): void {
		$this->failSaves = true;
		$tester = $this->tester();
		$tester->execute(['--apply' => true]);

		self::assertStringContainsString(needle: '0 written, 2 failed', haystack: $tester->getDisplay());
		self::assertSame(expected: 1, actual: $tester->getStatusCode());
	}//end testAFailedSaveFailsTheRun()

	/**
	 * Once organisations resolve to the shared organisation there is nothing to copy.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-a-migrated-instance-has-nothing-to-copy
	 */
	public function testAMigratedInstanceIsRefused(): void {
		$this->localSlug = 'nc-organisation';
		$tester = $this->tester();
		$tester->execute(['--apply' => true]);

		self::assertSame(expected: [], actual: $this->saves);
		self::assertStringContainsString(needle: 'No local organisation schema', haystack: $tester->getDisplay());
		self::assertSame(expected: 1, actual: $tester->getStatusCode());
	}//end testAMigratedInstanceIsRefused()

	/**
	 * Without the imported profile schema the run says to re-import first.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function testAMissingProfileSchemaIsRefused(): void {
		$this->profileImported = false;
		$tester = $this->tester();
		$tester->execute([]);

		self::assertStringContainsString(needle: 're-import the stackiq register first', haystack: $tester->getDisplay());
		self::assertSame(expected: 1, actual: $tester->getStatusCode());
	}//end testAMissingProfileSchemaIsRefused()

	/**
	 * Without OpenRegister the run refuses before it asks the container for anything.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-are-copied-onto-the-profile-before-the-move-req-sso-103
	 */
	public function testWithoutOpenRegisterTheRunIsRefused(): void {
		$this->openRegisterInstalled = false;
		$tester = $this->tester();
		$tester->execute(['--apply' => true]);

		self::assertSame(expected: [], actual: $this->saves);
		self::assertStringContainsString(needle: 'OpenRegister is not installed', haystack: $tester->getDisplay());
		self::assertSame(expected: 1, actual: $tester->getStatusCode());
	}//end testWithoutOpenRegisterTheRunIsRefused()

	/**
	 * The command over fakes of the settings service, the schema mapper and the object service.
	 *
	 * @return CommandTester The tester.
	 */
	private function tester(): CommandTester {
		$test = $this;

		$settings = new class {
			/**
			 * @param string $objectType The object type.
			 *
			 * @return int The register id.
			 */
			public function getRegisterIdForObjectType(string $objectType): int {
				return 3;
			}

			/**
			 * @param string $objectType The object type.
			 *
			 * @return int The schema id.
			 */
			public function getSchemaIdForObjectType(string $objectType): int {
				return 7;
			}
		};

		$schemaMapper = new class($test) {
			/**
			 * @param OrganisationProfilesCommandTest $test The test.
			 */
			public function __construct(private OrganisationProfilesCommandTest $test) {
			}

			/**
			 * @param int|string             $id            The id or slug.
			 * @param array<int, mixed>|null $_extend       Ignored.
			 * @param bool                   $_rbac         Ignored.
			 * @param bool                   $_multitenancy Whether the organisation filter is on.
			 *
			 * @return object The schema.
			 */
			public function find(int|string $id, ?array $_extend = [], bool $_rbac = true, bool $_multitenancy = true): object {
				$idOrSlug = $id;
				$this->test->lookupFilters[] = $_multitenancy;
				if ($_multitenancy === true && $this->test->schemasOwnedByOrganisation === true) {
					throw new RuntimeException('no such schema for the active organisation');
				}

				if ($idOrSlug === 7) {
					return $this->schema(id: 7, slug: $this->test->localSlug);
				}

				if ($idOrSlug === OrganisationProfilesCommand::PROFILE_SCHEMA && $this->test->profileImported === true) {
					return $this->schema(id: 9, slug: OrganisationProfilesCommand::PROFILE_SCHEMA);
				}

				throw new RuntimeException('no such schema');
			}

			/**
			 * @param int    $id   The id.
			 * @param string $slug The slug.
			 *
			 * @return object A schema with that id and slug.
			 */
			private function schema(int $id, string $slug): object {
				return new class($id, $slug) {
					/**
					 * @param int    $id   The id.
					 * @param string $slug The slug.
					 */
					public function __construct(private int $id, private string $slug) {
					}

					/**
					 * @return int The id.
					 */
					public function getId(): int {
						return $this->id;
					}

					/**
					 * @return string The slug.
					 */
					public function getSlug(): string {
						return $this->slug;
					}
				};
			}
		};

		$objectService = new class($test) {
			/**
			 * The schema the next read is scoped to.
			 *
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param OrganisationProfilesCommandTest $test The test.
			 */
			public function __construct(private OrganisationProfilesCommandTest $test) {
			}

			/**
			 * @param string $register The register.
			 *
			 * @return self Fluent.
			 */
			public function setRegister(string $register): self {
				return $this;
			}

			/**
			 * @param string $schema The schema.
			 *
			 * @return self Fluent.
			 */
			public function setSchema(string $schema): self {
				$this->schema = $schema;
				return $this;
			}

			/**
			 * @param array<string, mixed> $config        The query.
			 * @param bool                 $_rbac         RBAC flag.
			 * @param bool                 $_multitenancy Multitenancy flag.
			 *
			 * @return array<int, array<string, mixed>> The rows.
			 */
			public function findAll(array $config, bool $_rbac = true, bool $_multitenancy = true): array {
				return array_slice(($this->test->rows[$this->schema] ?? []), $config['offset'], $config['limit']);
			}

			/**
			 * @param array<string, mixed> $object        The object.
			 * @param ObjectSaveOptions    $options       The options.
			 * @param bool                 $_rbac         RBAC flag.
			 * @param bool                 $_multitenancy Multitenancy flag.
			 *
			 * @return array<string, mixed> The object.
			 */
			public function saveObject(array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): array {
				if ($this->test->failSaves === true) {
					throw new RuntimeException('save refused');
				}

				$this->test->saves[] = [
					'object' => $object,
					'schema' => $options->target->schema,
					'uuid' => $options->uuid,
					'rbac' => $_rbac,
					'multitenancy' => $_multitenancy,
				];
				return $object;
			}
		};

		$services = [
			'OCA\Stackiq\Service\SettingsService' => $settings,
			'OCA\OpenRegister\Db\SchemaMapper' => $schemaMapper,
			'OCA\OpenRegister\Service\ObjectService' => $objectService,
		];

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($services): object {
				if ($this->openRegisterInstalled === false) {
					self::fail(message: 'The container was asked for ' . $id . ' without OpenRegister.');
				}

				if ($id === 'OCA\\OpenRegister\\Kernel\\Contracts\\Core\\LifecycleStatesKeeperInterface' && $this->keeper !== null) {
					return $this->keeper;
				}

				if (isset($services[$id]) === false) {
					throw new RuntimeException(message: 'Not registered: ' . $id);
				}

				return $services[$id];
			}
		);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('isInstalled')->with('openregister')->willReturnCallback(fn (): bool => $this->openRegisterInstalled);

		return new CommandTester(command: new OrganisationProfilesCommand(container: $container, logger: new NullLogger(), appManager: $appManager));
	}//end tester()
}//end class

