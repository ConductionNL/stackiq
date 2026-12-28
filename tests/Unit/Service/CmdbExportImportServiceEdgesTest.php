<?php

/**
 * Tests for the small edges of CmdbExportImportService that the import
 * suites do not reach without OpenRegister: the profile and reader
 * delegations, warning translation, OpenRegister collaborators the container
 * cannot give, a schema that cannot be read, and the shape-tolerant helpers
 * for relation values, trash entries, owner columns and import keys.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-5
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbImportProfile;
use OCA\Stackiq\Service\Cmdb\CmdbMatchSchema;
use OCA\Stackiq\Service\Cmdb\CmdbOwnerIdentity;
use OCA\Stackiq\Service\Cmdb\CmdbRowNormaliser;
use OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader;
use OCA\Stackiq\Service\CmdbExportImportService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\StackiqContactSyncService;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use OCP\IL10N;
use OCP\IUserSession;
use OCP\Lock\ILockingProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the edges of the CMDB import service.
 */
#[CoversClass(\OCA\Stackiq\Service\CmdbExportImportService::class)]
#[UsesClass(\OCA\Stackiq\Exception\CmdbImportException::class)]
#[UsesClass(\OCA\Stackiq\Service\Cmdb\CmdbMatchSchema::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class CmdbExportImportServiceEdgesTest extends TestCase {

	/**
	 * The container.
	 *
	 * @var ContainerInterface&MockObject
	 */
	private ContainerInterface&MockObject $container;

	/**
	 * The import profile.
	 *
	 * @var CmdbImportProfile&MockObject
	 */
	private CmdbImportProfile&MockObject $profile;

	/**
	 * The workbook reader.
	 *
	 * @var CmdbWorkbookReader&MockObject
	 */
	private CmdbWorkbookReader&MockObject $reader;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->container = $this->createMock(ContainerInterface::class);
		$this->profile = $this->createMock(CmdbImportProfile::class);
		$this->reader = $this->createMock(CmdbWorkbookReader::class);
	}//end setUp()

	/**
	 * The service.
	 *
	 * @return CmdbExportImportService
	 */
	private function service(): CmdbExportImportService {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(fn (string $text, array $parameters = []): string => '[nl] ' . vsprintf($text, $parameters));

		return new CmdbExportImportService(
			container: $this->container,
			settingsService: $this->createMock(RegisterConfigReaderInterface::class),
			contactSync: $this->createMock(StackiqContactSyncService::class),
			progressTracker: $this->createMock(ProgressTracker::class),
			profile: $this->profile,
			reader: $this->reader,
			normaliser: $this->createMock(CmdbRowNormaliser::class),
			l10n: $l10n,
			logger: $this->createMock(LoggerInterface::class),
			lockingProvider: $this->createMock(ILockingProvider::class),
			userSession: $this->createMock(IUserSession::class),
			ownerIdentity: $this->createMock(CmdbOwnerIdentity::class)
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param string                       $method  The method.
	 * @param array                        $args    Named arguments.
	 * @param CmdbExportImportService|null $service The service, or a fresh one.
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args = [], ?CmdbExportImportService $service = null): mixed {
		$reflection = new \ReflectionMethod(CmdbExportImportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($reflection->isStatic() === true ? null : ($service ?? $this->service()), $args);
	}//end call()

	/**
	 * The upload limit and archive modes come from the profile; the XLSX check is the reader's.
	 *
	 * @return void
	 */
	public function testLimitsModesAndTheXlsxCheckAreDelegated(): void {
		$this->profile->method('maxFileBytes')->willReturn(2048);
		$this->profile->method('missingRecordsModes')->willReturn(['archive', 'keep']);
		$this->reader->expects($this->once())->method('assertXlsx')->with('/tmp/upload', 'export.xlsx');

		$service = $this->service();
		$service->assertXlsx(path: '/tmp/upload', fileName: 'export.xlsx');

		$this->assertSame(2048, $service->maxFileBytes());
		$this->assertSame(['archive', 'keep'], $service->missingRecordsModes());
	}//end testLimitsModesAndTheXlsxCheckAreDelegated()

	/**
	 * A missing optional column is translated with its name; other warnings keep their message.
	 *
	 * @return void
	 */
	public function testImportWarningsAreTranslatedPerColumn(): void {
		$this->assertSame(
			[
				['sheet' => 'Applicaties', 'message' => '[nl] Optional column "Leverancier" not found'],
				['sheet' => 'Gebruik', 'message' => 'Sheet is empty'],
			],
			$this->call(
				'translateImportWarnings',
				[
					'warnings' => [
						['sheet' => 'Applicaties', 'message' => 'Optional column "Leverancier" not found', 'column' => 'Leverancier'],
						['sheet' => 'Gebruik', 'message' => 'Sheet is empty'],
					],
				]
			)
		);
	}//end testImportWarningsAreTranslatedPerColumn()

	/**
	 * Without a usable states keeper the operation runs as it is and its result is returned.
	 *
	 * @return void
	 */
	public function testWithoutAStatesKeeperTheOperationRunsDirectly(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('no keeper'));
		$stored = new \stdClass();

		$this->assertSame($stored, $this->call('keepingStates', ['operation' => fn (): object => $stored]));
	}//end testWithoutAStatesKeeperTheOperationRunsDirectly()

	/**
	 * OpenRegister's states keeper wraps the write, and what it returns is the stored entity.
	 *
	 * @return void
	 */
	public function testTheStatesKeeperWrapsTheWrite(): void {
		$stored = new \stdClass();
		$kept = new \stdClass();
		$keeper = $this->createMock(CmdbExportImportService::STATES_KEEPER);
		$keeper->expects($this->once())->method('keepingStates')->willReturnCallback(
			function (callable $operation) use ($stored, $kept): object {
				$this->assertSame($stored, $operation());
				return $kept;
			}
		);
		$this->container->method('get')->with(CmdbExportImportService::STATES_KEEPER)->willReturn($keeper);

		$this->assertSame($kept, $this->call('keepingStates', ['operation' => fn (): object => $stored]));
	}//end testTheStatesKeeperWrapsTheWrite()

	/**
	 * An OpenRegister without the keeper contract runs the write directly, without asking the container.
	 *
	 * @return void
	 */
	public function testWithoutTheKeeperContractTheContainerIsNotAsked(): void {
		FunctionShadow::override(
			'interface_exists',
			static fn (array $args, callable $real): bool => ($args[0] === CmdbExportImportService::STATES_KEEPER) ? false : $real(...$args)
		);
		$this->container->expects($this->never())->method('get');
		$stored = new \stdClass();

		try {
			$this->assertSame($stored, $this->call('keepingStates', ['operation' => fn (): object => $stored]));
		} finally {
			FunctionShadow::reset();
		}
	}//end testWithoutTheKeeperContractTheContainerIsNotAsked()

	/**
	 * A mapping engine the container cannot build, or one without mapRow, is no engine.
	 *
	 * @return void
	 */
	public function testAnUnbuildableOrForeignEngineIsNoEngine(): void {
		$this->container->method('has')->willReturn(true);
		$this->container->method('get')->willReturnOnConsecutiveCalls(
			$this->throwException(new \RuntimeException('cannot build')),
			new \stdClass()
		);
		$service = $this->service();

		$this->assertNull($this->call('containerEngine', ['class' => CmdbExportImportService::ENGINE_CLASS], $service));
		$this->assertNull($this->call('containerEngine', ['class' => CmdbExportImportService::ENGINE_CLASS], $service));
	}//end testAnUnbuildableOrForeignEngineIsNoEngine()

	/**
	 * An object service the container cannot give is null.
	 *
	 * @return void
	 */
	public function testAnObjectServiceTheContainerCannotGiveIsNull(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('no openregister'));

		$this->assertNull($this->call('containerObjectService'));
	}//end testAnObjectServiceTheContainerCannotGiveIsNull()

	/**
	 * A schema mapper the container cannot give makes the import not configured.
	 *
	 * @return void
	 */
	public function testAMissingSchemaMapperIsNotConfigured(): void {
		$this->container->method('get')->willThrowException(new \RuntimeException('no mapper'));

		try {
			$this->call('schemaMapper');
			$this->fail('Expected the import to refuse.');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::NOT_CONFIGURED, $e->getErrorCode());
			$this->assertSame('OpenRegister SchemaMapper is not available', $e->getMessage());
		}
	}//end testAMissingSchemaMapperIsNotConfigured()

	/**
	 * A schema that cannot be read makes the import not configured, naming the schema and the cause.
	 *
	 * @return void
	 */
	public function testAnUnreadableSchemaIsNotConfigured(): void {
		$cause = new \RuntimeException('gone');
		$mapper = new class($cause) {
			/**
			 * Build the mapper.
			 *
			 * @param \RuntimeException $cause What find throws.
			 */
			public function __construct(private \RuntimeException $cause) {
			}

			/**
			 * Find a schema.
			 *
			 * @param int  $id            The id.
			 * @param bool $_rbac         RBAC.
			 * @param bool $_multitenancy Multitenancy.
			 *
			 * @return object
			 */
			public function find(int $id, bool $_rbac, bool $_multitenancy): object {
				throw $this->cause;
			}
		};

		try {
			$this->call('declaredProperties', ['mapper' => $mapper, 'schema' => new CmdbMatchSchema(type: 'module', id: 7)]);
			$this->fail('Expected the import to refuse.');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::NOT_CONFIGURED, $e->getErrorCode());
			$this->assertSame('The module schema cannot be read: RuntimeException', $e->getMessage());
			$this->assertSame($cause, $e->getPrevious());
		}
	}//end testAnUnreadableSchemaIsNotConfigured()

	/**
	 * A relation value is read from a scalar, a uuid or an id; anything else has none.
	 *
	 * @return void
	 */
	public function testRelationValuesAreReadTolerantly(): void {
		$this->assertSame('u1', $this->call('relationUuid', ['value' => 'u1']));
		$this->assertSame('u2', $this->call('relationUuid', ['value' => ['uuid' => 'u2', 'id' => 'x']]));
		$this->assertSame('5', $this->call('relationUuid', ['value' => ['id' => 5]]));
		$this->assertNull($this->call('relationUuid', ['value' => ['name' => 'Acme']]));
		$this->assertNull($this->call('relationUuid', ['value' => new \stdClass()]));
	}//end testRelationValuesAreReadTolerantly()

	/**
	 * A trash answer that is not a list is empty, and entries of another register are not trash.
	 *
	 * @return void
	 */
	public function testForeignOrMalformedTrashIsIgnored(): void {
		$coordinates = ['register' => 20, 'module' => 1, 'usage' => 2];
		$foreign = new class {
			/**
			 * @return string
			 */
			public function getRegister(): string {
				return '99';
			}

			/**
			 * @return string
			 */
			public function getUuid(): string {
				return 'f1';
			}
		};

		$this->assertSame(['module' => [], 'usage' => []], $this->call('registerTrash', ['deleted' => 3, 'coordinates' => $coordinates]));
		$this->assertSame(['module' => [], 'usage' => []], $this->call('registerTrash', ['deleted' => [$foreign, 'x'], 'coordinates' => $coordinates]));
	}//end testForeignOrMalformedTrashIsIgnored()

	/**
	 * No module has no import key.
	 *
	 * @return void
	 */
	public function testNoModuleHasNoImportKey(): void {
		$this->assertSame('', $this->call('importKeyOf', ['module' => null, 'prefix' => 'CMDB-']));
	}//end testNoModuleHasNoImportKey()

	/**
	 * An owner pack without a name mapping names the target itself as its column.
	 *
	 * @return void
	 */
	public function testAnOwnerWithoutNameMappingIsNamedByItsTarget(): void {
		$this->profile->method('pack')->willReturnMap(
			[
				['businessOwner', ['fieldMappings' => [['source' => 'Mail', 'target' => 'email']]]],
				['technicalOwner', ['fieldMappings' => [['source' => 'Beheerder', 'target' => 'name']]]],
			]
		);
		$service = $this->service();

		$this->assertSame('businessOwner', $this->call('ownerColumn', ['target' => 'businessOwner'], $service));
		$this->assertSame('Beheerder', $this->call('ownerColumn', ['target' => 'technicalOwner'], $service));
	}//end testAnOwnerWithoutNameMappingIsNamedByItsTarget()

	/**
	 * A service whose run coordinates are set, with an object service that answers a count instead of a list.
	 *
	 * @param int $calls How many searches the object service expects.
	 *
	 * @return CmdbExportImportService
	 */
	private function serviceSearchingNoList(int $calls): CmdbExportImportService {
		$objects = $this->createMock(\OCA\OpenRegister\Contract\ObjectServiceInterface::class);
		$objects->expects($this->exactly($calls))->method('searchObjects')->willReturn(0);
		$service = $this->service();
		(new \ReflectionProperty(CmdbExportImportService::class, 'coordinates'))->setValue(
			$service,
			['objectService' => $objects, 'register' => 20, 'module' => 1, 'usage' => 2, 'organization' => 3, 'contactPerson' => 4]
		);
		return $service;
	}//end serviceSearchingNoList()

	/**
	 * A search that answers no list finds no objects: no page, no single match, no module of a chunk.
	 *
	 * @return void
	 */
	public function testASearchThatAnswersNoListFindsNothing(): void {
		$this->assertSame([], $this->call('allPages', ['query' => ['@self' => ['register' => 20, 'schema' => 1]], 'lens' => []], $this->serviceSearchingNoList(calls: 1)));
		$this->assertNull($this->call('findOne', ['schemaKey' => 'module', 'filters' => ['importKey' => 'APP-1']], $this->serviceSearchingNoList(calls: 1)));

		$service = $this->serviceSearchingNoList(calls: 2);
		$coordinates = (new \ReflectionProperty(CmdbExportImportService::class, 'coordinates'))->getValue($service);
		$this->assertSame([], $this->call('modulesInChunk', ['chunk' => ['u-1'], 'coordinates' => $coordinates], $service));
	}//end testASearchThatAnswersNoListFindsNothing()

	/**
	 * The first call for the coordinates resolves them, and refuses when OpenRegister is not there.
	 *
	 * @return void
	 */
	public function testCoordinatesAreResolvedOnFirstUse(): void {
		$this->container->expects($this->once())->method('get')->willThrowException(new \RuntimeException('no openregister'));

		try {
			$this->call('coordinates');
			$this->fail('Expected the import to refuse.');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::NOT_CONFIGURED, $e->getErrorCode());
			$this->assertSame('OpenRegister or the stackiq register and schemas are not configured', $e->getMessage());
		}
	}//end testCoordinatesAreResolvedOnFirstUse()

	/**
	 * A states keeper without keepingStates() is no keeper: the operation runs directly.
	 *
	 * @return void
	 */
	public function testAForeignStatesKeeperIsIgnored(): void {
		$this->container->method('get')->with(CmdbExportImportService::STATES_KEEPER)->willReturn(new \stdClass());
		$stored = new \stdClass();

		$this->assertNull($this->call('statesKeeper'));
		$this->assertSame($stored, $this->call('keepingStates', ['operation' => fn (): object => $stored]));
	}//end testAForeignStatesKeeperIsIgnored()

	/**
	 * A time limit below the import's limit is raised to it; an unlimited one stays unlimited.
	 *
	 * @return void
	 */
	public function testKeepRunningRaisesALowTimeLimit(): void {
		$before = ini_get('max_execution_time');
		$abort = ignore_user_abort();
		try {
			set_time_limit(30);
			$this->call('keepRunning');
			$this->assertSame((string)CmdbExportImportService::TIME_LIMIT_SECONDS, ini_get('max_execution_time'));

			set_time_limit(0);
			$this->call('keepRunning');
			$this->assertSame('0', ini_get('max_execution_time'));
		} finally {
			set_time_limit((int)$before);
			ignore_user_abort((bool)$abort);
		}
	}//end testKeepRunningRaisesALowTimeLimit()
}//end class
