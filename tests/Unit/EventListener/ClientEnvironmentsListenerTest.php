<?php

declare(strict_types=1);

namespace OCA\Keepiq\Event\Handover {
	if (class_exists(ClientEnvironmentsRequestedEvent::class) === false) {
		/**
		 * Test double of keepiq's event (keepiq client-organisation-scope REQ-COS-002).
		 */
		class ClientEnvironmentsRequestedEvent extends \OCP\EventDispatcher\Event {
			/** @var list<array{ref: string, label: string}> */
			public array $rows = [];

			public function __construct(private string $clientOrganisationId) {
				parent::__construct();
			}

			public function getClientOrganisationId(): string {
				return $this->clientOrganisationId;
			}

			/** @param array<int, mixed> $rows */
			public function answer(array $rows): void {
				foreach ($rows as $row) {
					$this->rows[] = $row;
				}
			}
		}
	}
}

namespace OCA\Stackiq\Tests\Unit\EventListener {

	use OCA\Keepiq\Event\Handover\ClientEnvironmentsRequestedEvent;
	use OCA\OpenRegister\Contract\ObjectServiceInterface;
	use OCA\Stackiq\Listener\ClientEnvironmentsListener;
	use OCP\EventDispatcher\Event;
	use PHPUnit\Framework\TestCase;
	use Psr\Container\ContainerInterface;
	use Psr\Log\LoggerInterface;

	/**
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
	 */
	class ClientEnvironmentsListenerTest extends TestCase {

		private const ZD = '6f1c3a52-0000-4000-8000-00000000zd01';

		public function testNoorHandsOverToZuiddrecht(): void {
			$rows = ClientEnvironmentsListener::rows(
				environments: [
					['id' => 'e-1', 'client' => self::ZD, 'status' => 'active', 'host' => 'zuiddrecht.conduction.cloud'],
					['id' => 'e-2', 'client' => self::ZD, 'status' => 'retired', 'host' => 'oud.zuiddrecht.nl'],
					['id' => 'e-3', 'client' => self::ZD, 'status' => 'planned', 'host' => 'nieuw.zuiddrecht.nl'],
					['id' => 'e-4', 'client' => 'other', 'status' => 'active', 'host' => 'noorderwaard.commonground.nu'],
				],
				client: self::ZD
			);

			$this->assertSame([['ref' => 'e-1', 'label' => 'zuiddrecht.conduction.cloud']], $rows);
		}//end testNoorHandsOverToZuiddrecht()

		public function testSuspendedIsOfferedAndRowsWithoutIdOrHostAreNot(): void {
			$rows = ClientEnvironmentsListener::rows(
				environments: [
					['id' => 'e-9', 'client' => self::ZD, 'status' => 'suspended', 'host' => 'test.zuiddrecht.nl'],
					['client' => self::ZD, 'status' => 'active', 'host' => 'noid.zuiddrecht.nl'],
					['id' => 'e-8', 'client' => self::ZD, 'status' => 'active', 'host' => ' '],
					['id' => 'e-1', 'client' => self::ZD, 'status' => 'active', 'host' => 'a.zuiddrecht.nl'],
				],
				client: self::ZD
			);

			$this->assertSame(
				[['ref' => 'e-1', 'label' => 'a.zuiddrecht.nl'], ['ref' => 'e-9', 'label' => 'test.zuiddrecht.nl']],
				$rows
			);
		}//end testSuspendedIsOfferedAndRowsWithoutIdOrHostAreNot()

		public function testTheListenerAnswersTheEvent(): void {
			$service = $this->createMock(ObjectServiceInterface::class);
			$service->method('searchObjectsBySlug')->willReturn([
				'results' => [
					['id' => 'e-1', 'client' => self::ZD, 'status' => 'active', 'host' => 'zuiddrecht.conduction.cloud'],
					['id' => 'e-2', 'client' => self::ZD, 'status' => 'retired', 'host' => 'oud.zuiddrecht.nl'],
				],
			]);
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturn($service);

			$event = new ClientEnvironmentsRequestedEvent(self::ZD);
			(new ClientEnvironmentsListener($container, $this->createMock(LoggerInterface::class)))->handle($event);

			$this->assertSame([['ref' => 'e-1', 'label' => 'zuiddrecht.conduction.cloud']], $event->rows);
		}//end testTheListenerAnswersTheEvent()

		public function testAFailingReadAnswersNothing(): void {
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willThrowException(new \RuntimeException('OpenRegister down'));

			$event = new ClientEnvironmentsRequestedEvent(self::ZD);
			(new ClientEnvironmentsListener($container, $this->createMock(LoggerInterface::class)))->handle($event);

			$this->assertSame([], $event->rows);
		}//end testAFailingReadAnswersNothing()

		public function testAnEmptyClientOrAnotherEventReadsNothing(): void {
			$container = $this->createMock(ContainerInterface::class);
			$container->expects($this->never())->method('get');
			$listener = new ClientEnvironmentsListener($container, $this->createMock(LoggerInterface::class));

			$listener->handle(new ClientEnvironmentsRequestedEvent(' '));
			$listener->handle(new Event());
		}//end testAnEmptyClientOrAnotherEventReadsNothing()

		public function testEntityRowsAreReadAndACountAnswersNothing(): void {
			$entity = $this->createMock(\OCA\OpenRegister\Contract\ObjectEntityInterface::class);
			$entity->method('getObject')->willReturn(['client' => self::ZD, 'status' => 'active', 'host' => 'werkplek.zuiddrecht.nl']);
			$entity->method('getUuid')->willReturn('e-7');
			$service = $this->createMock(ObjectServiceInterface::class);
			$service->method('searchObjectsBySlug')->willReturnOnConsecutiveCalls([$entity, 'not a row'], 3);
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturn($service);
			$listener = new ClientEnvironmentsListener($container, $this->createMock(LoggerInterface::class));

			$event = new ClientEnvironmentsRequestedEvent(self::ZD);
			$listener->handle($event);
			$this->assertSame([['ref' => 'e-7', 'label' => 'werkplek.zuiddrecht.nl']], $event->rows);

			$counted = new ClientEnvironmentsRequestedEvent(self::ZD);
			$listener->handle($counted);
			$this->assertSame([], $counted->rows);
		}//end testEntityRowsAreReadAndACountAnswersNothing()
	}//end class
}
