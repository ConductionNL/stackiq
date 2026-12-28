<?php

/**
 * The metadata that rides along with one enriched view.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-response-must-include-pagination-metadata-for-large-views
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Counts the nodes of an enriched view and describes the enrichment applied.
 *
 * `_meta` tells the page how big the view is and how long the server took;
 * `_enrichment` says what the enrichment added and for which organisation.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-response-must-include-pagination-metadata-for-large-views
 */
final class ViewResponseMeta {

	/**
	 * Hold the organisation enriched for and the time of the enrichment.
	 *
	 * @param array{uuid: string, name: string}|null $organisation The organisation enriched for, null without one.
	 * @param string                                 $timestamp    When the enrichment was computed, ISO 8601.
	 */
	public function __construct(
		private readonly ?array $organisation,
		private readonly string $timestamp,
	) {
	}//end __construct()

	/**
	 * The `_meta` and `_enrichment` blocks for one view.
	 *
	 * @param array $view             The enriched view.
	 * @param int   $processingTimeMs The server-side time spent on the view, in milliseconds.
	 *
	 * @return array{_meta: array<string, int>, _enrichment: array<string, mixed>}
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#requirement-enrichment-api-response-must-include-pagination-metadata-for-large-views
	 */
	public function describe(array $view, int $processingTimeMs): array {
		$nodes = self::nodes(view: $view);
		$overlay = count(array_filter($nodes, static fn ($node): bool => self::isOverlay(node: $node)));

		return [
			'_meta' => self::counts(total: count($nodes), overlay: $overlay) + ['processingTimeMs' => max(0, $processingTimeMs)],
			'_enrichment' => [
				'modules_count' => $overlay,
				'deelnames_count' => self::deelnamesCount(nodes: $nodes),
				'organization' => $this->organisation,
				'timestamp' => $this->timestamp,
			],
		];
	}//end describe()

	/**
	 * The node counts of a view.
	 *
	 * @param int $total   All nodes.
	 * @param int $overlay The nodes the enrichment added.
	 *
	 * @return array<string, int>
	 */
	private static function counts(int $total, int $overlay): array {
		return ['totalNodes' => $total, 'baseNodes' => $total - $overlay, 'overlayNodes' => $overlay];
	}//end counts()

	/**
	 * The view's node list; empty when the view has none.
	 *
	 * @param array $view The view.
	 *
	 * @return array<int|string, mixed>
	 */
	private static function nodes(array $view): array {
		$nodes = $view['viewNodes'] ?? [];

		return [true => $nodes, false => []][is_array($nodes)];
	}//end nodes()

	/**
	 * Whether a node was added by the module enrichment, not stored in the view.
	 *
	 * @param mixed $node One view node.
	 *
	 * @return bool
	 */
	private static function isOverlay(mixed $node): bool {
		return is_array($node) === true && ($node['_isModuleExpansion'] ?? false) === true;
	}//end isOverlay()

	/**
	 * How many shared (deelnames) gebruik entries the enrichment put on the nodes.
	 *
	 * @param array<int|string, mixed> $nodes The view nodes.
	 *
	 * @return int
	 */
	private static function deelnamesCount(array $nodes): int {
		$count = 0;
		foreach ($nodes as $node) {
			$shared = [true => $node, false => []][is_array($node)]['deelnamesGebruik'] ?? [];
			$count += count([true => $shared, false => []][is_array($shared)]);
		}

		return $count;
	}//end deelnamesCount()
}//end class
