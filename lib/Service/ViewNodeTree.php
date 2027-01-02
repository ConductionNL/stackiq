<?php

/**
 * The nodes of one GEMMA view as a tree: its leaf nodes and the named box around each.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-draws-the-gemma-view-the-user-picks-req-gpl-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Reads a view's `viewNodes` once: label nodes are text and left out, a node
 * that contains another node is a box, every other node that points at an
 * element is a leaf.
 *
 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-draws-the-gemma-view-the-user-picks-req-gpl-001
 */
final class ViewNodeTree {

	/**
	 * The view's nodes, label nodes left out, in view order.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private readonly array $nodes;

	/**
	 * The same nodes by their view node id.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private readonly array $byNodeId;

	/**
	 * Read the view's nodes.
	 *
	 * @param array<string, mixed> $view The view with `viewNodes`.
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-draws-the-gemma-view-the-user-picks-req-gpl-001
	 */
	public function __construct(array $view) {
		$this->nodes = array_values(
			array_filter(
				(array)($view['viewNodes'] ?? []),
				static fn (mixed $node): bool => is_array($node) && ($node['type'] ?? '') !== 'label'
			)
		);

		$byNodeId = [];
		foreach ($this->nodes as $node) {
			$byNodeId[(string)($node['viewNodeId'] ?? '')] = $node;
		}

		$this->byNodeId = $byNodeId;
	}//end __construct()

	/**
	 * The leaf nodes that point at an element, each with the element it points at, in view order.
	 *
	 * @return array<int, array{0: string, 1: array<string, mixed>}>
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-draws-the-gemma-view-the-user-picks-req-gpl-001
	 */
	public function leaves(): array {
		$parents = $this->parentIds();
		$leaves  = [];
		foreach ($this->nodes as $node) {
			$ref = self::nodeRef(node: $node);
			if ($ref !== '' && isset($parents[(string)($node['viewNodeId'] ?? '')]) === false) {
				$leaves[] = [$ref, $node];
			}
		}

		return $leaves;
	}//end leaves()

	/**
	 * The name of the nearest named box around a node, empty when none has a name.
	 *
	 * @param array<string, mixed> $node The view node.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-draws-the-gemma-view-the-user-picks-req-gpl-001
	 */
	public function groupName(array $node): string {
		$visited = [];
		$parent  = $this->byNodeId[(string)($node['parent'] ?? '')] ?? null;
		while ($parent !== null && isset($visited[(string)($parent['viewNodeId'] ?? '')]) === false) {
			$visited[(string)($parent['viewNodeId'] ?? '')] = true;
			if (empty($parent['name']) === false) {
				return (string)$parent['name'];
			}

			$parent = $this->byNodeId[(string)($parent['parent'] ?? '')] ?? null;
		}

		return '';
	}//end groupName()

	/**
	 * The ids of the nodes that contain another node.
	 *
	 * @return array<string, true>
	 */
	private function parentIds(): array {
		$parents = [];
		foreach ($this->nodes as $node) {
			if (empty($node['parent']) === false) {
				$parents[(string)$node['parent']] = true;
			}
		}

		return $parents;
	}//end parentIds()

	/**
	 * The element a node points at: its model node id, else its element reference.
	 *
	 * @param array<string, mixed> $node The view node.
	 *
	 * @return string Empty when it points at nothing.
	 */
	private static function nodeRef(array $node): string {
		if (empty($node['modelNodeId']) === false) {
			return (string)$node['modelNodeId'];
		}

		return (string)($node['elementRef'] ?? '');
	}//end nodeRef()
}//end class
