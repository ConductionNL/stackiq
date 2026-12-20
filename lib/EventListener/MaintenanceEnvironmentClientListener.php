<?php

/**
 * Stackiq maintenance environment client listener.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * An environment maintenance window carries its environment's client, stamped
 * here from the stored environment and never taken from the request (design D1,
 * client-environment-installation D4). Staff record the client's answer on the
 * window (design Q9); when they set it to agreed without a date, the date is
 * stamped here.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-005-the-operator-plans-a-maintenance-window-on-one-client-environment
 *
 * @template-implements IEventListener<Event>
 */
class MaintenanceEnvironmentClientListener implements IEventListener {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Stamp the client on a maintenance window that names an environment.
	 *
	 * @param Event $event The event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-005-the-operator-plans-a-maintenance-window-on-one-client-environment
	 */
	#[Override]
	public function handle(Event $event): void {
		if ($event instanceof ObjectCreatingEvent) {
			$this->apply(event: $event, object: $event->getObject());
			return;
		}

		if ($event instanceof ObjectUpdatingEvent) {
			$this->apply(event: $event, object: $event->getNewObject());
		}
	}//end handle()

	/**
	 * The client patch for a window, or [] when nothing changes.
	 *
	 * @param array<string, mixed> $window    The window's data.
	 * @param string|null          $envClient The client stored on its environment.
	 *
	 * @return array<string, mixed> The patch.
	 */
	public static function patch(array $window, ?string $envClient): array {
		$environment = ($window['environment'] ?? null);
		if (is_string($environment) === false || $environment === '') {
			return [];
		}

		if (($window['client'] ?? null) === $envClient) {
			return [];
		}

		return ['client' => $envClient];
	}//end patch()

	/**
	 * The agreement-date patch for a window: an `agreed` window without `agreedAt` gets now.
	 *
	 * @param array<string, mixed> $window The window's data.
	 * @param string               $now    The current time, ISO 8601.
	 *
	 * @return array<string, mixed> The patch.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public static function agreementPatch(array $window, string $now): array {
		if (($window['agreement'] ?? null) !== 'agreed') {
			return [];
		}

		$agreedAt = ($window['agreedAt'] ?? null);
		if (is_string($agreedAt) === true && $agreedAt !== '') {
			return [];
		}

		return ['agreedAt' => $now];
	}//end agreementPatch()

	/**
	 * Apply the patch to a creating or updating maintenance window.
	 *
	 * @param ObjectCreatingEvent|ObjectUpdatingEvent $event  The event.
	 * @param ObjectEntity                            $object The window.
	 *
	 * @return void
	 */
	private function apply(ObjectCreatingEvent|ObjectUpdatingEvent $event, ObjectEntity $object): void {
		$schemaId = $this->container->get(ObjectTypeLocatorInterface::class)->getSchemaIdForObjectType('maintenanceWindow');
		if ($schemaId === null || ((int) $object->getSchema()) !== $schemaId) {
			return;
		}

		$window = array_merge((array) ($object->getObject() ?? []), $event->getModifiedData());
		if (is_string($window['environment'] ?? null) === false || $window['environment'] === '') {
			return;
		}

		try {
			$environment = $this->container->get(ObjectServiceInterface::class)->find(
				id: $window['environment'],
				options: new ObjectFindOptions(register: 'stackiq', schema: 'clientEnvironment'),
				_rbac: false,
				_multitenancy: false
			);
			$client      = null;
			if ($environment !== null && is_string($environment->getObject()['client'] ?? null) === true) {
				$client = $environment->getObject()['client'];
			}
		} catch (Throwable $exception) {
			$this->container->get(LoggerInterface::class)->warning(
				'MaintenanceEnvironmentClientListener: could not read the environment',
				['environment' => $window['environment'], 'exception' => $exception->getMessage()]
			);
			$client = null;
		}

		$patch = array_merge(
			self::patch(window: $window, envClient: $client),
			self::agreementPatch(window: $window, now: gmdate('Y-m-d\TH:i:sP'))
		);
		if ($patch !== []) {
			$event->setModifiedData(array_merge($event->getModifiedData(), $patch));
		}
	}//end apply()
}//end class
