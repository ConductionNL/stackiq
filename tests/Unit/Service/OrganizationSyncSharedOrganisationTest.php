<?php

/**
 * Unit tests for the organisation sync once organisations are shared.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\IAppConfig;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The ensure run of the organisation sync reads the organisation with its profile joined on.
 *
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
#[CoversClass(\OCA\Stackiq\Service\OrganizationSyncService::class)]
class OrganizationSyncSharedOrganisationTest extends TestCase {

	/**
	 * The service, with a container that answers the given profile reader (or fails).
	 *
	 * @param OrganisationProfileReader|null $reader The reader, or null for a container that cannot resolve it.
	 * @param IDBConnection|null             $db     The database, or a plain double.
	 *
	 * @return OrganizationSyncService
	 */
	private function service(?OrganisationProfileReader $reader, ?IDBConnection $db = null): OrganizationSyncService {
		$settings = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '2', 'organisatie_schema' => '30']);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		if ($reader === null) {
			$container->method('get')->willThrowException(new RuntimeException('not wired'));
		} else {
			$container->method('get')->with(OrganisationProfileReader::class)->willReturn($reader);
		}

		return new OrganizationSyncService(
			organisationService: $this->createMock(originalClassName: OrganisatieService::class),
			contactPersonService: $this->createMock(originalClassName: ContactpersoonService::class),
			emailService: $this->createMock(originalClassName: SymfonyEmailService::class),
			config: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			settingsService: $settings,
			db: ($db ?? $this->createMock(originalClassName: IDBConnection::class)),
			contactpersonHandler: $this->createMock(originalClassName: ContactPersonHandler::class),
			container: $container,
			objectService: $this->createMock(originalClassName: ObjectServiceInterface::class),
			organisationMapper: $this->createMock(originalClassName: OrganisationMapper::class),
		);
	}//end service()

	/**
	 * The ensure run for an organisation.
	 *
	 * @param OrganizationSyncService $service The service.
	 *
	 * @return array<string, mixed> The run.
	 */
	private function ensureRun(OrganizationSyncService $service): array {
		$organisation = $this->createMock(originalClassName: ObjectEntity::class);
		$organisation->method('getUuid')->willReturn('org-1');
		$organisation->method('getObject')->willReturn(['name' => 'Gemeente A']);

		return (new \ReflectionMethod($service, 'organisationEntityRun'))->invoke($service, $organisation, ['organisationId' => 'org-1']);
	}//end ensureRun()

	/**
	 * The profile's status is the one the entity's active flag and the mails follow.
	 *
	 * @return void
	 */
	public function testTheRunCarriesTheProfilesStatus(): void {
		$reader = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$reader->expects($this->once())->method('joinObject')->with('org-1', ['name' => 'Gemeente A'])
			->willReturn(['name' => 'Gemeente A', 'status' => 'Concept']);

		$this->assertSame(
			expected: ['name' => 'Gemeente A', 'status' => 'Concept'],
			actual: $this->ensureRun(service: $this->service(reader: $reader))['objectData']
		);
	}//end testTheRunCarriesTheProfilesStatus()

	/**
	 * Without a reader the organisation's own data is used, as before.
	 *
	 * @return void
	 */
	public function testWithoutAReaderTheOrganisationsOwnDataIsUsed(): void {
		$this->assertSame(
			expected: ['name' => 'Gemeente A'],
			actual: $this->ensureRun(service: $this->service(reader: null))['objectData']
		);
	}//end testWithoutAReaderTheOrganisationsOwnDataIsUsed()
	/**
	 * Once organisations are shared the scheduled batch has nothing to create and queries nothing.
	 *
	 * @return void
	 */
	public function testTheBatchQueriesNothingOnceOrganisationsAreShared(): void {
		$reader = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$reader->method('profileTarget')->willReturn(['register' => 2, 'schema' => 40]);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->never())->method('getQueryBuilder');

		$stats = $this->service(reader: $reader, db: $db)->performOrganizationsSync();

		$this->assertSame(expected: 0, actual: $stats['organizationsProcessed']);
	}//end testTheBatchQueriesNothingOnceOrganisationsAreShared()

	/**
	 * While organisations are local the batch queries this app's organisation table, as before.
	 *
	 * @return void
	 */
	public function testTheBatchQueriesTheLocalTableWhileOrganisationsAreLocal(): void {
		$reader = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$reader->method('profileTarget')->willReturn(null);
		$db = $this->createMock(originalClassName: IDBConnection::class);
		$db->expects($this->atLeastOnce())->method('getQueryBuilder')->willThrowException(new RuntimeException('queried'));

		$this->expectExceptionMessage(message: 'queried');
		$this->service(reader: $reader, db: $db)->performOrganizationsSync();
	}//end testTheBatchQueriesTheLocalTableWhileOrganisationsAreLocal()
}//end class
