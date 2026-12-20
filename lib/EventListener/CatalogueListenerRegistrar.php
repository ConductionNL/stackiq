<?php

/**
 * The EventListener component's container bindings
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\OpenRegister\Event\ObjectCreatedEvent;
use OCA\OpenRegister\Event\ObjectDeletedEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectsMergedEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the listeners that keep the catalogue's applications, modules and usages consistent.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class CatalogueListenerRegistrar {

	/**
	 * Object create and update.
	 *
	 * @var string[]
	 */
	private const ON_SAVE = [ObjectCreatedEvent::class, ObjectUpdatedEvent::class];

	/**
	 * Listeners that also run on delete; every other listener wired by registerOn runs on save.
	 *
	 * @var array<string, string[]>
	 */
	private const EVENTS = [
		FacetCacheInvalidationListener::class => [ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class],
	];

	/**
	 * Wire this group's event listeners.
	 *
	 * @param IRegistrationContext $context Registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// Module-compliance subscriber, on create and update only.
		$this->registerOn(context: $context, listener: ModuleComplianceSubscriber::class);
		// Security baseline classification: bbnLevel is the highest of the three aspects (REQ-BCL-002).
		$context->registerEventListener(ObjectCreatedEvent::class, UsageClassificationSubscriber::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, UsageClassificationSubscriber::class);
		// A shared usage's participants may read the connections it lists (shared-usage-visible-to-participants).
		$context->registerEventListener(ObjectCreatedEvent::class, ConnectionShareSubscriber::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ConnectionShareSubscriber::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ConnectionShareSubscriber::class);
		// Module registration sets registeredBy on each save.
		$this->registerOn(context: $context, listener: ModuleRegistrationSubscriber::class);
		// After OpenRegister merges two applications or services, the catalogue's references follow the survivor.
		$context->registerEventListener(ObjectsMergedEvent::class, CatalogueMergeRelinker::class);
		// A module version is public only while its application is (publication-field-rules).
		$context->registerEventListener(ObjectCreatedEvent::class, ModuleVersionPublicationListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ModuleVersionPublicationListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ModuleVersionPublicationListener::class);
		// One calendar event per contract end date and module end of support (adopt-integration-leaves).
		$this->registerOn(context: $context, listener: LifecycleCalendarListener::class);
		// A changed module, service or GEMMA link makes the cached facet counts stale (gemma-faceted-search).
		$this->registerOn(context: $context, listener: FacetCacheInvalidationListener::class);
	}//end register()

	/**
	 * Wire a listener on create and update, or on the events EVENTS names for it.
	 *
	 * @param IRegistrationContext $context  Registration context.
	 * @param string               $listener The listener class.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerOn(IRegistrationContext $context, string $listener): void {
		foreach ((self::EVENTS[$listener] ?? self::ON_SAVE) as $event) {
			$context->registerEventListener($event, $listener);
		}
	}//end registerOn()
}//end class
