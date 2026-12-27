<?php

/**
 * View Enricher for Stackiq
 *
 * Adds the products, modules and gebruik of the catalogue to the nodes of a
 * view, matched on the node's model id. Moved out of ViewService.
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

use DateTimeImmutable;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Psr\Log\LoggerInterface;

/**
 * Enriches views with catalogue data.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ViewEnricher {

	/** @var ViewElementSources|null The product and module sources, built on first use. */
	private ?ViewElementSources $elementSources = null;

	/** @var ViewGebruikLoader|null The gebruik loader, built on first use. */
	private ?ViewGebruikLoader $gebruikLoader = null;

	/** @var ViewModuleExpander|null The module expander, built on first use. */
	private ?ViewModuleExpander $moduleExpander = null;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface               $logger              The logger.
	 * @param RegisterConfigReaderInterface $settingsService     Settings service for the register configuration.
	 * @param ViewOpenRegisterAccess        $access              Gives OpenRegister's object service and the current organisation.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly ViewOpenRegisterAccess $access,
	) {
	}//end __construct()

	/**
	 * Transform multiple views to include critical API fields.
	 *
	 * @param array $views Array of view objects.
	 *
	 * @return array Array of transformed view objects.
	 * @spec   openspec/specs/method-decomposition/spec.md
	 */
	public function transformViews(array $views): array {
		return (new ViewTransformer())->views(views: $views);
	}//end transformViews()

	/**
	 * Transform a single view to include critical API fields.
	 *
	 * @param array $view View object to transform.
	 *
	 * @return array Transformed view object with critical API fields.
	 * @spec   openspec/specs/method-decomposition/spec.md
	 */
	public function transformView(array $view): array {
		return (new ViewTransformer())->view(view: $view);
	}//end transformView()

	/**
	 * Expand modules to viewNodes based on referentiecomponent relationships.
	 *
	 * @param array $views Array of views to process.
	 *
	 * @return array Views with expanded module nodes.
	 * @spec   openspec/specs/method-decomposition/spec.md
	 */
	public function expandModulesToViewNodes(array $views): array {
		return $this->moduleExpander()->expandModulesToViewNodes(views: $views);
	}//end expandModulesToViewNodes()

	/**
	 * Enrich multiple views with additional data.
	 *
	 * @param array $views Array of view objects.
	 * @param array $options Enrichment options.
	 *
	 * @return array Array of enriched view objects.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function enrichViews(array $views, array $options): array {
		$enrichedViews = [];

		foreach ($views as $view) {
			$enrichedViews[] = $this->enrichView(view: $view, options: $options);
		}

		return $enrichedViews;
	}//end enrichViews()

	/**
	 * Enrich a single view with additional data.
	 *
	 * @param array $view View object to enrich.
	 * @param array $options Enrichment options.
	 *
	 * @return array Enriched view object.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function enrichView(array $view, array $options): array {
		$enrichedView = $view;

		// Enrich viewNodes if present.
		if (isset($view['viewNodes']) === true && is_array(value: $view['viewNodes']) === true) {
			$enrichedView['viewNodes'] = $this->enrichViewNodes(
				viewNodes: $view['viewNodes'],
				options: $options
			);
		}

		// TODO: Add view-level enrichments here if needed.
		return $enrichedView;
	}//end enrichView()

	/**
	 * Enrich view nodes with additional data based on options.
	 *
	 * @param array $viewNodes Array of view nodes.
	 * @param array $options Enrichment options.
	 *
	 * @return array Array of enriched view nodes.
	 */
	private function enrichViewNodes(array $viewNodes, array $options): array {
		// Get enrichment data upfront if requested.
		$enrichers = $this->nodeEnrichers(data: $this->enrichmentData(options: $options));

		$enrichedNodes = [];
		foreach ($viewNodes as $node) {
			$enrichedNodes[] = $this->enrichViewNode(node: $node, enrichers: $enrichers);
		}

		return $enrichedNodes;
	}//end enrichViewNodes()

	/**
	 * Load the data of every requested enrichment, keyed by the node field it fills.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return array The requested enrichment data, in products, modules, usage, deelnames order.
	 */
	private function enrichmentData(array $options): array {
		return array_merge(
			$this->catalogueEnrichmentData(options: $options),
			$this->usageEnrichmentData(options: $options)
		);
	}//end enrichmentData()

	/**
	 * Load the products and modules data when requested.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return array The products and modules data, keyed by node field.
	 */
	private function catalogueEnrichmentData(array $options): array {
		$data = [];
		if ($this->shouldIncludeProducts(options: $options) === true) {
			$data['products'] = $this->elementSources()->productsData();
		}

		if ($this->shouldIncludeModules(options: $options) === true) {
			$data['modules'] = $this->elementSources()->modulesData();
		}

		return $data;
	}//end catalogueEnrichmentData()

	/**
	 * Load the owned and deelnames gebruik data when requested.
	 *
	 * Owned gebruik takes precedence over deelnames for the same application on the same elementRef.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return array The usage and deelnames gebruik data, keyed by node field.
	 */
	private function usageEnrichmentData(array $options): array {
		$data = [];
		if ($this->shouldIncludeGebruik(options: $options) === true) {
			$data['usage'] = $this->gebruikLoader()->ownedData();
		}

		if ($this->shouldIncludeDeelnamesGebruik(options: $options) === true) {
			$data['deelnamesGebruik'] = $this->gebruikLoader()->deelnamesData();
		}

		// Deduplicate: owned gebruik wins over deelnames for the same application on the same element.
		if (empty($data['usage'] ?? []) === false && empty($data['deelnamesGebruik'] ?? []) === false) {
			$data['deelnamesGebruik'] = (new SharedUsageFilter())->withoutOwned(shared: $data['deelnamesGebruik'], owned: $data['usage']);
		}

		return $data;
	}//end usageEnrichmentData()

	/**
	 * Build one node enricher per loaded enrichment, keyed by the node field it fills.
	 *
	 * @param array $data The loaded enrichment data, keyed by node field.
	 *
	 * @return array<string, callable> The enrichers, in products, modules, usage, deelnames order.
	 */
	private function nodeEnrichers(array $data): array {
		$enrichers = [
			'products' => fn ($id): array => $this->getNodeProducts(modelNodeId: $id, productsData: $data['products']),
			'modules' => fn ($id): array => $this->getNodeModules(modelNodeId: $id, modulesData: $data['modules']),
			'usage' => fn ($id): array => $this->getNodeGebruik(modelNodeId: $id, gebruikData: $data['usage']),
			'deelnamesGebruik' => fn ($id): array => $this->getNodeDeelnamesGebruik(
				modelNodeId: $id,
				deelnamesGebruikData: $data['deelnamesGebruik']
			),
		];

		return array_intersect_key($enrichers, $data);
	}//end nodeEnrichers()

	/**
	 * Apply every enricher to a node that references a model element.
	 *
	 * @param array $node The view node.
	 * @param array<string, callable> $enrichers The node enrichers, keyed by node field.
	 *
	 * @return array The enriched node; a node without modelNodeId is returned as is.
	 */
	private function enrichViewNode(array $node, array $enrichers): array {
		// Apply enrichments based on the node's modelNodeId (element reference).
		$modelNodeId = $node['modelNodeId'] ?? null;
		if ($modelNodeId === null) {
			return $node;
		}

		foreach ($enrichers as $field => $enricher) {
			$node[$field] = $enricher($modelNodeId);
		}

		return $node;
	}//end enrichViewNode()

	/**
	 * Check if products should be included in enrichment.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return bool True if products should be included.
	 */
	private function shouldIncludeProducts(array $options): bool {
		return isset($options['include_products']) === true && $options['include_products'] === true;
	}//end shouldIncludeProducts()

	/**
	 * Check if modules should be included in enrichment.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return bool True if modules should be included.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function shouldIncludeModules(array $options): bool {
		return isset($options['include_modules']) === true && $options['include_modules'] === true;
	}//end shouldIncludeModules()

	/**
	 * Check if gebruik should be included in enrichment.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return bool True if gebruik should be included.
	 */
	private function shouldIncludeGebruik(array $options): bool {
		return isset($options['include_gebruik']) === true && $options['include_gebruik'] === true;
	}//end shouldIncludeGebruik()

	/**
	 * Check if deelnames gebruik should be included in enrichment.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return bool True if deelnames gebruik should be included.
	 */
	private function shouldIncludeDeelnamesGebruik(array $options): bool {
		return isset($options['include_deelnames_gebruik']) === true && $options['include_deelnames_gebruik'] === true;
	}//end shouldIncludeDeelnamesGebruik()

	/**
	 * Get applied enrichments list for response metadata.
	 *
	 * @param array $options Enrichment options.
	 *
	 * @return array List of applied enrichments.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function getAppliedEnrichments(array $options): array {
		$included = [
			'products' => $this->shouldIncludeProducts(options: $options),
			'modules' => $this->shouldIncludeModules(options: $options),
			'usage' => $this->shouldIncludeGebruik(options: $options),
			'deelnames_gebruik' => $this->shouldIncludeDeelnamesGebruik(options: $options),
		];

		return array_keys(array_filter($included));
	}//end getAppliedEnrichments()

	/**
	 * What the enrichment of one view added, for whom and when.
	 *
	 * @param array $view The enriched view.
	 *
	 * @return array{modules_count: int, deelnames_count: int, organization: array{uuid: string, name: string|null}|null, timestamp: string}
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function enrichmentMetadata(array $view): array {
		$nodes = array_filter(($view['viewNodes'] ?? []), 'is_array');

		return [
			'modules_count' => count(array_filter($nodes, static fn (array $node): bool => ($node['_isModuleExpansion'] ?? false) === true)),
			'deelnames_count' => array_sum(array_map(self::deelnamesCount(...), $nodes)),
			'organization' => $this->access->currentOrganisationSummary(),
			'timestamp' => (new DateTimeImmutable())->format(DATE_ATOM),
		];
	}//end enrichmentMetadata()

	/**
	 * The number of deelnames rows on one node.
	 *
	 * @param array $node The view node.
	 *
	 * @return int The rows, 0 for a node without deelnames.
	 */
	private static function deelnamesCount(array $node): int {
		if (is_array(value: $node['deelnamesGebruik'] ?? null) === false) {
			return 0;
		}

		return count($node['deelnamesGebruik']);
	}//end deelnamesCount()

	/**
	 * Get products for a specific node based on elementRef linkage.
	 *
	 * @param string $modelNodeId The model node identifier (elementRef).
	 * @param array $productsData Products data indexed by elementRef.
	 *
	 * @return array Products related to the node.
	 *
	 * @spec openspec/changes/archive/2026-11-24-view-products-enrichment/specs/view-enrichment-api/spec.md
	 */
	private function getNodeProducts(string $modelNodeId, array $productsData): array {
		$this->logger->debug('Getting products for node', ['model_node_id' => $modelNodeId, 'available_products_count' => count($productsData)]);

		// No product found for this node.
		if (isset($productsData[$modelNodeId]) === false) {
			return [];
		}

		// Direct lookup by elementRef.
		$product = $productsData[$modelNodeId];
		$productId = ($product['id'] ?? $product['identifier'] ?? 'unknown');
		$this->logger->debug(
			'Found product for node',
			['model_node_id' => $modelNodeId, 'product_id' => $productId, 'product_name' => ($product['name'] ?? 'unnamed')]
		);

		// Return as array for consistency.
		return [$product];
	}//end getNodeProducts()

	/**
	 * Get modules for a specific node based on elementRef linkage.
	 *
	 * @param string $modelNodeId The model node identifier (elementRef).
	 * @param array $modulesData Modules data indexed by elementRef.
	 *
	 * @return array Modules related to the node.
	 */
	private function getNodeModules(string $modelNodeId, array $modulesData): array {
		$this->logger->debug('Getting modules for node', ['model_node_id' => $modelNodeId]);

		// Direct lookup by elementRef.
		if (isset($modulesData[$modelNodeId]) === true) {
			$module = $modulesData[$modelNodeId];
			$this->logFoundModule(modelNodeId: $modelNodeId, module: $module);

			// Return as array for consistency.
			return [$module];
		}

		// No module found for this node.
		return [];
	}//end getNodeModules()

	/**
	 * Log the module found for a node.
	 *
	 * @param string $modelNodeId The node's elementRef.
	 * @param array  $module      The module found.
	 *
	 * @return void
	 */
	private function logFoundModule(string $modelNodeId, array $module): void {
		$this->logger->debug(
			'Found module for node',
			[
				'model_node_id' => $modelNodeId,
				'module_id' => $module['id'] ?? $module['identifier'] ?? 'unknown',
				'module_name' => $module['name'] ?? 'unnamed',
			]
		);
	}//end logFoundModule()

	/**
	 * Get gebruik for a specific node based on elementRef linkage.
	 *
	 * @param string $modelNodeId The model node identifier (elementRef).
	 * @param array $gebruikData Gebruik data indexed by elementRef.
	 *
	 * @return array Gebruik related to the node.
	 */
	private function getNodeGebruik(string $modelNodeId, array $gebruikData): array {
		$this->logger->debug('Getting gebruik for node', ['model_node_id' => $modelNodeId]);

		// Direct lookup by elementRef.
		if (isset($gebruikData[$modelNodeId]) === true) {
			$gebruikList = $gebruikData[$modelNodeId];

			$this->logger->debug('Found gebruik for node', ['model_node_id' => $modelNodeId, 'gebruik_count' => count($gebruikList)]);

			return $gebruikList;
		}

		// No usage data found for this node.
		return [];
	}//end getNodeGebruik()

	/**
	 * Get deelnames gebruik for a specific node based on elementRef linkage.
	 *
	 * @param string $modelNodeId The model node identifier (elementRef).
	 * @param array $deelnamesGebruikData Deelnames gebruik data indexed by elementRef.
	 *
	 * @return array Deelnames gebruik related to the node.
	 */
	private function getNodeDeelnamesGebruik(string $modelNodeId, array $deelnamesGebruikData): array {
		$this->logger->debug('Getting deelnames gebruik for node', ['model_node_id' => $modelNodeId]);

		if (isset($deelnamesGebruikData[$modelNodeId]) === true) {
			$deelnamesList = $deelnamesGebruikData[$modelNodeId];

			$this->logger->debug('Found deelnames gebruik for node', ['model_node_id' => $modelNodeId, 'deelnames_count' => count($deelnamesList)]);

			return $deelnamesList;
		}

		return [];
	}//end getNodeDeelnamesGebruik()

	/**
	 * The module expander, built once per enricher.
	 *
	 * @return ViewModuleExpander The expander.
	 */
	private function moduleExpander(): ViewModuleExpander {
		return $this->moduleExpander ??= new ViewModuleExpander(
			logger: $this->logger,
			modulesData: fn (): array => $this->elementSources()->modulesData()
		);
	}//end moduleExpander()

	/**
	 * The gebruik loader, built once per enricher.
	 *
	 * @return ViewGebruikLoader The loader.
	 */
	private function gebruikLoader(): ViewGebruikLoader {
		return $this->gebruikLoader ??= new ViewGebruikLoader(
			logger: $this->logger,
			settingsService: $this->settingsService,
			expander: $this->moduleExpander(),
			access: $this->access
		);
	}//end gebruikLoader()

	/**
	 * The product and module sources, built once per enricher.
	 *
	 * @return ViewElementSources The sources.
	 */
	private function elementSources(): ViewElementSources {
		return $this->elementSources ??= new ViewElementSources(
			logger: $this->logger,
			settingsService: $this->settingsService,
			access: $this->access
		);
	}//end elementSources()
}//end class
