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
		$groups = [];
		$items  = [];

		foreach ($components as $component) {
			if (self::passes(component: $component, filter: $filter) === false) {
				continue;
			}

			$group = (string)($component['group'] ?? '');
			if ($group !== '' && isset($groups[$group]) === false) {
				$groups[$group] = ['id' => $group, 'name' => $group];
			}

			$items[] = self::card(component: $component, group: $group);
		}

		return ['groups' => array_values($groups), 'items' => $items];
	}//end build()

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
			'name' => (string)($component['name'] ?? ''),
			'group' => $group,
			'state' => (string)($component['state'] ?? ''),
			'fillable' => (bool)($component['fillable'] ?? false),
			'documentation' => (string)($component['documentation'] ?? ''),
			'applicationsText' => implode(', ', $names),
			'fillableByText' => implode(', ', array_map('strval', (array)($component['fillableBy'] ?? []))),
		];
	}//end card()
}//end class
