<?php

/**
 * Stackiq ClientEnvironmentsListener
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

use OCA\Stackiq\Service\Environment\EnvironmentRecords;
use OCA\Stackiq\Service\Environment\EnvironmentRowRules;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers keepiq's `ClientEnvironmentsRequestedEvent` with the live environments of one client.
 *
 * Registered by class name only when keepiq's event class exists, so
 * stackiq runs without keepiq. The event is read duck-typed: the client id
 * from getClientOrganisationId() or getClientId(), the answer through
 * addEnvironment(ref, label) or setEnvironments(list).
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
 */
class ClientEnvironmentsListener implements IEventListener {

	/**
	 * Keepiq's event class.
	 */
	public const EVENT_CLASS = 'OCA\Keepiq\Event\ClientEnvironmentsRequestedEvent';

	/**
	 * Constructor.
	 *
	 * @param EnvironmentRecords $records The environment records.
	 * @param LoggerInterface    $logger  The logger.
	 */
	public function __construct(
		private readonly EnvironmentRecords $records,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Answer the event with `{ref, label}` per active or suspended environment of the client.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
	 */
	public function handle(Event $event): void {
		if (is_a($event, self::EVENT_CLASS) === false) {
			return;
		}

		$clientId = self::clientIdOf(event: $event);
		if ($clientId === '') {
			return;
		}

		try {
			$rows = self::rows(environments: $this->records->search(slug: 'environment', filters: ['client' => $clientId, 'status' => EnvironmentRowRules::LIVE_STATUSES]), clientId: $clientId);
		} catch (Throwable $e) {
			$this->logger->warning('ClientEnvironmentsListener: could not read the environments', ['error' => $e->getMessage()]);
			return;
		}

		self::answer(event: $event, rows: $rows);
	}//end handle()

	/**
	 * The rows to answer: the client's live environments, `{ref, label}`.
	 *
	 * The status and client are checked again, so a store that ignores a filter still answers only the client's own live environments.
	 *
	 * @param list<array<string, mixed>> $environments The environments read.
	 * @param string                     $clientId     The client.
	 *
	 * @return list<array{ref: string, label: string}>
	 */
	public static function rows(array $environments, string $clientId): array {
		$rows = [];
		foreach ($environments as $environment) {
			$host = trim((string) ($environment['host'] ?? ''));
			if ($host === ''
				|| (string) ($environment['client'] ?? '') !== $clientId
				|| in_array(($environment['status'] ?? ''), EnvironmentRowRules::LIVE_STATUSES, true) === false
			) {
				continue;
			}

			$rows[] = ['ref' => (string) $environment['id'], 'label' => $host];
		}

		return $rows;
	}//end rows()

	/**
	 * The client id the event asks about.
	 *
	 * @param object $event The event.
	 *
	 * @return string
	 */
	private static function clientIdOf(object $event): string {
		foreach (['getClientOrganisationId', 'getClientId'] as $method) {
			if (method_exists($event, $method) === true) {
				return trim((string) $event->$method());
			}
		}

		return '';
	}//end clientIdOf()

	/**
	 * Hand the rows to the event.
	 *
	 * @param object                                  $event The event.
	 * @param list<array{ref: string, label: string}> $rows  The rows.
	 *
	 * @return void
	 */
	private static function answer(object $event, array $rows): void {
		if (method_exists($event, 'addEnvironment') === true) {
			foreach ($rows as $row) {
				$event->addEnvironment($row['ref'], $row['label']);
			}

			return;
		}

		if (method_exists($event, 'setEnvironments') === true) {
			$event->setEnvironments($rows);
		}
	}//end answer()
}//end class
