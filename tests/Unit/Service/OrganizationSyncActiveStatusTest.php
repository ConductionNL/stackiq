<?php

/**
 * Unit tests for the organisation batch of the sync against the current schema.
 *
 * The organization schema stores the English status `Active`. The scheduled
 * sync matched only `actief`, so it never found an organisation to give its
 * OpenRegister organisation.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-25-connections-derived-dependencies/tasks.md#task-4-suggested-connections-panel
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\DB\IResult;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\DB\QueryBuilder\IQueryFunction;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Cases for the organisation batch query.
 *
 *
 * @spec openspec/changes/archive/2026-11-25-connections-derived-dependencies/tasks.md#task-4-suggested-connections-panel
 */
#[CoversClass(\OCA\Stackiq\Service\OrganizationSyncService::class)]
class OrganizationSyncActiveStatusTest extends TestCase {

	/**
	 * The database connection.
	 *
	 * @var IDBConnection&MockObject
	 */
	private IDBConnection&MockObject $db;

	/**
	 * Every named parameter the queries created, as [value, type].
	 *
	 * @var list<array{0: mixed, 1: mixed}>
	 */
	private array $parameters = [];

	/**
	 * Every SQL function the queries created.
	 *
	 * @var list<string>
	 */
	private array $functions = [];

	/**
	 * Every andWhere() condition given as a string.
	 *
	 * @var list<string>
	 */
	private array $conditions = [];

	/**
	 * The service under test.
	 *
	 * @var OrganizationSyncService
	 */
	private OrganizationSyncService $service;

	/**
	 * The OpenRegister object service the batch reads each organisation from.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the service on register 26 and organisation schema 46.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$settings = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn(
			['register' => '26', 'organisatie_schema' => '46', 'contactpersoon_schema' => '45']
		);
		$this->db = $this->createMock(originalClassName: IDBConnection::class);
		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		$this->service = new OrganizationSyncService(
			organisationService: $this->createMock(originalClassName: OrganisatieService::class),
			contactPersonService: $this->createMock(originalClassName: ContactpersoonService::class),
			emailService: $this->createMock(originalClassName: SymfonyEmailService::class),
			config: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->logger,
			settingsService: $settings,
			db: $this->db,
			contactpersonHandler: $this->createMock(originalClassName: ContactPersonHandler::class),
			container: $this->createMock(originalClassName: ContainerInterface::class),
			objectService: $this->objectService,
			organisationMapper: $this->createMock(originalClassName: OrganisationMapper::class),
		);

	}//end setUp()

	/**
	 * A query builder that records its parameters, functions and conditions
	 * and answers the given rows (none by default).
	 *
	 * @param list<array<string, string>> $rows The organisations without an entity.
	 *
	 * @return IQueryBuilder&MockObject
	 */
	private function recordingQuery(array $rows=[]): IQueryBuilder&MockObject {
		$result = $this->createMock(originalClassName: IResult::class);
		$result->method('fetchOne')->willReturn(count($rows));
		$result->method('fetchAll')->willReturn($rows);

		$query = $this->createMock(originalClassName: IQueryBuilder::class);
		foreach (['select', 'from', 'leftJoin', 'innerJoin', 'where', 'orderBy', 'setMaxResults'] as $method) {
			$query->method($method)->willReturnSelf();
		}

		$query->method('andWhere')->willReturnCallback(
			function (mixed ...$conditions) use ($query): IQueryBuilder {
				foreach ($conditions as $condition) {
					if (is_string($condition) === true) {
						$this->conditions[] = $condition;
					}
				}

				return $query;
			}
		);
		$query->method('createNamedParameter')->willReturnCallback(
			function (mixed $value, mixed $type = IQueryBuilder::PARAM_STR): string {
				$this->parameters[] = [$value, $type];
				return ':p' . count($this->parameters);
			}
		);
		$query->method('createFunction')->willReturnCallback(
			function (string $sql): IQueryFunction {
				$this->functions[] = $sql;
				return $this->createMock(originalClassName: IQueryFunction::class);
			}
		);
		$query->method('executeQuery')->willReturn($result);
		return $query;

	}//end recordingQuery()

	/**
	 * The organisation batch counts `Active` (and the old `actief`) as active,
	 * and leaves deleted rows out.
	 *
	 * @return void
	 */
	public function testTheOrganisationBatchMatchesTheEnglishStatusAndSkipsDeletedRows(): void {
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingQuery());

		$stats = $this->service->performOrganizationsSync();

		$this->assertSame(expected: 0, actual: $stats['totalRemaining']);
		$this->assertContains(needle: [['active', 'actief'], IQueryBuilder::PARAM_STR_ARRAY], haystack: $this->parameters);
		$this->assertContains(needle: 'LOWER(o.status) IN (:p1)', haystack: $this->functions);
		$this->assertContains(needle: 'o._deleted IS NULL', haystack: $this->conditions);
		$this->assertNotContains(
			needle: ['actief', IQueryBuilder::PARAM_STR],
			haystack: $this->parameters,
			message: 'actief alone matched no current organisation'
		);

	}//end testTheOrganisationBatchMatchesTheEnglishStatusAndSkipsDeletedRows()

	/**
	 * An organisation that cannot be read is recorded as an error with its uuid,
	 * and the batch goes on to the next one.
	 *
	 * @return void
	 */
	public function testAnOrganisationThatCannotBeReadIsRecordedAndTheBatchGoesOn(): void {
		$rows = [['uuid' => 'org-a', 'status' => 'Active'], ['uuid' => 'org-b', 'status' => 'Active']];
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingQuery(rows: $rows));
		$asked = [];
		$this->objectService->method('find')->willReturnCallback(
			function (string|int $id) use (&$asked): never {
				$asked[] = $id;
				throw new \RuntimeException('gone ' . $id);
			}
		);
		$errors = [];
		$this->logger->method('error')->willReturnCallback(
			function (string $message, array $context=[]) use (&$errors): void {
				$errors[] = [$message, $context];
			}
		);

		$stats = $this->service->performOrganizationsSync(batchSize: 2, maxExecutionSeconds: 60);

		$this->assertSame(expected: ['org-a', 'org-b'], actual: $asked);
		$this->assertSame(expected: 2, actual: $stats['totalRemaining']);
		$this->assertSame(expected: 0, actual: $stats['organizationsProcessed']);
		$this->assertSame(expected: ['org-a: gone org-a', 'org-b: gone org-b'], actual: $stats['errors']);
		$this->assertFalse(condition: $stats['timeoutReached']);
		$this->assertSame(
			expected: [
				['OrganizationSync: failed to process org-a', ['error' => 'gone org-a']],
				['OrganizationSync: failed to process org-b', ['error' => 'gone org-b']],
			],
			actual: $errors
		);

	}//end testAnOrganisationThatCannotBeReadIsRecordedAndTheBatchGoesOn()

	/**
	 * A spent time budget stops the batch before it reads an organisation, and says so.
	 *
	 * @return void
	 */
	public function testASpentTimeBudgetStopsTheBatchBeforeTheFirstOrganisation(): void {
		$rows = [['uuid' => 'org-a', 'status' => 'Active']];
		$this->db->method('getQueryBuilder')->willReturnCallback(fn (): IQueryBuilder => $this->recordingQuery(rows: $rows));
		$this->objectService->expects($this->never())->method('find');
		$infos = [];
		$this->logger->method('info')->willReturnCallback(
			function (string $message, array $context=[]) use (&$infos): void {
				$infos[$message] = $context;
			}
		);

		$stats = $this->service->performOrganizationsSync(batchSize: 1, maxExecutionSeconds: 0);

		$this->assertTrue(condition: $stats['timeoutReached']);
		$this->assertSame(expected: 0, actual: $stats['organizationsProcessed']);
		$this->assertSame(expected: [], actual: $stats['errors']);
		$this->assertArrayHasKey(key: 'OrganizationSync: time limit reached', array: $infos);
		$this->assertSame(expected: 0, actual: $infos['OrganizationSync: time limit reached']['processed']);

	}//end testASpentTimeBudgetStopsTheBatchBeforeTheFirstOrganisation()

}//end class
