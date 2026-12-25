<?php

/**
 * Stackiq environment change listener.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use DateTimeInterface;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\Stackiq\BackgroundJob\EnvironmentEventsJob;
use OCA\Stackiq\Service\Environment\EnvironmentChangeDiff;
use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * On an update of an environment, diffs the stored and the new app list and
 * Nextcloud version and queues the events (written deferred by
 * EnvironmentEventsJob, never inside the write), then links installed apps to
 * catalogue applications by Nextcloud app id.
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 *
 * @template-implements IEventListener<Event>
 */
class EnvironmentChangeListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentEventWriter $writer  Recognises environments, links modules.
	 * @param EnvironmentChangeDiff  $diff    Names the differences.
	 * @param IJobList               $jobList Queues the event write.
	 * @param ITimeFactory           $time    The clock.
	 * @param LoggerInterface        $logger  The logger.
	 */
	public function __construct(
		private readonly EnvironmentEventWriter $writer,
		private readonly EnvironmentChangeDiff $diff,
		private readonly IJobList $jobList,
		private readonly ITimeFactory $time,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Handle an OpenRegister object update.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 */
	#[Override]
	public function handle(Event $event): void {
		if (($event instanceof ObjectUpdatedEvent) === false) {
			return;
		}

		$new = $event->getNewObject();
		try {
			if ($this->writer->isEnvironment(object: $new) === false) {
				return;
			}

			$this->recordEvents(old: $event->getOldObject(), new: $new);
			$this->writer->linkModules(environment: $new);
		} catch (Throwable $e) {
			$context = ['uuid' => $new->getUuid(), 'error' => $e->getMessage()];
			$this->logger->error('EnvironmentChangeListener: could not record the environment change', $context);
		}//end try
	}//end handle()

	/**
	 * Queue the events the update caused.
	 *
	 * @param mixed $old The object before the update, or null.
	 * @param mixed $new The object after the update.
	 *
	 * @return void
	 */
	private function recordEvents(mixed $old, mixed $new): void {
		$data   = $new->getObject();
		$before = [];
		if ($old !== null) {
			$before = $old->getObject();
		}

		$client = null;
		if (is_string($data['client'] ?? null) === true) {
			$client = $data['client'];
		}

		$events = $this->diff->events(
			old: $before,
			new: $data,
			occurredAt: $this->time->getDateTime()->format(DateTimeInterface::ATOM)
		);
		if ($events === []) {
			return;
		}

		$this->jobList->add(
			EnvironmentEventsJob::class,
			[
				'environment' => $new->getUuid(),
				'client'      => $client,
				'events'      => $events,
			]
		);
	}//end recordEvents()
}//end class
