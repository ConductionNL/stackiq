<?php

/**
 * AangebodenGebruik Service for Stackiq
 *
 * Handles operations related to offered usage (aangeboden gebruik) including
 * filtering gebruiks objects where the active organization is involved as
 * afnemer (consumer) or in deelnemers (participants).
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Kernel\Contracts\AangebodenGebruikServiceInterface;
use OCA\Stackiq\Service\AangebodenGebruik\ShapesGebruikRows;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Support\OfferObjectAccess;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing offered usage (aangeboden gebruik) operations
 *
 * This service provides operations for querying gebruiks objects where the active
 * organization is involved either as the afnemer (consumer) or in the deelnemers
 * (participants) array, and for updating the @self property of gebruiks objects.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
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
 *
 * @spec openspec/specs/aangeboden-gebruik-api/spec.md#requirement-the-system-shall-list-offered-usage-records-scoped-to-the-callers-role-req-001
 */
class AangebodenGebruikService implements AangebodenGebruikServiceInterface {

	use OfferObjectAccess;
	use ShapesGebruikRows;

	/**
	 * Query key => option keys it is read from, in order of preference; cast to int.
	 *
	 * @var array<string, array<string>>
	 */
	private const PAGINATION_FILTERS = [
		'_limit' => ['_limit', 'limit'],
		'_offset' => ['_offset', 'offset'],
		'_page' => ['_page'],
	];

	/**
	 * Options copied into the query unchanged when non-empty, in this order.
	 *
	 * @var array<string>
	 */
	private const PASS_THROUGH_FILTERS = ['_source', 'status', 'suite', 'startDate', 'endDate'];
	/**
	 * Constructor for AangebodenGebruikService
	 *
	 * @param IAppManager $appManager App manager service for checking available apps
	 * @param ContainerInterface $container PSR-11 container interface for dependency injection
	 * @param LoggerInterface $logger Logger service for debugging and error reporting
	 * @param RegisterConfigReaderInterface $settingsService Settings service for retrieving configuration
	 * @param IUserSession $userSession User session service for current user context
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly IUserSession $userSession,
	) {
	}//end __construct()

	/**
	 * The app manager and container for the OpenRegister lookups of OfferObjectAccess.
	 *
	 * @return array{0: IAppManager, 1: ContainerInterface}
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	private function lookupServices(): array {
		return [$this->appManager, $this->container];
	}//end lookupServices()

	/**
	 * Get all gebruiks, koppelingen, and other objects where the active organization is the afnemer (consumer)
	 *
	 * This method retrieves all objects (gebruiks, koppelingen, modules, etc.) where the active organization
	 * appears as the afnemer using standard RBAC filtering. It excludes objects where '@self.organisation'
	 * equals the currently active organisation, meaning only offered objects that haven't been accepted
	 * (overnomen) by this organisation yet are returned.
	 *
	 * @param array $options Additional query options (limit, offset, filters, etc.).
	 *
	 * @return array Array with success status, objects data, and metadata.
	 *
	 * @throws Exception When OpenRegister service is not available.
	 * @spec   openspec/specs/aangeboden-gebruik-api/spec.md
	 */
	#[Override]
	public function getGebruiksWhereAfnemer(array $options = []): array {
		$this->logger->info('Getting gebruiks objects where active org is afnemer', ['options' => $options]);

		try {
			// Get ObjectService from OpenRegister.
			$objectService = $this->getObjectService();

			// Get current organization.
			$currentOrg = $this->getCurrentOrganisation();
			if ($currentOrg === null) {
				$this->logger->warning('No current organization available for afnemer filtering');
				return $this->emptyPage() + ['message' => 'No current organization available'];
			}

			// Get configuration for gebruiks register/schema.
			$gebruiksConfig = $this->getGebruiksConfiguration();

			$schemaId = $this->firstGebruikSchema(gebruiksConfig: $gebruiksConfig);

			// Search for objects where the current org is afnemer; they are owned by leveranciers, so there is no @self.organisation filter.
			$query = [
				'@self' => [
					'register' => $gebruiksConfig['register_id'],
					'schema' => $schemaId,
				],
				'consumer' => $currentOrg,
			];

			$window = $this->requestedWindow(options: $options);

			// Fetch a large batch from the start, because some of it is filtered out afterwards and the page is cut from the rest.
			$fetchOptions = $options;
			$fetchOptions['_limit'] = 1000;
			$fetchOptions['_offset'] = 0;
			unset($fetchOptions['_page']);
			// Add additional filters from options (search, extend, etc.).
			$query = $this->addQueryFilters(baseQuery: $query, options: $fetchOptions);

			$this->logger->debug(
				'AangebodenGebruikService: Executing search query',
				[
					'query' => $query,
					'schema_id' => $schemaId,
					'current_org' => $currentOrg,
					'fetch_limit' => 1000,
					'requested_limit' => $window['limit'],
					'requested_offset' => $window['offset'],
				]
			);

			// RBAC and multitenancy are off to find cross-organisation objects.
			$searchResult = $objectService->searchObjectsPaginated(query: $query, _rbac: false, _multitenancy: false);

			$this->logger->debug(
				'AangebodenGebruikService: Search completed before filtering',
				[
					'total' => $searchResult['total'] ?? 0,
					'results_count' => count($searchResult['results'] ?? []),
					'organisation' => $currentOrg,
				]
			);

			$filteredResults = $this->offeredNotYetAccepted(results: ($searchResult['results'] ?? []), currentOrg: $currentOrg);

			$this->logger->debug(
				'AangebodenGebruikService: Filtering completed',
				[
					'original_count' => count($searchResult['results'] ?? []),
					'filtered_count' => count($filteredResults),
					'removed_count' => (count($searchResult['results'] ?? []) - count($filteredResults)),
				]
			);

			return $this->paginateAfnemerResult(searchResult: array_merge($searchResult, ['results' => $filteredResults]), window: $window);
		} catch (Exception $e) {
			$this->logger->error('Failed to get afnemer gebruiks', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

			return $this->emptyKoppelingenPage(error: 'Failed to retrieve gebruiks: ' . $e->getMessage());
		}//end try
	}//end getGebruiksWhereAfnemer()

	/**
	 * The page window an afnemer listing asked for: limit, page and offset (an explicit offset wins over the page).
	 *
	 * @param array $options The listing options.
	 *
	 * @return array{limit: int, page: int, offset: int} The window.
	 */
	private function requestedWindow(array $options): array {
		$limit = $options['_limit'] ?? 20;
		$page = $options['_page'] ?? 1;

		$offset = ($page - 1) * $limit;
		if (isset($options['_offset']) === true) {
			$offset = $options['_offset'];
		}

		return ['limit' => $limit, 'page' => $page, 'offset' => $offset];
	}//end requestedWindow()

	/**
	 * Keep the objects offered to the current organisation that it has not accepted yet.
	 *
	 * An object whose @self.organisation is the current organisation was accepted (overnomen) by it already:
	 * that holds for gebruiks, koppelingen and the other objects alike.
	 *
	 * @param array $results The search results, as arrays or object entities.
	 * @param mixed $currentOrg The current organisation.
	 *
	 * @return array The results not yet accepted.
	 */
	private function offeredNotYetAccepted(array $results, mixed $currentOrg): array {
		$filteredResults = [];
		foreach ($results as $result) {
			$resultData = $result;
			if (is_array(value: $result) === false) {
				$resultData = $result->getObject();
			}

			if (($resultData['@self']['organisation'] ?? null) !== $currentOrg) {
				$filteredResults[] = $result;
			}
		}

		return $filteredResults;
	}//end offeredNotYetAccepted()

	/**
	 * Cut the filtered results to the requested page and add the paging metadata and the next and previous links.
	 *
	 * @param array $searchResult The search result, its `results` already filtered.
	 * @param array{limit: int, page: int, offset: int} $window The requested window.
	 *
	 * @return array The search result with the page and its metadata.
	 */
	private function paginateAfnemerResult(array $searchResult, array $window): array {
		$totalFiltered    = count($searchResult['results']);
		$paginatedResults = array_slice(array: $searchResult['results'], offset: $window['offset'], length: $window['limit']);
		$pages            = $this->afnemerPages(totalFiltered: $totalFiltered, window: $window);

		$this->logger->debug(
			'AangebodenGebruikService: Pagination applied',
			[
				'total_filtered' => $totalFiltered,
				'requested_limit' => $window['limit'],
				'requested_offset' => $window['offset'],
				'current_page' => $pages['page'],
				'total_pages' => $pages['pages'],
				'returned_count' => count($paginatedResults),
			]
		);

		$searchResult = array_merge(
			$searchResult,
			['results' => $paginatedResults, 'total' => $totalFiltered],
			$pages,
			['limit' => $window['limit'], 'offset' => $window['offset']]
		);
		unset($searchResult['next']);
		return $this->withAfnemerPageLinks(searchResult: $searchResult, window: $window);
	}//end paginateAfnemerResult()

	/**
	 * Get koppelingen and gebruiks for a specific organisation, application, or module UUID
	 *
	 * This method retrieves koppelingen and gebruiks related to a specific UUID based on:
	 * - If user has ambtenaar role: return all related objects (optionally filtered by organization)
	 * - If user's organization owns the application/module: return all related usage
	 * - Otherwise: return empty result
	 *
	 * The UUID can be:
	 * - An organisation UUID: returns all gebruiks/koppelingen for that organisation
	 * - An application/suite UUID: returns all gebruiks/koppelingen that reference that suite
	 * - A module UUID: returns all gebruiks/koppelingen that reference that module
	 *
	 * @param string $uuid The UUID of the organisation, application, or module.
	 * @param array $options Additional query options (limit, offset, filters, organisation, etc.).
	 * @param bool $isAmbtenaar Whether the user has ambtenaar privileges.
	 *
	 * @return array searchObjectsPaginated result with koppelingen and gebruiks for the UUID.
	 *
	 * @SuppressWarnings(PHPMD.BooleanArgumentFlag) $isAmbtenaar is a simple privilege toggle
	 * @spec                                        openspec/specs/aangeboden-gebruik-api/spec.md
	 */
	#[Override]
	public function getKoppelingenGebruikByUuid(string $uuid, array $options = [], bool $isAmbtenaar = false): array {
		$request = [
			'uuid' => $uuid,
			'options' => $options,
			'isAmbtenaar' => $isAmbtenaar,
		];
		$this->logger->info('Getting koppelingen and gebruiks for UUID with extended access', $request);

		try {
			return $this->koppelingenGebruik(request: $request);
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to get koppelingen-gebruik by UUID',
				[
					'uuid' => $uuid,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			return $this->emptyKoppelingenPage(error: 'Failed to retrieve objects: ' . $e->getMessage());
		}
	}//end getKoppelingenGebruikByUuid()

	/**
	 * The koppelingen and gebruiks for a uuid, when the caller may read them.
	 *
	 * @param array{uuid: string, options: array, isAmbtenaar: bool} $request The uuid, query options and ambtenaar flag
	 *
	 * @return array searchObjectsPaginated result, or an empty page
	 *
	 * @throws Exception When OpenRegister or the voorzieningen configuration is not available.
	 */
	private function koppelingenGebruik(array $request): array {
		// Validate input.
		if (empty($request['uuid']) === true) {
			return $this->emptyKoppelingenPage(error: 'UUID is required');
		}

		// Get ObjectService from OpenRegister.
		$request['objectService'] = $this->getObjectService();

		// Get voorzieningen configuration.
		$request['config'] = $this->settingsService->getVoorzieningenConfig();
		$registerId = $request['config']['register'] ?? null;
		$gebruikSchema = $request['config']['gebruik_schema'] ?? null;
		$koppeligenSchema = $request['config']['koppeling_schema'] ?? null;

		if ($registerId === null || $gebruikSchema === null || $koppeligenSchema === null) {
			throw new Exception('Voorzieningen configuration not found. Please configure the schemas in the admin panel.');
		}

		// Check access permissions.
		if ($this->mayReadKoppelingen(request: $request) === false) {
			return $this->emptyKoppelingenPage(error: null);
		}

		// Build search query using ObjectService's buildSearchQuery.
		$searchQuery = $request['objectService']->buildSearchQuery($request['options']);

		// Add register and schema filters.
		$searchQuery['@self']['register'] = $registerId;
		$searchQuery['@self']['schema'] = [$gebruikSchema, $koppeligenSchema];

		// Force database source.
		$searchQuery['_source'] = 'database';

		$searchResult = $this->searchKoppelingen(request: $request, searchQuery: $searchQuery);

		$this->logger->debug(
			'Koppelingen-gebruik by UUID search completed',
			[
				'uuid' => $request['uuid'],
				'total' => $searchResult['total'] ?? 0,
				'results_count' => count($searchResult['results'] ?? []),
			]
		);

		return $searchResult;
	}//end koppelingenGebruik()

	/**
	 * Whether the caller may read the koppelingen of a uuid: an ambtenaar always, anyone
	 * else only when their active organisation owns the object behind the uuid.
	 *
	 * @param array $request The uuid, ambtenaar flag and object service
	 *
	 * @return bool True when access is granted
	 */
	private function mayReadKoppelingen(array $request): bool {
		$currentOrg = $this->getCurrentOrganisation();
		if ($request['isAmbtenaar'] === true) {
			return true;
		}

		if ($currentOrg === null) {
			return false;
		}

		// Check if the application/module is owned by user's organization.
		try {
			$appObject = $request['objectService']->find(id: $request['uuid'], _rbac: false, _multitenancy: false);
			if ($appObject !== null) {
				$appData = $appObject->getObject();
				$ownerOrg = $appData['@self']['organisation'] ?? null;
				return $ownerOrg === $currentOrg;
			}
		} catch (Exception $e) {
			$this->logger->warning('Failed to check ownership for UUID', ['uuid' => $request['uuid'], 'error' => $e->getMessage()]);
		}

		return false;
	}//end mayReadKoppelingen()

	/**
	 * Run the koppelingen search: by @self.organisation for an organisation uuid, by relation otherwise.
	 *
	 * An ambtenaar's organisation filter narrows a relation search; it is ignored for an organisation uuid.
	 *
	 * @param array $request     The uuid, options, ambtenaar flag, object service and configuration
	 * @param array $searchQuery The query with register, schema and source set
	 *
	 * @return array searchObjectsPaginated result
	 */
	private function searchKoppelingen(array $request, array $searchQuery): array {
		$uuid = $request['uuid'];

		// Get organization filter if provided (for ambtenaar).
		$organisationFilter = null;
		if ($request['isAmbtenaar'] === true && isset($request['options']['organisation']) === true) {
			$organisationFilter = $request['options']['organisation'];
		}

		if ($this->isOrganisationUuid(request: $request) === true) {
			// For organisation UUIDs, filter by @self.organisation.
			$searchQuery['@self']['organisation'] = $uuid;

			if ($organisationFilter !== null) {
				$this->logger->warning(
					'Organisation filter parameter is ignored when UUID is already an organisation',
					[
						'uuid' => $uuid,
						'filter' => $organisationFilter,
					]
				);
			}

			$this->logger->debug('Executing koppelingen-gebruik by organisation UUID', ['uuid' => $uuid, 'query' => $searchQuery]);

			return $request['objectService']->searchObjectsPaginated(
				query: $searchQuery,
				_rbac: false,
				_multitenancy: false
			);
		}//end if

		// For suite/module UUIDs, use 'uses' parameter to filter by relations.
		if ($organisationFilter !== null) {
			$searchQuery['@self']['organisation'] = $organisationFilter;
		}

		$this->logger->debug('Executing koppelingen-gebruik by suite/module UUID', ['uuid' => $uuid, 'query' => $searchQuery]);

		return $request['objectService']->searchObjectsPaginated(
			...array_merge(
				['query' => $searchQuery, '_rbac' => false, '_multitenancy' => false],
				(new SearchSelection())->uses(service: $request['objectService'], method: 'searchObjectsPaginated', uses: $uuid, older: ['deleted' => false])
			)
		);
	}//end searchKoppelingen()

	/**
	 * Whether a uuid names an organisation: its object's schema is the configured organisation schema.
	 *
	 * @param array $request The uuid, object service and configuration
	 *
	 * @return bool True for an organisation uuid; false when the object cannot be fetched
	 */
	private function isOrganisationUuid(array $request): bool {
		try {
			$uuidObject = $request['objectService']->find(id: $request['uuid'], _rbac: false, _multitenancy: false);
			if ($uuidObject !== null) {
				$uuidData = $uuidObject->getObject();
				$uuidSchema = $uuidData['@self']['schema'] ?? null;
				$organisationSchemaId = $request['config']['organisatie_schema'] ?? '15';
				return $uuidSchema === $organisationSchemaId;
			}
		} catch (Exception $e) {
			$this->logger->debug('Could not fetch UUID object, assuming it is not an organisation', ['uuid' => $request['uuid']]);
		}

		return false;
	}//end isOrganisationUuid()

	/**
	 * An empty result page, with an error when one is given.
	 *
	 * @param string|null $error The error to report, or null
	 *
	 * @return array The empty page
	 */
	private function emptyKoppelingenPage(?string $error): array {
		$page = $this->emptyPage();
		if ($error !== null) {
			$page['error'] = $error;
		}

		return $page;
	}//end emptyKoppelingenPage()

	/**
	 * The first gebruik schema of the gebruiks configuration.
	 *
	 * Uses the first schema for now (can be extended for multi-schema support).
	 *
	 * @param array<string, mixed> $gebruiksConfig The gebruiks register and schemas.
	 *
	 * @return mixed The schema id.
	 *
	 * @throws Exception When no gebruik schema is configured.
	 */
	private function firstGebruikSchema(array $gebruiksConfig): mixed {
		$schemaId = $gebruiksConfig['schemas'][0] ?? null;
		if ($schemaId === null) {
			throw new Exception('No gebruik schema configured');
		}

		return $schemaId;
	}//end firstGebruikSchema()
	/**
	 * Get all gebruiks objects where the active organization is in deelnemers (participants)
	 *
	 * This method retrieves all gebruiks objects where the active organization
	 * appears in the deelnemers array, using RBAC-disabled search.
	 *
	 * @param array $options Additional query options (limit, offset, filters, etc.)
	 *
	 * @return array Array with success status, gebruiks data, and metadata
	 *
	 * @throws Exception When OpenRegister service is not available
	 * @spec   openspec/specs/aangeboden-gebruik-api/spec.md
	 */
	#[Override]
	public function getGebruiksWhereDeelnemers(array $options = []): array {
		$this->logger->info('Getting gebruiks objects where active org is in deelnemers', ['options' => $options]);

		try {
			// Get ObjectService from OpenRegister.
			$objectService = $this->getObjectService();

			// Get current organization.
			$currentOrg = $this->getCurrentOrganisation();
			if ($currentOrg === null) {
				$this->logger->warning('No current organization available for deelnemers filtering');
				return [
					'success' => true,
					'gebruiks' => [],
					'count' => 0,
					'message' => 'No current organization available',
				];
			}

			// Get configuration for gebruiks register/schema.
			$gebruiksConfig = $this->getGebruiksConfiguration();

			$allGebruiks = [];

			// Search each configured schema for gebruiks where org is in deelnemers.
			foreach ($gebruiksConfig['schemas'] as $schemaId) {
				if ($schemaId === null) {
					continue;
				}

				try {
					$scope       = ['config' => $gebruiksConfig, 'schemaId' => $schemaId, 'currentOrg' => $currentOrg, 'options' => $options];
					$allGebruiks = array_merge($allGebruiks, $this->participantsInSchema(objectService: $objectService, scope: $scope));
				} catch (Exception $e) {
					$this->logger->warning('Failed to get deelnemers gebruiks from schema', ['schema_id' => $schemaId, 'error' => $e->getMessage()]);
				}//end try
			}//end foreach

			return [
				'success' => true,
				'gebruiks' => $allGebruiks,
				'count' => count($allGebruiks),
				'filter_type' => 'participants',
				'organisation' => $currentOrg,
			];
		} catch (Exception $e) {
			$this->logger->error('Failed to get deelnemers gebruiks', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

			return [
				'success' => false,
				'error' => 'Failed to retrieve gebruiks: ' . $e->getMessage(),
				'gebruiks' => [],
				'count' => 0,
			];
		}//end try
	}//end getGebruiksWhereDeelnemers()

	/**
	 * The gebruik objects of one schema that list the active organisation among their deelnemers.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array                  $scope         The gebruiks `config`, the `schemaId` to search, the `currentOrg`
	 *                                              and the caller's filters in `options` (may carry a `_limit`).
	 *
	 * @return array The gebruik rows, tagged with the filter type and schema.
	 */
	private function participantsInSchema(ObjectServiceInterface $objectService, array $scope): array {
		// Execute search with RBAC disabled to find deelnemers; the query always carries its `_limit`.
		$gebruikItems = $objectService->searchObjects($this->participantsQuery(scope: $scope), _rbac: false);

		$rows = [];
		foreach ($gebruikItems as $usage) {
			$rows[] = $this->participantRow(usage: $usage, schemaId: $scope['schemaId']);
		}

		$this->logger->debug(
			'Retrieved deelnemers gebruiks from schema',
			['schema_id' => $scope['schemaId'], 'count' => count($gebruikItems), 'organisation_in_deelnemers' => $scope['currentOrg']]
		);

		return $rows;
	}//end participantsInSchema()

	/**
	 * The search for one schema's gebruik objects that list the active organisation among their deelnemers.
	 *
	 * Default-bounded: addQueryFilters() only sets `_limit` when the caller's options carry one; without a
	 * caller-supplied limit this was previously unbounded.
	 *
	 * @param array $scope The gebruiks `config`, the `schemaId`, the `currentOrg` and the caller's `options`.
	 *
	 * @return array The query.
	 */
	private function participantsQuery(array $scope): array {
		$query = [
			'@self' => [
				'register' => $scope['config']['register_id'],
				'schema' => $scope['schemaId'],
			],
			// Search where current org is in deelnemers.
			'participants' => $scope['currentOrg'],
			'_limit' => 500,
		];

		// Add additional filters from options (may override the default limit above).
		return $this->addQueryFilters(baseQuery: $query, options: $scope['options']);
	}//end participantsQuery()

	/**
	 * Set the @self property of a gebruik to the active organization
	 *
	 * This method updates the @self.organisation property of a specific gebruik
	 * or koppeling object, but only if the active organization is the afnemer
	 * (consumer) or aanbieder (provider) for that object.
	 *
	 * @param string $gebruikId The UUID of the gebruik or koppeling object to update
	 * @param array $options Additional update options
	 *
	 * @return array Result with success status and updated object data
	 *
	 * @throws Exception When OpenRegister service is not available or operation fails
	 * @spec   openspec/specs/aangeboden-gebruik-api/spec.md
	 */
	#[Override]
	public function setGebruikSelfToActiveOrg(string $gebruikId, array $options = []): array {
		$this->logger->info('Setting gebruik @self property to active organisation', ['gebruik_id' => $gebruikId, 'options' => $options]);

		try {
			// Validate input.
			if (empty($gebruikId) === true) {
				return $this->selfRefused(error: 'Gebruik ID is required');
			}

			// Get ObjectService from OpenRegister.
			$objectService = $this->getObjectService();

			// Get current organization.
			$currentOrg = $this->getCurrentOrganisation();
			if ($currentOrg === null) {
				return $this->selfRefused(error: 'No current organization available');
			}

			$request = ['gebruikId' => $gebruikId, 'currentOrg' => $currentOrg];
			$target  = $this->ownTarget(objectService: $objectService, request: $request);
			if (isset($target['refused']) === true) {
				return $this->selfRefused(error: $target['refused']['error'], debug: $target['refused']['debug'] ?? null);
			}

			$updatedGebruik = $this->claimSelfForOrg(objectService: $objectService, claim: $request + $target);

			return [
				'success' => true,
				'message' => 'Gebruik @self property updated successfully',
				'usage' => $updatedGebruik->getObject(),
				'updated_fields' => ['@self.organisation', '@self.owner'],
			];
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to update gebruik @self property',
				[
					'gebruik_id' => $gebruikId,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			return $this->selfRefused(error: 'Failed to update usage: ' . $e->getMessage());
		}//end try
	}//end setGebruikSelfToActiveOrg()

	/**
	 * Point the gebruik's @self at the active organisation and the accepting user, and save it.
	 *
	 * Both must be set so the accepting user may read and update the object. RBAC and multitenancy
	 * are bypassed, and the PAYLOAD is sent (`setObject()` is not on ObjectEntityInterface, ADR-084):
	 * saveObject() is PUT-semantic, so the data already carries every unchanged field.
	 *
	 * @param object              $objectService OpenRegister's object service.
	 * @param array<string,mixed> $claim         The `gebruikId` the caller asked for (the save targets it), the active
	 *                                           organisation (`currentOrg`), and the found `entity` and its `parties`
	 *                                           as {@see self::ownTarget()} returns them.
	 *
	 * @return object The saved object.
	 *
	 * @throws Exception When the save fails.
	 */
	private function claimSelfForOrg(object $objectService, array $claim): object {
		$existing             = $claim['entity'];
		$owner                = $this->userSession->getUser()?->getUID();
		$gebruikData          = $existing->getObject();
		$gebruikData['@self'] = array_filter(['organisation' => $claim['currentOrg'], 'owner' => $owner], static fn ($value) => $value !== null);

		// The registeredBy follows the accepting organisation's type.
		$gebruikData = $this->withRegisteredBy(objectService: $objectService, objectData: $gebruikData, organisationUuid: $claim['currentOrg']);

		$saved = $this->saveOverAsSystem(objectService: $objectService, existing: $existing, object: $gebruikData, uuid: $claim['gebruikId']);

		$this->logger->info(
			'Successfully updated gebruik @self property',
			['owner' => $owner] + $this->partyLogContext(request: $claim, parties: $claim['parties'])
		);

		return $saved;

	}//end claimSelfForOrg()

	/**
	 * Find a gebruik or koppeling object by UUID across possible schemas
	 *
	 * Searches gebruik and koppeling schemas because the object could be
	 * either type. Register/schema context is required to find objects
	 * stored in magic tables.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param string $objectId The UUID of the object to find
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface|null The found object or null
	 */
	private function findGebruikOrIntegration(
		ObjectServiceInterface $objectService,
		string $objectId,
	): ?\OCA\OpenRegister\Contract\ObjectEntityInterface {
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$registerId = $voorzieningenConfig['register'] ?? null;

		if ($registerId === null) {
			$this->logger->warning('Cannot find object: no register configured');
			return null;
		}

		// Search across gebruik and koppeling schemas.
		$schemasToTry = array_filter(
			[
				$voorzieningenConfig['gebruik_schema'] ?? null,
				$voorzieningenConfig['koppeling_schema'] ?? null,
			]
		);

		foreach ($schemasToTry as $schemaId) {
			try {
				$object = $this->findAsSystem(objectService: $objectService, id: $objectId, register: $registerId, schema: $schemaId);
				if ($object !== null) {
					return $object;
				}
			} catch (Exception $e) {
				// Object not found in this schema, try next.
				continue;
			}
		}

		$this->logger->warning('Object not found in any gebruik/koppeling schema', ['object_id' => $objectId, 'schemas_tried' => $schemasToTry]);

		return null;
	}//end findGebruikOrKoppeling()

	/**
	 * Get current active organisation for filtering
	 *
	 * @return string|null Current organisation identifier or null if no user session
	 */
	private function getCurrentOrganisation(): ?string {
		return $this->openRegisterLookup()->activeOrganisationUuid();
	}//end getCurrentOrganisation()

	/**
	 * Get ObjectService from OpenRegister app
	 *
	 * @return ObjectServiceInterface The OpenRegister object service
	 * @throws Exception When OpenRegister service is not available
	 */
	private function getObjectService(): ObjectServiceInterface {
		return $this->openRegisterLookup()->objectService();
	}//end getObjectService()

	/**
	 * Get configuration for gebruiks objects (register ID and schema IDs)
	 *
	 * @return array Configuration with register_id and schemas array
	 * @throws Exception When configuration is not available
	 */
	private function getGebruiksConfiguration(): array {
		return $this->resolveVoorzieningenSchemaConfig(schemaKey: 'gebruik_schema', labelForLogs: 'voorzieningen');
	}//end getGebruiksConfiguration()

	/**
	 * Resolves a `{register_id, schemas: [schemaId]}` tuple for the supplied
	 * voorzieningen-config schema key.
	 *
	 * Used by {@see getGebruiksConfiguration()}. Throws when either the
	 * register id or the requested schema id is missing on the voorzieningen
	 * config.
	 *
	 * @param string $schemaKey The voorzieningen-config schema key
	 *                          (e.g. "gebruik_schema").
	 * @param string $labelForLogs Human-readable label for the log lines
	 *                             (e.g. "voorzieningen" or "koppelingen").
	 *
	 * @return array{register_id: mixed, schemas: array<int, mixed>}
	 *
	 * @throws Exception When the configuration is missing.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	private function resolveVoorzieningenSchemaConfig(string $schemaKey, string $labelForLogs): array {
		$voorzieningenConfig = null;
		$registerId = null;
		$schemaId = null;
		try {
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$this->logger->debug('Retrieved voorzieningen configuration for ' . $labelForLogs, ['config' => $voorzieningenConfig]);

			$registerId = $voorzieningenConfig['register'] ?? null;
			$schemaId = $voorzieningenConfig[$schemaKey] ?? null;

			if ($registerId !== null && $schemaId !== null) {
				return [
					'register_id' => $registerId,
					'schemas' => [$schemaId],
				];
			}
		} catch (Exception $e) {
			$this->logger->warning('Failed to get ' . $labelForLogs . ' configuration from SettingsService', ['error' => $e->getMessage()]);
		}//end try

		$this->logger->error(
			'Failed to get ' . $labelForLogs . ' configuration - no fallback provided',
			[
				'registerId' => $registerId ?? 'null',
				$schemaKey => $schemaId ?? 'null',
				'voorzieningenConfig' => $voorzieningenConfig ?? 'null',
			]
		);

		throw new Exception(ucfirst($labelForLogs) . ' configuration not found. Please configure the schemas in the admin panel.');
	}//end resolveVoorzieningenSchemaConfig()

	/**
	 * Add query filters from options to the base query
	 *
	 * This method processes additional filter options and adds them to the query.
	 * Supported filters: limit, offset, status, suite, etc.
	 *
	 * @param array $baseQuery The base query to extend
	 * @param array $options Filter options to apply
	 *
	 * @return array Extended query with additional filters
	 */
	private function addQueryFilters(array $baseQuery, array $options): array {
		return $this->withPassThroughFilters(
			baseQuery: $this->withPaginationFilters(baseQuery: $baseQuery, options: $options),
			options: $options
		);
	}//end addQueryFilters()

	/**
	 * Add the pagination filters: cast to int, the first non-null spelling wins ('limit' and '_limit').
	 *
	 * @param array $baseQuery The query to extend
	 * @param array $options   Filter options to apply
	 *
	 * @return array The query with the numeric pagination values
	 */
	private function withPaginationFilters(array $baseQuery, array $options): array {
		foreach (self::PAGINATION_FILTERS as $queryKey => $optionKeys) {
			$value = $this->firstNonNullOption(options: $options, keys: $optionKeys);
			if ($value !== null && is_numeric(value: $value) === true) {
				$baseQuery[$queryKey] = (int)$value;
			}
		}

		return $baseQuery;
	}//end withPaginationFilters()

	/**
	 * Add the source, status, suite and date filters, copied when non-empty.
	 *
	 * @param array $baseQuery The query to extend
	 * @param array $options   Filter options to apply
	 *
	 * @return array The query with the non-empty pass-through filters
	 */
	private function withPassThroughFilters(array $baseQuery, array $options): array {
		foreach (self::PASS_THROUGH_FILTERS as $key) {
			if (isset($options[$key]) === true && empty($options[$key]) === false) {
				$baseQuery[$key] = $options[$key];
			}
		}

		return $baseQuery;
	}//end withPassThroughFilters()

	/**
	 * The value of the first option key that is set and not null.
	 *
	 * @param array         $options The options.
	 * @param array<string> $keys    The option keys, in order of preference.
	 *
	 * @return mixed The value, or null when none is set.
	 */
	private function firstNonNullOption(array $options, array $keys): mixed {
		foreach ($keys as $key) {
			if (isset($options[$key]) === true) {
				return $options[$key];
			}
		}

		return null;
	}//end firstNonNullOption()

	/**
	 * Delete (deny) a gebruik or koppeling object with security validation
	 *
	 * This method allows deleting a gebruik or koppeling object, but only if the active
	 * organization is the afnemer (consumer) or aanbieder (provider) for that object.
	 * This implements the "deny" workflow where a gemeente can reject a suggestion from
	 * a leverancier, or a leverancier can reject/delete their own koppelingen.
	 *
	 * Security: Since we disable RBAC to access cross-organisation objects, we must
	 * implement our own security checks to ensure only the afnemer or aanbieder can delete.
	 *
	 * @param string $gebruikId The UUID of the gebruik or koppeling object to delete
	 * @param array $options Additional options for the operation
	 *
	 * @return array Result array with success status and details
	 * @spec   openspec/specs/aangeboden-gebruik-api/spec.md
	 */
	#[Override]
	public function deleteGebruikAsAfnemer(string $gebruikId, array $options = []): array {
		$this->logger->info('Deleting gebruik object as afnemer or aanbieder', ['gebruik_id' => $gebruikId, 'options' => $options]);

		try {
			// Validate input.
			if (empty($gebruikId) === true) {
				return $this->deleteRefused(error: 'Gebruik ID is required');
			}

			// Get ObjectService from OpenRegister.
			$objectService = $this->getObjectService();

			// Get current organization.
			$currentOrg = $this->getCurrentOrganisation();
			if ($currentOrg === null) {
				return $this->deleteRefused(error: 'No current organization available');
			}

			$request = ['gebruikId' => $gebruikId, 'currentOrg' => $currentOrg];
			$target  = $this->ownTarget(objectService: $objectService, request: $request);
			if (isset($target['refused']) === true) {
				return $this->deleteRefused(error: $target['refused']['error'], debug: $target['refused']['debug'] ?? null);
			}

			$existingGebruik = $target['entity'];

			// Delete the object with RBAC and multitenancy disabled.
			// Use register/schema from the found entity for correct table routing.
			$objectService->setRegister($existingGebruik->getRegister());
			$objectService->setSchema($existingGebruik->getSchema());

			$deleteResult = $this->deleteAsSystem(objectService: $objectService, uuid: $gebruikId);

			return $this->deleted(request: $request, outcome: ['parties' => $target['parties'], 'deleteResult' => $deleteResult]);
		} catch (Exception $e) {
			$this->logger->error(
				'Failed to delete gebruik object',
				[
					'gebruik_id' => $gebruikId,
					'error' => $e->getMessage(),
					'trace' => $e->getTraceAsString(),
				]
			);

			return $this->deleteRefused(error: 'Failed to delete usage: ' . $e->getMessage());
		}//end try
	}//end deleteGebruikAsAfnemer()

	/**
	 * The answer of a refused or failed delete.
	 *
	 * @param string     $error The reason.
	 * @param array|null $debug What the refusal was decided on, when it is worth showing.
	 *
	 * @return array The result array.
	 */
	private function deleteRefused(string $error, ?array $debug = null): array {
		$result = ['success' => false, 'error' => $error, 'deleted' => false];
		if ($debug !== null) {
			$result['debug'] = $debug;
		}

		return $result;
	}//end deleteRefused()

	/**
	 * The answer of a refused or failed @self update.
	 *
	 * @param string     $error The reason.
	 * @param array|null $debug What the refusal was decided on, when it is worth showing.
	 *
	 * @return array The result array.
	 */
	private function selfRefused(string $error, ?array $debug = null): array {
		$result = ['success' => false, 'error' => $error, 'usage' => null];
		if ($debug !== null) {
			$result['debug'] = $debug;
		}

		return $result;
	}//end selfRefused()

	/**
	 * Log a deleted gebruik object and build the success answer.
	 *
	 * @param array $request The UUID of the deleted object (`gebruikId`) and the active organisation (`currentOrg`).
	 * @param array $outcome The `parties` {@see self::ownTarget()} found and the `deleteResult` the delete returned.
	 *
	 * @return array The result array.
	 */
	private function deleted(array $request, array $outcome): array {
		$this->logger->info(
			'Successfully deleted gebruik object',
			$this->partyLogContext(request: $request, parties: $outcome['parties']) + ['delete_result' => $outcome['deleteResult']]
		);

		return [
			'success' => true,
			'message' => 'Gebruik object deleted successfully',
			'deleted' => true,
			'gebruik_id' => $request['gebruikId'],
			'organisation' => $request['currentOrg'],
		];
	}//end deleted()

	/**
	 * Find the object to act on and check that the active organisation is its afnemer or aanbieder.
	 *
	 * Security: RBAC is off for the lookup, so this check is the only guard.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array                  $request       The UUID of the gebruik or koppeling object (`gebruikId`) and the
	 *                                              active organisation (`currentOrg`).
	 *
	 * @return array The entity and its parties, or `refused` with the error and, for a party mismatch, the debug trace.
	 */
	private function ownTarget(ObjectServiceInterface $objectService, array $request): array {
		// Register/schema context is required to search magic tables.
		$existingGebruik = $this->findGebruikOrIntegration(objectService: $objectService, objectId: $request['gebruikId']);
		if ($existingGebruik === null) {
			return ['refused' => ['error' => 'Gebruik object not found']];
		}

		$parties = $this->partiesOf(gebruikData: $existingGebruik->getObject(), currentOrg: $request['currentOrg']);
		if ($parties['isConsumer'] === false && $parties['isProvider'] === false) {
			return $this->notAPartyRefusal(request: $request, trace: $parties['trace']);
		}

		return ['entity' => $existingGebruik, 'parties' => $parties];
	}//end ownTarget()

	/**
	 * Log and refuse an act by an organisation that is neither the afnemer nor the aanbieder.
	 *
	 * @param array $request The `gebruikId` and the active organisation (`currentOrg`).
	 * @param array $trace   What the parties were decided on, as partiesOf() returns it.
	 *
	 * @return array The `refused` answer with the error and the debug trace.
	 */
	private function notAPartyRefusal(array $request, array $trace): array {
		$this->logger->warning(
			'Unauthorized delete attempt - user is not afnemer or aanbieder',
			['gebruik_id' => $request['gebruikId'], 'current_org' => $request['currentOrg']] + $trace
		);

		return ['refused' => [
			'error' => 'Operation not allowed: active organization is not the afnemer or aanbieder',
			'debug' => $trace + ['current_org' => $request['currentOrg']],
		]];
	}//end notAPartyRefusal()

	/**
	 * Who the afnemer (consumer) and the aanbieder (provider) of a usage are, and which of them the current organisation is.
	 *
	 * @param array $gebruikData The usage object data.
	 * @param mixed $currentOrg The current organisation.
	 *
	 * @return array{consumerId: mixed, providerId: mixed, isConsumer: bool, isProvider: bool, trace: array}
	 *     The parties; `trace` is what a refusal reports.
	 */
	private function partiesOf(array $gebruikData, mixed $currentOrg): array {
		$consumerInfo = $gebruikData['consumer'] ?? null;
		$providerInfo = $gebruikData['provider'] ?? null;
		$consumerId = $this->organisationIdOf(info: $consumerInfo);
		$providerId = $this->organisationIdOf(info: $providerInfo);

		return [
			'consumerId' => $consumerId, 'providerId' => $providerId,
			'isConsumer' => ($consumerId !== null && $consumerId === $currentOrg),
			'isProvider' => ($providerId !== null && $providerId === $currentOrg),
			'trace' => [
				'afnemer_in_object' => $consumerInfo, 'resolved_afnemer_id' => $consumerId,
				'aanbieder_in_object' => $providerInfo, 'resolved_aanbieder_id' => $providerId,
			],
		];
	}//end partiesOf()

	/**
	 * The organisation id of a party stored as an object with an id, or as a plain id string.
	 *
	 * @param mixed $info The stored party.
	 *
	 * @return mixed The id, or null when the party holds none.
	 */
	private function organisationIdOf(mixed $info): mixed {
		if (is_array(value: $info) === true && isset($info['id']) === true) {
			return $info['id'];
		}

		if (is_string(value: $info) === true) {
			return $info;
		}

		return null;
	}//end organisationIdOf()
}//end class
