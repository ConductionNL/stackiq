<?php

/**
 * The GEMMA plate's cards: reference components in their model groups, narrowed by a state filter.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-002-a-gemma-plate-shall-show-the-components-with-their-applications-with-filters-for-gaps-and-overlaps
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Pure function: coverage rows in, a flat card list plus its group list out.
 *
 * The shape is the one the grouped-cards widget reads with `itemsPath` and
 * `itemGroupField`: a card names its group by id, and a component without a
 * group carries an empty group id so the page labels that box itself.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-002-a-gemma-plate-shall-show-the-components-with-their-applications-with-filters-for-gaps-and-overlaps
 */
final class ReferenceComponentPlate {

	/**
	 * The plate of the components that pass the filter.
	 *
	 * @param array<int, array<string, mixed>> $components The coverage rows.
	 * @param string                           $filter     all, gap, fillable or overlap; anything else reads as all.
	 *
	 * @return array{groups: array<int, array{id: string, name: string}>, items: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-002-a-gemma-plate-shall-show-the-components-with-their-applications-with-filters-for-gaps-and-overlaps
	 */
	public static function build(array $components, string $filter='all'): array {
		$entries = [];
		foreach ($components as $component) {
			$entries[] = [(string)($component['group'] ?? ''), $component];
		}

		return self::plate(entries: $entries, filter: $filter);
	}//end build()

	/**
	 * The plate drawn on one GEMMA view: the view's own groups and its leaf components.
	 *
	 * A leaf node shows the coverage row of the component it points at, or, when
	 * the coverage has none, a row read from the applications the view lists on
	 * the node. A node with children is a box, a label node is text; neither is a card.
	 *
	 * @param array<string, mixed>             $view       The view with `viewNodes`.
	 * @param array<int, array<string, mixed>> $components The coverage rows.
	 * @param string                           $filter     all, gap, fillable or overlap.
	 *
	 * @return array{groups: array<int, array{id: string, name: string}>, items: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-draws-the-gemma-view-the-user-picks-req-gpl-001
	 */
	public static function buildForView(array $view, array $components, string $filter='all'): array {
		$nodes = array_values(
			array_filter(
				(array)($view['viewNodes'] ?? []),
				static fn (mixed $node): bool => is_array($node) && ($node['type'] ?? '') !== 'label'
			)
		);

		$byNodeId = [];
		$parents  = [];
		foreach ($nodes as $node) {
			$byNodeId[(string)($node['viewNodeId'] ?? '')] = $node;
			if (empty($node['parent']) === false) {
				$parents[(string)$node['parent']] = true;
			}
		}

		$rows    = self::rowsByKey(components: $components);
		$seen    = [];
		$entries = [];
		foreach ($nodes as $node) {
			$ref = (string)($node['elementRef'] ?? '');
			if (empty($node['modelNodeId']) === false) {
				$ref = (string)$node['modelNodeId'];
			}
			if ($ref === '' || isset($parents[(string)($node['viewNodeId'] ?? '')]) === true || isset($seen[$ref]) === true) {
				continue;
			}

			$row = ($rows[$ref] ?? self::usageRow(node: $node, ref: $ref));
			if ($row === null) {
				continue;
			}

			$seen[$ref] = true;
			$entries[]  = [self::groupName(node: $node, byNodeId: $byNodeId), $row];
		}

		return self::plate(entries: $entries, filter: $filter);
	}//end buildForView()

	/**
	 * Entries of group name and row, narrowed by the filter, as groups and cards.
	 *
	 * @param array<int, array{0: string, 1: array<string, mixed>}> $entries The group name and row of each card.
	 * @param string                                                $filter  The state filter.
	 *
	 * @return array{groups: array<int, array{id: string, name: string}>, items: array<int, array<string, mixed>>}
	 */
	private static function plate(array $entries, string $filter): array {
		$groups = [];
		$items  = [];

		foreach ($entries as [$group, $component]) {
			if (self::passes(component: $component, filter: $filter) === false) {
				continue;
			}

			if ($group !== '' && isset($groups[$group]) === false) {
				$groups[$group] = ['id' => $group, 'name' => $group];
			}

			$items[] = self::card(component: $component, group: $group);
		}

		return ['groups' => array_values($groups), 'items' => $items];
	}//end plate()

	/**
	 * The coverage rows by identifier and id, the first row winning.
	 *
	 * @param array<int, array<string, mixed>> $components The coverage rows.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function rowsByKey(array $components): array {
		$rows = [];
		foreach ($components as $row) {
			foreach ([(string)($row['identifier'] ?? ''), (string)($row['id'] ?? '')] as $key) {
				if ($key !== '' && isset($rows[$key]) === false) {
					$rows[$key] = $row;
				}
			}
		}

		return $rows;
	}//end rowsByKey()

	/**
	 * A row for a node the coverage does not know, read from the applications the view lists on it.
	 *
	 * @param array<string, mixed> $node The view node.
	 * @param string               $ref  The element it points at.
	 *
	 * @return array<string, mixed>|null Null when the node lists no application.
	 */
	private static function usageRow(array $node, string $ref): ?array {
		$usage = $node['usage'] ?? null;
		if (is_array($usage) === false || $usage === []) {
			return null;
		}

		$applications = [];
		foreach ($usage as $item) {
			$item           = (array)$item;
			$applications[] = [
				'moduleName' => (string)($item['_linked_module']['name'] ?? $item['module']['name'] ?? $item['moduleName'] ?? $item['name'] ?? ''),
			];
		}

		$count = count($applications);
		$state = 'overlap';
		if ($count === 0) {
			$state = 'gap';
		} elseif ($count === 1) {
			$state = 'covered';
		}

		$name = (string)($node['name'] ?? '');
		if ($name === '') {
			$name = $ref;
		}

		return [
			'id' => $ref,
			'identifier' => $ref,
			'name' => $name,
			'documentation' => (string)($node['documentation'] ?? $node['description'] ?? ''),
			'state' => $state,
			'fillable' => false,
			'fillableBy' => [],
			'applications' => $applications,
		];
	}//end usageRow()

	/**
	 * The name of the nearest named box around a node, empty when none has a name.
	 *
	 * @param array<string, mixed>                $node     The view node.
	 * @param array<string, array<string, mixed>> $byNodeId The nodes by their id.
	 *
	 * @return string
	 */
	private static function groupName(array $node, array $byNodeId): string {
		$visited = [];
		$parent  = $byNodeId[(string)($node['parent'] ?? '')] ?? null;
		while ($parent !== null && isset($visited[(string)($parent['viewNodeId'] ?? '')]) === false) {
			$visited[(string)($parent['viewNodeId'] ?? '')] = true;
			if (empty($parent['name']) === false) {
				return (string)$parent['name'];
			}

			$parent = $byNodeId[(string)($parent['parent'] ?? '')] ?? null;
		}

		return '';
	}//end groupName()

	/**
	 * The plate with what comparable organisations use written on each card.
	 *
	 * A count below the release threshold arrives as null and reads as "<min".
	 *
	 * @param array<string, mixed>             $plate The plate from build().
	 * @param array<int, array<string, mixed>> $peers The peer rows: a reference component and its applications.
	 *
	 * @return array{groups: array<int, array{id: string, name: string}>, items: array<int, array<string, mixed>>}
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-shows-what-comparable-organisations-use-req-gpl-002
	 */
	public static function withPeers(array $plate, array $peers): array {
		$byComponent = [];
		foreach ($peers as $row) {
			$key = (string)($row['referenceComponent'] ?? '');
			if ($key !== '') {
				$byComponent[$key] = (array)($row['applications'] ?? []);
			}
		}

		foreach ($plate['items'] as $index => $item) {
			$applications = ($byComponent[(string)$item['id']] ?? $byComponent[(string)$item['identifier']] ?? []);

			$plate['items'][$index]['peersText'] = implode(', ', array_map(self::peerLabel(...), array_values($applications)));
		}

		return $plate;
	}//end withPeers()

	/**
	 * One peer application as "name (count)", or "name (<min)" when its count is held back.
	 *
	 * @param array<string, mixed> $application The peer application.
	 *
	 * @return string
	 */
	private static function peerLabel(array $application): string {
		$name = (string)($application['moduleName'] ?? '');
		if ($name === '') {
			$name = '?';
		}

		if (($application['count'] ?? null) === null) {
			return $name.' (<'.(int)($application['fewerThan'] ?? 3).')';
		}

		return $name.' ('.(int)$application['count'].')';
	}//end peerLabel()

	/**
	 * The filter choices a card shows under: its state, and fillable when it is a gap an application in use could fill.
	 *
	 * @param array<string, mixed> $component The coverage row.
	 *
	 * @return array<int, string>
	 */
	private static function shows(array $component): array {
		$shows = [(string)($component['state'] ?? '')];
		if (($component['fillable'] ?? false) === true) {
			$shows[] = 'fillable';
		}

		return $shows;
	}//end shows()

	/**
	 * Whether a component shows under the filter.
	 *
	 * @param array<string, mixed> $component The coverage row.
	 * @param string               $filter    The filter.
	 *
	 * @return bool
	 */
	private static function passes(array $component, string $filter): bool {
		return match ($filter) {
			'gap', 'overlap' => ($component['state'] ?? '') === $filter,
			'fillable' => (bool)($component['fillable'] ?? false),
			default => true,
		};
	}//end passes()

	/**
	 * One component as a card.
	 *
	 * @param array<string, mixed> $component The coverage row.
	 * @param string               $group     Its group id.
	 *
	 * @return array<string, mixed>
	 */
	private static function card(array $component, string $group): array {
		$names = array_values(
			array_filter(
				array_map(
					static fn (array $application): string => (string)($application['moduleName'] ?? ''),
					array_filter((array)($component['applications'] ?? []), 'is_array')
				),
				static fn (string $name): bool => $name !== ''
			)
		);

		return [
			'id' => (string)($component['id'] ?? $component['identifier'] ?? ''),
			'identifier' => (string)($component['identifier'] ?? ''),
			'name' => (string)($component['name'] ?? ''),
			'group' => $group,
			'state' => (string)($component['state'] ?? ''),
			'shows' => self::shows(component: $component),
			'fillable' => (bool)($component['fillable'] ?? false),
			'documentation' => (string)($component['documentation'] ?? ''),
			'applicationsText' => implode(', ', $names),
			'fillableByText' => implode(', ', array_map('strval', (array)($component['fillableBy'] ?? []))),
		];
	}//end card()
}//end class
