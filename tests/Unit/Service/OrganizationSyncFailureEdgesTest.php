<?php

/**
 * Tests for failure edges of OrganizationSyncService: an organisation that
 * does not exist, an entity creation that fails for another reason than a
 * taken slug, and an organisation object that cannot be read while it is
 * processed.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the failure edges of the organisation sync.
 */
#[CoversClass(\OCA\Stackiq\Service\OrganizationSyncService::class)]
final class OrganizationSyncFailureEdgesTest extends TestCase {

	/**
	 * Every error log call as [message, context].
	 *
	 * @var array<int, array{0: string, 1: array<string, mixed>}>
	 */
	private array $errors = [];

	/**
	 * Every info log message.
	 *
	 * @var array<int, string>
	 */
	private array $infos = [];

	/**
	 * Build the service.
	 *
	 * @param ObjectServiceInterface|null $objectService The object service.
	 *
	 * @return OrganizationSyncService
	 */
	private function service(?ObjectServiceInterface $objectService = null): OrganizationSyncService {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->errors[] = [(string) $message, $context];
			}
		);

		$logger->method('info')->willReturnCallback(
			function (string|\Stringable $message, array $context = []): void {
				$this->infos[] = (string) $message;
			}
		);

		return new OrganizationSyncService(
			$this->createMock(OrganisatieService::class),
			$this->createMock(ContactpersoonService::class),
			$this->createMock(SymfonyEmailService::class),
			$this->createMock(IAppConfig::class),
			$logger,
			$this->createMock(RegisterConfigReaderInterface::class),
			$this->createMock(IDBConnection::class),
			$this->createMock(ContactPersonHandler::class),
			$this->createMock(ContainerInterface::class),
			$objectService ?? $this->createMock(ObjectServiceInterface::class),
			$this->createMock(OrganisationMapper::class),
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param OrganizationSyncService $service The service.
	 * @param string                  $method  The method.
	 * @param array                   $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(OrganizationSyncService $service, string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(OrganizationSyncService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * An organisation OpenRegister does not have is found as null.
	 *
	 * @return void
	 */
	public function testAMissingOrganisationIsNull(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('find')->willThrowException(new DoesNotExistException('gone'));

		$this->assertNull(
			$this->call(
				$this->service(objectService: $objectService),
				'findOrganisatie',
				['run' => ['register' => '1', 'organizationSchema' => '2'], 'uuid' => 'org-1']
			)
		);
	}//end testAMissingOrganisationIsNull()

	/**
	 * Any other lookup failure is not swallowed.
	 *
	 * @return void
	 */
	public function testAnotherLookupFailurePropagates(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willThrowException(new \RuntimeException('database down'));

		$this->expectExceptionMessage('database down');

		$this->call(
			$this->service(objectService: $objectService),
			'findOrganisatie',
			['run' => ['register' => '1', 'organizationSchema' => '2'], 'uuid' => 'org-1']
		);
	}//end testAnotherLookupFailurePropagates()

	/**
	 * A creation failure that is not a slug conflict is rethrown unchanged.
	 *
	 * @return void
	 */
	public function testACreationFailureThatIsNotASlugConflictIsRethrown(): void {
		$failure = new \RuntimeException('insert failed');

		try {
			$this->call($this->service(), 'refuseCreationSlugConflict', ['exception' => $failure, 'run' => []]);
			$this->fail('Expected the failure to be rethrown.');
		} catch (\RuntimeException $e) {
			$this->assertSame($failure, $e);
		}
	}//end testACreationFailureThatIsNotASlugConflictIsRethrown()

	/**
	 * An organisation object that cannot be read is answered with its error and logged with its uuid.
	 *
	 * @return void
	 */
	public function testAnUnreadableOrganisationIsReportedNotThrown(): void {
		$organisation = new class {
			/**
			 * The payload, unreadable.
			 *
			 * @return array
			 */
			public function getObject(): array {
				throw new \RuntimeException('payload unreadable');
			}

			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'org-7';
			}
		};

		$stats = $this->service()->processSpecificOrganization($organisation);

		$this->assertSame(['payload unreadable'], $stats['errors']);
		$this->assertSame(0, $stats['organizationsProcessed']);
		$this->assertCount(1, $this->errors);
		$this->assertSame('💥 ORGANIZATION PROCESSING EXCEPTION', $this->errors[0][0]);
		$this->assertSame('org-7', $this->errors[0][1]['organizationId']);
	}//end testAnUnreadableOrganisationIsReportedNotThrown()

	/**
	 * An organisation whose entity exists is counted and its nested then related contacts are processed in order.
	 *
	 * @return void
	 */
	public function testAnOrganisationEntityIsCountedAndItsContactsAreProcessed(): void {
		$organisation = new class {
			/**
			 * The payload, without nested contacts.
			 *
			 * @return array
			 */
			public function getObject(): array {
				return [];
			}

			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'org-7';
			}
		};
		$entity = new class {
			/**
			 * The id.
			 *
			 * @return int
			 */
			public function getId(): int {
				return 9;
			}

			/**
			 * The active flag.
			 *
			 * @return bool
			 */
			public function getActive(): bool {
				return true;
			}
		};
		$stats = ['organizationsProcessed' => 0, 'entitiesCreated' => 1, 'entitiesUpdated' => 2, 'errors' => []];

		$this->call(
			$this->service(),
			'processEntityContacts',
			['parts' => ['object' => $organisation, 'entity' => $entity], 'stats' => &$stats]
		);

		$this->assertSame(1, $stats['organizationsProcessed']);
		$this->assertSame(
			[
				'✅ ORGANISATION ENTITY CREATED/UPDATED',
				'[FLOW] Step 1.5: Processing nested contactpersonen from organization data',
				'[FLOW] No nested contact persons found in organization',
				'[FLOW] Step 2: Finding related contactpersoon objects',
			],
			array_slice($this->infos, 0, 4)
		);
	}//end testAnOrganisationEntityIsCountedAndItsContactsAreProcessed()

	/**
	 * The completion step stamps the end time and a duration on the stats and logs them.
	 *
	 * @return void
	 */
	public function testCompletionStampsTheEndTimeAndDuration(): void {
		$stats = ['errors' => []];

		$this->call(
			$this->service(),
			'logOrganizationCompleted',
			['run' => ['organizationUuid' => 'org-7', 'startTime' => microtime(true) - 2.0], 'stats' => &$stats]
		);

		$this->assertMatchesRegularExpression('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $stats['endTime']);
		$this->assertGreaterThanOrEqual(2.0, $stats['duration']);
		$this->assertSame(['🏁 ORGANIZATION PROCESSING COMPLETED'], $this->infos);
	}//end testCompletionStampsTheEndTimeAndDuration()

	/**
	 * A contact person run reports its whole-second duration and logs completion.
	 *
	 * @return void
	 */
	public function testAContactRunReportsItsDuration(): void {
		$contact = new class {
			/**
			 * The uuid.
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'contact-3';
			}
		};
		$stats = ['startTime' => date('Y-m-d H:i:s', (time() - 5))];

		$this->call($this->service(), 'logContactCompleted', ['contactObject' => $contact, 'stats' => &$stats]);

		$this->assertGreaterThanOrEqual(5, $stats['duration']);
		$this->assertLessThan(8, $stats['duration']);
		$this->assertArrayHasKey('endTime', $stats);
		$this->assertSame(['[EVENT] OrganizationSyncService: Specific contact person processing completed'], $this->infos);
	}//end testAContactRunReportsItsDuration()
}//end class
