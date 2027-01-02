<?php

/**
 * View Module Expander for Stackiq
 *
 * Adds the modules of an application to a view: as nodes under the
 * referentiecomponent they implement, and as extra usage under each
 * element. Moved out of ViewService.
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

use Closure;
use Psr\Log\LoggerInterface;

/**
 * Expands modules into view nodes and gebruik lists.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ViewModuleExpander {

	/**
	 * The space between a module node and the edge of its referentiecomponent.
	 */
	private const MODULE_PADDING = 10;

	/**
	 * The geometry of a module node before layoutModuleNodes() places it.
	 */
	private const UNPLACED_BOX = ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 0];

	/**
	 * The space left at the top of a referentiecomponent for its own label.
	 */
	private const MODULE_HEADER = 20;

	/**
	 * The space between two stacked module nodes.
	 */
	private const MODULE_GAP = 4;

	/**
	 * The height of a module node when its referentiecomponent has room for it.
	 */
	private const MODULE_MAX_HEIGHT = 30;

	/**
	 * The module fields that can hold referentiecomponent relationships, in lookup order.
	 */
	private const REFERENCE_COMPONENT_FIELDS = [
		'referentiecomponenten',
		'referenceComponents',
		'relatedComponents',
		'components',
		'relationships',
	];

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger      The logger.
	 * @param Closure         $modulesData Gives the modules indexed by elementRef: fn (): array.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly Closure $modulesData,
	) {
	}//end __construct()

	/**
	 * Extend gebruik data with modules information.
	 *
	 * @param array $allGebruik Gebruik data indexed by elementRef.
	 *
	 * @return array Extended gebruik data with modules.
	 * @spec   openspec/specs/method-decomposition/spec.md
	 */
	public function extendGebruikWithModules(array $allGebruik): array {
		$this->logger->debug('Extending gebruik data with modules information');

		// Get modules data for extension.
		$modulesData = ($this->modulesData)();

		foreach ($allGebruik as $elementRef => &$gebruikList) {
			// Check if we have a module for this elementRef.
			if (isset($modulesData[$elementRef]) === true) {
				$module = $modulesData[$elementRef];

				// Add module data to each gebruik item for this elementRef.
				foreach ($gebruikList as &$usage) {
					$usage['_linked_module'] = $module;

					$this->logger->debug(
						'Linked module to gebruik',
						[
							'element_ref' => $elementRef,
							'gebruik_id' => $usage['id'] ?? $usage['identifier'] ?? 'unknown',
							'module_id' => $module['id'] ?? $module['identifier'] ?? 'unknown',
							'module_name' => $module['name'] ?? 'unnamed',
						]
					);
				}

				// Clean up reference.
				unset($usage);
			}//end if
		}//end foreach

		// Clean up reference.
		unset($gebruikList);
		return $allGebruik;
	}//end extendGebruikWithModules()

	/**
	 * Expand modules to viewNodes based on referentiecomponent relationships.
	 *
	 * For each module that has referentiecomponent relationships, add new nodes
	 * to viewNodes with the module as parent.
	 *
	 * @param array $views Array of views to process.
	 *
	 * @return array Views with expanded module nodes.
	 * @spec   openspec/specs/method-decomposition/spec.md
	 */
	public function expandModulesToViewNodes(array $views): array {
		$this->logger->debug('Expanding modules to viewNodes');

		// Get modules data for expansion.
		$modulesData = ($this->modulesData)();

		return array_map(
			fn (array $view): array => $this->expandViewModules(view: $view, modulesData: $modulesData),
			$views
		);
	}//end expandModulesToViewNodes()

	/**
	 * Add a child node for every module linked to a referentiecomponent node of one view.
	 *
	 * @param array $view The view.
	 * @param array $modulesData Modules data indexed by elementRef.
	 *
	 * @return array The view with expanded module nodes; a view without a node list is returned as is.
	 */
	private function expandViewModules(array $view, array $modulesData): array {
		if (isset($view['viewNodes']) === false || is_array(value: $view['viewNodes']) === false) {
			return $view;
		}

		$originalNodes = $view['viewNodes'];

		// Update the view with expanded nodes.
		$view['viewNodes'] = $this->expandNodesWithModules(nodes: $originalNodes, modulesData: $modulesData);
		$view = $this->withSpecializations(view: $view, addedNodes: array_slice($view['viewNodes'], count($originalNodes)));
		$this->logAddedModuleNodes(view: $view, originalNodes: $originalNodes);
		return $view;
	}//end expandViewModules()

	/**
	 * Tie every added module node to its referentiecomponent node by a synthetic specialization relationship.
	 *
	 * @param array $view       The view, with the module nodes already in its viewNodes.
	 * @param array $addedNodes The module nodes the expansion added.
	 *
	 * @return array The view with one extra viewRelationship per added module node; unchanged when none were added.
	 */
	private function withSpecializations(array $view, array $addedNodes): array {
		if ($addedNodes === []) {
			return $view;
		}

		$relationships = (array)($view['viewRelationships'] ?? []);
		foreach ($addedNodes as $node) {
			$relationships[] = $this->specialization(node: $node);
		}

		$view['viewRelationships'] = $relationships;
		return $view;
	}//end withSpecializations()

	/**
	 * The synthetic specialization relationship from a module node to its referentiecomponent node.
	 *
	 * @param array $node The added module node.
	 *
	 * @return array The viewRelationship.
	 */
	private function specialization(array $node): array {
		return [
			'viewRelationshipId' => 'module-rel-' . $node['viewNodeId'],
			'modelRelationshipId' => null,
			'sourceId' => $node['viewNodeId'],
			'targetId' => $node['parent'],
			'type' => 'Specialization',
			'bendpoints' => [],
			'_isModuleExpansion' => true,
		];
	}//end specialization()

	/**
	 * Append a node for every module under its referentiecomponent nodes.
	 *
	 * @param array $nodes The view nodes before the expansion.
	 * @param array $modulesData Modules data indexed by elementRef.
	 *
	 * @return array The nodes followed by the added module nodes.
	 */
	private function expandNodesWithModules(array $nodes, array $modulesData): array {
		$expandedNodes = $nodes;
		$nodesByModelId = $this->nodesByModelId(nodes: $nodes);

		// Process each module for expansion.
		foreach ($modulesData as $module) {
			$expandedNodes = $this->expandModuleToNodes(module: $module, existingNodes: $expandedNodes, nodesByModelId: $nodesByModelId);
		}

		return $this->layoutModuleNodes(nodes: $expandedNodes, nodesByModelId: $nodesByModelId);
	}//end expandNodesWithModules()

	/**
	 * Place every module node inside its referentiecomponent, stacked from the top.
	 *
	 * Each module node gets the width of its referentiecomponent minus the padding
	 * on both sides, and the modules of one referentiecomponent share its height
	 * below the label, so they never overlap and never leave its bounds.
	 *
	 * @param array $nodes The view nodes with the added module nodes.
	 * @param array $nodesByModelId The original nodes, keyed by modelNodeId.
	 *
	 * @return array The nodes, with the geometry of each module node set.
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-module-node-positioning-is-calculated-server-side
	 */
	private function layoutModuleNodes(array $nodes, array $nodesByModelId): array {
		$groups = [];
		foreach ($nodes as $index => $node) {
			if (($node['_isModuleExpansion'] ?? false) === true) {
				$groups[(string) $node['_parentReferentieComponent']][] = $index;
			}
		}

		foreach ($groups as $parentId => $indexes) {
			$geometry = $this->moduleGeometry(parentNode: $nodesByModelId[$parentId] ?? [], count: count($indexes));
			foreach ($indexes as $position => $index) {
				$nodes[$index] = array_merge($nodes[$index], $geometry[$position]);
			}
		}

		return $nodes;
	}//end layoutModuleNodes()

	/**
	 * The position and size of each of a referentiecomponent's module nodes, top to bottom.
	 *
	 * @param array $parentNode The referentiecomponent node.
	 * @param int $count The number of modules it holds.
	 *
	 * @return array<int, array{x: int, y: int, width: int, height: int}> One geometry per module.
	 */
	private function moduleGeometry(array $parentNode, int $count): array {
		$left = (int) ($parentNode['x'] ?? 0) + self::MODULE_PADDING;
		$top = (int) ($parentNode['y'] ?? 0) + self::MODULE_HEADER;
		$width = max(1, (int) ($parentNode['width'] ?? 100) - (2 * self::MODULE_PADDING));
		$height = $this->moduleHeight(parentHeight: (int) ($parentNode['height'] ?? 60), count: $count);

		$geometry = [];
		for ($position = 0; $position < $count; $position++) {
			$geometry[] = ['x' => $left, 'y' => $top + ($position * ($height + self::MODULE_GAP)), 'width' => $width, 'height' => $height];
		}

		return $geometry;
	}//end moduleGeometry()

	/**
	 * The height each of a referentiecomponent's modules gets: an equal share below its label, at most the maximum.
	 *
	 * @param int $parentHeight The referentiecomponent's height.
	 * @param int $count The number of modules it holds.
	 *
	 * @return int The height of one module node, at least 1.
	 */
	private function moduleHeight(int $parentHeight, int $count): int {
		$available = $parentHeight - self::MODULE_HEADER - self::MODULE_PADDING - (($count - 1) * self::MODULE_GAP);

		return max(1, min(self::MODULE_MAX_HEIGHT, intdiv(max($available, 0), max($count, 1))));
	}//end moduleHeight()

	/**
	 * Create a lookup of existing nodes by modelNodeId for quick parent matching.
	 *
	 * @param array $nodes The view nodes.
	 *
	 * @return array The nodes indexed by modelNodeId.
	 */
	private function nodesByModelId(array $nodes): array {
		$nodesByModelId = [];
		foreach ($nodes as $node) {
			$modelNodeId = $node['modelNodeId'] ?? null;
			if ($modelNodeId !== null) {
				$nodesByModelId[$modelNodeId] = $node;
			}
		}

		return $nodesByModelId;
	}//end nodesByModelId()

	/**
	 * Log how many module nodes were added to a view, when any were.
	 *
	 * @param array $view The expanded view.
	 * @param array $originalNodes The view nodes before the expansion.
	 *
	 * @return void
	 */
	private function logAddedModuleNodes(array $view, array $originalNodes): void {
		$addedNodesCount = count($view['viewNodes']) - count($originalNodes);
		if ($addedNodesCount > 0) {
			$this->logger->debug(
				'Added module nodes to view',
				[
					'view_id' => $view['id'] ?? 'unknown',
					'original_nodes' => count($originalNodes),
					'expanded_nodes' => count($view['viewNodes']),
					'added_nodes' => $addedNodesCount,
				]
			);
		}
	}//end logAddedModuleNodes()

	/**
	 * Expand a single module to nodes based on its referentiecomponent relationships.
	 *
	 * @param array $module Module data.
	 * @param array $existingNodes Current view nodes.
	 * @param array $nodesByModelId Lookup of nodes by modelNodeId.
	 *
	 * @return array Updated nodes array with module expansions.
	 */
	private function expandModuleToNodes(array $module, array $existingNodes, array $nodesByModelId): array {
		$expandedNodes = $existingNodes;

		// Look for referentiecomponent relationships in the module.
		$referenceComponents = $this->extractReferenceComponenten(module: $module);

		foreach ($referenceComponents as $referenceComponentId) {
			// Find if there's an existing node for this referentiecomponent.
			$parentNode = $nodesByModelId[$referenceComponentId] ?? null;

			if ($parentNode !== null) {
				// Create a new node for this module as child of the referentiecomponent.
				$moduleNode = $this->createModuleNode(
					parts: ['module' => $module, 'parentNode' => $parentNode, 'referenceComponentId' => $referenceComponentId]
				);
				$expandedNodes[] = $moduleNode;

				$this->logger->debug(
					'Created module node',
					[
						'module_id' => $module['id'] ?? $module['identifier'] ?? 'unknown',
						'module_name' => $module['name'] ?? 'unnamed',
						'parent_node_id' => $parentNode['viewNodeId'] ?? 'unknown',
						'referentie_component_id' => $referenceComponentId,
					]
				);
			}
		}//end foreach

		return $expandedNodes;
	}//end expandModuleToNodes()

	/**
	 * Extract referentiecomponent IDs from module data.
	 *
	 * @param array $module Module data.
	 *
	 * @return array Array of referentiecomponent identifiers.
	 */
	private function extractReferenceComponenten(array $module): array {
		$referenceComponents = [];

		// Look for referentiecomponent relationships in various possible locations.
		foreach (self::REFERENCE_COMPONENT_FIELDS as $field) {
			if (isset($module[$field]) === true) {
				$fieldIds = $this->referenceComponentIds(value: $module[$field]);
				$referenceComponents = array_merge($referenceComponents, $fieldIds);
			}
		}

		return array_unique($referenceComponents);
	}//end extractReferentieComponenten()

	/**
	 * Read the referentiecomponent ids of one module field.
	 *
	 * @param mixed $value A single component id or a list of components.
	 *
	 * @return array The component ids, in list order.
	 */
	private function referenceComponentIds(mixed $value): array {
		if (is_string(value: $value) === true) {
			// Handle single component ID.
			return [$value];
		}

		if (is_array(value: $value) === false) {
			return [];
		}

		// Handle array of components.
		$ids = array_map(
			fn ($component): mixed => $this->referenceComponentId(component: $component),
			$value
		);

		return array_values(array_filter($ids, static fn ($id): bool => $id !== null));
	}//end referenceComponentIds()

	/**
	 * Read the id of one component: the string itself, or its id or identifier.
	 *
	 * @param mixed $component A component id or component data.
	 *
	 * @return mixed The component id, or null when it has none.
	 */
	private function referenceComponentId(mixed $component): mixed {
		if (is_string(value: $component) === true) {
			return $component;
		}

		if (is_array(value: $component) === false) {
			return null;
		}

		return $component['id'] ?? $component['identifier'] ?? null;
	}//end referenceComponentId()

	/**
	 * Create a module node as child of a referentiecomponent node.
	 *
	 * @param array $parts Keyed by module, parentNode, referenceComponentId: Module data; Parent referentiecomponent node;
	 *                     Referentiecomponent identifier.
	 *
	 * @return array New module node.
	 */
	private function createModuleNode(array $parts): array {
		$moduleId = $parts['module']['id'] ?? $parts['module']['identifier'] ?? uniqid('module_');

		return [
			'modelNodeId' => $moduleId,
			'viewNodeId' => 'module-' . $moduleId . '-' . uniqid(),
			// The geometry is set by layoutModuleNodes() once every module of the parent is known.
			...self::UNPLACED_BOX,
			'parent' => $parts['parentNode']['viewNodeId'] ?? null,
			...self::moduleText(module: $parts['module']),
			...$this->moduleLook(),
			...self::moduleReference(module: $parts['module'], moduleId: $moduleId),
			'_isModuleExpansion' => true,
			'_parentReferentieComponent' => $parts['referenceComponentId'],
			'_moduleData' => $parts['module'],
		];
	}//end createModuleNode()

	/**
	 * The name and type a module node shows.
	 *
	 * @param array $module The module data.
	 *
	 * @return array{name: string, type: string}
	 */
	private static function moduleText(array $module): array {
		return [
			'name' => $module['name'] ?? 'Unnamed Module',
			'type' => 'module',
		];
	}//end moduleText()

	/**
	 * The description and element reference a module node carries after its look.
	 *
	 * @param array  $module   The module data.
	 * @param mixed  $moduleId The module's id.
	 *
	 * @return array{description: string|null, elementRef: mixed}
	 */
	private static function moduleReference(array $module, mixed $moduleId): array {
		return [
			'description' => $module['description'] ?? $module['omschrijving'] ?? null,
			'elementRef' => $moduleId,
		];
	}//end moduleReference()

	/**
	 * Colours and font of a module node: light green with a darker green border.
	 *
	 * @return array The color, borderColor and font.
	 */
	private function moduleLook(): array {
		return [
			'color' => 'rgb(200, 255, 200)',
			'borderColor' => 'rgb(0, 150, 0)',
			'font' => [
				'name' => 'Segoe UI, Arial',
				'size' => 11,
				'style' => 'normal',
				'color' => 'rgb(0, 0, 0)',
			],
		];
	}//end moduleLook()
}//end class
