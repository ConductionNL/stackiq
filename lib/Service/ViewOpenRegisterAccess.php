<?php

/**
 * View OpenRegister Access for Stackiq
 *
 * Resolves what the view readers need from OpenRegister and the session: the
 * object service, the current organisation and the current user id.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * OpenRegister's object service and the session's organisation for the views.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ViewOpenRegisterAccess {

	/**
	 * Constructor.
	 *
	 * @param IAppManager        $appManager  Tells whether OpenRegister is installed.
	 * @param ContainerInterface $container   Resolves OpenRegister's object and organisation services.
	 * @param IUserSession       $userSession The current user.
	 * @param LoggerInterface    $logger      The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The current user's id, or an empty string without a user.
	 *
	 * @return string The user id.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function userId(): string {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return '';
		}

		return $user->getUID();
	}//end userId()

	/**
	 * Get current active organisation UUID for filtering.
	 *
	 * Uses the OpenRegister OrganisationService to retrieve the active organisation.
	 *
	 * @return string|null Current organisation UUID or null if not available.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function currentOrganisation(): ?string {
		if ($this->userSession->getUser() === null) {
			return null;
		}

		try {
			return $this->activeOrganisationUuid();
		} catch (\Exception $e) {
			$this->logger->warning(message: 'Failed to get current organisation from OpenRegister', context: ['error' => $e->getMessage()]);
			return null;
		}
	}//end currentOrganisation()

	/**
	 * The uuid and name of the current organisation, null without one.
	 *
	 * @return array{uuid: string, name: string}|null
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-organization-context
	 */
	public function currentOrganisationSummary(): ?array {
		if ($this->userSession->getUser() === null) {
			return null;
		}

		try {
			$activeOrg = $this->container->get('OCA\OpenRegister\Service\OrganisationService')->getActiveOrganisation();
		} catch (\Exception $e) {
			$this->logger->warning(message: 'Failed to get current organisation from OpenRegister', context: ['error' => $e->getMessage()]);
			return null;
		}

		if ($activeOrg === null) {
			return null;
		}

		return ['uuid' => (string) $activeOrg->getUuid(), 'name' => (string) $activeOrg->getName()];
	}//end currentOrganisationSummary()

	/**
	 * The uuid of the organisation OpenRegister reports as active.
	 *
	 * @return string|null The uuid, or null when no organisation is active
	 */
	private function activeOrganisationUuid(): ?string {
		$organisationService = $this->container->get('OCA\OpenRegister\Service\OrganisationService');
		$activeOrg = $organisationService->getActiveOrganisation();
		if ($activeOrg === null) {
			return null;
		}

		return $activeOrg->getUuid();
	}//end activeOrganisationUuid()

	/**
	 * Get ObjectService from container.
	 *
	 * Asks for the CONTRACT, not the concrete class: this method declares
	 * `?ObjectServiceInterface`, and a test double of the concrete class does
	 * not implement the interface, so the declared return type rejected it.
	 *
	 * @return ObjectServiceInterface|null ObjectService instance or null if not available.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function objectService(): ?ObjectServiceInterface {
		if ($this->appManager->isInstalled('openregister') === false) {
			return null;
		}

		try {
			return $this->container->get(ObjectServiceInterface::class);
		} catch (\Exception $e) {
			$this->logger->warning(message: 'Failed to get ObjectService', context: ['error' => $e->getMessage()]);
			return null;
		}
	}//end objectService()
}//end class
