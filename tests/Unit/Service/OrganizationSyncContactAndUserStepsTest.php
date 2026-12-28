<?php

/**
 * Tests for the contact and user steps of OrganizationSyncService: which
 * contacts get their Nextcloud username written back, which users are added
 * to their organisation, and how the API status call reports a failure.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organization-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins performContactSync(), performUserSync() and getSyncStatusWithErrorHandling().
 */
#[CoversClass(\OCA\Stackiq\Service\OrganizationSyncService::class)]
final class OrganizationSyncContactAndUserStepsTest extends TestCase {

	/**
	 * The voorzieningen config the settings report.
	 *
	 * @var array<string, mixed>
	 */
	private array $voorzieningenConfig = ['register' => '26', 'contactpersoon_schema' => '45'];

	/**
	 * The rows the contact table query returns.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * The table names the queries read.
	 *
	 * @var array<int, string>
	 */
	private array $tables = [];

	/**
	 * The raw SQL fragments the queries were built from.
	 *
	 * @var array<int, string>
	 */
	private array $fragments = [];

	/**
	 * OpenRegister's object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The organisatie service users are added through.
	 *
	 * @var OrganisatieService&MockObject
	 */
	private OrganisatieService&MockObject $organisationService;

	/**
	 * The database platform the connection reports.
	 *
	 * @var object
	 */
	private object $platform;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objectService = $this->createMock(ObjectServiceInterface::class);
		$this->organisationService = $this->createMock(OrganisatieService::class);
		$this->platform = new class {
		};
	}//end setUp()

	/**
	 * Build the service, optionally with some public methods replaced.
	 *
	 * @param array<int, string> $replaced Methods to replace with test doubles.
	 *
	 * @return OrganizationSyncService&MockObject
	 */
	private function service(array $replaced=[]): OrganizationSyncService&MockObject {
		$qb = $this->createMock(IQueryBuilder::class);
		foreach (['select', 'innerJoin', 'leftJoin', 'orderBy', 'setMaxResults'] as $fluent) {
			$qb->method($fluent)->willReturnSelf();
		}

		$qb->method('from')->willReturnCallback(
			function (string $table) use ($qb) {
				$this->tables[] = $table;
				return $qb;
			}
		);
		$qb->method('where')->willReturnSelf();
		$qb->method('andWhere')->willReturnSelf();
		$qb->method('createNamedParameter')->willReturn("''");
		$qb->method('createFunction')->willReturnCallback(
			function (string $sql) {
				$this->fragments[] = $sql;
				return $sql;
			}
		);
		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn($this->rows);
		$qb->method('executeQuery')->willReturn($result);

		$db = $this->createMock(IDBConnection::class);
		$db->method('getQueryBuilder')->willReturn($qb);
		$db->method('getDatabasePlatform')->willReturnCallback(fn () => $this->platform);

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturnCallback(fn () => $this->voorzieningenConfig);

		return $this->getMockBuilder(OrganizationSyncService::class)
			->setConstructorArgs(
				[
					$this->organisationService,
					$this->createMock(ContactpersoonService::class),
					$this->createMock(SymfonyEmailService::class),
					$this->createMock(IAppConfig::class),
					$this->createMock(LoggerInterface::class),
					$settings,
					$db,
					$this->createMock(ContactPersonHandler::class),
					$this->createMock(ContainerInterface::class),
					$this->objectService,
					$this->createMock(OrganisationMapper::class),
				]
			)
			->onlyMethods($replaced)
			->getMock();
	}//end service()

	/**
	 * A contact object OpenRegister returns.
	 *
	 * @param string               $uuid   The object uuid.
	 * @param array<string, mixed> $object The object data.
	 *
	 * @return ObjectEntityInterface&MockObject
	 */
	private function contactObject(string $uuid, array $object): ObjectEntityInterface&MockObject {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($object);
		return $entity;
	}//end contactObject()

	/**
	 * Without a register or contact schema the contact step does nothing.
	 *
	 * @return void
	 */
	public function testTheContactStepNeedsTheVoorzieningenConfig(): void {
		$this->voorzieningenConfig = ['register' => '26'];
		$this->objectService->expects($this->never())->method('find');

		$stats = $this->service()->performContactSync(25, 30);

		$this->assertSame(0, $stats['contactPersonsProcessed']);
		$this->assertSame(25, $stats['batchSize']);
		$this->assertSame([], $this->tables);
	}//end testTheContactStepNeedsTheVoorzieningenConfig()

	/**
	 * A register id that is not a positive integer never reaches a table name.
	 *
	 * @return void
	 */
	public function testANonNumericRegisterNeverReachesATableName(): void {
		$this->voorzieningenConfig = ['register' => 'x; DROP TABLE', 'contactpersoon_schema' => '45'];

		$stats = $this->service()->performContactSync();

		$this->assertSame(0, $stats['contactPersonsProcessed']);
		$this->assertSame([], $this->tables);
		$this->assertSame([], $this->service()->performUserSync());
		$this->assertSame([], $this->tables);
	}//end testANonNumericRegisterNeverReachesATableName()

	/**
	 * No contacts to link ends the step with empty statistics.
	 *
	 * @return void
	 */
	public function testNoContactsToLinkProcessesNothing(): void {
		$this->objectService->expects($this->never())->method('find');

		$stats = $this->service()->performContactSync();

		$this->assertSame(['openregister_table_26_45'], $this->tables);
		$this->assertSame(0, $stats['totalRemaining']);
		$this->assertNull($stats['endTime']);
	}//end testNoContactsToLinkProcessesNothing()

	/**
	 * Each contact with an account gets the account's uid as username, saved as
	 * a system write with every other field kept; a failing contact is
	 * recorded and the next one still runs.
	 *
	 * @return void
	 */
	public function testContactsGetTheirAccountUsernameAndAFailureIsRecorded(): void {
		$this->rows = [
			['uuid' => 'c-1', 'email' => 'a@example.org', 'organization' => 'o-1', 'uid' => 'anna'],
			['uuid' => 'c-2', 'email' => 'b@example.org', 'organization' => 'o-1', 'uid' => 'bram'],
			['uuid' => 'c-3', 'email' => 'c@example.org', 'organization' => 'o-2', 'uid' => 'cor'],
		];
		$this->objectService->method('find')->willReturnCallback(
			function (string $id, ObjectFindOptions $options, bool $_rbac) {
				$this->assertSame('26', $options->register);
				$this->assertSame('45', $options->schema);
				$this->assertFalse($_rbac);
				if ($id === 'c-2') {
					throw new \RuntimeException('object gone');
				}

				return $this->contactObject($id, ['naam' => 'Contact ' . $id, 'organisatie' => 'o-1']);
			}
		);

		$saved = [];
		$this->objectService->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac, bool $_multitenancy) use (&$saved) {
				$this->assertFalse($_rbac);
				$this->assertFalse($_multitenancy);
				$this->assertSame('26', $options->target->register);
				$this->assertSame('45', $options->target->schema);
				$saved[$options->uuid] = $object;
				return $this->contactObject((string)$options->uuid, $object);
			}
		);

		$stats = $this->service()->performContactSync(100, 30);

		$this->assertSame(3, $stats['totalRemaining']);
		$this->assertSame(2, $stats['contactPersonsProcessed']);
		$this->assertSame(['c-2: object gone'], $stats['errors']);
		$this->assertFalse($stats['timeoutReached']);
		$this->assertNotNull($stats['endTime']);
		$this->assertSame(
			[
				'c-1' => ['naam' => 'Contact c-1', 'organisatie' => 'o-1', 'username' => 'anna'],
				'c-3' => ['naam' => 'Contact c-3', 'organisatie' => 'o-1', 'username' => 'cor'],
			],
			$saved
		);
	}//end testContactsGetTheirAccountUsernameAndAFailureIsRecorded()

	/**
	 * With no time left the step stops before the first contact.
	 *
	 * @return void
	 */
	public function testTheTimeLimitStopsTheContactStep(): void {
		$this->rows = [['uuid' => 'c-1', 'email' => 'a@example.org', 'organization' => 'o-1', 'uid' => 'anna']];
		$this->objectService->expects($this->never())->method('find');

		$stats = $this->service()->performContactSync(100, 0);

		$this->assertTrue($stats['timeoutReached']);
		$this->assertSame(1, $stats['totalRemaining']);
		$this->assertSame(0, $stats['contactPersonsProcessed']);
	}//end testTheTimeLimitStopsTheContactStep()

	/**
	 * Without a register or contact schema the user step does nothing.
	 *
	 * @return void
	 */
	public function testTheUserStepNeedsTheVoorzieningenConfig(): void {
		$this->voorzieningenConfig = [];
		$this->organisationService->expects($this->never())->method('addUsersToOrganization');

		$this->assertSame([], $this->service()->performUserSync());
		$this->assertSame([], $this->tables);
	}//end testTheUserStepNeedsTheVoorzieningenConfig()

	/**
	 * Each user missing from its organisation is added; a failure is logged and
	 * the next user still runs. Outside PostgreSQL the JSON check is MySQL's.
	 *
	 * @return void
	 */
	public function testUsersAreAddedToTheirOrganisation(): void {
		$this->rows = [
			['uuid' => 'c-1', 'username' => 'anna', 'organization' => 'o-1', 'users' => '[]'],
			['uuid' => 'c-2', 'username' => 'bram', 'organization' => 'o-2', 'users' => '[]'],
		];
		$added = [];
		$this->organisationService->method('addUsersToOrganization')->willReturnCallback(
			function (string $organisation, array $usernames) use (&$added): bool {
				$added[] = [$organisation, $usernames];
				if ($organisation === 'o-1') {
					throw new \RuntimeException('organisation locked');
				}

				return true;
			}
		);

		$result = $this->service()->performUserSync();

		$this->assertSame([], $result);
		$this->assertSame([['o-1', ['anna']], ['o-2', ['bram']]], $added);
		$this->assertSame(['openregister_table_26_45'], $this->tables);
		$this->assertContains("JSON_CONTAINS(oo.users, CONCAT('\"', o.username, '\"')) = 0", $this->fragments);
	}//end testUsersAreAddedToTheirOrganisation()

	/**
	 * On PostgreSQL the JSON check uses jsonb containment.
	 *
	 * @return void
	 */
	public function testOnPostgresTheUserStepUsesJsonbContainment(): void {
		// Doctrine is not always installed in the test tree, and PHPUnit 13 no longer mocks a missing class.
		if (class_exists(\Doctrine\DBAL\Platforms\PostgreSQLPlatform::class) === false) {
			class_alias(\stdClass::class, \Doctrine\DBAL\Platforms\PostgreSQLPlatform::class);
		}

		$this->platform = (new \ReflectionClass(\Doctrine\DBAL\Platforms\PostgreSQLPlatform::class))->newInstanceWithoutConstructor();

		$this->service()->performUserSync();

		$this->assertContains('NOT (oo.users::jsonb @> to_jsonb(o.username::text))', $this->fragments);
	}//end testOnPostgresTheUserStepUsesJsonbContainment()

	/**
	 * The status call passes the status through.
	 *
	 * @return void
	 */
	public function testTheStatusIsPassedThrough(): void {
		$service = $this->service(['getSyncStatus']);
		$service->expects($this->once())->method('getSyncStatus')->with(15)->willReturn(['configured' => true]);

		$this->assertSame(['configured' => true], $service->getSyncStatusWithErrorHandling(15));
	}//end testTheStatusIsPassedThrough()

	/**
	 * A failing status call answers an unconfigured status naming the sync mode.
	 *
	 * @return void
	 */
	public function testAFailingStatusIsReportedWithItsSyncMode(): void {
		$service = $this->service(['getSyncStatus']);
		$service->method('getSyncStatus')->willThrowException(new \RuntimeException('config unreadable'));

		$this->assertSame(
			[
				'configured' => false,
				'syncMode' => 'full',
				'timeWindow' => 0,
				'message' => 'Error getting sync status: config unreadable',
			],
			$service->getSyncStatusWithErrorHandling(0)
		);
		$this->assertSame('incremental', $service->getSyncStatusWithErrorHandling(5)['syncMode']);
	}//end testAFailingStatusIsReportedWithItsSyncMode()
}//end class
