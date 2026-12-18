<?php

/**
 * View Transformer for Stackiq
 *
 * Reshapes a stored view's XML sections into the fields the API serves,
 * moved out of ViewService. Stateless.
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

/**
 * Transforms views to include the critical API fields.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ViewTransformer {

	/**
	 * Transform multiple views to include critical API fields.
	 *
	 * @param array $views Array of view objects.
	 *
	 * @return array Array of transformed view objects.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function views(array $views): array {
		$transformedViews = [];

		foreach ($views as $view) {
			$transformedViews[] = $this->view(view: $view);
		}

		return $transformedViews;
	}//end views()

	/**
	 * Transform a single view to include critical API fields.
	 *
	 * @param array $view View object to transform.
	 *
	 * @return array Transformed view object with critical API fields.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function view(array $view): array {
		$transformedView = $view;

		// Add view documentation from XML if available.
		if (isset($view['xml']['documentation']) === true) {
			$transformedView['documentation'] = $view['xml']['documentation'];
		}

		return $this->transformXmlSections(view: $transformedView);
	}//end view()

	/**
	 * Transform the XML properties, viewNodes and viewRelationships that are lists.
	 *
	 * @param array $view View object to transform.
	 *
	 * @return array The view with the critical API fields of each XML section.
	 */
	private function transformXmlSections(array $view): array {
		// Transform properties from XML to required API format.
		$properties = $view['xml']['properties']['property'] ?? null;
		if (is_array(value: $properties) === true) {
			$view['properties'] = $this->transformViewProperties(properties: $properties);
		}

		// Transform viewNodes to include critical fields.
		$viewNodes = $view['xml']['viewNodes'] ?? null;
		if (is_array(value: $viewNodes) === true) {
			$view['viewNodes'] = $this->transformViewNodes(viewNodes: $viewNodes);
		}

		// Transform viewRelationships to include critical fields.
		$relationships = $view['xml']['viewRelationships'] ?? null;
		if (is_array(value: $relationships) === true) {
			$view['viewRelationships'] = $this->transformViewRelationships(viewRelationships: $relationships);
		}

		return $view;
	}//end transformXmlSections()

	/**
	 * Transform view properties to required API format.
	 *
	 * @param array $properties Array of property objects from XML.
	 *
	 * @return array Array of transformed properties.
	 */
	private function transformViewProperties(array $properties): array {
		$propsOut = [];

		foreach ($properties as $property) {
			$propertyRef = $property['_propertyDefinitionRef'] ?? $property['___propertyDefinitionRef'] ?? null;
			$transformedProperty = [
				'propertyDefinitionRef' => $propertyRef,
				'value' => $property['value']['_value'] ?? null,
			];

			if ($transformedProperty['propertyDefinitionRef'] !== null && $transformedProperty['value'] !== null) {
				$propsOut[] = $transformedProperty;
			}
		}

		return $propsOut;
	}//end transformViewProperties()

	/**
	 * Transform viewNodes to include critical API fields.
	 *
	 * @param array $viewNodes Array of viewNode objects from XML.
	 *
	 * @return array Array of transformed viewNodes.
	 */
	private function transformViewNodes(array $viewNodes): array {
		$transformedNodes = [];

		foreach ($viewNodes as $node) {
			// Keep all existing fields.
			$transformedNode = $node;
			// Add critical API fields.
			$transformedNode['identifier'] = $node['viewNodeId'] ?? null;
			$transformedNode['documentation'] = $node['description'] ?? null;

			// Add position with width and height.
			$transformedNode['position'] = [
				'x' => $node['x'] ?? null,
				'y' => $node['y'] ?? null,
				'w' => $node['width'] ?? null,
				'h' => $node['height'] ?? null,
			];

			// Add style information.
			if (isset($node['color']) === true || isset($node['borderColor']) === true || isset($node['font']) === true) {
				$transformedNode['style'] = [
					'fillColor' => $this->parseColor(colorString: $node['color'] ?? null),
					'lineColor' => $this->parseColor(colorString: $node['borderColor'] ?? null),
					'font' => $node['font'] ?? null,
				];
			}

			$transformedNodes[] = $transformedNode;
		}//end foreach

		return $transformedNodes;
	}//end transformViewNodes()

	/**
	 * Transform viewRelationships to include critical API fields.
	 *
	 * @param array $viewRelationships Array of viewRelationship objects from XML.
	 *
	 * @return array Array of transformed viewRelationships.
	 */
	private function transformViewRelationships(array $viewRelationships): array {
		$relsOut = [];

		foreach ($viewRelationships as $relationship) {
			// Keep all existing fields.
			$relOut = $relationship;
			// Add critical API fields.
			$relOut['identifier'] = $relationship['viewRelationshipId'] ?? null;

			// Add properties if available (check for relationship properties).
			// Default: create properties array with relationship name if available.
			$properties = [];
			if (isset($relationship['label']) === true) {
				$properties[] = [
					'propertyDefinitionRef' => 'propid-62',
					'value' => $relationship['label'],
				];
			}

			$relOut['properties'] = $properties;
			if (isset($relationship['properties']) === true) {
				$relOut['properties'] = $relationship['properties'];
			}

			// Ensure bendpoints are properly formatted.
			$relOut['bendpoints'] = $relationship['bendpoints'] ?? [];

			$relsOut[] = $relOut;
		}//end foreach

		return $relsOut;
	}//end transformViewRelationships()

	/**
	 * Parse color string to extract RGB values.
	 *
	 * @param string|null $colorString Color string in format "rgb(r, g, b)" or null.
	 *
	 * @return array|null Array with r, g, b, a values or null.
	 */
	private function parseColor(?string $colorString): ?array {
		if ($colorString === null) {
			return null;
		}

		// Handle rgb(r, g, b) format.
		$matches = [];
		if (preg_match(pattern: '/rgb\((\d+),\s*(\d+),\s*(\d+)\)/', subject: $colorString, matches: $matches) === 1) {
			return [
				'r' => (int)$matches[1],
				'g' => (int)$matches[2],
				'b' => (int)$matches[3],
				'a' => 100,
			];
		}

		return null;
	}//end parseColor()
}//end class
