<?php

/**
 * Unit tests for the anonymous-registration intake + moderation lifecycle.
 *
 * Covers the full pending → approved/rejected flow: an anonymous submission
 * lands as `registratiestatus=pending` WITHOUT a `publicatiedatum` (so the
 * public RBAC gate keeps it invisible); approval sets `active` + a
 * `publicatiedatum` (anonymously visible); rejection sets `rejected` and stays
 * unpublished. Also covers anti-spam validation, privileged-key stripping,
 * duplicate-pending refusal, and the not-pending / peer-sourced guards.
 *
 * Also covers (catalog-ratings, stackiq#375) that `ModerationService`
 * generalised to a second type (`beoordeeling`) without changing ANY of the
 * above default-organisatie assertions — every test above calls
 * `approve()`/`reject()`/`listPending()` with no `$type` argument, so they
 * keep exercising the exact pre-existing organisatie/registratiestatus path.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/open-data-publishing/specs/open-data-publishing/spec.md
 * @spec openspec/specs/catalog-ratings/spec.md#requirement-review-moderation-must-reuse-the-existing-moderation-queue-mechanism-not-a-second-one
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Stackiq\Service\IntakeService;
use OCA\Stackiq\Service\ModerationService;
use OCA\Stackiq\Service\SettingsService;
use OCP\AppFramework\Db\Entity;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Test class for the intake → moderation lifecycle.
 */
class IntakeModerationTest extends TestCase {
	/**
	 * Captured object data handed to saveObject() across the test.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	private array $saved = [];

	/**
	 * Set up the saved-capture between tests.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->saved = [];
	}//end setUp()

	/**
	 * An anonymous submission lands pending + UNPUBLISHED (no publicatiedatum).
	 *
	 * @return void
	 */
	public function testAnonymousSubmissionLandsPendingAndUnpublished(): void {
		$objectService = $this->objectService([]); // no existing pending duplicate
		$intake = new IntakeService($this->container($objectService), $this->settings(), $this->logger());

		$result = $intake->submit(['name' => 'Gemeente Test', 'description' => 'hi']);

		$this->assertTrue($result['ok']);
		$this->assertSame('pending', $result['status']);
		$this->assertCount(1, $this->saved);

		$stored = $this->saved[0];
		$this->assertSame('pending', $stored['registrationStatus']);
		$this->assertNull($stored['publicationDate']); // invisible to the public RBAC gate
	}//end testAnonymousSubmissionLandsPendingAndUnpublished()

	/**
	 * The intake stores the registration without RBAC and without
	 * multitenancy, so it keeps working once the organisation schema no longer
	 * grants `public` create (REQ-CLR-019).
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md#requirement-a-new-organisation-signs-itself-up-on-a-public-form-req-clr-019
	 *
	 * @return void
	 */
	public function testTheIntakeSavesWithoutRbacOrMultitenancy(): void {
		$flags = [];
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturn([]);
		$objectService->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$flags) {
				$flags = ['rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $this->createStub(originalClassName: ObjectEntity::class);
			}
		);
		$intake = new IntakeService(
			container: $this->container(objectService: $objectService),
			settingsService: $this->settings(),
			logger: $this->logger()
		);

		$result = $intake->submit(payload: ['name' => 'Leverancier B.V.']);

		$this->assertTrue(condition: $result['ok']);
		$this->assertSame(expected: ['rbac' => false, 'multitenancy' => false], actual: $flags);
	}//end testTheIntakeSavesWithoutRbacOrMultitenancy()

	/**
	 * A self-service submitter cannot set its own status / publication / id /
	 * provenance — those privileged keys are stripped server-side.
	 *
	 * @return void
	 */
	public function testPrivilegedKeysAreStripped(): void {
		$objectService = $this->objectService([]);
		$intake = new IntakeService($this->container($objectService), $this->settings(), $this->logger());

		$intake->submit([
			'name' => 'Sneaky BV',
			'registrationStatus' => 'active',
			'publicationDate' => '2020-01-01T00:00:00+00:00',
			'id' => 'forced-id',
			'_source' => ['instance' => 'https://evil.example'],
			'beoordeling' => 'actief',
		]);

		$stored = $this->saved[0];
		$this->assertSame('pending', $stored['registrationStatus']); // forced server-side
		$this->assertArrayHasKey('publicationDate', $stored);
		$this->assertNull($stored['publicationDate']);
		$this->assertArrayNotHasKey('_source', $stored);
		$this->assertArrayNotHasKey('beoordeling', $stored);
	}//end testPrivilegedKeysAreStripped()

	/**
	 * Every caller-supplied ownership, identity, moderation and publication key
	 * is discarded: none of the forbidden keys reaches the stored object, and the
	 * registration still lands with the server-assigned pending defaults.
	 *
	 * @return void
	 */
	public function testEveryForbiddenKeyIsDiscardedAndPendingDefaultsHold(): void {
		$objectService = $this->objectService([]);
		$intake = new IntakeService($this->container($objectService), $this->settings(), $this->logger());

		$payload = ['name' => 'Forged BV'];
		foreach (['registrationStatus', 'publicationDate', 'depublicationDate', '_source', 'id', 'uuid', 'beoordeling', 'owner', '_organisation'] as $key) {
			$payload[$key] = 'attacker-value';
		}

		$result = $intake->submit($payload);

		$this->assertTrue($result['ok']);
		$stored = $this->saved[0];
		foreach (['owner', '_organisation', 'uuid', 'id', 'depublicationDate', 'registrationStatus', 'publicationDate'] as $key) {
			$this->assertNotSame('attacker-value', $stored[$key] ?? null, $key . ' must not be caller-controlled');
		}

		$this->assertSame('pending', $stored['registrationStatus']);
		$this->assertNull($stored['publicationDate']);
		$this->assertArrayNotHasKey('_source', $stored);
		$this->assertArrayNotHasKey('beoordeling', $stored);
	}//end testEveryForbiddenKeyIsDiscardedAndPendingDefaultsHold()

	/**
	 * Anti-spam validation: missing required field is rejected.
	 *
	 * @return void
	 */
	public function testMissingRequiredFieldRejected(): void {
		$intake = new IntakeService($this->container($this->objectService([])), $this->settings(), $this->logger());
		$result = $intake->submit(['description' => 'no name']);
		$this->assertFalse($result['ok']);
		$this->assertStringContainsString('name', $result['reason']);
		$this->assertSame([], $this->saved);
	}//end testMissingRequiredFieldRejected()

	/**
	 * `entityUuid()` must read the uuid off a saved entity whose `getUuid()`
	 * is reached through `Entity::__call()` — which is what every real
	 * OpenRegister `ObjectEntity` returned by `saveObject()` does.
	 *
	 * With the old `method_exists()` probe this returned `null` for EVERY real
	 * save (the `is_array()` arm cannot rescue an object), so `submit()`
	 * answered `uuid: null` to the client and wrote `['uuid' => null]` to the
	 * audit log — stackiq#490. See the twin test in ReviewServiceTest;
	 * the two services carry byte-identical copies of this helper.
	 *
	 * @return void
	 */
	public function testEntityUuidReadsAMagicAccessorUuid(): void {
		$entity = new class extends Entity {

			/**
			 * The uuid — a property reached via __call, as on ObjectEntity.
			 *
			 * @var string|null
			 */
			protected ?string $uuid = null;
		};
		$entity->setUuid('intake-uuid-1');

		$this->assertFalse(
			method_exists($entity, 'getUuid'),
			'the double must reach getUuid() through __call, like the real ObjectEntity'
		);

		$intake = new IntakeService($this->container($this->objectService([])), $this->settings(), $this->logger());

		$method = new \ReflectionMethod($intake, 'entityUuid');
		$method->setAccessible(true);

		$this->assertSame('intake-uuid-1', $method->invoke($intake, $entity));
	}//end testEntityUuidReadsAMagicAccessorUuid()

	/**
	 * Anti-spam validation: oversized value is rejected.
	 *
	 * @return void
	 */
	public function testOversizedValueRejected(): void {
		$intake = new IntakeService($this->container($this->objectService([])), $this->settings(), $this->logger());
		$result = $intake->submit(['name' => str_repeat('x', IntakeService::MAX_FIELD_LENGTH + 1)]);
		$this->assertFalse($result['ok']);
		$this->assertStringContainsString('maximum length', $result['reason']);
	}//end testOversizedValueRejected()

	/**
	 * Duplicate pending submissions for the same org name are refused.
	 *
	 * @return void
	 */
	public function testDuplicatePendingRefused(): void {
		$existing = $this->entity(['id' => 'p-1', 'name' => 'Dup BV', 'registrationStatus' => 'pending']);
		$objectService = $this->objectService([$existing]); // duplicate exists
		$intake = new IntakeService($this->container($objectService), $this->settings(), $this->logger());

		$result = $intake->submit(['name' => 'Dup BV']);
		$this->assertFalse(condition: $result['ok']);
		$this->assertTrue(condition: $result['duplicate'] ?? false);
		$this->assertSame(expected: IntakeService::DUPLICATE_REASON, actual: $result['reason']);
		$this->assertSame(expected: [], actual: $this->saved);
	}//end testDuplicatePendingRefused()

	/**
	 * A second sign-up under another name with the same KvK number or contact e-mail is a duplicate.
	 *
	 * @return void
	 */
	public function testTheSameKvkNumberOrContactEmailIsADuplicate(): void {
		$cases = [
			'registrationNumber' => ['name' => 'Other BV', 'registrationNumber' => '12345678'],
			'registrationContactEmail' => ['name' => 'Other BV', 'registrationContactEmail' => 'info@example.org'],
		];
		foreach ($cases as $field => $payload) {
			$this->saved = [];
			$asked = [];
			$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
			$objectService->method('searchObjects')->willReturnCallback(
				function (array $query) use (&$asked, $field): array {
					$asked[] = $query;
					if (array_key_exists($field, $query) === false) {
						return [];
					}

					return [$this->entity(data: ['id' => 'p-1', 'registrationStatus' => 'pending'])];
				}
			);
			$objectService->method('saveObject')->willReturnCallback(
				function (array $object) {
					$this->saved[] = $object;
					return $this->entity(data: $object);
				}
			);
			$intake = new IntakeService(
				container: $this->container(objectService: $objectService),
				settingsService: $this->settings(),
				logger: $this->logger()
			);

			$result = $intake->submit($payload);

			$this->assertTrue(condition: $result['duplicate'] ?? false, message: $field);
			$this->assertSame(expected: [], actual: $this->saved, message: $field);
			$last = end($asked);
			$this->assertSame(expected: $payload[$field], actual: $last[$field], message: $field);
			$this->assertSame(expected: 'pending', actual: $last['registrationStatus'], message: $field);
		}
	}//end testTheSameKvkNumberOrContactEmailIsADuplicate()

	/**
	 * No match on any duplicate field saves the registration; empty fields are not matched.
	 *
	 * @return void
	 */
	public function testANewOrganisationIsNotADuplicate(): void {
		$asked = [];
		$objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query) use (&$asked): array {
				$asked[] = $query;
				return [];
			}
		);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) {
				$this->saved[] = $object;
				return $this->entity(data: ['id' => 'n-1'] + $object);
			}
		);
		$intake = new IntakeService(
			container: $this->container(objectService: $objectService),
			settingsService: $this->settings(),
			logger: $this->logger()
		);

		$result = $intake->submit(['name' => 'New BV', 'registrationNumber' => '87654321', 'registrationContactEmail' => '']);

		$this->assertTrue(condition: $result['ok']);
		$this->assertFalse(condition: $result['duplicate'] ?? false);
		$this->assertCount(expectedCount: 2, haystack: $asked, message: 'name and KvK number are matched, the empty e-mail is not');
	}//end testANewOrganisationIsNotADuplicate()

	/**
	 * Approval sets active + publicatiedatum (anonymously visible via RBAC).
	 *
	 * @return void
	 */
	public function testApprovalActivatesAndPublishes(): void {
		$pending = $this->entity(['id' => 'uuid-1', 'name' => 'Approve BV', 'registrationStatus' => 'pending']);
		$objectService = $this->objectServiceWithFind($pending);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->approve('uuid-1');

		$this->assertTrue($result['ok']);
		$this->assertSame('active', $result['status']);
		$stored = $this->saved[0];
		$this->assertSame('active', $stored['registrationStatus']);
		$this->assertNotNull($stored['publicationDate']); // now anonymously visible
	}//end testApprovalActivatesAndPublishes()

	/**
	 * Rejection sets rejected and leaves it unpublished (still invisible).
	 *
	 * @return void
	 */
	public function testRejectionStaysUnpublished(): void {
		$pending = $this->entity(['id' => 'uuid-2', 'name' => 'Reject BV', 'registrationStatus' => 'pending']);
		$objectService = $this->objectServiceWithFind($pending);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->reject('uuid-2');

		$this->assertTrue($result['ok']);
		$this->assertSame('rejected', $result['status']);
		$stored = $this->saved[0];
		$this->assertSame('rejected', $stored['registrationStatus']);
		$this->assertNull($stored['publicationDate']);
	}//end testRejectionStaysUnpublished()

	/**
	 * A registration that is not pending cannot be (re-)decided — idempotency
	 * guard preventing re-publishing an already-approved entry.
	 *
	 * @return void
	 */
	public function testNonPendingCannotBeApproved(): void {
		$active = $this->entity(['id' => 'uuid-3', 'name' => 'Already', 'registrationStatus' => 'active']);
		$objectService = $this->objectServiceWithFind($active);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->approve('uuid-3');
		$this->assertFalse($result['ok']);
		$this->assertStringContainsString('not pending', $result['reason']);
		$this->assertSame([], $this->saved);
	}//end testNonPendingCannotBeApproved()

	/**
	 * A peer-sourced (federated) mirror is never moderated locally.
	 *
	 * @return void
	 */
	public function testPeerSourcedCannotBeModerated(): void {
		$peer = $this->entity([
			'id' => 'uuid-4',
			'name' => 'Peer',
			'registrationStatus' => 'pending',
			'_source' => ['instance' => 'https://peer.example'],
		]);
		$objectService = $this->objectServiceWithFind($peer);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->approve('uuid-4');
		$this->assertFalse($result['ok']);
		$this->assertStringContainsString('peer-sourced', $result['reason']);
	}//end testPeerSourcedCannotBeModerated()

	/**
	 * Pending list returns the queued submissions.
	 *
	 * @return void
	 */
	public function testListPending(): void {
		$one = $this->entity(['id' => 'uuid-5', 'name' => 'Q1', 'registrationStatus' => 'pending']);
		$objectService = $this->objectService([$one]);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->listPending();
		$this->assertTrue($result['ok']);
		$this->assertCount(1, $result['items']);
		$this->assertSame('Q1', $result['items'][0]['name']);
	}//end testListPending()

	/**
	 * beoordeeling (catalog-ratings, stackiq#375): approval sets
	 * `status = approved` — no publicatiedatum stamping involved (the
	 * schema's own status-conditioned public RBAC rule does that job).
	 *
	 * @return void
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md#requirement-a-newly-submitted-review-must-require-moderation-approval-before-becoming-public
	 */
	public function testBeoordeelingApprovalSetsStatusApproved(): void {
		$pending = $this->entity(['id' => 'rev-1', 'name' => 'Great tool', 'status' => 'pending']);
		$objectService = $this->objectServiceWithFind($pending);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->approve('rev-1', type: ModerationService::MODERATED_TYPE_REVIEW);

		$this->assertTrue($result['ok']);
		$this->assertSame('approved', $result['status']);
		$stored = $this->saved[0];
		$this->assertSame('approved', $stored['status']);
		$this->assertArrayNotHasKey('publicationDate', $stored);
	}//end testBeoordeelingApprovalSetsStatusApproved()

	/**
	 * beoordeeling: rejection sets `status = rejected` and stays hidden.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md#requirement-a-newly-submitted-review-must-require-moderation-approval-before-becoming-public
	 */
	public function testBeoordeelingRejectionSetsStatusRejected(): void {
		$pending = $this->entity(['id' => 'rev-2', 'name' => 'Meh tool', 'status' => 'pending']);
		$objectService = $this->objectServiceWithFind($pending);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->reject('rev-2', type: ModerationService::MODERATED_TYPE_REVIEW);

		$this->assertTrue($result['ok']);
		$this->assertSame('rejected', $result['status']);
		$this->assertSame('rejected', $this->saved[0]['status']);
	}//end testBeoordeelingRejectionSetsStatusRejected()

	/**
	 * beoordeeling: pending list uses the `status` field, not `registratiestatus`.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md#requirement-review-moderation-must-reuse-the-existing-moderation-queue-mechanism-not-a-second-one
	 */
	public function testBeoordeelingListPending(): void {
		$one = $this->entity(['id' => 'rev-3', 'name' => 'Q1 review', 'status' => 'pending']);
		$objectService = $this->objectService([$one]);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->listPending(type: ModerationService::MODERATED_TYPE_REVIEW);
		$this->assertTrue($result['ok']);
		$this->assertCount(1, $result['items']);
		$this->assertSame('Q1 review', $result['items'][0]['name']);
	}//end testBeoordeelingListPending()

	/**
	 * beoordeeling: a non-pending review cannot be (re-)decided — same
	 * idempotency guard as organisatie, generalised across the status field.
	 *
	 * @return void
	 */
	public function testBeoordeelingNonPendingCannotBeApproved(): void {
		$active = $this->entity(['id' => 'rev-4', 'name' => 'Already approved', 'status' => 'approved']);
		$objectService = $this->objectServiceWithFind($active);
		$moderation = new ModerationService($this->container($objectService), $this->settings(), $this->logger());

		$result = $moderation->approve('rev-4', type: ModerationService::MODERATED_TYPE_REVIEW);
		$this->assertFalse($result['ok']);
		$this->assertStringContainsString('not pending', $result['reason']);
		$this->assertSame([], $this->saved);
	}//end testBeoordeelingNonPendingCannotBeApproved()

	/**
	 * Build an ObjectService mock whose searchObjects returns $found and whose
	 * saveObject captures the data bag.
	 *
	 * @param array<int,mixed> $found The search result.
	 *
	 * @return ObjectServiceInterface The mock.
	 */
	private function objectService(array $found): ObjectServiceInterface {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturn($found);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) {
				$this->saved[] = $object;
				return $this->createStub(ObjectEntity::class);
			}
		);
		return $objectService;
	}//end objectService()

	/**
	 * Build an ObjectService mock whose find() returns $entity (and saveObject
	 * captures), for the moderation decide() path.
	 *
	 * @param ObjectEntity $entity The entity find() returns.
	 *
	 * @return ObjectServiceInterface The mock.
	 */
	private function objectServiceWithFind(ObjectEntity $entity): ObjectServiceInterface {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($entity);
		$objectService->method('saveObject')->willReturnCallback(
			function (array $object) {
				$this->saved[] = $object;
				return $this->createStub(ObjectEntity::class);
			}
		);
		return $objectService;
	}//end objectServiceWithFind()

	/**
	 * Build an ObjectEntity stub returning the given data bag + uuid.
	 *
	 * @param array<string,mixed> $data The data bag (with 'id').
	 *
	 * @return ObjectEntity The entity.
	 */
	private function entity(array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getUuid')->willReturn((string)($data['id'] ?? ''));
		return $entity;
	}//end entity()

	/**
	 * Build a container resolving the OR ObjectService.
	 *
	 * @param ObjectServiceInterface $objectService The OR ObjectService.
	 *
	 * @return ContainerInterface The container.
	 */
	private function container(ObjectServiceInterface $objectService): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			function (string $id) use ($objectService) {
				if ($id === 'OCA\\OpenRegister\\Service\\ObjectService') {
					return $objectService;
				}
				throw new \RuntimeException('not bound: ' . $id);
			}
		);
		return $container;
	}//end container()

	/**
	 * Build a SettingsService mock resolving the organisatie register/schema.
	 *
	 * @return SettingsService The mock.
	 */
	private function settings(): SettingsService {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getRegisterIdForObjectType')->willReturn(1);
		$settings->method('getSchemaIdForObjectType')->willReturn(2);
		return $settings;
	}//end settings()

	/**
	 * Build a logger mock.
	 *
	 * @return LoggerInterface The mock.
	 */
	private function logger(): LoggerInterface {
		return $this->createMock(LoggerInterface::class);
	}//end logger()
}//end class
