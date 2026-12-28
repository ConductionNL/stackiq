<?php

/**
 * Unit tests for the publish gate of a shared organisation.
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
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\PublicationService;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Once organisations resolve to the shared organisation, an organisation's publication dates live on its profile.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
#[CoversClass(\OCA\Stackiq\Service\PublicationService::class)]
class PublicationServiceSharedOrganisationTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The profile writer.
	 *
	 * @var OrganisationProfileWriter&MockObject
	 */
	private OrganisationProfileWriter&MockObject $profiles;

	/**
	 * The service, reading the given entry, with the profile writer saying whether facts live on the profile.
	 *
	 * @param bool $onProfile Whether organisations resolve to the shared organisation.
	 *
	 * @return PublicationService
	 */
	private function service(bool $onProfile = true): PublicationService {
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$entity        = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('getObject')->willReturn(['name' => 'Gemeente A', 'type' => 'Municipality']);
		$this->objects->method('find')->willReturn($entity);

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($this->objects);

		$locator = $this->createMock(originalClassName: ObjectTypeLocatorInterface::class);
		$locator->method('getSchemaIdForObjectType')->willReturn(30);
		$locator->method('getRegisterIdForObjectType')->willReturn(7);

		$this->profiles = $this->createMock(originalClassName: OrganisationProfileWriter::class);
		$this->profiles->method('isOnProfile')->willReturn($onProfile);
		$this->profiles->method('read')->willReturnCallback(
			fn (string $organisationUuid, array $record): array => $record + ['status' => 'Actief', 'publicationDate' => '2026-01-01T00:00:00+00:00']
		);

		return new PublicationService(
			container: $container,
			settingsService: $locator,
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			profiles: $this->profiles
		);
	}//end service()

	/**
	 * The entry carries the profile's catalogue facts and says where they came from.
	 *
	 * @return void
	 */
	public function testTheEntryReadsTheProfilesFacts(): void {
		$entry = $this->service()->resolveEntry(objectType: 'organization', uuid: 'org-1');

		self::assertSame(
			expected: [
				'register'  => 7,
				'schema'    => 30,
				'data'      => ['name' => 'Gemeente A', 'type' => 'Municipality', 'status' => 'Actief', 'publicationDate' => '2026-01-01T00:00:00+00:00'],
				'onProfile' => true,
			],
			actual: $entry
		);
	}//end testTheEntryReadsTheProfilesFacts()

	/**
	 * Publishing writes the publication dates to the profile, not to the shared organisation.
	 *
	 * @return void
	 */
	public function testPublishingWritesToTheProfile(): void {
		$service = $this->service();
		$this->objects->expects($this->never())->method('saveObject');
		$this->profiles->expects($this->once())->method('save')->willReturnCallback(
			function (string $organisationUuid, array $record): void {
				self::assertSame(expected: 'org-1', actual: $organisationUuid);
				self::assertSame(expected: '2026-12-05T10:00:00+00:00', actual: $record['publicationDate']);
				self::assertNull(actual: $record['depublicationDate']);
			}
		);

		$result = $service->publish(objectType: 'organization', uuid: 'org-1', when: '2026-12-05T10:00:00+00:00');

		self::assertSame(expected: ['ok' => true, 'reason' => 'published', 'publicationDate' => '2026-12-05T10:00:00+00:00'], actual: $result);
	}//end testPublishingWritesToTheProfile()

	/**
	 * A profile that cannot be written is reported, as a failed save is.
	 *
	 * @return void
	 */
	public function testAFailedProfileWriteIsReported(): void {
		$service = $this->service();
		$this->profiles->method('save')->willThrowException(new RuntimeException('profile down'));

		self::assertSame(
			expected: ['ok' => false, 'reason' => 'profile down', 'publicationDate' => null],
			actual: $service->depublish(objectType: 'organization', uuid: 'org-1')
		);
	}//end testAFailedProfileWriteIsReported()

	/**
	 * While organisations are local, the organisation itself is saved, as before.
	 *
	 * @return void
	 */
	public function testALocalOrganisationIsSavedItself(): void {
		$service = $this->service(onProfile: false);
		$this->profiles->expects($this->never())->method('save');
		$this->profiles->expects($this->never())->method('read');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->createMock(originalClassName: ObjectEntity::class));

		self::assertArrayNotHasKey(key: 'onProfile', array: (array) $service->resolveEntry(objectType: 'organization', uuid: 'org-1'));
		self::assertTrue(condition: $service->publish(objectType: 'organization', uuid: 'org-1')['ok']);
	}//end testALocalOrganisationIsSavedItself()

	/**
	 * Other catalogue entries never consult the profile.
	 *
	 * @return void
	 */
	public function testOtherEntriesNeverConsultTheProfile(): void {
		$service = $this->service();
		$this->profiles->expects($this->never())->method('isOnProfile');
		$this->objects->expects($this->once())->method('saveObject')->willReturn($this->createMock(originalClassName: ObjectEntity::class));

		self::assertTrue(condition: $service->publish(objectType: 'catalogService', uuid: 'svc-1')['ok']);
	}//end testOtherEntriesNeverConsultTheProfile()
}//end class
