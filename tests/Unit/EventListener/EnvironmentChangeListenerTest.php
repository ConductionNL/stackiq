<?php

/**
 * Changes to an environment, a workplace check or a window are written as events, deferred.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\EventListener\EnvironmentEventsListener;
use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use OCA\Stackiq\Tests\Unit\Support\FakeEnvironmentRecords;
use OCP\BackgroundJob\IJobList;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../Support/FakeEnvironmentRecords.php';

/**
 * REQ-CEI-003, REQ-EHB-004 and REQ-MSR-008, from the saved object to the written event.
 */
class EnvironmentChangeListenerTest extends TestCase {

	/**
	 * The records.
	 *
	 * @var FakeEnvironmentRecords
	 */
	private FakeEnvironmentRecords $records;

	/**
	 * The jobs queued.
	 *
	 * @var list<array{0: string, 1: mixed}>
	 */
	private array $queued = [];

	/**
	 * Zuiddrecht's environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->records = new FakeEnvironmentRecords();
		$this->records->put('environment', 'env-zuiddrecht', [
			'host' => 'zuiddrecht.conduction.cloud', 'kind' => 'instance', 'status' => 'active', 'client' => 'client-zuiddrecht',
			'nextcloudVersion' => '31.0.4', 'apps' => [['appId' => 'filinq', 'name' => 'Filinq', 'installedVersion' => '1.8.2']],
		]);
	}//end setUp()

	/**
	 * The listener with a recording job list.
	 *
	 * @return EnvironmentEventsListener
	 */
	private function listener(): EnvironmentEventsListener {
		$jobs = $this->createMock(IJobList::class);
		$jobs->method('add')->willReturnCallback(function (string $job, mixed $argument): void {
			$this->queued[] = [$job, $argument];
		});
		return new EnvironmentEventsListener($this->records, $jobs, new NullLogger());
	}//end listener()

	/**
	 * Run the queued jobs through the writer, as cron would.
	 *
	 * @return void
	 */
	private function runJobs(): void {
		$writer = new EnvironmentEventWriter($this->records);
		foreach ($this->queued as [, $argument]) {
			match ($argument['kind']) {
				EnvironmentEventsJob::INVENTORY => $writer->inventoryChanged(environmentId: $argument['id'], before: $argument['before'], occurredAt: $argument['occurredAt']),
				EnvironmentEventsJob::WORKPLACE => $writer->workplaceResult(checkId: $argument['id'], before: $argument['before']),
				EnvironmentEventsJob::WINDOW_COMPLETED => $writer->windowCompleted(windowId: $argument['id']),
			};
		}

		$this->queued = [];
	}//end runJobs()

	/**
	 * An entity double.
	 *
	 * @param string               $slug The schema slug.
	 * @param string               $id   The id.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $slug, string $id, array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getSchema')->willReturn((string) $this->records->ids[$slug]);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getUuid')->willReturn($id);
		return $entity;
	}//end entity()

	/**
	 * Scenario "An update is logged": queued in the listener, written in the job, with the client.
	 *
	 * @return void
	 */
	public function testAnUpdateIsLogged(): void {
		$old = ['nextcloudVersion' => '31.0.4', 'apps' => [['appId' => 'filinq', 'name' => 'Filinq', 'installedVersion' => '1.8.1']]];
		$new = $this->records->find('environment', 'env-zuiddrecht');
		$this->listener()->handle(new ObjectUpdatedEvent($this->entity('environment', 'env-zuiddrecht', $new), $this->entity('environment', 'env-zuiddrecht', $old)));

		$this->assertCount(1, $this->queued);
		$this->assertSame([], ($this->records->rows['environmentEvent'] ?? []), 'the listener only queues');

		$this->runJobs();
		$events = array_values($this->records->rows['environmentEvent']);
		$this->assertCount(1, $events);
		$this->assertSame('app-updated', $events[0]['type']);
		$this->assertSame(['1.8.1', '1.8.2'], [$events[0]['fromVersion'], $events[0]['toVersion']]);
		$this->assertSame('env-zuiddrecht', $events[0]['environment']);
	}//end testAnUpdateIsLogged()

	/**
	 * Scenario "An unchanged report writes no event": nothing is even queued.
	 *
	 * @return void
	 */
	public function testAnUnchangedReportWritesNoEvent(): void {
		$same = $this->records->find('environment', 'env-zuiddrecht');
		$this->listener()->handle(new ObjectUpdatedEvent($this->entity('environment', 'env-zuiddrecht', $same), $this->entity('environment', 'env-zuiddrecht', $same)));

		$this->assertSame([], $this->queued);
	}//end testAnUnchangedReportWritesNoEvent()

	/**
	 * Scenario "An outage and its recovery": one incident from 14.10 of 50 minutes, in the incident tone.
	 *
	 * @return void
	 */
	public function testAnOutageAndItsRecovery(): void {
		$results = [
			['state' => 'ok', 'checkedAt' => '2026-11-26T14:05:00+01:00'],
			['state' => 'failed', 'checkedAt' => '2026-11-26T14:10:00+01:00', 'failingSince' => '2026-11-26T14:10:00+01:00'],
			['state' => 'failed', 'checkedAt' => '2026-11-26T14:15:00+01:00', 'failingSince' => '2026-11-26T14:10:00+01:00'],
			['state' => 'failed', 'checkedAt' => '2026-11-26T14:20:00+01:00', 'failingSince' => '2026-11-26T14:10:00+01:00'],
			['state' => 'ok', 'checkedAt' => '2026-11-26T15:00:00+01:00'],
		];
		$before = null;
		foreach ($results as $result) {
			$check = $result + ['environment' => 'env-zuiddrecht', 'service' => 'workplace', 'expectedIntervalMinutes' => 5];
			$this->records->put('environmentCheck', 'check-workplace', $check);
			$this->listener()->handle(new ObjectUpdatedEvent($this->entity('environmentCheck', 'check-workplace', $check), $this->entity('environmentCheck', 'check-workplace', ($before ?? []))));
			$this->runJobs();
			$before = $check;
		}

		$incidents = array_values(array_filter($this->records->rows['environmentEvent'] ?? [], static fn (array $event): bool => $event['type'] === 'incident'));
		$this->assertCount(1, $incidents);
		$this->assertSame('2026-11-26T14:10:00+01:00', $incidents[0]['occurredAt']);
		$this->assertSame(50, $incidents[0]['durationMinutes']);
		$this->assertSame('incident', $incidents[0]['tone']);

		$day = array_values($this->records->rows['availabilityDay'])[0];
		$this->assertSame('2026-11-26', $day['date']);
		$this->assertSame(5, $day['samples']);
		$this->assertSame(15, $day['downMinutes']);
		$this->assertSame(50, $day['incidents'][0]['minutes']);
	}//end testAnOutageAndItsRecovery()

	/**
	 * Scenario "The upgrade completes": one maintenance-completed event; the stored version is unchanged.
	 *
	 * @return void
	 */
	public function testTheUpgradeCompletes(): void {
		$window = ['environment' => 'env-zuiddrecht', 'status' => 'completed', 'release' => '2026.12', 'endsAt' => '2026-12-18T22:00:00+01:00', 'changes' => [['target' => 'nextcloud', 'fromVersion' => '31.0.4', 'toVersion' => '32']]];
		$this->records->put('maintenanceWindow', 'w-zuiddrecht', $window);
		$listener = $this->listener();
		$listener->handle(new ObjectUpdatedEvent($this->entity('maintenanceWindow', 'w-zuiddrecht', $window), $this->entity('maintenanceWindow', 'w-zuiddrecht', ['status' => 'in progress'] + $window)));
		$listener->handle(new ObjectUpdatedEvent($this->entity('maintenanceWindow', 'w-zuiddrecht', $window), $this->entity('maintenanceWindow', 'w-zuiddrecht', ['status' => 'in progress'] + $window)));
		$this->runJobs();

		$events = array_values($this->records->rows['environmentEvent']);
		$this->assertCount(1, $events, 'written once, even when the completion is seen twice');
		$this->assertSame('maintenance-completed', $events[0]['type']);
		$this->assertSame('2026-12-18T22:00:00+01:00', $events[0]['occurredAt']);
		$this->assertStringContainsString('2026.12', $events[0]['label']);
		$this->assertSame('31.0.4', $this->records->find('environment', 'env-zuiddrecht')['nextcloudVersion']);
	}//end testTheUpgradeCompletes()
}//end class
