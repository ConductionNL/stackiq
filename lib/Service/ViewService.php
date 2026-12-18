<?php

/**
 * View Service for Stackiq
 *
 * Handles view-specific operations including querying, enrichment with products,
 * and usage data (gebruik) integration.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Kernel\Contracts\ViewServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * View Service for managing ArchiMate views with enrichment capabilities
 *
 * This service provides operations for querying and enriching views with additional
 * data such as products, usage information (gebruik), and related data.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CyclomaticComplexity)
 * @SuppressWarnings(PHPMD.NPathComplexity)
 * @SuppressWarnings(PHPMD.ExcessiveMethodLength)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.ShortVariable)
 * @SuppressWarnings(PHPMD.MissingImport)
 * @SuppressWarnings(PHPMD.UnusedLocalVariable)
 * @SuppressWarnings(PHPMD.UnusedPrivateMethod)
 * @SuppressWarnings(PHPMD.Superglobals)
 * @SuppressWarnings(PHPMD.CamelCaseVariableName)
 * @SuppressWarnings(PHPMD.CamelCaseParameterName)
 * @SuppressWarnings(PHPMD.UndefinedVariable)
 */
class ViewService implements ViewServiceInterface {

	/**
	 * Distributed cache for views responses.
	 *
	 * @var ICache
	 */
	private ICache $viewsCache;

	/** @var ViewEnricher|null The view enricher, built on first use. */
	private ?ViewEnricher $enricher = null;

	/**
	 * Cache TTL in seconds (30 minutes).
	 */
	private const CACHE_TTL = 1800;

	/**
	 * Constructor for ViewService
	 *
	 * @param IAppConfig $config Nextcloud app configuration service
	 * @param IAppManager $appManager App manager service
	 * @param ContainerInterface $container PSR-11 container interface
	 * @param LoggerInterface $logger Logger service
	 * @param RegisterConfigReaderInterface $settingsService Settings service for configuration
	 * @param IUserSession $userSession User session service for current user context
	 * @param ICacheFactory $cacheFactory Cache factory for distributed caching
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly IUserSession $userSession,
		ICacheFactory $cacheFactory,
	) {
		$this->viewsCache = $cacheFactory->createDistributed(prefix: 'stackiq_views');
	}//end __construct()

	/**
	 * Get all views from the system.
	 *
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array Array of view objects with optional enrichments.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function getAllViews(array $options = []): array {
		$this->logger->info(
			'Getting all views',
			[
				'options' => $options,
			]
		);

		try {
			// Get all view objects from OpenRegister.
			$views = $this->getViewsFromRegister();

			// Transform views to include critical API fields.
			$views = (new ViewTransformer())->views(views: $views);

			// Apply enrichments based on options.
			if (empty($options) === false) {
				$views = $this->enricher()->enrichViews(views: $views, options: $options);
			}

			// Apply module-to-viewNode expansion if modules are enabled.
			if (isset($options['include_modules']) === true && $options['include_modules'] === true) {
				$views = $this->enricher()->expandModulesToViewNodes(views: $views);
			}

			return [
				'success' => true,
				'views' => $views,
				'count' => count($views),
				'enrichments_applied' => $this->enricher()->getAppliedEnrichments(options: $options),
			];
		} catch (\Exception $e) {
			$this->logger->error(
				'Failed to get all views',
				[
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			return [
				'success' => false,
				'error' => $e->getMessage(),
				'views' => [],
				'count' => 0,
			];
		}//end try
	}//end getAllViews()

	/**
	 * Get a specific view by ID.
	 *
	 * @param string $viewId The view identifier.
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array View object with optional enrichments or error response.
	 * @spec   openspec/specs/dashboard-views-api/spec.md
	 */
	#[Override]
	public function getView(string $viewId, array $options = []): array {
		$this->logger->info(
			'Getting specific view',
			[
				'view_id' => $viewId,
				'options' => $options,
			]
		);

		try {
			return $this->viewResponse(viewId: $viewId, options: $options);
		} catch (\Exception $e) {
			return $this->viewFailure(viewId: $viewId, error: $e);
		}
	}//end getView()

	/**
	 * One view as stored, read with OpenRegister's RBAC and multitenancy on;
	 * null when the caller may not read it, it does not exist or the read fails.
	 *
	 * @param string $viewId The view identifier.
	 *
	 * @return array<string, mixed>|null The stored view object.
	 *
	 * @throws \RuntimeException When OpenRegister or the view configuration is missing.
	 *
	 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
	 */
	#[Override]
	public function findStoredView(string $viewId): ?array {
		if (trim($viewId) === '') {
			return null;
		}

		return $this->getViewFromRegister(viewId: $viewId);
	}//end findStoredView()

	/**
	 * The response for one view: not found, or the transformed and enriched view.
	 *
	 * @param string $viewId The view identifier.
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array View object with optional enrichments or not-found response.
	 */
	private function viewResponse(string $viewId, array $options): array {
		// Get specific view from OpenRegister.
		$view = $this->getViewFromRegister(viewId: $viewId);
		// A drawn view answers as a missing one, so a uuid does not reveal that it exists.
		if ($view === null || (new ViewOrigin())->isImported(object: $view) === false) {
			return [
				'success' => false,
				'error' => "View with ID '$viewId' not found",
				'view' => null,
			];
		}

		return [
			'success' => true,
			'view' => $this->enrichedView(view: (new ViewTransformer())->view(view: $view), options: $options),
			'enrichments_applied' => $this->enricher()->getAppliedEnrichments(options: $options),
		];
	}//end viewResponse()

	/**
	 * Apply the requested enrichments to one view, and expand its modules when asked.
	 *
	 * @param array $view The transformed view.
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array The enriched view.
	 */
	private function enrichedView(array $view, array $options): array {
		if (empty($options) === true) {
			return $view;
		}

		$view = $this->enricher()->enrichView(view: $view, options: $options);

		// Apply module-to-viewNode expansion if modules are enabled.
		if ($this->enricher()->shouldIncludeModules(options: $options) === true) {
			$views = $this->enricher()->expandModulesToViewNodes(views: [$view]);
			// Get the expanded view back.
			$view = $views[0] ?? $view;
		}

		return $view;
	}//end enrichedView()

	/**
	 * Log a failed view read and answer it.
	 *
	 * @param string $viewId The view identifier.
	 * @param \Exception $error The failure.
	 *
	 * @return array The error response.
	 */
	private function viewFailure(string $viewId, \Exception $error): array {
		$this->logger->error(
			'Failed to get view',
			[
				'view_id' => $viewId,
				'error' => $error->getMessage(),
				'trace' => $error->getTraceAsString(),
			]
		);

		return [
			'success' => false,
			'error' => $error->getMessage(),
			'view' => null,
		];
	}//end viewFailure()

	/**
	 * Get views from OpenRegister system with response-level caching.
	 *
	 * Results are cached for 30 minutes to prevent cold-start delays, per
	 * caller (see getViewsCacheKey()).
	 *
	 * @return array Array of view objects
	 */
	private function getViewsFromRegister(): array {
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
	}//end getViewsFromRegister()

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
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new \RuntimeException(message: 'OpenRegister ObjectService not available');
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
			throw new \RuntimeException(message: 'AMEF configuration not found for views');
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

		$organisation = $this->getCurrentOrganisation() ?? '';

		return 'views_list_'.hash(algo: 'sha256', data: $userId."\n".$organisation);
	}//end getViewsCacheKey()

	/**
	 * Get a specific view from OpenRegister system.
	 *
	 * @param string $viewId The view identifier.
	 *
	 * @return array|null View object or null if not found.
	 */
	private function getViewFromRegister(string $viewId): ?array {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			throw new \RuntimeException(message: 'OpenRegister ObjectService not available');
		}

		// Get AMEF configuration for view schema.
		$amefConfig = $this->settingsService->getAmefConfig();
		$registerId = $amefConfig['register_id'] ?? $amefConfig['register'] ?? null;
		$viewSchemaId = $amefConfig['view_schema'] ?? null;

		if ($registerId === null || $viewSchemaId === null) {
			throw new \RuntimeException(message: 'AMEF configuration not found for views');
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

	}//end getViewFromRegister()

	/**
	 * Get current active organisation UUID for filtering.
	 *
	 * Uses the OpenRegister OrganisationService to retrieve the active organisation.
	 *
	 * @return string|null Current organisation UUID or null if not available.
	 */
	private function getCurrentOrganisation(): ?string {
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
	}//end getCurrentOrganisation()

	/**
	 * Get ObjectService from container.
	 *
	 * @return ObjectServiceInterface|null ObjectService instance or null if not available.
	 */
	private function getObjectService(): ?ObjectServiceInterface {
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
	}//end getObjectService()

	/**
	 * The view enricher, built once per service.
	 *
	 * @return ViewEnricher The enricher.
	 */
	private function enricher(): ViewEnricher {
		return $this->enricher ??= new ViewEnricher(
			logger: $this->logger,
			settingsService: $this->settingsService,
			objectService: fn (): ?ObjectServiceInterface => $this->getObjectService(),
			currentOrganisation: fn (): ?string => $this->getCurrentOrganisation()
		);
	}//end enricher()
}//end class
