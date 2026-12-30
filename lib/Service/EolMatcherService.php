<?php

/**
 * EOL Matcher Service.
 *
 * Pure matching/stamping logic for `eol-feed-integration`. Compares a
 * `moduleVersie.versie` string against the `cycle` values of a mapped
 * module's `eol_cycle` rows (already read from OpenRegister by the caller —
 * this service performs no I/O of its own, OCP or otherwise) and decides,
 * conservatively, whether to stamp `datumEindeOndersteuning` from the
 * matched cycle. A stamp is only produced on an unambiguous single-candidate
 * match at the most-specific matching level; ties and no-matches are left
 * untouched. Every stamp carries the complete `moduleVersie` object forward
 * (OpenRegister's `saveObject` is PUT-semantic — omitted properties would be
 * nulled), plus the two provenance fields.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-version-matching-is-conservative-and-unambiguous-only
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Conservative version-prefix matcher between `moduleVersie.versie` and
 * `eol_cycle.cycle` values, plus PUT-semantic stamp construction.
 *
 * Deliberately has zero OCP/OpenRegister dependencies: every method takes
 * and returns plain PHP arrays/scalars so it is unit-testable with fixture
 * cycle arrays alone (design.md "Nextcloud Integration" — "pure matching +
 * stamping logic, unit-testable with fixture cycle arrays and no OCP
 * dependencies").
 */
class EolMatcherService {
	/**
	 * Match a module version string against a set of candidate EOL cycles.
	 *
	 * Splits `$version` and each candidate `cycle` value on `.` and treats a
	 * cycle as matching when one of the two segment lists is a prefix of the
	 * other (either direction — a longer `versie` matching a shorter, more
	 * general `cycle`, or a shorter `versie` matching a longer, more
	 * specific `cycle`). The match "depth" is the number of matching leading
	 * segments (i.e. the length of the shorter of the two lists when every
	 * segment up to that length is equal). Only the candidate(s) at the
	 * greatest depth are considered; a stamp is produced only when exactly
	 * one candidate remains at that depth.
	 *
	 * @param string $version The `moduleVersie.versie` string to match.
	 * @param array $cycles The mapped module's `eol_cycle` rows (each an
	 *                      array with at least a `cycle` key).
	 *
	 * @return array|null The single unambiguous matching cycle row, or null
	 *                    when zero or more than one candidate share the
	 *                    greatest match depth.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-version-matching-is-conservative-and-unambiguous-only
	 */
	public function matchVersion(string $version, array $cycles): ?array {
		$version = trim($version);
		if ($version === '') {
			return null;
		}

		$candidates = $this->deepestCandidates(version: $version, cycles: $cycles);
		if (count($candidates) !== 1) {
			// Zero candidates, or an ambiguous tie at the most-specific
			// level — never guess (design.md Decision 2).
			return null;
		}

		return $candidates[0];
	}//end matchVersion()

	/**
	 * The cycles that match the version at the most specific level, in their order; none when no cycle matches beyond depth 0.
	 *
	 * @param string $version The trimmed, non-empty version.
	 * @param array<int, array<string, mixed>> $cycles The cycles.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function deepestCandidates(string $version, array $cycles): array {
		$scored = $this->scoredCycles(version: $version, cycles: $cycles);
		$bestDepth = max(array_merge([0], array_column($scored, 0)));
		if ($bestDepth === 0) {
			return [];
		}

		return array_values(array_column(array_filter($scored, static fn (array $entry): bool => $entry[0] === $bestDepth), 1));
	}//end deepestCandidates()

	/**
	 * The cycles that match the version at all, each paired with its depth as [depth, cycle].
	 *
	 * @param string $version The trimmed, non-empty version.
	 * @param array<int, array<string, mixed>> $cycles The cycles.
	 *
	 * @return array<int, array{0: int, 1: array<string, mixed>}>
	 */
	private function scoredCycles(string $version, array $cycles): array {
		$scored = [];
		foreach ($cycles as $cycle) {
			$depth = $this->cycleDepth(version: $version, cycle: $cycle);
			if ($depth !== null) {
				$scored[] = [$depth, $cycle];
			}
		}

		return $scored;
	}//end scoredCycles()

	/**
	 * How deep a cycle matches the version, or null when it names no cycle or does not match.
	 *
	 * @param string $version The version.
	 * @param array<string, mixed> $cycle The cycle.
	 *
	 * @return int|null
	 */
	private function cycleDepth(string $version, array $cycle): ?int {
		$cycleValue = trim((string)($cycle['cycle'] ?? ''));
		if ($cycleValue === '') {
			return null;
		}

		return $this->matchDepth(version: $version, cycle: $cycleValue);
	}//end cycleDepth()

	/**
	 * Compute the number of matching leading dot-separated segments between
	 * a module version string and a candidate cycle label.
	 *
	 * Returns null when the two diverge at any shared segment index (no
	 * match at all), otherwise the count of segments compared — which is
	 * the length of whichever of the two segment lists is shorter, since a
	 * match requires every one of the shorter list's segments to equal the
	 * corresponding segment of the longer list.
	 *
	 * @param string $version The module version string.
	 * @param string $cycle The candidate cycle label.
	 *
	 * @return int|null The match depth, or null when the two do not match.
	 *
	 * An empty input never matches: two empty strings would otherwise match at
	 * depth 1 (explode('.', '') yields ['']) and stamp an EOL date from no version.
	 */
	private function matchDepth(string $version, string $cycle): ?int {
		if ($version === '' || $cycle === '') {
			return null;
		}

		$versionSegments = explode('.', $version);
		$cycleSegments = explode('.', $cycle);
		if (self::sharedSegmentsEqual(versionSegments: $versionSegments, cycleSegments: $cycleSegments) === false) {
			return null;
		}

		return min(count($versionSegments), count($cycleSegments));
	}//end matchDepth()

	/**
	 * Whether every segment the two lists share by index is equal.
	 *
	 * @param array<int, string> $versionSegments The module version's dot-separated segments.
	 * @param array<int, string> $cycleSegments   The cycle label's dot-separated segments.
	 *
	 * @return bool
	 */
	private static function sharedSegmentsEqual(array $versionSegments, array $cycleSegments): bool {
		$depth = min(count($versionSegments), count($cycleSegments));
		for ($i = 0; $i < $depth; $i++) {
			if ($versionSegments[$i] !== $cycleSegments[$i]) {
				return false;
			}
		}

		return true;
	}//end sharedSegmentsEqual()

	/**
	 * Build the complete, PUT-semantic replacement object for a matched
	 * `moduleVersie`.
	 *
	 * Copies every existing field on `$moduleVersion` forward unchanged and
	 * only adds/overwrites `datumEindeOndersteuning`, `eolBron`, and
	 * `eolBijgewerktOp` — OpenRegister's `saveObject` nulls any property
	 * omitted from the payload, so the full object must always be the base.
	 *
	 * @param array $moduleVersion The complete current `moduleVersie` object.
	 * @param array $matchedCycle The matched `eol_cycle` row (must carry an
	 *                            `eol` date string).
	 * @param string $source The provenance source identifier (e.g.
	 *                       `endoflife.date`).
	 * @param string $fetchedAt The sync run's timestamp (ISO 8601).
	 *
	 * @return array The complete `moduleVersie` object with the stamp
	 *               applied, ready to pass to `ObjectService::saveObject()`.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
	 */
	public function buildStamp(array $moduleVersion, array $matchedCycle, string $source, string $fetchedAt): array {
		$stamped = $moduleVersion;
		$stamped['dateEndSupport'] = (string)($matchedCycle['eol'] ?? '');
		$stamped['eolSource'] = $source;
		$stamped['eolUpdatedOn'] = $fetchedAt;

		return $stamped;
	}//end buildStamp()

	/**
	 * Match every `moduleVersie` of one module against its mapped cycles and
	 * build the stamps for the unambiguous matches.
	 *
	 * A `moduleVersie` is skipped (left untouched) when: its `versie` is
	 * empty, no cycle matches unambiguously, or the matched cycle's `eol`
	 * value is empty (endoflife.date reports no scheduled EOL date yet for
	 * that cycle — nothing informative to stamp).
	 *
	 * @param array $moduleVersions The module's `moduleVersie` rows.
	 * @param array $cycles The mapped module's `eol_cycle` rows.
	 * @param string $source The provenance source identifier.
	 * @param string $fetchedAt The sync run's timestamp (ISO 8601).
	 *
	 * @return array{stamped: array, skipped: array} `stamped` holds the
	 *                                               complete replacement objects ready to save; `skipped`
	 *                                               holds the original, untouched `moduleVersie` rows.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-version-matching-is-conservative-and-unambiguous-only
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
	 */
	public function matchModuleVersions(array $moduleVersions, array $cycles, string $source, string $fetchedAt): array {
		$result = ['stamped' => [], 'skipped' => []];
		foreach ($moduleVersions as $moduleVersion) {
			$cycle = $this->datedCycleFor(moduleVersion: $moduleVersion, cycles: $cycles);
			if ($cycle === null) {
				$result['skipped'][] = $moduleVersion;
				continue;
			}

			$result['stamped'][] = $this->buildStamp(moduleVersion: $moduleVersion, matchedCycle: $cycle, source: $source, fetchedAt: $fetchedAt);
		}//end foreach

		return $result;
	}//end matchModuleVersions()

	/**
	 * The unambiguously matched cycle of a module version, or null when it has no version, no match or no EOL date.
	 *
	 * @param array $moduleVersion The `moduleVersie` row.
	 * @param array $cycles The mapped module's `eol_cycle` rows.
	 *
	 * @return array|null
	 */
	private function datedCycleFor(array $moduleVersion, array $cycles): ?array {
		$version = (string)($moduleVersion['version'] ?? '');
		if ($version === '') {
			return null;
		}

		$matchedCycle = $this->matchVersion(version: $version, cycles: $cycles);
		if ($matchedCycle === null || trim((string)($matchedCycle['eol'] ?? '')) === '') {
			return null;
		}

		return $matchedCycle;
	}//end datedCycleFor()
}//end class
