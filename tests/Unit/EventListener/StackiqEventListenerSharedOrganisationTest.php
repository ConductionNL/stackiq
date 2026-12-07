<?php

/**
 * Unit tests for the organisation events once organisations are shared.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\EventListener\StackiqEventListener;
use OCA\Stackiq\Kernel\Contracts\ContactpersoonServiceInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A shared organisation's status is a fact on its profile, so the events read it there.
 *
 * Register and schema ids: the shared organisation lives in OpenRegister's
 * `directory` register 9 under schema 30; the profiles live in the catalogue
 * register 2 under schema 40.
 *
 * @covers \OCA\Stackiq\EventListener\StackiqEventListener
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class StackiqEventListenerSharedOrganisationTest extends TestCase {

	/**
	 * The organisations handed to the sync, by uuid.
	 *
	 * @var array<int, string>
	 */
	private array $synced = [];

	/**
	 * The organisation reads: [id, register, schema].
	 *
	 * @var array<int, array{0: string, 1: mixed, 2: mixed}>
	 */
	private array $finds = [];

	/**
	 * An object entity double.
	 *
	 * @param string $uuid     The uuid.
	 * @param int    $register The register id.
	 * @param int    $schema   The schema id.
	 * @param array  $data     The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $uuid, int $register, int $schema, array $data): ObjectEntity {
		$entity = $this->createMock(originalClassName: ObjectEntity::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getSchema')->willReturn((string) $schema);
		$entity->method('getRegister')->willReturn((string) $register);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * The listener, with organisations shared (or local) and the given profiles.
	 *
	 * @param array<int, array<string, mixed>> $profiles The profiles the reader joins on.
	 * @param bool                             $shared   Whether organisations resolve to the shared organisation.
	 *
	 * @return StackiqEventListener
	 */
	private function listener(array $profiles, bool $shared = true): StackiqEventListener {
		$settings = $this->createMock(originalClassName: SettingsServiceInterface::class);
		$schemas  = ['organization' => 20, 'contactPerson' => 21, 'usage' => 22];
		$register = 2;
		$target   = null;
		if ($shared === true) {
			$schemas['organization'] = 30;
			$register = 9;
			$target   = ['register' => 2, 'schema' => 40];
		}

		$settings->method('getSchemaIdForObjectType')->willReturnCallback(
			static fn (string $type): ?int => ($schemas[$type] ?? null)
		);
		$settings->method('getRegisterIdForObjectType')->willReturnCallback(
			static function (string $type) use ($register): int {
				if ($type === 'organization') {
					return $register;
				}

				return 2;
			}
		);
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '2', 'organisatie_schema' => '20']);

		$reader = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$reader->method('profileTarget')->willReturn($target);
		$reader->method('join')->willReturnCallback(
			static function (array $organisations) use ($profiles, $shared): array {
				if ($shared === false) {
					return $organisations;
				}

				foreach ($organisations as $i => $organisation) {
					foreach ($profiles as $profile) {
						if (($profile['organization'] ?? null) === ($organisation['id'] ?? null)) {
							$organisations[$i] = array_merge($organisation, ['status' => $profile['status']]);
						}
					}
				}

				return $organisations;
			}
		);

		$sync = $this->createMock(originalClassName: OrganizationSyncServiceInterface::class);
		$sync->method('processSpecificOrganization')->willReturnCallback(
			function (ObjectEntity $organisation): array {
				$this->synced[] = $organisation->getUuid();
				return [];
			}
		);

		$objects = new class($this) {

			/**
			 * @param StackiqEventListenerSharedOrganisationTest $test The test that records the reads.
			 */
			public function __construct(private StackiqEventListenerSharedOrganisationTest $test) {
			}

			/**
			 * Find an organisation.
			 *
			 * @param string $id      The uuid.
			 * @param mixed  $options The find options.
			 * @param bool   $_rbac   Whether RBAC applies.
			 * @param bool   $_multitenancy Whether multitenancy applies.
			 *
			 * @return ObjectEntity The organisation.
			 */
			public function find(string $id, mixed $options, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				return $this->test->found(id: $id, register: $options->register, schema: $options->schema);
			}
		};

		$services  = [
			SettingsServiceInterface::class          => $settings,
			ContactpersoonServiceInterface::class    => $this->createMock(originalClassName: ContactpersoonServiceInterface::class),
			OrganizationSyncServiceInterface::class  => $sync,
			OrganisationProfileReader::class         => $reader,
			'OCA\OpenRegister\Service\ObjectService' => $objects,
			\Psr\Log\LoggerInterface::class          => new NullLogger(),
		];
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnCallback(static fn (string $id): mixed => $services[$id]);

		return new StackiqEventListener(container: $container);
	}//end listener()

	/**
	 * Record an organisation read and answer the organisation.
	 *
	 * @param string $id       The uuid.
	 * @param mixed  $register The register asked.
	 * @param mixed  $schema   The schema asked.
	 *
	 * @return ObjectEntity The organisation.
	 */
	public function found(string $id, mixed $register, mixed $schema): ObjectEntity {
		$this->finds[] = [$id, $register, $schema];
		return $this->entity(uuid: $id, register: 9, schema: 30, data: ['name' => 'Gemeente A']);
	}//end found()

	/**
	 * A profile that became active syncs its organisation, read from the organisation's own register.
	 *
	 * @return void
	 */
	public function testAProfileThatBecameActiveSyncsItsOrganisation(): void {
		$new = $this->entity(uuid: 'p-1', register: 2, schema: 40, data: ['organization' => 'org-1', 'status' => 'Active']);
		$old = $this->entity(uuid: 'p-1', register: 2, schema: 40, data: ['organization' => 'org-1', 'status' => 'Concept']);

		$this->listener(profiles: [])->handle(new ObjectUpdatedEvent($new, $old));

		$this->assertSame(expected: [['org-1', 9, 30]], actual: $this->finds);
		$this->assertSame(expected: ['org-1'], actual: $this->synced);
	}//end testAProfileThatBecameActiveSyncsItsOrganisation()

	/**
	 * A new active profile syncs too; a profile that stays active or is not active does not.
	 *
	 * @return void
	 */
	public function testOnlyAProfileThatBecomesActiveSyncs(): void {
		$listener = $this->listener(profiles: []);
		$active   = ['organization' => 'org-1', 'status' => 'actief'];

		$listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'p-1', register: 2, schema: 40, data: $active)));
		$listener->handle(
			new ObjectUpdatedEvent(
				$this->entity(uuid: 'p-1', register: 2, schema: 40, data: $active),
				$this->entity(uuid: 'p-1', register: 2, schema: 40, data: $active)
			)
		);
		$concept = ['organization' => 'org-2', 'status' => 'Concept'];
		$listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'p-2', register: 2, schema: 40, data: $concept)));
		$listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'p-3', register: 2, schema: 40, data: ['status' => 'Active'])));

		$this->assertSame(expected: ['org-1'], actual: $this->synced);
	}//end testOnlyAProfileThatBecomesActiveSyncs()

	/**
	 * A created shared organisation reads its status from its profile.
	 *
	 * @return void
	 */
	public function testACreatedSharedOrganisationReadsItsStatusFromItsProfile(): void {
		$this->listener(profiles: [['organization' => 'org-1', 'status' => 'Active']])
			->handle(new ObjectCreatedEvent($this->entity(uuid: 'org-1', register: 9, schema: 30, data: ['name' => 'Gemeente A'])));
		$this->listener(profiles: [])
			->handle(new ObjectCreatedEvent($this->entity(uuid: 'org-2', register: 9, schema: 30, data: ['name' => 'Gemeente B'])));

		$this->assertSame(expected: ['org-1'], actual: $this->synced);
	}//end testACreatedSharedOrganisationReadsItsStatusFromItsProfile()

	/**
	 * A change to a shared organisation's identity alone is no change of status.
	 *
	 * Read off the organisation, the old status was empty and the new one too; with
	 * the profile joined on, both are the profile's.
	 *
	 * @return void
	 */
	public function testAnIdentityUpdateOfAnActiveSharedOrganisationDoesNotSync(): void {
		$new = $this->entity(uuid: 'org-1', register: 9, schema: 30, data: ['name' => 'Gemeente A-stad']);
		$old = $this->entity(uuid: 'org-1', register: 9, schema: 30, data: ['name' => 'Gemeente A']);

		$this->listener(profiles: [['organization' => 'org-1', 'status' => 'Active']])->handle(new ObjectUpdatedEvent($new, $old));

		$this->assertSame(expected: [], actual: $this->synced);
	}//end testAnIdentityUpdateOfAnActiveSharedOrganisationDoesNotSync()

	/**
	 * While organisations are local, a profile drives nothing and a local organisation reads its own status.
	 *
	 * @return void
	 */
	public function testLocalOrganisationsKeepReadingTheirOwnStatus(): void {
		$listener = $this->listener(profiles: [], shared: false);

		$profile  = ['organization' => 'org-1', 'status' => 'Active'];
		$listener->handle(new ObjectCreatedEvent($this->entity(uuid: 'p-1', register: 2, schema: 40, data: $profile)));
		$listener->handle(
			new ObjectUpdatedEvent(
				$this->entity(uuid: 'org-2', register: 2, schema: 20, data: ['status' => 'Active']),
				$this->entity(uuid: 'org-2', register: 2, schema: 20, data: ['status' => 'Concept'])
			)
		);

		$this->assertSame(expected: [['org-2', 2, 20]], actual: $this->finds);
		$this->assertSame(expected: ['org-2'], actual: $this->synced);
	}//end testLocalOrganisationsKeepReadingTheirOwnStatus()
}//end class
