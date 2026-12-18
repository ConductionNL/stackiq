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

use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatedEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCP\AppFramework\Bootstrap\IRegistrationContext;

/**
 * Binds the guards that check or complete an object before OpenRegister stores it.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class ObjectGuardRegistrar {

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
		// An organisation registered without an account stays pending until reviewed.
		$context->registerEventListener(ObjectCreatingEvent::class, AnonymousRegistrationListener::class);
		// A contact person only from someone who may add members to its organisation.
		$context->registerEventListener(ObjectCreatingEvent::class, ContactPersonOrganisationListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ContactPersonOrganisationListener::class);
		// An application cannot be part of itself or of one of its components (landscape-application-components).
		$context->registerEventListener(ObjectCreatingEvent::class, ModuleComponentListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ModuleComponentListener::class);
		// A contract becomes Active only through an approved decision (REQ-SCCD-007).
		$context->registerEventListener(ObjectCreatingEvent::class, ContractApprovalListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ContractApprovalListener::class);
		// Only the verify action marks a compliance claim verified; changed evidence resets it (REQ-CLR-022).
		$context->registerEventListener(ObjectCreatingEvent::class, ComplianceVerificationGuard::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, ComplianceVerificationGuard::class);
		// A usage carries its application's supplier as provider, so the supplier sees it (REQ-APG-002).
		$context->registerEventListener(ObjectCreatingEvent::class, UsageProviderListener::class);
		$context->registerEventListener(ObjectUpdatingEvent::class, UsageProviderListener::class);
		// An owner's own edit of an entry answers their confirmation request (landscape-owner-attestation).
		$context->registerEventListener(ObjectUpdatedEvent::class, AttestationCorrectionListener::class);
	}//end register()
}//end class
