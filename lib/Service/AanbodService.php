<?php

/**
 * Aanbod Service for Stackiq.
 *
 * Handles operations related to aanbod (offers) which can be gebruik, dienst,
 * module, or koppeling objects where the active organization is involved as
 * either afnemer (consumer) or aanbieder (provider).
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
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

use Exception;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Kernel\Contracts\AanbodServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Support\OfferObjectAccess;
use OCP\App\IAppManager;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Service for managing aanbod (offers) operations.
 *
 * This service provides operations for querying aanbod objects (gebruik, dienst,
 * module, koppeling) where the active organization is involved either as the
 * afnemer (consumer) or aanbieder (provider), and for accepting or denying these offers.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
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
 */
class AanbodService implements AanbodServiceInterface {

	use OfferObjectAccess;
	/**
	 * Constructor for AanbodService.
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
	 * Get all aanbod objects (modules, diensten, koppelingen, gebruiks).
	 *
	 * Returns modules, diensten, and koppelingen where the current organisation
	 * is in the aanbieder property, or gebruiks where the current organisation
	 * is in the afnemer property. Excludes objects where @self.organisation
	 * equals the current organisation (already accepted).
	 *
	 * @param array $options Additional query options (limit, offset, filters, etc.)
	 *
	 * @return array Array with success status, aanbod objects data, and metadata
	 *
	 * @throws Exception When OpenRegister service is not available
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function getAanbod(array $options = []): array {
		$this->logger->info('Getting aanbod objects for active organisation', ['options' => $options]);

		try {
			// Get ObjectService from OpenRegister.
			$objectService = $this->getObjectService();

			// Get current organization.
			$currentOrg = $this->getCurrentOrganisation();
			if ($currentOrg === null) {
				$this->logger->warning('No current organization available for aanbod filtering');
				return $this->emptyPage() + ['message' => 'No current organization available'];
			}

			// Get voorzieningen configuration.
			$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
			$registerId = $voorzieningenConfig['register'] ?? null;

			if ($registerId === null) {
				throw new Exception('Voorzieningen register not configured');
			}

			$window = $this->requestedWindow(options: $options);
			$allResults = $this->collectAanbod(
				objectService: $objectService,
				search: ['config' => $voorzieningenConfig, 'registerId' => $registerId, 'currentOrg' => $currentOrg, 'options' => $options, 'window' => $window]
			);

			return $this->aanbodPage(allResults: $allResults, window: $window);
		} catch (Exception $e) {
			$this->logger->error('Failed to get aanbod objects', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

			return $this->emptyPage() + ['error' => 'Failed to retrieve aanbod: ' . $e->getMessage()];
		}//end try
	}//end getAanbod()

	/**
	 * The requested page of the combined results: limit, page and the offset it starts at.
	 *
	 * @param array $options The query options.
	 *
	 * @return array{limit: mixed, page: mixed, offset: int} The window.
	 */
	private function requestedWindow(array $options): array {
		$requestedLimit = ($options['_limit'] ?? $options['limit'] ?? 20);
		$requestedPage  = ($options['_page'] ?? 1);

		$requestedOffset = (($requestedPage - 1) * $requestedLimit);
		if (isset($options['_offset']) === true) {
			$requestedOffset = (int)$options['_offset'];
		}

		return ['limit' => $requestedLimit, 'page' => $requestedPage, 'offset' => $requestedOffset];
	}//end requestedWindow()

	/**
	 * Search every configured schema from its first object up to the end of the requested page.
	 *
	 * The page itself is cut from the combined results later; passing the page or offset to every
	 * search as well skipped the page's own objects on every page after the first.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array<string, mixed> $search The config, registerId, currentOrg, options and window.
	 *
	 * @return array The combined objects of all schemas.
	 */
	private function collectAanbod(object $objectService, array $search): array {
		$window        = $search['window'];
		$schemaOptions = array_diff_key($search['options'], ['_offset' => true, 'offset' => true, '_page' => true, 'limit' => true]);
		$schemaOptions['_limit'] = ((int)$window['offset'] + (int)$window['limit']);

		$perSchema  = ['registerId' => $search['registerId'], 'currentOrg' => $search['currentOrg'], 'options' => $schemaOptions];
		$allResults = [];
		foreach ($this->aanbodSchemas(voorzieningenConfig: $search['config']) as $schemaConfig) {
			$found      = $this->searchAanbodSchema(objectService: $objectService, search: ['schemaConfig' => $schemaConfig] + $perSchema);
			$allResults = array_merge($allResults, $found);
		}

		return $allResults;
	}//end collectAanbod()

	/**
	 * Cut the requested page from the combined results and describe it.
	 *
	 * @param array $allResults The combined objects.
	 * @param array{limit: mixed, page: mixed, offset: int} $window The requested window.
	 *
	 * @return array The page with total, page count, limit and offset.
	 */
	private function aanbodPage(array $allResults, array $window): array {
		$totalFiltered = count($allResults);
		$totalPages    = 1;
		if ($window['limit'] > 0) {
			$totalPages = (int)ceil($totalFiltered / $window['limit']);
		}

		return [
			'results' => array_slice($allResults, $window['offset'], $window['limit']),
			'total' => $totalFiltered,
			'page' => $window['page'],
			'pages' => $totalPages,
			'limit' => $window['limit'],
			'offset' => $window['offset'],
		];
	}//end aanbodPage()

	/**
	 * The schemas an offering is searched in, each with its type and the field that names the current organisation.
	 *
	 * @param array $voorzieningenConfig The voorzieningen configuration.
	 *
	 * @return array<int, array{schema: mixed, type: string, filter_field: string}> The schemas that are configured.
	 */
	private function aanbodSchemas(array $voorzieningenConfig): array {
		$candidates = [
			['schema' => ($voorzieningenConfig['gebruik_schema'] ?? null), 'type' => 'usage', 'filter_field' => 'consumer'],
			['schema' => ($voorzieningenConfig['koppeling_schema'] ?? null), 'type' => 'connection', 'filter_field' => 'provider'],
			['schema' => ($voorzieningenConfig['module_schema'] ?? null), 'type' => 'module', 'filter_field' => 'provider'],
			['schema' => ($voorzieningenConfig['dienst_schema'] ?? null), 'type' => 'catalogService', 'filter_field' => 'provider'],
		];

		return array_values(array_filter($candidates, static fn (array $candidate): bool => $candidate['schema'] !== null));
	}//end aanbodSchemas()

	/**
	 * Search one schema for objects offered to the current organisation that it has not accepted yet; a failure is logged and gives none.
	 *
	 * @param object $objectService The OpenRegister object service.
	 * @param array<string, mixed> $search The schemaConfig to search, the registerId, the currentOrg and the query options.
	 *
	 * @return array<int, array> The objects, each with its `_aanbod_type`.
	 */
	private function searchAanbodSchema(object $objectService, array $search): array {
		$schemaConfig = $search['schemaConfig'];
		$logContext   = [
			'schema' => $schemaConfig['schema'],
			'type' => $schemaConfig['type'],
		];

		try {
			$query = $this->schemaQuery(search: $search);

			$this->logger->debug(
				'Searching aanbod objects',
				($logContext + ['filter_field' => $schemaConfig['filter_field'], 'current_org' => $search['currentOrg']])
			);

			// RBAC and multitenancy are off to find cross-organisation objects.
			$searchResult = $objectService->searchObjectsPaginated(query: $query, _rbac: false, _multitenancy: false);

			$filter = ['currentOrg' => $search['currentOrg'], 'type' => $schemaConfig['type']];
			$found  = $this->notYetAccepted(results: ($searchResult['results'] ?? []), filter: $filter);

			$this->logger->debug(
				'Found aanbod objects for schema',
				($logContext + ['count' => count($searchResult['results'] ?? [])])
			);

			return $found;
		} catch (Exception $e) {
			$this->logger->warning(
				'Failed to get aanbod objects from schema',
				($logContext + ['error' => $e->getMessage()])
			);
		}//end try

		return [];
	}//end searchAanbodSchema()

	/**
	 * The query for the objects of one schema offered to the current organisation.
	 *
	 * @param array<string, mixed> $search The schemaConfig, the registerId, the currentOrg and the query options.
	 *
	 * @return array<string, mixed> The query.
	 */
	private function schemaQuery(array $search): array {
		$schemaConfig = $search['schemaConfig'];
		$query        = [
			'@self' => [
				'register' => $search['registerId'],
				'schema' => $schemaConfig['schema'],
			],
			$schemaConfig['filter_field'] => $search['currentOrg'],
		];

		return $this->addQueryFilters(baseQuery: $query, options: $search['options']);
	}//end schemaQuery()

	/**
	 * Keep the objects whose @self.organisation is not the current organisation (not accepted by it yet), tagged with their type.
	 *
	 * @param iterable                            $results The search results, arrays or serialisable objects.
	 * @param array{currentOrg: mixed, type: string} $filter  The current organisation, and the aanbod type of the searched schema.
	 *
	 * @return array<int, array> The objects, each with its `_aanbod_type`.
	 */
	private function notYetAccepted(iterable $results, array $filter): array {
		$found = [];
		foreach ($results as $result) {
			// The serialised object keeps the @self metadata, which getObject() drops.
			$resultData = $result;
			if (is_array($result) === false) {
				$resultData = $result->jsonSerialize();
			}

			if (($resultData['@self']['organisation'] ?? null) !== $filter['currentOrg']) {
				$resultData['_aanbod_type'] = $filter['type'];
				$found[] = $resultData;
			}
		}

		return $found;
	}//end notYetAccepted()

	/**
	 * Accept an aanbod object (set @self.organisation to current organisation).
	 *
	 * This method updates the @self.organisation property of an aanbod object
	 * to the active organization, but only if the active organization is either
	 * the afnemer (for gebruiks) or aanbieder (for modules, diensten, koppelingen).
	 *
	 * @param string $aanbodId The UUID of the aanbod object to accept
	 * @param array $options Additional update options
	 *
	 * @return array Result with success status and updated object data
	 *
	 * @throws Exception When OpenRegister service is not available or operation fails
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function acceptAanbod(string $aanbodId, array $options = []): array {
		$this->logger->info('Accepting aanbod object', ['aanbod_id' => $aanbodId, 'options' => $options]);

		$failure = ['aanbod' => null];

		try {
			$context = $this->aanbodContext(aanbodId: $aanbodId, failure: $failure);
			if (isset($context['refusal']) === true) {
				return $context['refusal'];
			}

			$currentOrg = $context['currentOrg'];
			$roles = $context['roles'];

			// Verify that the active organization is either afnemer or aanbieder.
			if ($roles['isConsumer'] === false && $roles['isProvider'] === false) {
				return $this->notAllowed(roles: $roles, currentOrg: $currentOrg, failure: $failure);
			}

			$updatedAanbod = $this->claimAanbod(parts: [
				'objectService'  => $context['objectService'],
				'existingAanbod' => $context['aanbod'],
				'aanbodId'       => $aanbodId,
				'roles'          => $roles + ['currentOrg' => $currentOrg],
			]);

			return $this->acceptedResult(aanbod: $updatedAanbod->getObject());
		} catch (Exception $e) {
			$this->logFailure(failure: ['message' => 'Failed to accept aanbod object', 'aanbodId' => $aanbodId], exception: $e);

			return $this->refusal(error: 'Failed to accept aanbod: ' . $e->getMessage(), failure: $failure);
		}//end try
	}//end acceptAanbod()

	/**
	 * Deny an aanbod object (delete it).
	 *
	 * This method deletes an aanbod object, but only if the active organization
	 * is either the afnemer (for gebruiks) or aanbieder (for modules, diensten, koppelingen).
	 *
	 * @param string $aanbodId The UUID of the aanbod object to deny
	 * @param array $options Additional options for the operation
	 *
	 * @return array Result array with success status and details
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function denyAanbod(string $aanbodId, array $options = []): array {
		$this->logger->info('Denying aanbod object', ['aanbod_id' => $aanbodId, 'options' => $options]);

		$failure = ['deleted' => false];

		try {
			$context = $this->aanbodContext(aanbodId: $aanbodId, failure: $failure);
			if (isset($context['refusal']) === true) {
				return $context['refusal'];
			}

			$currentOrg = $context['currentOrg'];
			$roles = $context['roles'];

			// SECURITY CHECK: Verify that the active organization is either afnemer or aanbieder.
			if ($roles['isConsumer'] === false && $roles['isProvider'] === false) {
				$this->logRefusedDelete(aanbodId: $aanbodId, currentOrg: $currentOrg, roles: $roles);

				return $this->notAllowed(roles: $roles, currentOrg: $currentOrg, failure: $failure);
			}

			$this->removeAanbod(
				objectService: $context['objectService'],
				existingAanbod: $context['aanbod'],
				aanbodId: $aanbodId,
				roles: $roles + ['currentOrg' => $currentOrg]
			);

			return $this->deniedResult(aanbodId: $aanbodId, currentOrg: $currentOrg);
		} catch (Exception $e) {
			$this->logFailure(failure: ['message' => 'Failed to deny aanbod object', 'aanbodId' => $aanbodId], exception: $e);

			return $this->refusal(error: 'Failed to deny aanbod: ' . $e->getMessage(), failure: $failure);
		}//end try
	}//end denyAanbod()

	/**
	 * Log a failed accept or deny.
	 *
	 * @param array<string, string> $failure   `message` (the log message) and `aanbodId` (the UUID of the aanbod object)
	 * @param Exception             $exception The failure
	 *
	 * @return void
	 */
	private function logFailure(array $failure, Exception $exception): void {
		$this->logger->error(
			$failure['message'],
			[
				'aanbod_id' => $failure['aanbodId'],
				'error' => $exception->getMessage(),
				'trace' => $exception->getTraceAsString(),
			]
		);
	}//end logFailure()

	/**
	 * The result of a successful accept.
	 *
	 * @param mixed $aanbod The updated aanbod data
	 *
	 * @return array<string, mixed>
	 */
	private function acceptedResult(mixed $aanbod): array {
		return [
			'success' => true,
			'message' => 'Aanbod object accepted successfully',
			'aanbod' => $aanbod,
			'updated_fields' => ['@self.organisation', '@self.owner'],
		];
	}//end acceptedResult()

	/**
	 * The result of a successful deny.
	 *
	 * @param string $aanbodId   The UUID of the aanbod object
	 * @param mixed  $currentOrg The active organisation
	 *
	 * @return array<string, mixed>
	 */
	private function deniedResult(string $aanbodId, mixed $currentOrg): array {
		return [
			'success' => true,
			'message' => 'Aanbod object denied successfully',
			'deleted' => true,
			'aanbod_id' => $aanbodId,
			'organisation' => $currentOrg,
		];
	}//end deniedResult()

	/**
	 * What accept and deny both need before acting: the object service, the
	 * active organisation, the aanbod and the organisation's party roles in it.
	 *
	 * @param string               $aanbodId The UUID of the aanbod object
	 * @param array<string, mixed> $failure  The operation's failure fields
	 *
	 * @return array<string, mixed> Either `refusal` (the failed result), or `objectService`,
	 *                              `currentOrg`, `aanbod` and `roles`.
	 *
	 * @throws Exception When OpenRegister service is not available
	 */
	private function aanbodContext(string $aanbodId, array $failure): array {
		// Validate input.
		if (empty($aanbodId) === true) {
			return ['refusal' => $this->refusal(error: 'Aanbod ID is required', failure: $failure)];
		}

		// Get ObjectService from OpenRegister.
		$objectService = $this->getObjectService();

		// Get current organization.
		$currentOrg = $this->getCurrentOrganisation();
		if ($currentOrg === null) {
			return ['refusal' => $this->refusal(error: 'No current organization available', failure: $failure)];
		}

		// Find the aanbod object across all possible schemas (gebruik, koppeling, module, dienst).
		$existingAanbod = $this->findAanbodObject(objectService: $objectService, aanbodId: $aanbodId);

		if ($existingAanbod === null) {
			return ['refusal' => $this->refusal(error: 'Aanbod object not found', failure: $failure)];
		}

		return [
			'objectService' => $objectService,
			'currentOrg' => $currentOrg,
			'aanbod' => $existingAanbod,
			'roles' => $this->partyRoles(aanbodData: $existingAanbod->getObject(), currentOrg: $currentOrg),
		];
	}//end aanbodContext()

	/**
	 * The afnemer and aanbieder of an aanbod as stored and as resolved, and
	 * whether the active organisation is either.
	 *
	 * @param array  $aanbodData The aanbod object data
	 * @param string $currentOrg The active organisation UUID
	 *
	 * @return array{consumerInfo: mixed, providerInfo: mixed, consumerId: string|null, providerId: string|null, isConsumer: bool, isProvider: bool}
	 */
	private function partyRoles(array $aanbodData, string $currentOrg): array {
		$consumerInfo = $aanbodData['consumer'] ?? null;
		$providerInfo = $aanbodData['provider'] ?? null;
		$consumerId = $this->resolvePartyId(partyInfo: $consumerInfo);
		$providerId = $this->resolvePartyId(partyInfo: $providerInfo);

		return [
			'consumerInfo' => $consumerInfo,
			'providerInfo' => $providerInfo,
			'consumerId' => $consumerId,
			'providerId' => $providerId,
			'isConsumer' => ($consumerId !== null && $consumerId === $currentOrg),
			'isProvider' => ($providerId !== null && $providerId === $currentOrg),
		];
	}//end partyRoles()

	/**
	 * A failed accept or deny: success false, the error, then the operation's failure fields.
	 *
	 * @param string               $error   The error message
	 * @param array<string, mixed> $failure The operation's failure fields
	 *
	 * @return array<string, mixed>
	 */
	private function refusal(string $error, array $failure): array {
		return array_merge(['success' => false, 'error' => $error], $failure);
	}//end refusal()

	/**
	 * The refusal when the active organisation is neither afnemer nor aanbieder.
	 *
	 * @param array<string, mixed> $roles      The party roles
	 * @param string               $currentOrg The active organisation UUID
	 * @param array<string, mixed> $failure    The operation's failure fields
	 *
	 * @return array<string, mixed>
	 */
	private function notAllowed(array $roles, string $currentOrg, array $failure): array {
		$result = $this->refusal(error: 'Operation not allowed: active organization is not the afnemer or aanbieder', failure: $failure);
		$result['debug'] = [
			'afnemer_in_object' => $roles['consumerInfo'],
			'resolved_afnemer_id' => $roles['consumerId'],
			'aanbieder_in_object' => $roles['providerInfo'],
			'resolved_aanbieder_id' => $roles['providerId'],
			'current_org' => $currentOrg,
		];

		return $result;
	}//end notAllowed()

	/**
	 * Give the aanbod to the active organisation and user, and save it.
	 *
	 * Both @self.organisation and @self.owner are set so the accepting user
	 * may read and update the object; registeredBy follows the organisation's type.
	 *
	 * @param array $parts Keyed by objectService, existingAanbod, aanbodId, roles: The OpenRegister object service; The found aanbod
	 *                     entity; The UUID of the aanbod object; The party roles plus `currentOrg`, the active organisation UUID.
	 *
	 * @return ObjectEntityInterface The saved entity
	 */
	private function claimAanbod(array $parts): ObjectEntityInterface {
		$currentOrg = $parts['roles']['currentOrg'];
		$aanbodData = $parts['existingAanbod']->getObject();

		$currentUser = $this->userSession->getUser();
		$selfData = ['organisation' => $currentOrg];
		if ($currentUser !== null) {
			$selfData['owner'] = $currentUser->getUID();
		}

		$aanbodData['@self'] = $selfData;

		// Update registeredBy based on the accepting organisation's type.
		$aanbodData = $this->withRegisteredBy(objectService: $parts['objectService'], objectData: $aanbodData, organisationUuid: $currentOrg);

		// Save the updated object with RBAC and multitenancy disabled.
		// The PAYLOAD is what is sent — `setObject()` on the entity is not on
		// the published ObjectEntityInterface (ADR-084) and the mutated copy
		// was never read back anyway; `saveObject()` is PUT-semantic, so
		// $aanbodData already carries every unchanged field forward.
		$updatedAanbod = $this->saveOverAsSystem(
			objectService: $parts['objectService'], existing: $parts['existingAanbod'], object: $aanbodData, uuid: $parts['aanbodId']
		);

		$this->logger->info(
			'Successfully accepted aanbod object',
			[
				'aanbod_id' => $parts['aanbodId'],
				'organisation' => $currentOrg,
				'owner' => $currentUser?->getUID(),
				'is_afnemer' => $parts['roles']['isConsumer'],
				'is_aanbieder' => $parts['roles']['isProvider'],
			]
		);

		return $updatedAanbod;
	}//end claimAanbod()

	/**
	 * Log a delete refused because the active organisation is neither afnemer nor aanbieder.
	 *
	 * @param string               $aanbodId   The UUID of the aanbod object
	 * @param string               $currentOrg The active organisation UUID
	 * @param array<string, mixed> $roles      The party roles
	 *
	 * @return void
	 */
	private function logRefusedDelete(string $aanbodId, string $currentOrg, array $roles): void {
		$this->logger->warning(
			'Unauthorized delete attempt - user is not afnemer or aanbieder',
			[
				'aanbod_id' => $aanbodId,
				'current_org' => $currentOrg,
				'afnemer_in_object' => $roles['consumerInfo'],
				'resolved_afnemer_id' => $roles['consumerId'],
				'aanbieder_in_object' => $roles['providerInfo'],
				'resolved_aanbieder_id' => $roles['providerId'],
			]
		);
	}//end logRefusedDelete()

	/**
	 * Delete the aanbod with RBAC and multitenancy disabled.
	 *
	 * @param ObjectServiceInterface $objectService  The OpenRegister object service
	 * @param ObjectEntityInterface  $existingAanbod The found aanbod entity
	 * @param string                 $aanbodId       The UUID of the aanbod object
	 * @param array<string, mixed>   $roles          The party roles plus `currentOrg`, the active organisation UUID
	 *
	 * @return void
	 */
	private function removeAanbod(
		ObjectServiceInterface $objectService,
		ObjectEntityInterface $existingAanbod,
		string $aanbodId,
		array $roles
	): void {
		$objectService->setRegister(register: $existingAanbod->getRegister());
		$objectService->setSchema(schema: $existingAanbod->getSchema());

		$this->deleteAsSystem(objectService: $objectService, uuid: $aanbodId);
		$this->logDeniedAanbod(aanbodId: $aanbodId, roles: $roles);
	}//end removeAanbod()

	/**
	 * Log that an aanbod object was denied and removed.
	 *
	 * @param string $aanbodId The removed aanbod id
	 * @param array  $roles    The caller's organisation and role flags
	 *
	 * @return void
	 */
	private function logDeniedAanbod(string $aanbodId, array $roles): void {
		$this->logger->info(
			'Successfully denied aanbod object',
			[
				'aanbod_id' => $aanbodId,
				'organisation' => $roles['currentOrg'],
				'is_afnemer' => $roles['isConsumer'],
				'is_aanbieder' => $roles['isProvider'],
			]
		);
	}//end logDeniedAanbod()

	/**
	 * Resolve an afnemer / aanbieder party id from its polymorphic shape.
	 *
	 * Aanbod payloads store party references either as a `['id' => '…']`
	 * tuple (relation expansion) or as the raw UUID string. Returns null
	 * for any other shape.
	 *
	 * @param mixed $partyInfo The raw party value from the aanbod payload
	 *
	 * @return string|null The resolved party id, or null when not present
	 */
	private function resolvePartyId(mixed $partyInfo): ?string {
		if (is_array($partyInfo) === true && isset($partyInfo['id']) === true) {
			return (string)$partyInfo['id'];
		}

		if (is_string($partyInfo) === true && $partyInfo !== '') {
			return $partyInfo;
		}

		return null;
	}//end resolvePartyId()

	/**
	 * Find an aanbod object by UUID across all possible schemas.
	 *
	 * Searches gebruik, koppeling, module, and dienst schemas because
	 * an aanbod can be any of these types. Register/schema context is
	 * required to find objects stored in magic tables.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service
	 * @param string $aanbodId The UUID of the aanbod object
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface|null The found object or null
	 */
	private function findAanbodObject(
		ObjectServiceInterface $objectService,
		string $aanbodId,
	): ?\OCA\OpenRegister\Contract\ObjectEntityInterface {
		$voorzieningenConfig = $this->settingsService->getVoorzieningenConfig();
		$registerId = $voorzieningenConfig['register'] ?? null;

		if ($registerId === null) {
			$this->logger->warning('Cannot find aanbod object: no register configured');
			return null;
		}

		// Collect all schema IDs to search across.
		$schemasToTry = array_filter(
			[
				$voorzieningenConfig['gebruik_schema'] ?? null,
				$voorzieningenConfig['koppeling_schema'] ?? null,
				$voorzieningenConfig['module_schema'] ?? null,
				$voorzieningenConfig['dienst_schema'] ?? null,
			]
		);

		foreach ($schemasToTry as $schemaId) {
			try {
				$object = $this->findAsSystem(objectService: $objectService, id: $aanbodId, register: $registerId, schema: $schemaId);
				if ($object !== null) {
					return $object;
				}
			} catch (Exception $e) {
				// Object not found in this schema, try next.
				continue;
			}
		}

		$this->logger->warning('Aanbod object not found in any schema', ['aanbod_id' => $aanbodId, 'schemas_tried' => $schemasToTry]);

		return null;
	}//end findAanbodObject()

	/**
	 * Get current active organisation for filtering.
	 *
	 * @return string|null Current organisation identifier or null if no user session
	 */
	private function getCurrentOrganisation(): ?string {
		return $this->openRegisterLookup()->activeOrganisationUuid();
	}//end getCurrentOrganisation()

	/**
	 * Get ObjectService from OpenRegister app.
	 *
	 * @return ObjectServiceInterface The OpenRegister object service
	 *
	 * @throws Exception When OpenRegister service is not available
	 */
	private function getObjectService(): ObjectServiceInterface {
		return $this->openRegisterLookup()->objectService();
	}//end getObjectService()

	/**
	 * Add query filters from options to the base query.
	 *
	 * @param array $baseQuery The base query to extend
	 * @param array $options Filter options to apply
	 *
	 * @return array Extended query with additional filters
	 */
	private function addQueryFilters(array $baseQuery, array $options): array {
		// Add limit, offset and page when numeric.
		$paging = [
			'_limit'  => ($options['_limit'] ?? $options['limit'] ?? null),
			'_offset' => ($options['_offset'] ?? $options['offset'] ?? null),
			'_page'   => ($options['_page'] ?? null),
		];
		foreach (array_filter($paging, 'is_numeric') as $key => $value) {
			$baseQuery[$key] = (int)$value;
		}

		// Add source parameter if specified.
		if (isset($options['_source']) === true && empty($options['_source']) === false) {
			$baseQuery['_source'] = $options['_source'];
		}

		return $baseQuery;
	}//end addQueryFilters()
}//end class
