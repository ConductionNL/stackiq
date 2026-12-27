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
	 * The organisation this request enriches for instead of the active one, null to use the active one.
	 *
	 * @var string|null
	 */
	private ?string $organisationOverride = null;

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

		if ($this->organisationOverride !== null) {
			return $this->organisationOverride;
		}

		try {
			return $this->activeOrganisationUuid();
		} catch (\Exception $e) {
			$this->logger->warning(message: 'Failed to get current organisation from OpenRegister', context: ['error' => $e->getMessage()]);
			return null;
		}
	}//end currentOrganisation()

	/**
	 * The uuid and name of the organisation this request enriches for, null without one.
	 *
	 * The name is null when OpenRegister cannot give it, so a missing name never
	 * drops the enrichment.
	 *
	 * @return array{uuid: string, name: string|null}|null The organisation.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function currentOrganisationSummary(): ?array {
		$uuid = $this->currentOrganisation();
		if ($uuid === null) {
			return null;
		}

		return ['uuid' => $uuid, 'name' => $this->organisationName(uuid: $uuid)];
	}//end currentOrganisationSummary()

	/**
	 * The name OpenRegister holds for an organisation, null when it has none or cannot give it.
	 *
	 * @param string $uuid The organisation uuid.
	 *
	 * @return string|null The name.
	 */
	private function organisationName(string $uuid): ?string {
		try {
			$name = $this->container->get('OCA\OpenRegister\Service\OrganisationService')->organisation($uuid)->getName();
		} catch (\Throwable $e) {
			$this->logger->warning(message: 'Failed to read the organisation name', context: ['organisation' => $uuid, 'error' => $e->getMessage()]);
			return null;
		}

		if ($name === null || $name === '') {
			return null;
		}

		return (string) $name;
	}//end organisationName()

	/**
	 * Enrich this request for the given organisation instead of the active one.
	 *
	 * Only an organisation the current user has access to is accepted, so the
	 * parameter cannot read another organisation's modules.
	 *
	 * @param string $uuid The organisation UUID.
	 *
	 * @return bool True when the organisation is now used, false when the user has no access to it.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-organization-context
	 */
	public function useOrganisation(string $uuid): bool {
		if ($this->userSession->getUser() === null || $this->mayAccessOrganisation(uuid: $uuid) === false) {
			return false;
		}

		$this->organisationOverride = $uuid;
		return true;
	}//end useOrganisation()

	/**
	 * Whether OpenRegister lets the current user access the organisation; false when it cannot tell.
	 *
	 * @param string $uuid The organisation UUID.
	 *
	 * @return bool True when the user has access.
	 */
	private function mayAccessOrganisation(string $uuid): bool {
		try {
			$organisations = $this->container->get('OCA\OpenRegister\Service\OrganisationService');
			return $organisations->hasAccessToOrganisation($uuid) === true;
		} catch (\Exception $e) {
			$this->logger->warning(message: 'Failed to resolve the requested organisation', context: ['organisation' => $uuid, 'error' => $e->getMessage()]);
			return false;
		}
	}//end mayAccessOrganisation()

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
