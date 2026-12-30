<?php

/**
 * Portfolio Rationalization Report — overlap between applications.
 *
 * Extracted from `PortfolioReportDerivation` to keep that class's class
 * complexity under the project's PHPMD threshold. Pure: no I/O.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Adds `referenceComponents` and `overlapsWith` to portfolio report rows.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
 */
final class PortfolioOverlapRows {
	/**
	 * Constructor.
	 *
	 * @param PortfolioReportDerivation $relations Reads the component ids a usage names.
	 */
	public function __construct(
		private readonly PortfolioReportDerivation $relations,
	) {
	}//end __construct()

	/**
	 * The rows with the components they cover and the other applications that cover them too.
	 *
	 * See {@see PortfolioReportDerivation::withOverlap()} for the rules.
	 *
	 * @param array<int,array<string,mixed>> $rows           The report rows, each with `moduleId` and `moduleName`.
	 * @param array<int,array<string,mixed>> $usages         The usages the rows were built from, in the same order.
	 * @param array<string,string>           $componentNames Component names by id.
	 *
	 * @return array<int,array<string,mixed>> The rows with `referenceComponents` and `overlapsWith`.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function rows(array $rows, array $usages, array $componentNames): array {
		[$componentIds, $counting] = $this->rowFacts(rows: $rows, usages: $usages);
		$applications = $this->applicationsByComponent(rows: $rows, componentIds: array_intersect_key($componentIds, array_filter($counting)));
		foreach ($rows as $index => $row) {
			$overlaps = [];
			if ($counting[$index] === true) {
				$overlaps = $this->overlapsOf(
					application: ['componentIds' => $componentIds[$index], 'moduleId' => (string)$row['moduleId']],
					applications: $applications
				);
			}

			$rows[$index]['referenceComponents'] = $this->componentLabels(componentIds: $componentIds[$index], componentNames: $componentNames);
			$rows[$index]['overlapsWith'] = $this->overlapEntries(overlaps: $overlaps, componentNames: $componentNames);
		}

		return $rows;
	}//end rows()

	/**
	 * The component ids of each row and whether the row's usage counts towards overlap.
	 *
	 * @param array<int,array<string,mixed>> $rows   The report rows.
	 * @param array<int,array<string,mixed>> $usages The usages the rows were built from, in the same order.
	 *
	 * @return array{0: array<int,array<int,string>>, 1: array<int,bool>} The component ids and the counting flags, by row index.
	 */
	private function rowFacts(array $rows, array $usages): array {
		$componentIds = [];
		$counting = [];
		foreach (array_keys($rows) as $index) {
			$usage = ($usages[$index] ?? []);
			$componentIds[$index] = $this->componentIds(usage: $usage);
			$counting[$index] = in_array((string)($usage['status'] ?? ''), ReferenceComponentCoverageDerivation::NOT_COUNTING, true) === false;
		}

		return [$componentIds, $counting];
	}//end rowFacts()

	/**
	 * The names of components, falling back to the id.
	 *
	 * @param array<int,string>    $componentIds   The component ids.
	 * @param array<string,string> $componentNames Component names by id.
	 *
	 * @return array<int,string>
	 */
	private function componentLabels(array $componentIds, array $componentNames): array {
		return array_map(static fn (string $id): string => ($componentNames[$id] ?? $id), $componentIds);
	}//end componentLabels()

	/**
	 * The applications that cover each component, by component id then module id.
	 *
	 * @param array<int,array<string,mixed>> $rows         The report rows, each with `moduleId` and `moduleName`.
	 * @param array<int,array<int,string>>   $componentIds The component ids of the rows that count, by row index.
	 *
	 * @return array<string,array<string,string>> Module names by module id, by component id.
	 */
	private function applicationsByComponent(array $rows, array $componentIds): array {
		$applications = [];
		foreach ($componentIds as $index => $ids) {
			foreach ($ids as $componentId) {
				$applications[$componentId][(string)$rows[$index]['moduleId']] = (string)$rows[$index]['moduleName'];
			}
		}

		return $applications;
	}//end applicationsByComponent()

	/**
	 * The components one application covers that another application covers too.
	 *
	 * @param array{componentIds:array<int,string>,moduleId:string} $application  The application's component ids and its own module id.
	 * @param array<string,array<string,string>>                    $applications Module names by module id, by component id.
	 *
	 * @return array<int,array{componentId:string,modules:array<int,string>}> Per component, the other applications.
	 */
	private function overlapsOf(array $application, array $applications): array {
		$overlaps = [];
		foreach ($application['componentIds'] as $componentId) {
			$others = ($applications[$componentId] ?? []);
			unset($others[$application['moduleId']]);
			if ($others !== []) {
				$overlaps[] = ['componentId' => $componentId, 'modules' => array_values($others)];
			}
		}

		return $overlaps;
	}//end overlapsOf()

	/**
	 * The `overlapsWith` entries of a row: each overlap with its component's name.
	 *
	 * @param array<int,array{componentId:string,modules:array<int,string>}> $overlaps       The overlaps of the row.
	 * @param array<string,string>                                           $componentNames Component names by id.
	 *
	 * @return array<int,array{componentId:string,component:string,modules:array<int,string>}>
	 */
	private function overlapEntries(array $overlaps, array $componentNames): array {
		return array_map(
			static fn (array $overlap): array => [
				'componentId' => $overlap['componentId'],
				'component' => ($componentNames[$overlap['componentId']] ?? $overlap['componentId']),
				'modules' => $overlap['modules'],
			],
			$overlaps
		);
	}//end overlapEntries()

	/**
	 * The `overlapsWith` CSV cell: `component: module | module`, one component
	 * after another separated by `; `, empty without overlap.
	 *
	 * @param array<string,mixed> $row The report row.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function label(array $row): string {
		$parts = [];
		foreach (($row['overlapsWith'] ?? []) as $overlap) {
			$parts[] = $overlap['component'] . ': ' . implode(' | ', $overlap['modules']);
		}

		return implode('; ', $parts);
	}//end label()

	/**
	 * The distinct reference component ids a usage names.
	 *
	 * @param array<string,mixed> $usage The usage.
	 *
	 * @return array<int,string>
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	public function componentIds(array $usage): array {
		$values = ($usage['usedForReferenceComponents'] ?? []);
		if (is_array($values) === false) {
			return [];
		}

		$ids = array_map(fn (mixed $value): string => $this->relations->resolveRelationId(value: $value), $values);

		return array_values(array_unique(array_filter($ids, static fn (string $id): bool => $id !== '')));
	}//end componentIds()
}//end class
