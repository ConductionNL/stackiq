<?php

/**
 * View Controller for Stackiq
 *
 * Handles HTTP requests for view-related operations including querying views
 * with enrichment options for products and usage data.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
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

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Kernel\Contracts\ViewServiceInterface;
use OCA\Stackiq\Service\ViewImageService;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

/**
 * Controller for handling view-related API operations.
 *
 * This controller provides REST API endpoints for querying and managing ArchiMate views
 * with optional enrichment capabilities for products, usage data (gebruik), and related information.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) phpmd 3 counts the route attributes
 *   (NoAdminRequired, NoCSRFRequired) and the response types as coupling; the controller
 *   itself delegates to one view service and one image service.
 */
class ViewController extends Controller {
	/**
	 * What a view id may look like: a UUID, a slug or an ArchiMate id such as `view-lv01`.
	 *
	 * @var string
	 */
	private const VIEW_ID_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9._:-]{0,127}$/D';

	/**
	 * A UUID, any case.
	 *
	 * @var string
	 */
	private const UUID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	/**
	 * The boolean enrichment query parameters, in the order they are read.
	 *
	 * @var array<int, string>
	 */
	private const ENRICHMENT_PARAMS = ['include_products', 'include_modules', 'include_gebruik', 'include_deelnames_gebruik'];

	/**
	 * Constructor for ViewController
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request object
	 * @param ViewServiceInterface $viewService The view service for business logic
	 * @param LoggerInterface $logger The logger service
	 * @param IUserSession $userSession The user session service
	 * @param ViewImageService|null $imageService Draws a view as SVG (architecture-views-to-office-documents).
	 * @param ViewOpenRegisterAccess|null $organisations Resolves the organisation a view is enriched for.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ViewServiceInterface $viewService,
		private readonly LoggerInterface $logger,
		private readonly IUserSession $userSession,
		private readonly ?ViewImageService $imageService = null,
		private readonly ?ViewOpenRegisterAccess $organisations = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The view drawn as a standalone SVG file.
	 *
	 * API Endpoint: GET /api/views/{viewId}/image.svg
	 *
	 * The view is read with OpenRegister's RBAC on, so a view the caller may
	 * not read answers 404, the same as one that does not exist.
	 *
	 * @param string $viewId The view identifier.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return Response 200 `image/svg+xml` named after the view, 401 without a user, 404 when the view is not there for the caller.
	 *
	 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-001-stackiq-shall-draw-a-view-as-a-standalone-svg-from-its-stored-geometry
	 * @no-admin-idor-exempt ViewService::findStoredView() reads the view through OpenRegister's
	 *                        ObjectService::find, which applies the caller's RBAC; a view the caller may not
	 *                        read is a 404.
	 */
	#[NoAdminRequired]
	#[NoCSRFRequired]
	public function getViewImage(string $viewId): Response {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$view = $this->viewService->findStoredView(viewId: $viewId);
		if ($view === null) {
			return new JSONResponse(['success' => false, 'error' => 'View not found'], Http::STATUS_NOT_FOUND);
		}

		$svg = ($this->imageService ?? new ViewImageService())->renderSvg(view: $view);

		return new DataDownloadResponse($svg, self::imageFileName(view: $view), 'image/svg+xml');
	}//end getViewImage()

	/**
	 * The file name of a drawn view: its name with only letters, digits,
	 * spaces, dots, dashes and underscores kept, `view` when nothing is left.
	 *
	 * @param array<string, mixed> $view The stored view.
	 *
	 * @return string The file name, ending in `.svg`.
	 *
	 * @spec openspec/changes/archive/2026-11-25-architecture-views-to-office-documents/tasks.md#task-2
	 */
	public static function imageFileName(array $view): string {
		$name = (string)($view['name'] ?? ($view['xml']['name'] ?? ''));
		$name = trim((string)preg_replace('/[^\p{L}\p{N} ._-]+/u', '-', $name), " .-");
		if ($name === '') {
			$name = 'view';
		}

		return mb_substr($name, 0, 120).'.svg';
	}//end imageFileName()

	/**
	 * Get all views with optional enrichment
	 *
	 * API Endpoint: GET /api/views
	 *
	 * Query Parameters:
	 * - include_products (bool): Include product data in view nodes
	 * - include_modules (bool): Include module data in view nodes (linked via elementRef)
	 * - include_gebruik (bool): Include usage data in view nodes
	 * - include_deelnames_gebruik (bool): Include participation usage data in view nodes
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with views array
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function getAllViews(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$this->logListRequest();

		try {
			return $this->listResponse();
		} catch (\Exception $e) {
			return $this->listFailure(exception: $e);
		}
	}//end getAllViews()

	/**
	 * Log a listing request.
	 *
	 * @return void
	 */
	private function logListRequest(): void {
		$this->logger->info('API: Getting all views', ['endpoint' => '/api/views', 'method' => 'GET', 'query_params' => $this->request->getParams()]);
	}//end logListRequest()

	/**
	 * The views with the requested enrichments, logged.
	 *
	 * @return JSONResponse 200 with the views, or 500 for a failed envelope.
	 *
	 * @throws \Exception When the service fails.
	 */
	private function listResponse(): JSONResponse {
		// Parse query parameters for enrichment options.
		$options = $this->parseEnrichmentOptions();

		// Get views from service with enrichments.
		$result = $this->viewService->getAllViews($options);

		$statusCode = $this->determineListStatusCode(result: $result);

		$this->logger->info(
			'API: All views request completed',
			[
				'success' => $result['success'],
				'views_count' => $result['count'] ?? 0,
				'enrichments_applied' => $result['enrichments_applied'] ?? [],
			]
		);

		return new JSONResponse($result, $statusCode);
	}//end listResponse()

	/**
	 * The logged 500 of a listing that threw.
	 *
	 * @param \Exception $exception The failure.
	 *
	 * @return JSONResponse
	 */
	private function listFailure(\Exception $exception): JSONResponse {
		$this->logger->error('API: Failed to get all views', ['error' => $exception->getMessage(), 'trace' => $exception->getTraceAsString()]);

		return new JSONResponse(
			$this->buildListErrorPayload(exception: $exception),
			500
		);
	}//end listFailure()

	/**
	 * Pick the HTTP status for a list-of-views service result.
	 *
	 * Extracted from `getAllViews()` per
	 * `openspec/changes/method-decomposition/tasks.md` task 9.6.
	 *
	 * @param array $result The service result envelope.
	 *
	 * @return int 200 on success, 500 otherwise.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-9-6
	 */
	private function determineListStatusCode(array $result): int {
		if ($result['success'] === true) {
			return 200;
		}

		return 500;
	}//end determineListStatusCode()

	/**
	 * Build the standard list-error JSON payload.
	 *
	 * Extracted from `getAllViews()` per
	 * `openspec/changes/method-decomposition/tasks.md` task 9.6.
	 *
	 * @param \Throwable $exception The caught throwable.
	 *
	 * @return array<string,mixed>
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-9-6
	 */
	private function buildListErrorPayload(\Throwable $exception): array {
		return [
			'success' => false,
			'error' => 'Internal server error: ' . $exception->getMessage(),
			'views' => [],
			'count' => 0,
		];

	}//end buildListErrorPayload()

	/**
	 * Pick the HTTP status for a single-view service result.
	 *
	 * Extracted from `getView()` per
	 * `openspec/changes/method-decomposition/tasks.md` task 9.6.
	 *
	 * @param array $result The service result envelope — expects 'success'
	 *                      bool and 'view' (null on not-found).
	 *
	 * @return int 200 on success, 404 when the view is missing, 500 otherwise.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-9-6
	 */
	private function determineViewStatusCode(array $result): int {
		if ($result['success'] === true) {
			return 200;
		}

		if ($result['view'] === null) {
			return 404;
		}

		return 500;
	}//end determineViewStatusCode()

	/**
	 * Get a specific view by ID with optional enrichment
	 *
	 * API Endpoint: GET /api/views/{viewId}
	 *
	 * Query Parameters:
	 * - include_products (bool): Include product data in view nodes
	 * - include_modules (bool): Include module data in view nodes (linked via elementRef)
	 * - include_gebruik (bool): Include usage data in view nodes
	 * - include_deelnames_gebruik (bool): Include participation usage data in view nodes
	 * - organization (uuid): Enrich for this organisation instead of the active one; it must be one the user has access to
	 *
	 * Without any organisation an enrichment request answers the base view with
	 * the header `X-Enrichment-Warning: no-organization`.
	 *
	 * @param string $viewId The view identifier
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with view object; 400 for an organization that is not a UUID, 403 for one the user has no access to
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-organization-context
	 * @no-admin-idor-exempt ViewService reads the view through OpenRegister's ObjectService::find, which
	 *                        applies the caller's RBAC; a view the caller may not read answers as not found.
	 */
	public function getView(string $viewId): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$this->logViewRequest(viewId: $viewId);

		try {
			return $this->viewResponse(viewId: $viewId);
		} catch (\Exception $e) {
			return $this->viewFailure(viewId: $viewId, exception: $e);
		}
	}//end getView()

	/**
	 * One view with the requested enrichments, logged; 400 without a view id.
	 *
	 * @param string $viewId The view ID.
	 *
	 * @return JSONResponse 200 with the view, 404 when it is missing, 500 for a failed envelope, 400 without an id or with a malformed one.
	 *
	 * @throws \Exception When the service fails.
	 */
	private function viewResponse(string $viewId): JSONResponse {
		// Validate view ID.
		if (empty($viewId) === true) {
			return $this->missingViewIdResponse();
		}

		// A view is addressed by a UUID, a slug or an ArchiMate id; anything else never reaches the service.
		if (preg_match(self::VIEW_ID_PATTERN, $viewId) !== 1) {
			return new JSONResponse(['success' => false, 'error' => 'Invalid view ID format', 'view' => null], Http::STATUS_BAD_REQUEST);
		}

		return $this->applyOrganisationParam() ?? $this->answerView(viewId: $viewId);
	}//end viewResponse()

	/**
	 * The view with the requested enrichments; without any organisation the base view and a warning header.
	 *
	 * @param string $viewId The view ID.
	 *
	 * @return JSONResponse 200 with the view, 404 when it is missing, 500 for a failed envelope.
	 *
	 * @throws \Exception When the service fails.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-organization-context
	 */
	private function answerView(string $viewId): JSONResponse {
		$answer = $this->enrichmentFor(options: $this->parseEnrichmentOptions());
		$result = $this->viewService->getView(viewId: $viewId, options: $answer['options']);

		$this->logViewCompleted(viewId: $viewId, result: $result);

		return new JSONResponse($result, $this->determineViewStatusCode(result: $result), $answer['headers']);
	}//end answerView()

	/**
	 * Use the `organization` query parameter for this request, when sent.
	 *
	 * @return JSONResponse|null 400 for a value that is not a UUID, 403 for an organisation the user has no access to, null otherwise.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-validate-input-parameters
	 */
	private function applyOrganisationParam(): ?JSONResponse {
		$organisation = $this->request->getParam('organization');
		if ((string) $organisation === '') {
			return null;
		}

		if (preg_match(self::UUID_PATTERN, (string) $organisation) !== 1) {
			return new JSONResponse(['success' => false, 'error' => 'Invalid organization UUID', 'view' => null], Http::STATUS_BAD_REQUEST);
		}

		if ($this->organisations?->useOrganisation(uuid: strtolower((string) $organisation)) !== true) {
			return new JSONResponse(['success' => false, 'error' => 'No access to this organization', 'view' => null], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end applyOrganisationParam()

	/**
	 * The enrichment options to apply and the headers to send: without any organisation no enrichment and a warning.
	 *
	 * @param array<string, bool> $options The parsed enrichment options.
	 *
	 * @return array{options: array<string, bool>, headers: array<string, string>}
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-must-support-organization-context
	 */
	private function enrichmentFor(array $options): array {
		if ($this->organisations === null || in_array(true, $options, true) === false || $this->organisations->currentOrganisation() !== null) {
			return ['options' => $options, 'headers' => []];
		}

		return ['options' => [], 'headers' => ['X-Enrichment-Warning' => 'no-organization']];
	}//end enrichmentFor()

	/**
	 * The 400 for a view request without a view id.
	 *
	 * @return JSONResponse
	 */
	private function missingViewIdResponse(): JSONResponse {
		return new JSONResponse(
			[
				'success' => false,
				'error' => 'View ID is required',
				'view' => null,
			],
			400
		);
	}//end missingViewIdResponse()

	/**
	 * Log a view request.
	 *
	 * @param string $viewId The view ID.
	 *
	 * @return void
	 */
	private function logViewRequest(string $viewId): void {
		$this->logger->info(
			'API: Getting specific view',
			[
				'endpoint' => "/api/views/{$viewId}",
				'method' => 'GET',
				'view_id' => $viewId,
				'query_params' => $this->request->getParams(),
			]
		);
	}//end logViewRequest()

	/**
	 * Log a completed view request.
	 *
	 * @param string $viewId The view ID.
	 * @param array $result The service envelope.
	 *
	 * @return void
	 */
	private function logViewCompleted(string $viewId, array $result): void {
		$this->logger->info(
			'API: Specific view request completed',
			[
				'view_id' => $viewId,
				'success' => $result['success'],
				'found' => $result['view'] !== null,
				'enrichments_applied' => $result['enrichments_applied'] ?? [],
			]
		);
	}//end logViewCompleted()

	/**
	 * The logged 500 of a view request that threw.
	 *
	 * @param string $viewId The view ID.
	 * @param \Exception $exception The failure.
	 *
	 * @return JSONResponse
	 */
	private function viewFailure(string $viewId, \Exception $exception): JSONResponse {
		$this->logger->error(
			'API: Failed to get specific view',
			[
				'view_id' => $viewId,
				'error' => $exception->getMessage(),
				'trace' => $exception->getTraceAsString(),
			]
		);

		return new JSONResponse($this->buildViewErrorPayload(exception: $exception), 500);
	}//end viewFailure()

	/**
	 * The body of a view request that threw.
	 *
	 * @param \Throwable $exception The failure.
	 *
	 * @return array<string, mixed>
	 */
	private function buildViewErrorPayload(\Throwable $exception): array {
		return [
			'success' => false,
			'error' => 'Internal server error: ' . $exception->getMessage(),
			'view' => null,
		];
	}//end buildViewErrorPayload()

	/**
	 * Parse enrichment options from query parameters
	 *
	 * @return array Parsed enrichment options
	 */
	private function parseEnrichmentOptions(): array {
		$options = [];
		$raw = [];

		// Parse boolean query parameters.
		foreach (self::ENRICHMENT_PARAMS as $param) {
			$raw[$param] = $this->request->getParam($param);
			if ($raw[$param] !== null) {
				$options[$param] = $this->parseBooleanParam(value: $raw[$param]);
			}
		}

		$this->logEnrichmentOptions(raw: $raw, options: $options);

		return $options;
	}//end parseEnrichmentOptions()

	/**
	 * Log the enrichment parameters as sent and as parsed.
	 *
	 * @param array<string, mixed> $raw The parameters as sent.
	 * @param array<string, bool> $options The parsed options.
	 *
	 * @return void
	 */
	private function logEnrichmentOptions(array $raw, array $options): void {
		$this->logger->debug('Parsed enrichment options', ['raw_params' => $raw, 'parsed_options' => $options]);
	}//end logEnrichmentOptions()

	/**
	 * Parse a boolean parameter from string values.
	 *
	 * Accepts: true, false, 1, 0, "true", "false", "1", "0", "yes", "no"
	 *
	 * @param mixed $value The parameter value to parse
	 *
	 * @return bool The parsed boolean value
	 */
	private function parseBooleanParam($value): bool {
		if (is_bool($value) === true) {
			return $value;
		}

		if (is_numeric($value) === true) {
			return (int)$value > 0;
		}

		if (is_string($value) === true) {
			$lowerValue = strtolower(trim($value));
			return in_array($lowerValue, ['true', '1', 'yes', 'on'], true) === true;
		}

		return false;
	}//end parseBooleanParam()

	/**
	 * Get API documentation for view endpoints
	 *
	 * API Endpoint: GET /api/views/docs
	 *
	 * Deprecated for new integrations: the body keeps its hand-written
	 * description and carries a `documentation` entry that points to the API
	 * documentation page and the OpenAPI document.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse JSON response with API documentation
	 *
	 * @spec openspec/specs/dashboard-views-api/spec.md
	 * @spec openspec/changes/archive/2026-11-25-sharing-generated-api-docs/specs/generated-api-docs/spec.md#requirement-req-gad-003-the-hand-written-documentation-points-to-the-generated-documents
	 */
	public function getApiDocumentation(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(ViewApiDocumentation::DOCUMENTATION, 200);
	}//end getApiDocumentation()
}//end class
