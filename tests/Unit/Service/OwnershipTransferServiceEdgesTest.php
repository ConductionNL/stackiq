<?php

/**
 * Moving entries between organisations when OpenRegister answers badly: entries that vanish
 * mid-move, owners that cannot be read, lookups that throw and references of an odd shape.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-move-between-organisations/specs/move-between-organisations/spec.md#requirement-req-mbo-003-the-dry-run-shows-what-moves-and-what-stays-behind
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Organisation\OwnershipMap;
use OCA\Stackiq\Service\OwnershipTransferService;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Organisation\OwnershipMove;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

/**
 * Tests for OwnershipTransferService's failure paths.
 */
#[CoversClass(OwnershipTransferService::class)]
#[UsesClass(OwnershipMap::class)]
#[UsesClass(OwnershipMove::class)]
class OwnershipTransferServiceEdgesTest extends TestCase {

	/**
	 * The object service OpenRegister hands out.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objectService;

	/**
	 * Whether OpenRegister hands out an object service at all.
	 *
	 * @var boolean
	 */
	private bool $hasObjectService = true;

	/**
	 * Fresh object service per test.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->objectService = $this->createMock(originalClassName: ObjectServiceInterface::class);
	}//end setUp()

	/**
	 * The service over the mocked object service; schema ids 1 organisation, 2 module, 3 usage, 4 connection.
	 *
	 * @return OwnershipTransferService
	 */
	private function service(): OwnershipTransferService {
		$registerConfig = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$registerConfig->method('getVoorzieningenRegisterId')->willReturn(7);
		$registerConfig->method('getObjectService')->willReturnCallback(
			function (): ?ObjectServiceInterface {
				if ($this->hasObjectService === false) {
					return null;
				}

				return $this->objectService;
			}
		);

		$ids = ['organization' => 1, 'module' => 2, 'usage' => 3, 'connection' => 4];
		$objectTypes = $this->createMock(originalClassName: ObjectTypeLocatorInterface::class);
		$objectTypes->method('getSchemaIdForObjectType')->willReturnCallback(static fn (string $type): ?int => $ids[$type] ?? null);
		$objectTypes->method('getRegisterIdForObjectType')->willReturn(7);

		return new OwnershipTransferService(registerConfig: $registerConfig, objectTypes: $objectTypes, logger: new NullLogger());
	}//end service()

	/**
	 * An entity owned by an organisation.
	 *
	 * @param string|null          $organisation The owner, or null for none.
	 * @param array<string, mixed> $data         The data.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(?string $organisation, array $data): ObjectEntityInterface {
		$entity = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$entity->method('getOrganisation')->willReturn($organisation);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}//end entity()

	/**
	 * Answer find() from a queue per id: each call takes the next answer, the last one repeats.
	 *
	 * @param array<string, list<ObjectEntityInterface|null>> $answers The answers per id.
	 *
	 * @return void
	 */
	private function answers(array $answers): void {
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use (&$answers): ?ObjectEntityInterface {
				$queue = ($answers[(string) $id] ?? [null]);
				if (count($queue) > 1) {
					return array_shift($answers[(string) $id]);
				}

				return $queue[0];
			}
		);
	}//end answers()

	/**
	 * An entry planned to move that is gone by the time it is moved is not saved and not counted.
	 *
	 * @return void
	 */
	public function testAnEntryGoneBeforeTheMoveIsNotSaved(): void {
		$this->answers(answers: [
			'org-b' => [$this->entity(organisation: 'org-b', data: ['name' => 'B'])],
			'app-1' => [$this->entity(organisation: 'org-a', data: ['name' => 'Zaaksysteem']), null],
		]);
		$this->objectService->expects($this->never())->method('saveObject');

		$result = $this->service()->execute(objects: [['schema' => 'module', 'id' => 'app-1']], source: 'org-a', target: 'org-b');

		$this->assertSame(expected: 'move', actual: $result['items'][0]['action']);
		$this->assertSame(expected: 0, actual: $result['moved']);
	}//end testAnEntryGoneBeforeTheMoveIsNotSaved()

	/**
	 * A moving usage that cannot be read again names nothing that stays behind.
	 *
	 * @return void
	 */
	public function testAUsageThatCannotBeReadAgainLeavesNothingBehind(): void {
		$this->answers(answers: [
			'org-b' => [$this->entity(organisation: 'org-b', data: [])],
			'use-1' => [$this->entity(organisation: 'org-a', data: ['name' => 'Gebruik', 'connections' => ['con-1']]), null],
			'con-1' => [$this->entity(organisation: 'org-a', data: ['name' => 'Koppeling'])],
		]);

		$plan = $this->service()->plan(objects: [['schema' => 'usage', 'id' => 'use-1']], source: 'org-a', target: 'org-b');

		$this->assertSame(expected: 'move', actual: $plan['items'][0]['action']);
		$this->assertSame(expected: [], actual: $plan['staysBehind']);
	}//end testAUsageThatCannotBeReadAgainLeavesNothingBehind()

	/**
	 * Linked references that are neither a uuid nor an object, and the same connection twice, are listed once.
	 *
	 * @return void
	 */
	public function testOddAndRepeatedLinksAreListedOnce(): void {
		$this->answers(answers: [
			'org-b' => [$this->entity(organisation: 'org-b', data: [])],
			'use-1' => [$this->entity(organisation: 'org-a', data: ['name' => 'Gebruik', 'connections' => [5, 'con-1', ['uuid' => 'con-1'], null]])],
			'con-1' => [$this->entity(organisation: 'org-a', data: ['name' => 'Koppeling'])],
		]);

		$plan = $this->service()->plan(objects: [['schema' => 'usage', 'id' => 'use-1']], source: 'org-a', target: 'org-b');

		$this->assertSame(
			expected: [['schema' => 'connection', 'id' => 'con-1', 'name' => 'Koppeling', 'organisation' => 'org-a', 'linkedTo' => 'use-1']],
			actual: $plan['staysBehind']
		);
	}//end testOddAndRepeatedLinksAreListedOnce()

	/**
	 * An entry whose owner cannot be read (it throws, or there is none) is not owned by the source and does not move.
	 *
	 * @return void
	 */
	public function testAnUnreadableOwnerIsNotTheSource(): void {
		$throws = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$throws->method('getOrganisation')->willThrowException(new RuntimeException('no organisation column'));
		$throws->method('getObject')->willReturn(['name' => 'Broken']);

		$this->answers(answers: [
			'org-b' => [$this->entity(organisation: 'org-b', data: [])],
			'app-1' => [$throws],
			'app-2' => [$this->entity(organisation: null, data: ['name' => 'Ownerless'])],
		]);
		$this->objectService->expects($this->never())->method('saveObject');

		$result = $this->service()->execute(
			objects: [['schema' => 'module', 'id' => 'app-1'], ['schema' => 'module', 'id' => 'app-2']],
			source: 'org-a',
			target: 'org-b'
		);

		$this->assertSame(
			expected: ['Not owned by the source organisation', 'Not owned by the source organisation'],
			actual: array_column($result['items'], 'reason')
		);
		$this->assertSame(expected: ['Broken', 'Ownerless'], actual: array_column($result['items'], 'name'));
		$this->assertSame(expected: 0, actual: $result['moved']);
	}//end testAnUnreadableOwnerIsNotTheSource()

	/**
	 * A target lookup that throws, or no OpenRegister at all, makes the target unknown.
	 *
	 * @return void
	 */
	public function testAFailingLookupMakesTheTargetUnknown(): void {
		$this->objectService->method('find')->willThrowException(new RuntimeException('database gone'));
		$this->objectService->expects($this->never())->method('saveObject');

		$reason = 'The target organisation is unknown or the same as the source';
		$plan   = $this->service()->plan(objects: [['schema' => 'module', 'id' => 'app-1']], source: 'org-a', target: 'org-b');
		$this->assertSame(expected: $reason, actual: $plan['items'][0]['reason']);

		$this->hasObjectService = false;
		$plan = $this->service()->plan(objects: [['schema' => 'module', 'id' => 'app-1']], source: 'org-a', target: 'org-b');
		$this->assertSame(expected: $reason, actual: $plan['items'][0]['reason']);
	}//end testAFailingLookupMakesTheTargetUnknown()
	/**
	 * An entry moved while OpenRegister disappears before its save is not saved, and the move does not count it.
	 *
	 * @return void
	 */
	public function testAnObjectServiceGoneBeforeTheSaveSavesNothing(): void {
		$reads = 0;
		$owned = $this->entity(organisation: 'org-a', data: ['name' => 'Zaaksysteem']);
		$target = $this->entity(organisation: 'org-b', data: []);
		$this->objectService->method('find')->willReturnCallback(
			function (int|string $id, ?ObjectFindOptions $options = null) use (&$reads, $owned, $target): ?ObjectEntityInterface {
				if ($id === 'org-b') {
					return $target;
				}

				$reads++;
				if ($reads === 2) {
					$this->hasObjectService = false;
				}

				return $owned;
			}
		);
		$this->objectService->expects($this->never())->method('saveObject');

		$result = $this->service()->execute(objects: [['schema' => 'module', 'id' => 'app-1']], source: 'org-a', target: 'org-b');

		$this->assertSame(expected: 'move', actual: $result['items'][0]['action']);
		$this->assertSame(expected: 2, actual: $reads);
		$this->assertSame(expected: 0, actual: $result['moved']);
	}//end testAnObjectServiceGoneBeforeTheSaveSavesNothing()
}//end class
