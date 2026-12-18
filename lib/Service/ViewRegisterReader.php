<?php

/**
 * View Register Reader for Stackiq
 *
 * Reads the stored views from OpenRegister, with the per-caller response
 * cache, and resolves the object service and the current organisation they
 * need. Moved out of ViewService.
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
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\ICache;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads views from OpenRegister.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ViewRegisterReader {

	/**
	 * Cache TTL in seconds (30 minutes).
	 */
	private const CACHE_TTL = 1800;

	/**
	 * Constructor.
	 *
	 * @param IAppManager                   $appManager      Tells whether OpenRegister is installed.
	 * @param ContainerInterface            $container       Resolves OpenRegister's object service.
	 * @param LoggerInterface               $logger          The logger.
	 * @param RegisterConfigReaderInterface $settingsService Settings service for the register configuration.
	 * @param IUserSession                  $userSession     The current user, for the organisation and the cache key.
	 * @param ICache                        $viewsCache      Distributed cache for the views responses.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly IUserSession $userSession,
		private readonly ICache $viewsCache,
	) {
	}//end __construct()

	/**
	 * Get views from OpenRegister system with response-level caching.
	 *
	 * Results are cached for 30 minutes to prevent cold-start delays, per
	 * caller (see getViewsCacheKey()).
	 *
	 * @return array Array of view objects
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function allViews(): array {
		// Check cache first.
		$cacheKey = $this->getViewsCacheKey();
		$cached = $this->cachedViews(cacheKey: $cacheKey);
		if ($cached !== null) {
			return $cached;
		}

		$objectService = $this->requireObjectService();
		$target = $this->viewTarget();

		// Query for all view objects. Bounded — an unset `_limit` means
		// Doctrine's setMaxResults(null), i.e. no LIMIT clause at all
		// (full-table scan). 500 is a safe ceiling for the view index load.
		// Drawn views stay with the organisation that drew them (the `view` read rule is
		// public across organisations), so the list keeps only GEMMA's.
		$read = $objectService->searchObjects(['@self' => $target, '_limit' => 500]);
		$views = (new ViewOrigin())->importedOnly(objects: $this->serialiseViews(viewEntities: $read));

		// Cache the result.
		$this->viewsCache->set(key: $cacheKey, value: $views, ttl: self::CACHE_TTL);
		$this->logViewsRetrieved(target: $target, views: $views);
		return $views;
	}//end allViews()

	/**
	 * The views list cached for this caller, or null.
	 *
	 * @param string $cacheKey The caller's cache key.
	 *
	 * @return mixed The cached list, or null when nothing is cached.
	 */
	private function cachedViews(string $cacheKey): mixed {
		$cached = $this->viewsCache->get(key: $cacheKey);
		if ($cached !== null) {
			$this->logger->debug(
				message: 'Returning cached views',
				context: ['views_count' => count(value: $cached)]
			);
		}

		return $cached;
	}//end cachedViews()

	/**
	 * The OpenRegister object service; the views cannot be read without it.
	 *
	 * @return ObjectServiceInterface The object service.
	 *
	 * @throws \RuntimeException When OpenRegister is not available.
	 */
	private function requireObjectService(): ObjectServiceInterface {
		$objectService = $this->objectService();
		if ($objectService === null) {
			throw new RuntimeException(message: 'OpenRegister ObjectService not available');
		}

		return $objectService;
	}//end requireObjectService()

	/**
	 * The register and view schema of the AMEF configuration.
	 *
	 * @return array The register and schema.
	 *
	 * @throws \RuntimeException When either is not configured.
	 */
	private function viewTarget(): array {
		// Get AMEF configuration for view schema.
		$amefConfig = $this->settingsService->getAmefConfig();
		$registerId = $amefConfig['register_id'] ?? $amefConfig['register'] ?? null;
		$viewSchemaId = $amefConfig['view_schema'] ?? null;

		if ($registerId === null || $viewSchemaId === null) {
			throw new RuntimeException(message: 'AMEF configuration not found for views');
		}

		return [
			'register' => $registerId,
			'schema' => $viewSchemaId,
		];
	}//end viewTarget()

	/**
	 * Serialize ObjectEntity instances to arrays; arrays and other rows are kept.
	 *
	 * @param array $viewEntities The rows OpenRegister returned.
	 *
	 * @return array The views.
	 */
	private function serialiseViews(array $viewEntities): array {
		return array_map(
			callback: function ($view) {
				if (is_array(value: $view) === false
					&& method_exists(object_or_class: $view, method: 'jsonSerialize') === true
				) {
					return $view->jsonSerialize();
				}

				return $view;
			},
			array: $viewEntities
		);
	}//end serialiseViews()

	/**
	 * Log how many views were read and cached.
	 *
	 * @param array $target The register and view schema.
	 * @param array $views The views.
	 *
	 * @return void
	 */
	private function logViewsRetrieved(array $target, array $views): void {
		$this->logger->debug(
			message: 'Retrieved and cached views from register',
			context: [
				'register_id' => $target['register'],
				'view_schema_id' => $target['schema'],
				'views_count' => count(value: $views),
			]
		);
	}//end logViewsRetrieved()

	/**
	 * Build the views list cache key for the current caller.
	 *
	 * The list is read with OpenRegister's RBAC and multitenancy on, so what
	 * it holds depends on the user and on their active organisation. The key
	 * carries both: one caller's scoped list is never served to another, and a
	 * user who switches organisation does not keep the list of the old one.
	 *
	 * @return string The cache key.
	 *
	 * @spec openspec/changes/archive/2026-11-26-architecture-views-editor/specs/architecture-views-editor/spec.md#requirement-req-ave-006-drawn-views-shall-stay-inside-the-organisation-that-drew-them
	 */
	private function getViewsCacheKey(): string {
		$userId = '';
		$user = $this->userSession->getUser();
		if ($user !== null) {
			$userId = $user->getUID();
		}

		$organisation = $this->currentOrganisation() ?? '';

		return 'views_list_'.hash(algo: 'sha256', data: $userId."\n".$organisation);
	}//end getViewsCacheKey()

	/**
	 * Get a specific view from OpenRegister system.
	 *
	 * @param string $viewId The view identifier.
	 *
	 * @return array|null View object or null if not found.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function view(string $viewId): ?array {
		$objectService = $this->objectService();
		if ($objectService === null) {
			throw new RuntimeException(message: 'OpenRegister ObjectService not available');
		}

		// Get AMEF configuration for view schema.
		$amefConfig = $this->settingsService->getAmefConfig();
		$registerId = $amefConfig['register_id'] ?? $amefConfig['register'] ?? null;
		$viewSchemaId = $amefConfig['view_schema'] ?? null;

		if ($registerId === null || $viewSchemaId === null) {
			throw new RuntimeException(message: 'AMEF configuration not found for views');
		}

		try {
			// Get specific view object by ID, with OpenRegister's RBAC and
			// multitenancy checks on (the defaults), the same checks the list
			// reads with. A view the caller may not read comes back as null
			// (or throws), which getView() answers as not found, so a uuid is
			// no way around the list's scope.
			$view = $objectService->find(
				id: $viewId,
				options: new ObjectFindOptions(register: $registerId, schema: $viewSchemaId)
			);

			// Serialise the entity to an array. No `is_array()` / `method_exists()`
			// probes: `find()` returns `?ObjectEntityInterface`, never a bare
			// array, and `ObjectEntityInterface extends JsonSerializable`, so both
			// guards were answers already known at compile time.
			if ($view !== null) {
				$view = $view->jsonSerialize();
			}

			$this->logger->debug(
				message: 'Retrieved specific view from register',
				context: [
					'view_id' => $viewId,
					'register_id' => $registerId,
					'view_schema_id' => $viewSchemaId,
					'found' => $view !== null,
				]
			);

			return $view;
		} catch (\Exception $e) {
			$this->logger->warning(
				message: 'View not found in register',
				context: [
					'view_id' => $viewId,
					'error' => $e->getMessage(),
				]
			);
			return null;
		}//end try

	}//end view()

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
		$user = $this->userSession->getUser();
		if ($user === null) {
			return null;
		}

		try {
			$organisationService = $this->container->get('OCA\OpenRegister\Service\OrganisationService');
			$activeOrg = $organisationService->getActiveOrganisation();
			if ($activeOrg !== null) {
				return $activeOrg->getUuid();
			}

			return null;
		} catch (\Exception $e) {
			$this->logger->warning(
				message: 'Failed to get current organisation from OpenRegister',
				context: ['error' => $e->getMessage()]
			);
			return null;
		}
	}//end currentOrganisation()

	/**
	 * Get ObjectService from container.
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
			// Ask for the CONTRACT, not the concrete class. This method
			// declares `?ObjectServiceInterface`, and resolving the concrete
			// ObjectService returns something that only satisfies it by
			// coincidence — under test it is a double of the concrete class,
			// which does not implement the interface, so the declared return
			// type rejected it.
			return $this->container->get(ObjectServiceInterface::class);
		} catch (\Exception $e) {
			$this->logger->warning(
				'Failed to get ObjectService',
				[
					'error' => $e->getMessage(),
				]
			);
			return null;
		}
	}//end objectService()
}//end class
