<?php

/**
 * Stackiq Portfolio Overlap Groups
 *
 * The overlap list of the portfolio rationalization report: one group per reference
 * component that more than one application fulfils, with those applications.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Groups report rows by the reference components they overlap on, so the report
 * answers its overlap list ready to bind to a table instead of the browser deriving it.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
 */
final class PortfolioOverlapGroups {
	/**
	 * The overlap groups of the rows, sorted by component name, each with its
	 * applications sorted by name and listed once.
	 *
	 * @param array<int, array<string, mixed>> $rows Report rows carrying `moduleName` and `overlapsWith`.
	 *
	 * @return array<int, array{componentId: string, component: string, applications: array<int, string>}> The groups.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function groupsOf(array $rows): array {
		$groups = [];
		foreach ($rows as $row) {
			$groups = $this->addRow(groups: $groups, row: $row);
		}

		$list = array_map(callback: [$this, 'listed'], array: array_values($groups));
		usort($list, static fn (array $left, array $right): int => strcmp($left['component'], $right['component']));
		return $list;
	}//end groupsOf()

	/**
	 * The groups with every overlap of one row added, the row's application named in each.
	 *
	 * @param array<string, array<string, mixed>> $groups The groups so far, keyed by component id.
	 * @param array<string, mixed>                $row    A report row carrying `moduleName` and `overlapsWith`.
	 *
	 * @return array<string, array<string, mixed>> The groups.
	 */
	private function addRow(array $groups, array $row): array {
		foreach (($row['overlapsWith'] ?? []) as $overlap) {
			if (is_array($overlap) === false) {
				continue;
			}

			$componentId = (string) ($overlap['componentId'] ?? '');
			$component   = (string) ($overlap['component'] ?? '');
			$group       = $groups[$componentId] ?? ['componentId' => $componentId, 'component' => $component, 'applications' => []];
			$names       = array_merge([$row['moduleName'] ?? ''], (array) ($overlap['modules'] ?? []));
			$groups[$componentId] = $this->withNames(group: $group, names: $names);
		}

		return $groups;
	}//end addRow()

	/**
	 * The group with the non-empty names added to its applications, each once.
	 *
	 * @param array<string, mixed> $group The group.
	 * @param array<int, mixed>    $names The application names.
	 *
	 * @return array<string, mixed> The group.
	 */
	private function withNames(array $group, array $names): array {
		foreach ($names as $name) {
			if ((string) $name !== '') {
				$group['applications'][(string) $name] = true;
			}
		}

		return $group;
	}//end withNames()

	/**
	 * One group as the answer lists it: its applications sorted by name.
	 *
	 * @param array<string, mixed> $group The group, applications as keys.
	 *
	 * @return array{componentId: string, component: string, applications: array<int, string>} The listed group.
	 */
	private function listed(array $group): array {
		$applications = array_map('strval', array_keys($group['applications']));
		sort($applications, SORT_STRING);
		return ['componentId' => $group['componentId'], 'component' => $group['component'], 'applications' => $applications];
	}//end listed()
}//end class
