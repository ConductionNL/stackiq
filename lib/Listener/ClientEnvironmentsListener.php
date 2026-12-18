<?php

/**
 * Answers keepiq with the environments of a client.
 *
 * @category Listener
 * @package  OCA\Stackiq\Listener
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
 */

declare(strict_types=1);

namespace OCA\Stackiq\Listener;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\SearchSelection;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Answers keepiq's `ClientEnvironmentsRequestedEvent` (keepiq client-organisation-scope
 * REQ-COS-002): one row `{ref, label}` per environment of the client with status active
 * or suspended, `ref` the environment uuid and `label` its address. Planned and retired
 * environments, and environments without a client, are never offered.
 *
 * The event class is keepiq's and is named by string only, so stackiq boots and runs
 * without keepiq and the listener never fires there. The event is read by method:
 * the client id from `getClientOrganisationId()` (or `getClientId()`), each row given to
 * `addEnvironment(ref, label)`. An event without those methods is left unanswered,
 * which keepiq treats as no environments (fail closed).
 *
 * @implements IEventListener<Event>
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
 *
 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
 */
class ClientEnvironmentsListener implements IEventListener {

	public const EVENT = 'OCA\\Keepiq\\Event\\ClientEnvironmentsRequestedEvent';

	public const OFFERED = ['active', 'suspended'];

	private const REGISTER = 'stackiq';

	private const LIMIT = 500;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 * @param LoggerInterface    $logger    The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Answer the environments of the asked client.
	 *
	 * @param Event $event The event to handle.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
	 */
	#[Override]
	public function handle(Event $event): void {
		if (self::isAsked(event: $event) === false || method_exists($event, 'addEnvironment') === false) {
			return;
		}

		$client = self::clientOf(event: $event);
		if ($client === '') {
			return;
		}

		try {
			$environments = $this->environmentsOf(client: $client);
		} catch (Throwable $e) {
			$this->logger->warning('ClientEnvironmentsListener: environments not readable, none offered', ['error' => $e->getMessage()]);
			return;
		}

		foreach (self::rows(environments: $environments, client: $client) as $row) {
			$event->addEnvironment($row['ref'], $row['label']);
		}
	}//end handle()

	/**
	 * The rows to answer: active or suspended environments of the client with an id and an address. Pure.
	 *
	 * @param list<array<string, mixed>> $environments Environments (each with id).
	 * @param string                     $client       The pipelinq client id.
	 *
	 * @return list<array{ref: string, label: string}>
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
	 */
	public static function rows(array $environments, string $client): array {
		$rows = [];
		foreach ($environments as $environment) {
			$ref   = ($environment['id'] ?? null);
			$label = ($environment['host'] ?? null);
			if (($environment['client'] ?? null) !== $client
				|| in_array(($environment['status'] ?? null), self::OFFERED, true) === false
				|| is_string($ref) === false || $ref === ''
				|| is_string($label) === false || trim($label) === ''
			) {
				continue;
			}

			$rows[$ref] = ['ref' => $ref, 'label' => trim($label)];
		}

		$rows = array_values($rows);
		usort($rows, static fn (array $a, array $b): int => strcmp($a['label'], $b['label']));

		return $rows;
	}//end rows()

	/**
	 * Whether the event is keepiq's question (or a subclass of it), checked by name so
	 * keepiq's class is never needed.
	 *
	 * @param Event $event The event.
	 *
	 * @return boolean
	 */
	private static function isAsked(Event $event): bool {
		return in_array(self::EVENT, array_merge([get_class($event)], array_values(class_parents($event))), true);
	}//end isAsked()

	/**
	 * The client id the event asks for, or '' when it carries none.
	 *
	 * @param object $event The event.
	 *
	 * @return string The pipelinq client id.
	 */
	private static function clientOf(object $event): string {
		foreach (['getClientOrganisationId', 'getClientId'] as $getter) {
			if (method_exists($event, $getter) === true) {
				$client = $event->$getter();
				if (is_string($client) === true) {
					return trim($client);
				}
			}
		}

		return '';
	}//end clientOf()

	/**
	 * The environments of one client. keepiq asks in-process for a staff member it already
	 * authorised, so this reads without the caller's rights and answers only ref and label.
	 *
	 * @param string $client The pipelinq client id.
	 *
	 * @return list<array<string, mixed>> The environments, each with its id.
	 */
	private function environmentsOf(string $client): array {
		$service = $this->container->get(ObjectServiceInterface::class);
		$found   = $service->searchObjectsBySlug(
			...(new SearchSelection())->bySlug(service: $service, register: self::REGISTER, schema: 'stackiqEnvironment'),
			filters: ['client' => $client, '_limit' => self::LIMIT],
			_rbac: false,
			_multitenancy: false
		);
		if (is_array($found) === false) {
			return [];
		}

		$rows = [];
		foreach (($found['results'] ?? $found) as $row) {
			if ($row instanceof ObjectEntityInterface) {
				$rows[] = $row->getObject() + ['id' => $row->getUuid()];
				continue;
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end environmentsOf()
}//end class
