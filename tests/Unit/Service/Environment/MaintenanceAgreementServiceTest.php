<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTime;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\OpenRegister\Service\Lifecycle\TransitionEngine;
use OCA\Stackiq\Service\Environment\MaintenanceAgreementService;
use OCA\Stackiq\Service\OptionalObjectService;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Opening the agreement ticket once per window, and writing the agreement back.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-009-a-planned-environment-window-has-a-ticket-the-client-agrees-on
 */
final class MaintenanceAgreementServiceTest extends TestCase {

	private const WINDOW = ['environment' => 'env-zuiddrecht', 'client' => 'client-zuiddrecht', 'status' => 'planned', 'title' => 'Nextcloud 33.0.2'];

	/** @var ObjectServiceInterface&MockObject */
	private ObjectServiceInterface $objects;

	/** @var TransitionEngine&MockObject */
	private TransitionEngine $engine;

	/** @var list<array{object: array<string, mixed>, options: ObjectSaveOptions}> */
	private array $saved = [];

	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->engine  = $this->createMock(TransitionEngine::class);
		$this->objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
				$this->saved[] = ['object' => $object, 'options' => $options];
				return $this->entity(uuid: ($options->uuid ?? 'ticket-new'), data: $object);
			}
		);
	}

	private function entity(string $uuid, array $data): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($data);
		return $entity;
	}

	private function service(): MaintenanceAgreementService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): object => match ($id) {
				ObjectServiceInterface::class => $this->objects,
				TransitionEngine::class => $this->engine,
			}
		);
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new DateTime('2026-12-18T09:13:00+01:00'));

		return new MaintenanceAgreementService(
			new OptionalObjectService($container, $this->createMock(LoggerInterface::class)),
			$container,
			$time
		);
	}

	/**
	 * @param array<string, array<string, mixed>> $byId Objects by id.
	 */
	private function stored(array $byId): void {
		$this->objects->method('find')->willReturnCallback(
			fn (int|string $id, ?ObjectFindOptions $options = null): ?ObjectEntityInterface => isset($byId[$id]) ? $this->entity(uuid: (string) $id, data: $byId[$id]) : null
		);
	}

	public function testAPlannedWindowGetsOneTicketWaitingOnTheClient(): void {
		$this->stored(['window-1' => self::WINDOW]);
		$this->objects->method('searchObjects')->willReturn([]);
		$this->engine->expects(self::once())->method('transitionAsSystem')->with('ticket-new', 'await', 'stackiq');

		self::assertSame('ticket-new', $this->service()->openTicket('window-1'));

		self::assertCount(2, $this->saved);
		self::assertSame('request', $this->saved[0]['object']['ticketType']);
		self::assertSame('client-zuiddrecht', $this->saved[0]['object']['client']);
		self::assertSame('window-1', $this->saved[0]['object']['externalKey']);
		self::assertSame('window-1', $this->saved[1]['options']->uuid);
		self::assertSame('ticket-new', $this->saved[1]['object']['ticket']);
		self::assertSame('awaiting', $this->saved[1]['object']['agreement']);
		self::assertSame('Nextcloud 33.0.2', $this->saved[1]['object']['title']);
	}

	public function testARetryLinksTheTicketItAlreadyOpened(): void {
		$this->stored(['window-1' => self::WINDOW]);
		$this->objects->method('searchObjects')->willReturn([$this->entity(uuid: 'ticket-old', data: [])]);
		$this->engine->expects(self::never())->method('transitionAsSystem');

		self::assertSame('ticket-old', $this->service()->openTicket('window-1'));

		self::assertCount(1, $this->saved);
		self::assertSame('ticket-old', $this->saved[0]['object']['ticket']);
	}

	public function testAWindowThatHasATicketIsLeftAlone(): void {
		$this->stored(['window-1' => self::WINDOW + ['ticket' => 'ticket-1']]);
		$this->engine->expects(self::never())->method('transitionAsSystem');

		self::assertNull($this->service()->openTicket('window-1'));
		self::assertSame([], $this->saved);
	}

	public function testTheClientsAgreementMarksTheWindowAgreed(): void {
		$this->stored([
			'ticket-1' => ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1'],
			'window-1' => self::WINDOW + ['ticket' => 'ticket-1', 'agreement' => 'awaiting'],
		]);

		$window = $this->service()->recordAgreement('ticket-1', ['occurredAt' => '2026-12-18T09:12:00+01:00', 'reporterName' => 'Fatima El-Amrani']);

		self::assertSame('window-1', $window);
		self::assertCount(1, $this->saved);
		self::assertSame('window-1', $this->saved[0]['options']->uuid);
		self::assertSame('agreed', $this->saved[0]['object']['agreement']);
		self::assertSame('Fatima El-Amrani', $this->saved[0]['object']['agreedBy']);
		self::assertSame('2026-12-18T09:12:00+01:00', $this->saved[0]['object']['agreedAt']);
		self::assertSame('Nextcloud 33.0.2', $this->saved[0]['object']['title']);
	}

	public function testAnApprovalOfAnotherRequestChangesNoWindow(): void {
		$this->stored(['ticket-2' => ['externalSystem' => 'jira', 'externalKey' => 'SALES-12']]);

		self::assertNull($this->service()->recordAgreement('ticket-2', []));
		self::assertSame([], $this->saved);
	}

	public function testAMoveRequestMakesTheWindowReadMoveRequestedAndKeepsItsDate(): void {
		$window = self::WINDOW + ['ticket' => 'ticket-1', 'agreement' => 'awaiting', 'startsAt' => '2026-12-20T02:00:00+01:00'];
		$this->stored([
			'ticket-2' => ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1', 'client' => 'client-zuiddrecht'],
			'window-1' => $window,
		]);

		self::assertSame('window-1', $this->service()->recordMoveRequest('ticket-2'));

		self::assertCount(1, $this->saved);
		self::assertSame('window-1', $this->saved[0]['options']->uuid);
		self::assertSame('move-requested', $this->saved[0]['object']['agreement']);
		self::assertSame('ticket-2', $this->saved[0]['object']['ticket']);
		self::assertSame('2026-12-20T02:00:00+01:00', $this->saved[0]['object']['startsAt']);
	}

	public function testTheWindowsOwnAgreementTicketIsNoAskToMove(): void {
		$this->stored([
			'ticket-1' => ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1'],
			'window-1' => self::WINDOW + ['ticket' => 'ticket-1', 'agreement' => 'awaiting'],
		]);

		self::assertNull($this->service()->recordMoveRequest('ticket-1'));
		self::assertSame([], $this->saved);
	}

	public function testAnAskToMoveAfterTheClientAgreedChangesNothing(): void {
		$this->stored([
			'ticket-2' => ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1'],
			'window-1' => self::WINDOW + ['ticket' => 'ticket-1', 'agreement' => 'agreed'],
		]);

		self::assertNull($this->service()->recordMoveRequest('ticket-2'));
		self::assertSame([], $this->saved);
	}

	public function testATicketOfAnotherSystemChangesNoWindow(): void {
		$this->stored(['ticket-2' => ['externalSystem' => 'jira', 'externalKey' => 'SALES-12']]);

		self::assertNull($this->service()->recordMoveRequest('ticket-2'));
		self::assertSame([], $this->saved);
	}

	public function testATicketOfAnotherClientDoesNotMoveTheWindow(): void {
		$this->stored([
			'ticket-2' => ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1', 'client' => 'client-other'],
			'window-1' => self::WINDOW + ['ticket' => 'ticket-1', 'agreement' => 'awaiting'],
		]);

		self::assertNull($this->service()->recordMoveRequest('ticket-2'));
		self::assertSame([], $this->saved);
	}

	public function testATicketWithoutAClientDoesNotMoveTheWindow(): void {
		$this->stored([
			'ticket-2' => ['externalSystem' => 'stackiq-maintenance', 'externalKey' => 'window-1'],
			'window-1' => self::WINDOW + ['ticket' => 'ticket-1', 'agreement' => 'awaiting'],
		]);

		self::assertNull($this->service()->recordMoveRequest('ticket-2'));
		self::assertSame([], $this->saved);
	}
}
