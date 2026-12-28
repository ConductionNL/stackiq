<?php

/**
 * Tests for the OpenRegister access of the attestation answers.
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
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\AttestationObjects;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * The register and schema of a type, the cached ObjectService, and the four ways an object is read or saved.
 *
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 */
#[CoversClass(\OCA\Stackiq\Service\AttestationObjects::class)]
final class AttestationObjectsTest extends TestCase {

	/**
	 * A locator that knows the attestation request type at register 7, schema 42, and nothing else.
	 *
	 * @return ObjectTypeLocatorInterface
	 */
	private function locator(): ObjectTypeLocatorInterface {
		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturnCallback(
			static fn (string $type): ?int => ($type === 'attestationRequest' ? 7 : null)
		);
		$locator->method('getSchemaIdForObjectType')->willReturnCallback(
			static fn (string $type): ?int => ($type === 'attestationRequest' ? 42 : null)
		);
		return $locator;
	}//end locator()

	/**
	 * An entity double.
	 *
	 * @param string|null          $uuid The id, or null for none.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(?string $uuid, array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * The class over a container that hands back the given service.
	 *
	 * @param ObjectServiceInterface|null $service The ObjectService, or null for a container that has none.
	 *
	 * @return AttestationObjects
	 */
	private function objects(?ObjectServiceInterface $service): AttestationObjects {
		$container = $this->createMock(ContainerInterface::class);
		if ($service === null) {
			$container->method('get')->willThrowException(new RuntimeException('not found'));
		} else {
			$container->method('get')->willReturn($service);
		}

		return new AttestationObjects(locator: $this->locator(), container: $container);
	}//end objects()

	/**
	 * Without OpenRegister the access is refused.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheAccessIsRefused(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('OpenRegister is not available');
		$this->objects(service: null)->objectService();
	}//end testWithoutOpenRegisterTheAccessIsRefused()

	/**
	 * A container answer that is not an ObjectService is refused too.
	 *
	 * @return void
	 */
	public function testAContainerAnswerThatIsNotAnObjectServiceIsRefused(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn(new \stdClass());
		$objects = new AttestationObjects(locator: $this->locator(), container: $container);

		$this->expectException(RuntimeException::class);
		$objects->objectService();
	}//end testAContainerAnswerThatIsNotAnObjectServiceIsRefused()

	/**
	 * The ObjectService is resolved once.
	 *
	 * @return void
	 */
	public function testTheObjectServiceIsResolvedOnce(): void {
		$service   = $this->createMock(ObjectServiceInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->once())->method('get')->willReturn($service);
		$objects = new AttestationObjects(locator: $this->locator(), container: $container);

		$this->assertSame($service, $objects->objectService());
		$this->assertSame($service, $objects->objectService());
	}//end testTheObjectServiceIsResolvedOnce()

	/**
	 * A configured type answers its register and schema as integers.
	 *
	 * @return void
	 */
	public function testAConfiguredTypeAnswersItsRegisterAndSchema(): void {
		$this->assertSame([7, 42], $this->objects(service: null)->location(type: 'attestationRequest'));
	}//end testAConfiguredTypeAnswersItsRegisterAndSchema()

	/**
	 * A type that is not configured is refused by name.
	 *
	 * @return void
	 */
	public function testATypeThatIsNotConfiguredIsRefusedByName(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('usage is not configured');
		$this->objects(service: null)->location(type: 'usage');
	}//end testATypeThatIsNotConfiguredIsRefusedByName()

	/**
	 * A type with only a register, or only a schema, is not configured either.
	 *
	 * @return void
	 */
	public function testATypeWithOnlyHalfItsLocationIsNotConfigured(): void {
		foreach ([[1, null], [null, 2]] as [$register, $schema]) {
			$locator = $this->createMock(ObjectTypeLocatorInterface::class);
			$locator->method('getRegisterIdForObjectType')->willReturn($register);
			$locator->method('getSchemaIdForObjectType')->willReturn($schema);
			$objects = new AttestationObjects(locator: $locator, container: $this->createMock(ContainerInterface::class));

			try {
				$objects->location(type: 'attestationRequest');
				$this->fail('A half location must be refused.');
			} catch (RuntimeException $e) {
				$this->assertSame('attestationRequest is not configured', $e->getMessage());
			}
		}
	}//end testATypeWithOnlyHalfItsLocationIsNotConfigured()

	/**
	 * A read passes the location and the RBAC flag on, and a failed read is null.
	 *
	 * @return void
	 */
	public function testAReadPassesTheLocationOnAndAFailedReadIsNull(): void {
		$entity  = $this->entity(uuid: 'a1', data: ['x' => 1]);
		$service = $this->createMock(ObjectServiceInterface::class);
		$seen    = [];
		$service->method('find')->willReturnCallback(
			function (int|string $id, $options = null, bool $_rbac = true, bool $_multitenancy = true) use ($entity, &$seen) {
				$seen[] = [(string) $id, $options->register, $options->schema, $_rbac, $_multitenancy];
				if ((string) $id === 'boom') {
					throw new RuntimeException('lookup failed');
				}

				return $entity;
			}
		);
		$objects = $this->objects(service: $service);

		$this->assertSame($entity, $objects->findOrNull(location: [7, 42, true], id: 'a1'));
		$this->assertNull($objects->findOrNull(location: [7, 42, false], id: 'boom'));
		$this->assertSame([['a1', 7, 42, true, true], ['boom', 7, 42, false, false]], $seen);
	}//end testAReadPassesTheLocationOnAndAFailedReadIsNull()

	/**
	 * Requests come back by id, without RBAC, skipping rows that are not entities or have no id.
	 *
	 * @return void
	 */
	public function testRequestsComeBackByIdWithoutRbac(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$query   = null;
		$flags   = null;
		$service->method('searchObjects')->willReturnCallback(
			function (array $q = [], bool $_rbac = true, bool $_multitenancy = true) use (&$query, &$flags): array {
				$query = $q;
				$flags = [$_rbac, $_multitenancy];
				return [
					$this->entity(uuid: 'r1', data: ['status' => 'pending']),
					['not' => 'an entity'],
					$this->entity(uuid: null, data: ['id' => 'r2', 'status' => 'done']),
					$this->entity(uuid: null, data: ['status' => 'no id at all']),
				];
			}
		);

		$requests = $this->objects(service: $service)->requests(filters: ['round' => 'R1']);

		$this->assertSame(
			['r1' => ['status' => 'pending'], 'r2' => ['id' => 'r2', 'status' => 'done']],
			$requests
		);
		$this->assertSame(['register' => 7, 'schema' => 42, '_limit' => 1000, 'round' => 'R1'], $query);
		$this->assertSame([false, false], $flags);
	}//end testRequestsComeBackByIdWithoutRbac()

	/**
	 * Save returns the stored object with its id, and store saves the same way and returns nothing.
	 *
	 * @return void
	 */
	public function testSaveAndStoreWriteOneObjectWithoutRbac(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$calls   = [];
		$service->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true) use (&$calls): ObjectEntityInterface {
				$calls[] = [$object, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy];
				return $this->entity(uuid: $options->uuid, data: ['status' => 'saved']);
			}
		);
		$objects = $this->objects(service: $service);

		$saved = $objects->save(type: 'attestationRequest', object: ['status' => 'pending'], uuid: 'r9');
		$objects->store(type: 'attestationRequest', object: ['status' => 'done'], uuid: 'r10');

		$this->assertSame(['id' => 'r9', 'status' => 'saved'], $saved);
		$this->assertSame(
			[
				[['status' => 'pending'], 7, 42, 'r9', false, false],
				[['status' => 'done'], 7, 42, 'r10', false, false],
			],
			$calls
		);
	}//end testSaveAndStoreWriteOneObjectWithoutRbac()

	/**
	 * Saving a type that is not configured is refused before anything is written.
	 *
	 * @return void
	 */
	public function testSavingAnUnconfiguredTypeWritesNothing(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$service->expects($this->never())->method('saveObject');

		$this->expectException(RuntimeException::class);
		$this->objects(service: $service)->save(type: 'usage', object: [], uuid: 'u1');
	}//end testSavingAnUnconfiguredTypeWritesNothing()

	/**
	 * An entry is saved whole at the location given, with the RBAC flag as the caller says.
	 *
	 * @return void
	 */
	public function testAnEntryIsSavedWholeAtTheGivenLocation(): void {
		$service = $this->createMock(ObjectServiceInterface::class);
		$calls   = [];
		$service->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true) use (&$calls): ObjectEntityInterface {
				$calls[] = [$object, $options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy];
				return $this->entity(uuid: $options->uuid, data: []);
			}
		);
		$objects = $this->objects(service: $service);

		$objects->saveEntry(location: [3, 4, true], id: 'e1', data: ['k' => 'v']);
		$objects->saveEntry(location: [3, 4, false], id: 'e2', data: ['k' => 'w']);

		$this->assertSame(
			[
				[['k' => 'v'], 3, 4, 'e1', true, true],
				[['k' => 'w'], 3, 4, 'e2', false, false],
			],
			$calls
		);
	}//end testAnEntryIsSavedWholeAtTheGivenLocation()
}//end class
