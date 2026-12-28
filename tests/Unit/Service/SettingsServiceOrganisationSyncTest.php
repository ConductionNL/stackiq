<?php

/**
 * Tests for SettingsService::syncOrganisationsToVoorzieningenOptimized(): which
 * OpenRegister organisations it copies into the voorzieningen register, how it
 * shapes each organisatie, and how it reports dry runs, batches and failures.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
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

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\BulkSaveOptions;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the organisation sync into the voorzieningen register.
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
final class SettingsServiceOrganisationSyncTest extends TestCase {

	/**
	 * OpenRegister's object service, or null when OpenRegister is absent.
	 *
	 * @var (ObjectServiceInterface&MockObject)|null
	 */
	private ?ObjectServiceInterface $objectService = null;

	/**
	 * The voorzieningen config the catalogue reports.
	 *
	 * @var array<string, mixed>
	 */
	private array $voorzieningenConfig = ['register' => '7', 'organisatie_schema' => '12'];

	/**
	 * The organisations OpenRegister holds.
	 *
	 * @var array<int, Organisation>
	 */
	private array $organisations = [];

	/**
	 * Set up an available object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * An OpenRegister organisation as the real entity exposes it.
	 *
	 * @param string      $uuid        The organisation uuid.
	 * @param string      $name        The organisation name.
	 * @param bool        $active      Whether it is active.
	 * @param string|null $description Its description.
	 *
	 * @return Organisation
	 */
	private function organisation(string $uuid, string $name, bool $active=true, ?string $description=null): Organisation {
		$organisation = new class($description) extends Organisation {
			/**
			 * @param string|null $description The description.
			 */
			public function __construct(private ?string $description) {
			}

			/**
			 * @return string|null
			 */
			public function getDescription(): ?string {
				return $this->description;
			}

			/**
			 * @return bool
			 */
			public function getActive(): bool {
				return $this->isActive();
			}
		};
		$organisation->setUuid($uuid);
		$organisation->setName($name);
		$organisation->setActive($active);
		return $organisation;
	}//end organisation()

	/**
	 * Build the service around the current fixtures.
	 *
	 * @param \Throwable|null $mapperFailure What the organisation mapper lookup throws, if anything.
	 *
	 * @return SettingsService
	 */
	private function service(?\Throwable $mapperFailure=null): SettingsService {
		$organisations = $this->organisations;
		$mapper = new class($organisations) {
			/**
			 * @param array<int, Organisation> $rows The organisations.
			 */
			public function __construct(private array $rows) {
			}

			/**
			 * @return array<int, Organisation>
			 */
			public function findAllWithUserCount(): array {
				return $this->rows;
			}
		};

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($mapper, $mapperFailure) {
				if ($mapperFailure !== null) {
					throw $mapperFailure;
				}

				$this->assertSame(OrganisationMapper::class, $id);
				return $mapper;
			}
		);

		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getObjectService')->willReturn($this->objectService);
		$catalogue->method('getVoorzieningenConfig')->willReturn($this->voorzieningenConfig);

		return new SettingsService(
			$catalogue,
			$this->createMock(IAppConfig::class),
			$this->createMock(IRequest::class),
			$this->createMock(RoleGroupSettings::class),
			$container,
			$this->createMock(IAppManager::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IL10N::class),
			$this->createMock(EmailSettings::class),
		);
	}//end service()

	/**
	 * The existing organisaties the voorzieningen register returns.
	 *
	 * @param array<int, mixed> $results The search results.
	 *
	 * @return void
	 */
	private function existing(array $results): void {
		$this->objectService->method('searchObjectsPaginated')->willReturnCallback(
			function (array $query, bool $_rbac, bool $_multitenancy) use ($results): array {
				$this->assertSame(['register' => '7', 'schema' => '12'], $query['@self']);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				return ['results' => $results];
			}
		);
	}//end existing()

	/**
	 * Without OpenRegister nothing is synced.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheSyncIsRefused(): void {
		$this->objectService = null;

		$result = $this->service()->syncOrganisationsToVoorzieningenOptimized();

		$this->assertSame(['success' => false, 'message' => 'OpenRegister service not available'], $result);
	}//end testWithoutOpenRegisterTheSyncIsRefused()

	/**
	 * Without a configured register or organisatie schema nothing is synced.
	 *
	 * @return void
	 */
	public function testWithoutTheVoorzieningenConfigTheSyncIsRefused(): void {
		$this->voorzieningenConfig = ['register' => '7', 'organisatie_schema' => ''];
		$this->objectService->expects($this->never())->method('searchObjectsPaginated');

		$result = $this->service()->syncOrganisationsToVoorzieningenOptimized();

		$this->assertFalse($result['success']);
		$this->assertSame('Voorzieningen register or organisatie schema not configured', $result['message']);
	}//end testWithoutTheVoorzieningenConfigTheSyncIsRefused()

	/**
	 * A dry run counts what would be created, skipping organisaties that exist
	 * either as entity or as array, and saves nothing.
	 *
	 * @return void
	 */
	public function testADryRunCountsOnlyTheMissingOrganisations(): void {
		$this->organisations = [
			$this->organisation('uuid-a', 'Gemeente Zuiddrecht'),
			$this->organisation('uuid-b', 'Leverancier BV'),
			$this->organisation('uuid-c', 'Provincie Noordland'),
		];
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getUuid')->willReturn('uuid-a');
		$this->existing([$entity, ['@self' => ['id' => 'uuid-c']]]);
		$this->objectService->expects($this->never())->method('saveObjects');

		$result = $this->service()->syncOrganisationsToVoorzieningenOptimized(['dry_run' => true]);

		$this->assertTrue($result['success']);
		$this->assertSame(3, $result['results']['total_organisations']);
		$this->assertSame(2, $result['results']['existing_count']);
		$this->assertSame(1, $result['results']['to_create_count']);
		$this->assertSame(0, $result['results']['created_count']);
		$this->assertSame('DRY RUN: Would create 1 organisations', $result['results']['message']);
	}//end testADryRunCountsOnlyTheMissingOrganisations()

	/**
	 * When every organisation already exists nothing is saved.
	 *
	 * @return void
	 */
	public function testNothingIsSavedWhenEveryOrganisationExists(): void {
		$this->organisations = [$this->organisation('uuid-a', 'Gemeente Zuiddrecht')];
		$this->existing([['@self' => ['id' => 'uuid-a']]]);
		$this->objectService->expects($this->never())->method('saveObjects');
		$this->objectService->expects($this->never())->method('setRegister');

		$result = $this->service()->syncOrganisationsToVoorzieningenOptimized();

		$this->assertTrue($result['success']);
		$this->assertSame(0, $result['results']['to_create_count']);
		$this->assertSame('All organisations already exist in voorzieningen register', $result['results']['message']);
	}//end testNothingIsSavedWhenEveryOrganisationExists()

	/**
	 * Missing organisations are saved in batches with their uuid forced, a type
	 * derived from the name and a status from the active flag.
	 *
	 * @return void
	 */
	public function testMissingOrganisationsAreSavedInBatchesWithTheirUuidTypeAndStatus(): void {
		$this->organisations = [
			$this->organisation('uuid-a', 'Gemeente Zuiddrecht', true, 'Een gemeente'),
			$this->organisation('uuid-b', 'Provincie Noordland', false),
			$this->organisation('uuid-c', 'Ministerie van Voorbeelden'),
			$this->organisation('uuid-d', 'Leverancier BV'),
			$this->organisation('uuid-e', 'Bestaand'),
		];
		$this->existing([['@self' => ['id' => 'uuid-e']], 'not-an-organisatie']);
		$this->objectService->expects($this->once())->method('setRegister')->with('7');
		$this->objectService->expects($this->once())->method('setSchema')->with('12');

		$batches = [];
		$this->objectService->expects($this->exactly(2))->method('saveObjects')->willReturnCallback(
			function (array $objects, BulkSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$batches): array {
				$this->assertSame('7', $options->defaults->register);
				$this->assertSame('12', $options->defaults->schema);
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				$batches[] = $objects;
				return ['statistics' => ['saved' => (count($objects) - 1), 'errors' => 1]];
			}
		);

		$result = $this->service()->syncOrganisationsToVoorzieningenOptimized(['batch_size' => 3]);

		$this->assertTrue($result['success']);
		$this->assertCount(3, $batches[0]);
		$this->assertCount(1, $batches[1]);

		$first = $batches[0][0];
		$this->assertSame('uuid-a', $first['id']);
		$this->assertSame(['id' => 'uuid-a', 'uuid' => 'uuid-a'], $first['@self']);
		$this->assertSame('Gemeente Zuiddrecht', $first['name']);
		$this->assertSame('Een gemeente', $first['description']);
		$this->assertSame('Municipality', $first['type']);
		$this->assertSame('Active', $first['status']);
		$this->assertSame([], $first['contactpersonen']);

		$this->assertSame('Provincie', $batches[0][1]['type']);
		$this->assertSame('Inactief', $batches[0][1]['status']);
		$this->assertSame('', $batches[0][1]['description']);
		$this->assertSame('Ministerie', $batches[0][2]['type']);
		$this->assertSame('Supplier', $batches[1][0]['type']);

		$this->assertSame(4, $result['results']['to_create_count']);
		$this->assertSame(2, $result['results']['created_count']);
		$this->assertSame(2, $result['results']['failed_count']);
		$this->assertSame(2, $result['results']['batches_processed']);
		$this->assertCount(2, $result['results']['performance']);
		$this->assertSame(['batch' => 2, 'objects' => 1], array_slice($result['results']['performance'][1], 0, 2));
		$this->assertSame('Sync completed: 2 created, 2 existing, 2 failed', $result['message']);
		$this->assertArrayHasKey('total_time_seconds', $result['results']);
		$this->assertContains($result['results']['estimated_improvement'], ['high', 'baseline']);
	}//end testMissingOrganisationsAreSavedInBatchesWithTheirUuidTypeAndStatus()

	/**
	 * A failing batch counts all its objects as failed and the sync goes on.
	 *
	 * @return void
	 */
	public function testAFailingBatchCountsAsFailedAndTheNextBatchStillRuns(): void {
		$this->organisations = [
			$this->organisation('uuid-a', 'Gemeente Zuiddrecht'),
			$this->organisation('uuid-b', 'Leverancier BV'),
			$this->organisation('uuid-c', 'Leverancier Twee BV'),
		];
		$this->existing([]);
		$calls = 0;
		$this->objectService->method('saveObjects')->willReturnCallback(
			function (array $objects) use (&$calls): array {
				$calls++;
				if ($calls === 1) {
					throw new \RuntimeException('database gone');
				}

				return ['statistics' => ['saved' => count($objects)]];
			}
		);

		$result = $this->service()->syncOrganisationsToVoorzieningenOptimized(['batch_size' => 2]);

		$this->assertTrue($result['success']);
		$this->assertSame(2, $calls);
		$this->assertSame(1, $result['results']['created_count']);
		$this->assertSame(2, $result['results']['failed_count']);
		$this->assertSame(1, $result['results']['batches_processed']);
		$this->assertSame('Sync completed: 1 created, 0 existing, 2 failed', $result['message']);
	}//end testAFailingBatchCountsAsFailedAndTheNextBatchStillRuns()

	/**
	 * A failure before the batches is reported, not thrown.
	 *
	 * @return void
	 */
	public function testAFailingOrganisationLookupIsReported(): void {
		$result = $this->service(new \RuntimeException('mapper missing'))->syncOrganisationsToVoorzieningenOptimized();

		$this->assertSame(
			[
				'success' => false,
				'message' => 'Organisation sync failed: mapper missing',
				'error' => 'mapper missing',
			],
			$result
		);
	}//end testAFailingOrganisationLookupIsReported()
}//end class
