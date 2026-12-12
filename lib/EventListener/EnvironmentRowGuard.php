<?php

/**
 * Stackiq EnvironmentRowGuard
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
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\Service\Environment\EnvironmentRecords;
use OCA\Stackiq\Service\Environment\EnvironmentRowRules;
use OCA\Stackiq\Service\Environment\InventoryDiff;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;

/**
 * Before an environment or one of its rows is stored.
 *
 * On an environment: a feed never writes what staff own and a new feed
 * environment waits for a client; each app keeps its first-seen time and
 * links to its catalogue application. On a row: the client comes from its
 * environment, a self-hosted environment gets no health or back-up rows,
 * and a check remembers when it started failing.
 *
 * @template-implements IEventListener<Event>
 *
 * @spec openspec/changes/client-environment-installation/design.md
 */
class EnvironmentRowGuard implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentRecords $records The environment records.
	 */
	public function __construct(
		private readonly EnvironmentRecords $records,
	) {
	}//end __construct()

	/**
	 * Handle a pre-save event.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-006-a-self-hosted-environment-has-no-health-or-back-up-rows
	 */
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$object = $event->getObject();
			$stored = null;
		} elseif ($event instanceof ObjectUpdatingEvent) {
			$object = $event->getNewObject();
			$old    = $event->getOldObject();
			$stored = ($old !== null) ? (array) $old->getObject() : null;
		} else {
			return;
		}

		$slug = $this->records->slugOf(object: $object);
		if ($slug === null) {
			return;
		}

		$data   = array_merge((array) $object->getObject(), $event->getModifiedData());
		$result = $this->decide(slug: $slug, data: $data, stored: $stored);
		if ($result['refusal'] !== null) {
			$event->setErrors(['message' => $result['refusal']]);
			$event->stopPropagation();
			return;
		}

		if ($result['patch'] !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $result['patch']));
		}
	}//end handle()

	/**
	 * The refusal or patch for one write.
	 *
	 * @param string                    $slug   The schema slug.
	 * @param array<string, mixed>      $data   The object as written.
	 * @param array<string, mixed>|null $stored The object before, null on create.
	 *
	 * @return array{refusal: string|null, patch: array<string, mixed>}
	 */
	public function decide(string $slug, array $data, ?array $stored): array {
		if ($slug === 'environment') {
			return ['refusal' => null, 'patch' => $this->environmentPatch(data: $data, stored: $stored)];
		}

		$environmentId = EnvironmentRowRules::idOf(value: ($data['environment'] ?? null));
		$environment   = null;
		if ($environmentId !== '') {
			$environment = $this->records->find(slug: 'environment', id: $environmentId);
		}

		$result = EnvironmentRowRules::childPatch(schema: $slug, row: $data, environment: $environment);
		if ($result['refusal'] === null && $slug === 'environmentCheck') {
			$result['patch'] = array_merge($result['patch'], EnvironmentRowRules::checkPatch(stored: $stored, written: $data));
		}

		return $result;
	}//end decide()

	/**
	 * The patch for an environment write.
	 *
	 * @param array<string, mixed>      $data   The environment as written.
	 * @param array<string, mixed>|null $stored The environment before.
	 *
	 * @return array<string, mixed>
	 */
	private function environmentPatch(array $data, ?array $stored): array {
		$patch = EnvironmentRowRules::feedPatch(stored: $stored, written: $data);
		if (array_key_exists('apps', $data) === false || is_array($data['apps']) === false) {
			return $patch;
		}

		$now  = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$apps = InventoryDiff::stampApps(before: (array) ($stored['apps'] ?? []), after: $data['apps'], now: $now);
		$open = [];
		foreach ($apps as $app) {
			if ((string) ($app['module'] ?? '') === '') {
				$open[] = (string) $app['appId'];
			}
		}

		$modules = $this->records->modulesByAppId(appIds: $open);
		foreach ($apps as $index => $app) {
			if (isset($modules[$app['appId']]) === true) {
				$apps[$index]['module'] = $modules[$app['appId']];
			}
		}

		if ($apps !== $data['apps']) {
			$patch['apps'] = $apps;
		}

		return $patch;
	}//end environmentPatch()
}//end class
