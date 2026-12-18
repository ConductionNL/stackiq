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

use OCA\Stackiq\Kernel\Contracts\ViewServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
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

	/** @var ViewRegisterReader Reads the stored views from OpenRegister. */
	private ViewRegisterReader $reader;

	/** @var ViewEnricher|null The view enricher, built on first use. */
	private ?ViewEnricher $enricher = null;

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
		IAppManager $appManager,
		ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		IUserSession $userSession,
		ICacheFactory $cacheFactory,
	) {
		$this->reader = new ViewRegisterReader(
			appManager: $appManager,
			container: $container,
			logger: $logger,
			settingsService: $settingsService,
			userSession: $userSession,
			viewsCache: $cacheFactory->createDistributed(prefix: 'stackiq_views')
		);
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
			$views = $this->reader->allViews();

			// Transform views to include critical API fields.
			$views = $this->enricher()->transformViews(views: $views);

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

		return $this->reader->view(viewId: $viewId);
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
		$view = $this->reader->view(viewId: $viewId);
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
			'view' => $this->enrichedView(view: $this->enricher()->transformView(view: $view), options: $options),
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
	 * The view enricher, built once per service.
	 *
	 * @return ViewEnricher The enricher.
	 */
	private function enricher(): ViewEnricher {
		return $this->enricher ??= new ViewEnricher(
			logger: $this->logger,
			settingsService: $this->settingsService,
			objectService: fn () => $this->reader->objectService(),
			currentOrganisation: fn () => $this->reader->currentOrganisation()
		);
	}//end enricher()
}//end class
