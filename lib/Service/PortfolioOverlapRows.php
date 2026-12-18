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
		$componentIds = [];
		$counting = [];
		$applications = [];
		foreach ($rows as $index => $row) {
			$usage = ($usages[$index] ?? []);
			$componentIds[$index] = $this->componentIds(usage: $usage);
			$counting[$index] = in_array((string)($usage['status'] ?? ''), ReferenceComponentCoverageDerivation::NOT_COUNTING, true) === false;
			if ($counting[$index] === false) {
				continue;
			}

			foreach ($componentIds[$index] as $componentId) {
				$applications[$componentId][(string)$row['moduleId']] = (string)$row['moduleName'];
			}
		}

		foreach ($rows as $index => $row) {
			$rows[$index]['referenceComponents'] = array_map(
				static fn (string $id): string => ($componentNames[$id] ?? $id),
				$componentIds[$index]
			);
			$rows[$index]['overlapsWith'] = [];
			if ($counting[$index] === false) {
				continue;
			}

			foreach ($componentIds[$index] as $componentId) {
				$others = ($applications[$componentId] ?? []);
				unset($others[(string)$row['moduleId']]);
				if ($others === []) {
					continue;
				}

				$rows[$index]['overlapsWith'][] = [
					'componentId' => $componentId,
					'component' => ($componentNames[$componentId] ?? $componentId),
					'modules' => array_values($others),
				];
			}
		}//end foreach

		return $rows;
	}//end rows()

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
