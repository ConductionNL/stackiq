<?php

/**
 * The usages an organisation reads because it participates in them.
 *
 * Pure functions over usage records: which of them are shared with an
 * organisation, the `_shared` marker the list shows, merging them into the
 * organisation's own page, and which connections those usages hold.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-participant-reads-the-usages-shared-with-it-and-their-connections-req-dlg-010
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Selects, marks and merges the usages shared with an organisation.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-participant-reads-the-usages-shared-with-it-and-their-connections-req-dlg-010
 * @SuppressWarnings(PHPMD.StaticAccess) RelationRefs is a pure reader of relation values.
 */
final class SharedUsageScope {
	/**
	 * The usages of a result that list the organisation as a participant and
	 * that it does not own, each with its `_shared` marker.
	 *
	 * The search that produced the records already filters on participants;
	 * this checks every record again, so a filter the store ignored cannot
	 * hand an outsider another organisation's usage.
	 *
	 * @param array<int, mixed> $usages       The usage records.
	 * @param string            $organisation The organisation's uuid.
	 *
	 * @return list<array<string, mixed>> The shared usages, marked.
	 *
	 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-participant-reads-the-usages-shared-with-it-and-their-connections-req-dlg-010
	 */
	public static function sharedWith(array $usages, string $organisation): array {
		if ($organisation === '') {
			return [];
		}

		$shared = [];
		foreach ($usages as $usage) {
			if (is_array($usage) === false || self::listsAsParticipant(usage: $usage, organisation: $organisation) === false) {
				continue;
			}

			$usage['_shared'] = self::marker(usage: $usage);
			$shared[]         = $usage;
		}

		return $shared;
	}//end sharedWith()

	/**
	 * Whether a usage lists the organisation as a participant and the organisation does not own it.
	 *
	 * @param array<string, mixed> $usage        The usage record.
	 * @param string               $organisation The organisation's uuid.
	 *
	 * @return bool True when the usage is shared with the organisation.
	 */
	private static function listsAsParticipant(array $usage, string $organisation): bool {
		if (RelationRefs::ref(value: ($usage['consumer'] ?? null)) === $organisation) {
			return false;
		}

		return in_array($organisation, RelationRefs::refs(values: ($usage['participants'] ?? [])), true);
	}//end listsAsParticipant()

	/**
	 * The `_shared` marker of a usage: the owning organisation, which runs it
	 * for the cooperation, and how many organisations share it (the owner and
	 * every participant, each counted once).
	 *
	 * @param array<string, mixed> $usage The usage record.
	 *
	 * @return array{cooperation: string|null, participantCount: int}
	 *
	 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-participant-reads-the-usages-shared-with-it-and-their-connections-req-dlg-010
	 */
	public static function marker(array $usage): array {
		$owner   = RelationRefs::ref(value: ($usage['consumer'] ?? null));
		$sharers = RelationRefs::refs(values: ($usage['participants'] ?? []));
		if ($owner !== null) {
			$sharers[] = $owner;
		}

		return [
			'cooperation' => $owner,
			'participantCount' => count(array_unique($sharers)),
		];
	}//end marker()

	/**
	 * The organisation's own result page with the shared usages added.
	 *
	 * A shared usage already on the page (by id) is not added twice; the
	 * total grows by the number added.
	 *
	 * @param array<string, mixed>       $own    The paginated result of the organisation's own usages.
	 * @param list<array<string, mixed>> $shared The shared usages, marked.
	 *
	 * @return array<string, mixed> The merged result.
	 *
	 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-a-participant-reads-the-usages-shared-with-it-and-their-connections-req-dlg-010
	 */
	public static function merge(array $own, array $shared): array {
		$results = self::resultsOf(own: $own);
		[$results, $added] = self::appendUnseen(results: $results, shared: $shared);

		$own['results'] = $results;
		$own['total']   = (int) ($own['total'] ?? 0) + $added;

		return $own;
	}//end merge()

	/**
	 * The usages of a paginated result, re-indexed; empty when there is no list.
	 *
	 * @param array<string, mixed> $own The paginated result.
	 *
	 * @return array<int, mixed>
	 */
	private static function resultsOf(array $own): array {
		if (is_array($own['results'] ?? null) === false) {
			return [];
		}

		return array_values($own['results']);
	}//end resultsOf()

	/**
	 * The ids of the usages, as the keys of a set.
	 *
	 * @param array<int, mixed> $usages The usages; entries that are not records are skipped.
	 *
	 * @return array<string, true>
	 */
	private static function idsOf(array $usages): array {
		$seen = [];
		foreach ($usages as $usage) {
			if (is_array($usage) === false) {
				continue;
			}

			$id = self::idOf(usage: $usage);
			if ($id !== null) {
				$seen[$id] = true;
			}
		}

		return $seen;
	}//end idsOf()

	/**
	 * The results with every shared usage whose id is not yet in them added, and how many were added.
	 *
	 * @param array<int, mixed>          $results The usages already on the page.
	 * @param list<array<string, mixed>> $shared  The shared usages.
	 *
	 * @return array{0: array<int, mixed>, 1: int} The merged results and the number added.
	 */
	private static function appendUnseen(array $results, array $shared): array {
		$seen   = self::idsOf(usages: $results);
		$before = count($results);
		foreach ($shared as $usage) {
			$id = self::idOf(usage: $usage);
			if ($id !== null && isset($seen[$id]) === true) {
				continue;
			}

			if ($id !== null) {
				$seen[$id] = true;
			}

			$results[] = $usage;
		}

		return [$results, count($results) - $before];
	}//end appendUnseen()

	/**
	 * The connections held by usages the organisation owns or takes part in,
	 * with the organisations each is shared with.
	 *
	 * Only usages that have participants share their connections. For each
	 * connection: `sharedWith` lists every organisation of those usages except
	 * the asking one (owners and participants), and `usages` the usage ids.
	 * A usage the organisation neither owns nor takes part in is ignored.
	 *
	 * @param array<int, mixed> $usages       The usage records.
	 * @param string            $organisation The organisation's uuid.
	 *
	 * @return array<string, array{sharedWith: list<string>, usages: list<string>}> Keyed by connection uuid.
	 *
	 * @spec openspec/changes/archive/2026-11-24-shared-usage-visible-to-participants/specs/deelnames-gebruik/spec.md#requirement-the-connections-list-says-with-whom-a-connection-is-shared-req-dlg-011
	 */
	public static function connections(array $usages, string $organisation): array {
		if ($organisation === '') {
			return [];
		}

		$connections = [];
		foreach ($usages as $usage) {
			$involved = self::involvedWith(usage: $usage, organisation: $organisation);
			if ($involved === null) {
				continue;
			}

			$others  = array_values(array_diff($involved, [$organisation]));
			$usageId = self::idOf(usage: $usage);
			foreach (RelationRefs::refs(values: ($usage['connections'] ?? [])) as $connection) {
				$entry = ($connections[$connection] ?? ['sharedWith' => [], 'usages' => []]);
				$connections[$connection] = self::withUsage(entry: $entry, others: $others, usageId: $usageId);
			}
		}//end foreach

		return $connections;
	}//end connections()

	/**
	 * The organisations a usage involves when the organisation is one of them, else null.
	 *
	 * @param mixed  $usage        The usage record.
	 * @param string $organisation The organisation's uuid.
	 *
	 * @return list<string>|null The involved organisation uuids, or null for an ignored usage.
	 */
	private static function involvedWith(mixed $usage, string $organisation): ?array {
		if (is_array($usage) === false) {
			return null;
		}

		$involved = self::involved(usage: $usage);
		if (in_array($organisation, $involved, true) === false) {
			return null;
		}

		return $involved;
	}//end involvedWith()

	/**
	 * A connection's entry with one more usage: the organisations it is shared with and the usage id.
	 *
	 * @param array{sharedWith: list<string>, usages: list<string>} $entry   The entry so far.
	 * @param list<string>                                         $others  The other organisations of the usage.
	 * @param string|null                                          $usageId The usage id, when it has one.
	 *
	 * @return array{sharedWith: list<string>, usages: list<string>} The entry.
	 */
	private static function withUsage(array $entry, array $others, ?string $usageId): array {
		$entry['sharedWith'] = array_values(array_unique(array_merge($entry['sharedWith'], $others)));
		if ($usageId !== null && in_array($usageId, $entry['usages'], true) === false) {
			$entry['usages'][] = $usageId;
		}

		return $entry;
	}//end withUsage()

	/**
	 * The organisations a shared usage involves: its owner first, then its
	 * participants; none when it lists no participant.
	 *
	 * @param array<string, mixed> $usage The usage record.
	 *
	 * @return list<string> The organisation uuids.
	 */
	private static function involved(array $usage): array {
		$participants = RelationRefs::refs(values: ($usage['participants'] ?? []));
		if ($participants === []) {
			return [];
		}

		$owner = RelationRefs::ref(value: ($usage['consumer'] ?? null));
		if ($owner !== null) {
			array_unshift($participants, $owner);
		}

		return array_values(array_unique($participants));

	}//end involved()

	/**
	 * The id of a usage record.
	 *
	 * @param array<string, mixed> $usage The usage record.
	 *
	 * @return string|null
	 */
	private static function idOf(array $usage): ?string {
		$id = ($usage['id'] ?? $usage['uuid'] ?? $usage['@self']['id'] ?? null);
		if (is_string($id) === false || $id === '') {
			return null;
		}

		return $id;
	}//end idOf()
}//end class
