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
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the listeners for client environments and their maintenance windows.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class EnvironmentListenerRegistrar {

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
		// Queue the owner resolution when a supplier announces maintenance (lifecycle-maintenance-and-supplier-roadmap).
		$context->registerEventListener(ObjectCreatedEvent::class, MaintenanceRecipientsListener::class);
		// An environment maintenance window carries its environment's client (environment-maintenance-windows).
		$context->registerEventListener(ObjectCreatingEvent::class, MaintenanceEnvironmentClientListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, MaintenanceEnvironmentClientListener::class);
		// A check, availability day or back-up run carries its environment's client; none on a self-hosted one (REQ-EHB-006).
		$context->registerEventListener(ObjectCreatingEvent::class, EnvironmentHealthRowGuard::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, EnvironmentHealthRowGuard::class);
		// Two failed workplace results open an incident event, a passing one closes it (REQ-EHB-004).
		$context->registerEventListener(ObjectUpdatingEvent::class, EnvironmentIncidentListener::class);
		// A workplace check counts its results per day; the first result of a new date closes the day before (REQ-EHB-003).
		$context->registerEventListener(ObjectCreatingEvent::class, EnvironmentAvailabilityListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, EnvironmentAvailabilityListener::class);
		// A completed environment window writes maintenance-completed into the change log (REQ-MSR-008).
		$context->registerEventListener(ObjectUpdatedEvent::class, MaintenanceCompletedListener::class);
		// A planned environment window gets its agreement ticket, and an approval comes back (maintenance-agreement-ticket).
		$context->registerEventListener(ObjectCreatedEvent::class, MaintenanceAgreementListener::class);
		$context->registerEventListener(ObjectUpdatedEvent::class, MaintenanceAgreementListener::class);
		// A changed app list or Nextcloud version of a client environment becomes environment events (client-environment-installation).
		$context->registerEventListener(ObjectUpdatedEvent::class, EnvironmentChangeListener::class);
	}//end register()
}//end class
