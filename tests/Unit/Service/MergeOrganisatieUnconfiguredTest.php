<?php

/**
 * Tests for how MergeOrganisatieService degrades when OpenRegister or the
 * catalogue is not there: OpenRegister not installed or not buildable, no
 * register or schema for a re-pointed object, an organisation that cannot be
 * found for tombstoning or for its NC group, and a target group that cannot
 * be resolved for the membership migration.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organisation-merge/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\MergeOrganisatieService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCP\App\IAppManager;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\IGroup;
use OCP\IGroupManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\AbstractLogger;

/**
 * Pins the degraded paths of the organisation merge.
 */
#[CoversClass(\OCA\Stackiq\Service\MergeOrganisatieService::class)]
#[CoversClass(\OCA\Stackiq\Service\MergeGroupMembership::class)]
final class MergeOrganisatieUnconfiguredTest extends TestCase {

	/**
	 * Every log line as [level, message].
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $logged = [];

	/**
	 * Build the service.
	 *
	 * @param array<string>              $installedApps  The installed apps.
	 * @param \Exception|null            $containerError Thrown by the container for the object service.
	 * @param array<string, int|null>    $schemaIds      Schema id by object type.
	 * @param array<string, array>       $organisations  Organisation data by uuid.
	 * @param IGroupManager|null         $groups         The group manager.
	 * @param ObjectServiceInterface|null $objectService The object service.
	 *
	 * @return MergeOrganisatieService
	 */
	private function service(
		array $installedApps = ['openregister'],
		?\Exception $containerError = null,
		array $schemaIds = ['organization' => 1, 'usage' => 2],
		array $organisations = [],
		?IGroupManager $groups = null,
		?ObjectServiceInterface $objectService = null,
	): MergeOrganisatieService {
		if ($objectService === null) {
			$objectService = $this->createMock(ObjectServiceInterface::class);
			$objectService->method('find')->willReturnCallback(
				function ($id) use ($organisations) {
					if (isset($organisations[$id]) === false) {
						throw new \RuntimeException('missing');
					}

					$entity = $this->createMock(ObjectEntityInterface::class);
					$entity->method('getObject')->willReturn($organisations[$id]);
					$entity->method('getUuid')->willReturn($id);
					return $entity;
				}
			);
		}

		$container = $this->createMock(ContainerInterface::class);
		if ($containerError !== null) {
			$container->method('get')->willThrowException($containerError);
		} else {
			$container->method('get')->willReturn($objectService);
		}

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($installedApps);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenRegisterId')->willReturn(100);
		$settings->method('getRegisterIdForObjectType')->willReturn(100);
		$settings->method('getSchemaIdForObjectType')->willReturnCallback(fn (string $type) => ($schemaIds[$type] ?? null));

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
				$this->logged[] = [(string) $level, (string) $message];
			}
		};

		return new MergeOrganisatieService(
			$container,
			$apps,
			$groups ?? $this->createMock(IGroupManager::class),
			$logger,
			$this->createMock(IEventDispatcher::class),
			$settings,
			$this->createMock(OrganisatieService::class),
			$this->createMock(ProgressTracker::class),
			$this->createMock(OrganizationHandler::class)
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param MergeOrganisatieService $service The service.
	 * @param string                  $method  The method.
	 * @param array                   $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(MergeOrganisatieService $service, string $method, array $args = []): mixed {
		$reflection = new \ReflectionMethod(MergeOrganisatieService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * Without OpenRegister installed there is no object service and the container is not asked.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterThereIsNoObjectService(): void {
		$this->assertNull($this->call($this->service(installedApps: ['files']), 'getObjectService'));
		$this->assertNull($this->call($this->service(installedApps: ['files']), 'findOrganisation', ['uuid' => 'org-1']));
		$this->assertSame([], $this->logged);
	}//end testWithoutOpenRegisterThereIsNoObjectService()

	/**
	 * An object service the container cannot build is logged as an error.
	 *
	 * @return void
	 */
	public function testAnUnbuildableObjectServiceIsLogged(): void {
		$this->assertNull($this->call($this->service(containerError: new \RuntimeException('no service')), 'getObjectService'));
		$this->assertSame([['error', 'MergeOrganisatieService: Failed to get ObjectService: no service']], $this->logged);
	}//end testAnUnbuildableObjectServiceIsLogged()

	/**
	 * A re-pointed object whose schema is not configured is logged and never saved.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutSchemaIsNotSaved(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('saveObject');
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn('obj-1');

		$this->call(
			$this->service(objectService: $objectService),
			'saveFull',
			['entity' => $entity, 'data' => ['organisation' => 'org-2'], 'objectType' => 'unknownType']
		);

		$this->assertSame(
			[['error', 'MergeOrganisatieService: cannot save re-pointed object, register/schema not configured']],
			$this->logged
		);
	}//end testAnObjectWithoutSchemaIsNotSaved()

	/**
	 * A source organisation that cannot be found is not tombstoned and is logged.
	 *
	 * @return void
	 */
	public function testAMissingSourceIsNotTombstoned(): void {
		$this->call($this->service(), 'tombstoneSource', ['sourceUuid' => 'gone', 'targetUuid' => 'org-2']);

		$this->assertContains(['error', 'MergeOrganisatieService: cannot tombstone, source organisation not found'], $this->logged);
	}//end testAMissingSourceIsNotTombstoned()

	/**
	 * A missing source organisation has no group, so no members migrate.
	 *
	 * @return void
	 */
	public function testAMissingSourceMigratesNoMembers(): void {
		$groups = $this->createMock(IGroupManager::class);
		$groups->expects($this->never())->method('get');

		$this->assertSame(
			0,
			$this->call($this->service(groups: $groups), 'groupMembership')->migrate(sourceUuid: 'gone', targetUuid: 'org-2')
		);
	}//end testAMissingSourceMigratesNoMembers()

	/**
	 * A target whose group cannot be resolved stops the migration with a warning and moves nobody.
	 *
	 * @return void
	 */
	public function testAnUnresolvableTargetGroupMovesNobody(): void {
		$sourceGroup = $this->createMock(IGroup::class);
		$sourceGroup->expects($this->never())->method('getUsers');
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('get')->willReturnMap([['g-src', $sourceGroup]]);

		$migrated = $this->call(
			$this->service(organisations: ['org-1' => ['group' => 'g-src']], groups: $groups),
			'groupMembership'
		)->migrate(sourceUuid: 'org-1', targetUuid: 'gone');

		$this->assertSame(0, $migrated);
		$this->assertContains(
			['warning', 'MergeOrganisatieService: could not resolve/create target group for membership migration'],
			$this->logged
		);
	}//end testAnUnresolvableTargetGroupMovesNobody()
}//end class
