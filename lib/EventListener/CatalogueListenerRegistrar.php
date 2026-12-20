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
		$context->registerEventListener(ObjectCreatedEvent::class, ModuleComplianceSubscriber::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ModuleComplianceSubscriber::class);
		// Security baseline classification: bbnLevel is the highest of the three aspects (REQ-BCL-002).
		$context->registerEventListener(ObjectCreatedEvent::class, UsageClassificationSubscriber::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, UsageClassificationSubscriber::class);
		// A shared usage's participants may read the connections it lists (shared-usage-visible-to-participants).
		$context->registerEventListener(ObjectCreatedEvent::class, ConnectionShareSubscriber::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ConnectionShareSubscriber::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ConnectionShareSubscriber::class);
		// Module registration sets registeredBy on each save.
		$context->registerEventListener(ObjectCreatedEvent::class, ModuleRegistrationSubscriber::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ModuleRegistrationSubscriber::class);
		// After OpenRegister merges two applications or services, the catalogue's references follow the survivor.
		$context->registerEventListener(ObjectsMergedEvent::class, CatalogueMergeRelinker::class);
		// A module version is public only while its application is (publication-field-rules).
		$context->registerEventListener(ObjectCreatedEvent::class, ModuleVersionPublicationListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, ModuleVersionPublicationListener::class);
		$context->registerEventListener(ObjectDeletedEvent::class, ModuleVersionPublicationListener::class);
		// One calendar event per contract end date and module end of support (adopt-integration-leaves).
		$context->registerEventListener(ObjectCreatedEvent::class, LifecycleCalendarListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, LifecycleCalendarListener::class);
		$this->registerFacetCacheInvalidation(context: $context);
	}//end register()

	/**
	 * A change to a module, service or its GEMMA links makes the cached facet counts stale.
	 *
	 * @param IRegistrationContext $context Registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/gemma-faceted-search/spec.md#requirement-facet-aggregation-results-are-cached
	 */
	private function registerFacetCacheInvalidation(IRegistrationContext $context): void {
		foreach ([ObjectCreatedEvent::class, ObjectUpdatedEvent::class, ObjectDeletedEvent::class] as $event) {
			$context->registerEventListener($event, FacetCacheInvalidationListener::class);
		}
	}//end registerFacetCacheInvalidation()
}//end class
