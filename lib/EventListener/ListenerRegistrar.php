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

use OCA\Stackiq\Kernel\Contracts\ContractApprovalServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\User\Events\UserChangedEvent;
use OCP\User\Events\UserLoggedInEvent;

/**
 * Binds every event this app listens to to its listener. The AppInfo
 * bootstrap calls this instead of naming each listener.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class ListenerRegistrar {

	/**
	 * Wire all event listeners.
	 *
	 * @param IRegistrationContext $context Registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-9-1
	 */
	public function register(IRegistrationContext $context): void {
		// TEST event listener for easily triggerable Nextcloud events.
		$context->registerEventListener(UserLoggedInEvent::class, TestEventListener::class);
		// Role groups follow the roles a person derives, at every sign-in.
		$context->registerEventListener(UserLoggedInEvent::class, RoleGrantLoginListener::class);

		// OpenRegister object lifecycle events are NO LONGER broadcast to
		// StackiqEventListener. Its own docblock says "DISABLED: All processing
		// is now handled by cron-based OrganizationSyncService", and the work
		// really did move; the registrations kept it running its full body on
		// every object event in the instance and then discarding the result
		// (657 handlings for twelve seeded objects, `occ maintenance:repair`
		// stuck 25+ minutes at 100% CPU). Deliberately not "fixed" by filtering
		// earlier: the documented design is that it does not run at all.
		(new CatalogueListenerRegistrar())->register(context: $context);
		(new ObjectGuardRegistrar())->register(context: $context);
		(new EnvironmentListenerRegistrar())->register(context: $context);

		// Copy a changed account e-mail address onto the user's contactpersoon.
		$context->registerEventListener(UserChangedEvent::class, UserChangedContactSyncListener::class);

		$this->registerDecisionConclusion(context: $context);

	}//end register()

	/**
	 * Project a concluded contract-approval Decision from the decision app
	 * onto the catalog contract. The listener filters by sourceApp and
	 * IDOR-checks the decision id before projecting (the In onderhandeling
	 * -> Actief transition is reached only here). Replaces the former HTTP
	 * outcome-callback + daily reconcile poll.
	 *
	 * BOTH SPELLINGS, by FQN STRING rather than `::class`. That app renamed
	 * its PSR-4 root from OCA\Decidesk to OCA\Decidiq with no compatibility
	 * alias, and `::class` on an imported name resolves at COMPILE TIME — so
	 * this registered a class nothing dispatches any more, the listener
	 * never fired, and every approved contract stayed in `In onderhandeling`.
	 * An event with no listener and a listener on no event look identical
	 * from here: nothing throws, nothing is logged.
	 *
	 * Registering a name that does not resolve is harmless, because dispatch
	 * matches on the concrete event class, but the guard is kept so this
	 * stays symmetric with ContractApprovalService::isDelegationConfigured()
	 * on the outbound side.
	 *
	 * @param IRegistrationContext $context Registration context.
	 *
	 * @return void
	 */
	private function registerDecisionConclusion(IRegistrationContext $context): void {
		foreach (ContractApprovalServiceInterface::DECISION_CONCLUDED_EVENTS as $concludedEvent) {
			if (class_exists($concludedEvent) === false) {
				continue;
			}

			$context->registerEventListener($concludedEvent, DecisionConcludedListener::class);
		}

	}//end registerDecisionConclusion()
}//end class
