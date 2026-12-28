<?php

/**
 * Unit tests for the contactsUid link refresh on a shared organisation.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\BackgroundJob\OrganizationContactSyncJob;
use OCA\Stackiq\Service\Contactpersoon\ContactsUidLink;
use OCA\Stackiq\BackgroundJob\OrganizationContactSyncRun;
use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use ReflectionProperty;

/**
 * Once organisations resolve to the shared organisation, an organisation's link lives on its profile.
 *
 * The catalogue register is 2; the shared organisation is schema 30 in register 7.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\BackgroundJob
 *
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
#[CoversClass(\OCA\Stackiq\BackgroundJob\OrganizationContactSyncJob::class)]
#[CoversClass(\OCA\Stackiq\BackgroundJob\OrganizationContactSyncRun::class)]
#[UsesClass(\OCA\Stackiq\Service\Contactpersoon\ContactsUidLink::class)]
class OrganizationContactSyncJobSharedOrganisationTest extends TestCase {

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
	 * The contacts bridge.
	 *
	 * @var StackiqContactSyncServiceInterface&MockObject
	 */
	private StackiqContactSyncServiceInterface&MockObject $contacts;

	/**
	 * The registers the job set before reading.
	 *
	 * @var array<int, int|string>
	 */
	private array $registers = [];

	/**
	 * One organisation with a stale link, read from the register its schema lives in.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->objects->method('setRegister')->willReturnCallback(
			function (int|string $register): ObjectServiceInterface {
				$this->registers[] = $register;
				return $this->objects;
			}
		);
		$this->objects->method('setSchema')->willReturnSelf();
		$this->objects->method('findAll')->willReturn([['id' => 'org-1', 'name' => 'Gemeente A']]);

		$this->contacts = $this->createMock(originalClassName: StackiqContactSyncServiceInterface::class);
		$this->contacts->method('isAvailable')->willReturn(true);
		$this->contacts->method('findContactByUid')->willReturn(null);
		$this->contacts->method('syncToContacts')->willReturn('fresh-uid');

		$this->profiles = $this->createMock(originalClassName: OrganisationProfileWriter::class);
	}//end setUp()

	/**
	 * Run the job's link refresh once.
	 *
	 * @return void
	 */
	private function refresh(): void {
		$settings = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$settings->method('getVoorzieningenRegisterId')->willReturn(2);
		$settings->method('getObjectService')->willReturn($this->objects);
		$settings->method('getSchemaIdForObjectType')->willReturnCallback(
			function (string $objectType): ?int {
				if ($objectType === 'organization') {
					return 30;
				}

				return null;
			}
		);
		$settings->method('getRegisterIdForObjectType')->with('organization')->willReturn(7);

		$job = new OrganizationContactSyncJob(
			timeFactory: $this->createMock(originalClassName: ITimeFactory::class),
			sync: new OrganizationContactSyncRun(
				orgSyncService: $this->createMock(originalClassName: OrganizationSyncServiceInterface::class),
				contactSync: $this->contacts,
				settingsService: $settings,
				cronjobSettings: $this->createMock(originalClassName: CronjobSettingsInterface::class),
				appManager: $this->createMock(originalClassName: IAppManager::class),
				logger: $this->createMock(originalClassName: LoggerInterface::class),
				links: new ContactsUidLink(profiles: $this->profiles)
			)
		);

		$sync = (new ReflectionProperty(class: $job, property: 'sync'))->getValue($job);
		(new ReflectionMethod(objectOrMethod: $sync, method: 'refreshContactsUidLinks'))->invoke($sync);
	}//end refresh()

	/**
	 * The link is read from the profile and the refreshed one written back there.
	 *
	 * @return void
	 */
	public function testTheLinkIsReadFromAndWrittenToTheProfile(): void {
		$this->profiles->method('isOnProfile')->willReturn(true);
		$this->profiles->method('read')->willReturnCallback(
			fn (string $organisationUuid, array $record): array => $record + ['contactsUid' => 'gone']
		);
		$this->contacts->expects($this->once())->method('findContactByUid')->with('gone');
		$this->profiles->expects($this->once())->method('save')->with(
			'org-1',
			['id' => 'org-1', 'name' => 'Gemeente A', 'contactsUid' => 'fresh-uid']
		);
		$this->objects->expects($this->never())->method('saveObject');

		$this->refresh();

		self::assertSame(expected: [7], actual: $this->registers);
	}//end testTheLinkIsReadFromAndWrittenToTheProfile()

	/**
	 * While organisations are local, the organisation itself is saved, in its own register.
	 *
	 * @return void
	 */
	public function testALocalOrganisationIsSavedItself(): void {
		$this->profiles->method('isOnProfile')->willReturn(false);
		$this->profiles->expects($this->never())->method('read');
		$this->profiles->expects($this->never())->method('save');
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				self::assertSame(expected: 'fresh-uid', actual: $object['contactsUid']);
				self::assertSame(expected: [7, 30, 'org-1'], actual: [$options->target->register, $options->target->schema, $options->uuid]);
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		$this->refresh();
	}//end testALocalOrganisationIsSavedItself()
}//end class
