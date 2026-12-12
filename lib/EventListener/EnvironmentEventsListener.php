<?php

/**
 * Stackiq EnvironmentEventsListener
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use DateTimeImmutable;
use DateTimeInterface;
use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\Service\Environment\EnvironmentRecords;
use OCA\Stackiq\Service\Environment\EnvironmentRowRules;
use OCA\Stackiq\Service\Environment\InventoryDiff;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Queues the deferred writes after an environment, a workplace check or an environment window was saved.
 *
 * Only queues: the writes run in EnvironmentEventsJob, never inside the
 * write that triggered them (ADR-078).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentEventsListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentRecords $records The environment records.
	 * @param IJobList           $jobList The job list.
	 * @param LoggerInterface    $logger  The logger.
	 */
	public function __construct(
		private readonly EnvironmentRecords $records,
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle a created or updated object.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatedEvent) {
			$new = $event->getObject();
			$old = null;
		} elseif ($event instanceof ObjectUpdatedEvent) {
			$new = $event->getNewObject();
			$old = $event->getOldObject();
		} else {
			return;
		}

		try {
			$slug = $this->records->slugOf(object: $new);
			$job  = self::jobFor(slug: $slug, id: (string) $new->getUuid(), new: (array) $new->getObject(), old: ($old !== null) ? (array) $old->getObject() : null);
			if ($job !== null) {
				$this->jobList->add(EnvironmentEventsJob::class, $job);
			}
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentEventsListener: could not queue the deferred write', ['error' => $e->getMessage()]);
		}
	}//end handle()

	/**
	 * The job argument for a saved object, or null when nothing follows from it.
	 *
	 * @param string|null               $slug The schema slug, null when not an environment schema.
	 * @param string                    $id   The object id.
	 * @param array<string, mixed>      $new  The object as saved.
	 * @param array<string, mixed>|null $old  The object before, null on create.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
	 */
	public static function jobFor(?string $slug, string $id, array $new, ?array $old): ?array {
		$now = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		if ($slug === 'environment' && $old !== null && InventoryDiff::events(before: $old, after: $new, occurredAt: $now) !== []) {
			return [
				'kind' => EnvironmentEventsJob::INVENTORY,
				'id' => $id,
				'occurredAt' => $now,
				'before' => ['apps' => ($old['apps'] ?? []), 'nextcloudVersion' => ($old['nextcloudVersion'] ?? null)],
			];
		}

		if ($slug === 'environmentCheck' && ($new['service'] ?? '') === 'workplace') {
			$before = null;
			if ($old !== null) {
				$before = ['state' => ($old['state'] ?? null), 'failingSince' => ($old['failingSince'] ?? null), 'checkedAt' => ($old['checkedAt'] ?? null)];
			}

			return ['kind' => EnvironmentEventsJob::WORKPLACE, 'id' => $id, 'checkedAt' => ($new['checkedAt'] ?? null), 'before' => $before];
		}

		if ($slug === 'maintenanceWindow'
			&& EnvironmentRowRules::idOf(value: ($new['environment'] ?? null)) !== ''
			&& ($new['status'] ?? '') === 'completed'
			&& ($old['status'] ?? '') !== 'completed'
		) {
			return ['kind' => EnvironmentEventsJob::WINDOW_COMPLETED, 'id' => $id];
		}

		return null;
	}//end jobFor()
}//end class
