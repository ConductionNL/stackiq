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
use Override;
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

	/** @var ViewEnricher|null The view enricher, built on first use. */
	private ?ViewEnricher $enricher = null;

	/**
	 * Constructor for ViewService
	 *
	 * @param LoggerInterface $logger Logger service
	 * @param RegisterConfigReaderInterface $settingsService Settings service for configuration
	 * @param ViewRegisterReader $reader Reads the stored views from OpenRegister
	 * @param ViewEnrichmentCache|null $cache Keeps enriched view answers for a few minutes.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly ViewRegisterReader $reader,
		private readonly ?ViewEnrichmentCache $cache = null,
	) {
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
		$this->logger->info('Getting all views', ['options' => $options]);

		try {
			return $this->viewsAnswer(options: $options);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get all views', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

			return [
				'success' => false,
				'error' => $e->getMessage(),
				'views' => [],
				'count' => 0,
			];
		}//end try
	}//end getAllViews()

	/**
	 * The successful answer of getAllViews: the enriched views, their count and the enrichments applied.
	 *
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array The answer.
	 */
	private function viewsAnswer(array $options): array {
		$views = $this->enrichedViews(options: $options);

		return [
			'success' => true,
			'views' => $views,
			'count' => count($views),
			'enrichments_applied' => $this->enricher()->getAppliedEnrichments(options: $options),
		];
	}//end viewsAnswer()

	/**
	 * Every view from OpenRegister with the API fields and the enrichments the options ask for.
	 *
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array The views.
	 */
	private function enrichedViews(array $options): array {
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

		return $views;
	}//end enrichedViews()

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
		$this->logger->info('Getting specific view', ['view_id' => $viewId, 'options' => $options]);

		try {
			if ($this->cache === null) {
				return $this->viewResponse(viewId: $viewId, options: $options);
			}

			return $this->cache->remember(
				request: ['viewId' => $viewId, 'options' => $options],
				compute: fn (): array => $this->viewResponse(viewId: $viewId, options: $options)
			);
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
		// A drawn view answers as a missing one, so a uuid does not reveal that it exists.
		$view = $this->reader->importedView(viewId: $viewId);
		if ($view === null) {
			return [
				'success' => false,
				'error' => "View with ID '$viewId' not found",
				'view' => null,
			];
		}

		return $this->foundViewResponse(view: $view, options: $options);
	}//end viewResponse()

	/**
	 * The success envelope for a found view: enriched, timed and described.
	 *
	 * @param array $view The stored view.
	 * @param array $options Query options including enrichment flags.
	 *
	 * @return array The envelope with `_meta` and `_enrichment`.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-response-must-include-pagination-metadata-for-large-views
	 */
	private function foundViewResponse(array $view, array $options): array {
		$started = hrtime(true);
		$enriched = $this->enrichedView(view: $this->enricher()->transformView(view: $view), options: $options);
		$meta = new ViewResponseMeta(organisation: $this->reader->access()->currentOrganisationSummary(), timestamp: gmdate('Y-m-d\TH:i:s\Z'));

		return array_merge(
			['success' => true, 'view' => $enriched, 'enrichments_applied' => $this->enricher()->getAppliedEnrichments(options: $options)],
			$meta->describe(view: $enriched, processingTimeMs: intdiv(hrtime(true) - $started, 1000000))
		);
	}//end foundViewResponse()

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
		$this->logger->error('Failed to get view', ['view_id' => $viewId, 'error' => $error->getMessage(), 'trace' => $error->getTraceAsString()]);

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
			access: $this->reader->access()
		);
	}//end enricher()
}//end class
