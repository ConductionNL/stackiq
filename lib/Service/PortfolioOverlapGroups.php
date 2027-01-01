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
			foreach (($row['overlapsWith'] ?? []) as $overlap) {
				$groups = $this->add(groups: $groups, overlap: $overlap, moduleName: (string) ($row['moduleName'] ?? ''));
			}
		}

		$list = [];
		foreach ($groups as $group) {
			$applications = array_keys($group['applications']);
			usort($applications, static fn (string $left, string $right): int => strcmp($left, $right));
			$list[] = ['componentId' => $group['componentId'], 'component' => $group['component'], 'applications' => $applications];
		}

		usort($list, static fn (array $left, array $right): int => strcmp($left['component'], $right['component']));
		return $list;
	}//end groupsOf()

	/**
	 * The groups with one overlap of a row added.
	 *
	 * @param array<string, array<string, mixed>> $groups     The groups so far, keyed by component id.
	 * @param mixed                               $overlap    One `overlapsWith` entry.
	 * @param string                              $moduleName The row's application name.
	 *
	 * @return array<string, array<string, mixed>> The groups.
	 */
	private function add(array $groups, mixed $overlap, string $moduleName): array {
		if (is_array($overlap) === false) {
			return $groups;
		}

		$componentId = (string) ($overlap['componentId'] ?? '');
		$component   = (string) ($overlap['component'] ?? '');
		$group       = $groups[$componentId] ?? ['componentId' => $componentId, 'component' => $component, 'applications' => []];
		foreach (array_merge([$moduleName], (array) ($overlap['modules'] ?? [])) as $name) {
			if ((string) $name !== '') {
				$group['applications'][(string) $name] = true;
			}
		}

		$groups[$componentId] = $group;
		return $groups;
	}//end add()
}//end class
