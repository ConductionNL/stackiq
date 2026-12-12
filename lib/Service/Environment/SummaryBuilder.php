<?php

/**
 * Stackiq SummaryBuilder
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;

/**
 * The staff summary of every client environment, for launchpad's Conduction dashboard. Pure.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
 */
final class SummaryBuilder {

	/**
	 * The summary.
	 *
	 * @param array{environments: list<array<string, mixed>>, windows: list<array<string, mixed>>, days: list<array<string, mixed>>, checks: list<array<string, mixed>>, events: list<array<string, mixed>>} $rows The rows read.
	 * @param DateTimeImmutable $now The time of the read.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-b-the-summary-lists-installations-clients-and-upcoming-windows
	 */
	public static function build(array $rows, DateTimeImmutable $now): array {
		$active = array_values(array_filter($rows['environments'], static fn (array $environment): bool => ($environment['status'] ?? '') === 'active'));
		$byId   = array_column($active, null, 'id');

		return [
			'generatedAt' => $now->format(DATE_ATOM),
			'environments' => self::environmentCounts(active: $active),
			'uptime30d' => self::uptime(active: $active, days: $rows['days'], checks: $rows['checks'], now: $now),
			'releasePlan' => ReleasePlan::open(environments: $rows['environments'], windows: $rows['windows']),
			'installsPerDay' => self::installs(events: $rows['events'], environments: $byId, now: $now),
			'clients' => self::clients(active: $active, windows: $rows['windows'], now: $now),
			'upcomingWindows' => self::upcoming(windows: $rows['windows'], environments: $byId, now: $now),
		];
	}//end build()

	/**
	 * Active environments, in total and per kind.
	 *
	 * @param list<array<string, mixed>> $active The active environments.
	 *
	 * @return array{total: int, byKind: array<string, int>}
	 */
	private static function environmentCounts(array $active): array {
		$byKind = ['platform' => 0, 'instance' => 0, 'self-hosted' => 0];
		foreach ($active as $environment) {
			$kind = (string) ($environment['kind'] ?? '');
			if (isset($byKind[$kind]) === true) {
				$byKind[$kind]++;
			}
		}

		return ['total' => count($active), 'byKind' => $byKind];
	}//end environmentCounts()

	/**
	 * The mean availability over 30 days of the active hosted environments, with the counts.
	 *
	 * An environment without a day in the period, or whose workplace check is stale or missing, counts as stale.
	 *
	 * @param list<array<string, mixed>> $active The active environments.
	 * @param list<array<string, mixed>> $days   The day rows of the period.
	 * @param list<array<string, mixed>> $checks The workplace checks.
	 * @param DateTimeImmutable          $now    The time of the read.
	 *
	 * @return array{uptimePercent: float|null, environmentsCounted: int, environmentsStale: int}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function uptime(array $active, array $days, array $checks, DateTimeImmutable $now): array {
		$daysOf = [];
		foreach ($days as $day) {
			$daysOf[EnvironmentRowRules::idOf(value: ($day['environment'] ?? null))][] = $day;
		}

		$checkOf = [];
		foreach ($checks as $check) {
			$checkOf[EnvironmentRowRules::idOf(value: ($check['environment'] ?? null))] = $check;
		}

		$sum     = 0.0;
		$counted = 0;
		$stale   = 0;
		$from    = $now->modify('-29 days');
		foreach ($active as $environment) {
			if (($environment['kind'] ?? '') === 'self-hosted') {
				continue;
			}

			$id     = (string) $environment['id'];
			$period = Availability::period(days: ($daysOf[$id] ?? []), from: $from, to: $now);
			$check  = $checkOf[$id] ?? null;
			if ($check === null || Freshness::check(check: $check, now: $now)['freshness'] === 'stale' || $period['uptimePercent'] === null) {
				$stale++;
			}

			if ($period['uptimePercent'] !== null) {
				$sum += $period['uptimePercent'];
				$counted++;
			}
		}

		$mean = null;
		if ($counted > 0) {
			$mean = round($sum / $counted, 2);
		}

		return ['uptimePercent' => $mean, 'environmentsCounted' => $counted, 'environmentsStale' => $stale];
	}//end uptime()

	/**
	 * App installations per day over the last 7 days, and the app installed most.
	 *
	 * @param list<array<string, mixed>>          $events       The events of the period.
	 * @param array<string, array<string, mixed>> $environments The active environments by id.
	 * @param DateTimeImmutable                   $now          The time of the read.
	 *
	 * @return array{days: list<array{date: string, count: int}>, total: int, topApp: array{appId: string, count: int}|null}
	 */
	private static function installs(array $events, array $environments, DateTimeImmutable $now): array {
		$perDay = [];
		for ($i = 6; $i >= 0; $i--) {
			$perDay[$now->modify('-' . $i . ' days')->format('Y-m-d')] = 0;
		}

		$perApp = [];
		foreach ($events as $event) {
			$at = Freshness::parse(value: (string) ($event['occurredAt'] ?? ''));
			if (($event['type'] ?? '') !== 'app-installed' || $at === null || isset($environments[EnvironmentRowRules::idOf(value: ($event['environment'] ?? null))]) === false) {
				continue;
			}

			$date = $at->setTimezone($now->getTimezone())->format('Y-m-d');
			if (isset($perDay[$date]) === false) {
				continue;
			}

			$perDay[$date]++;
			$appId = (string) ($event['appId'] ?? '');
			$perApp[$appId] = (($perApp[$appId] ?? 0) + 1);
		}

		$top = null;
		if ($perApp !== []) {
			arsort($perApp);
			$appId = (string) array_key_first($perApp);
			$top   = ['appId' => $appId, 'count' => $perApp[$appId]];
		}

		$days = [];
		foreach ($perDay as $date => $count) {
			$days[] = ['date' => (string) $date, 'count' => $count];
		}

		return ['days' => $days, 'total' => array_sum($perDay), 'topApp' => $top];
	}//end installs()

	/**
	 * Per client: environments, apps, users and the next window.
	 *
	 * @param list<array<string, mixed>> $active  The active environments.
	 * @param list<array<string, mixed>> $windows The environment windows.
	 * @param DateTimeImmutable          $now     The time of the read.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function clients(array $active, array $windows, DateTimeImmutable $now): array {
		$clients = [];
		$envOf   = [];
		foreach ($active as $environment) {
			$client = (string) ($environment['client'] ?? '');
			if ($client === '') {
				continue;
			}

			$envOf[(string) $environment['id']] = $client;
			$entry = ($clients[$client] ?? ['client' => $client, 'clientName' => (string) ($environment['clientName'] ?? ''), 'environments' => 0, 'apps' => [], 'usersTotal' => 0, 'nextWindow' => null]);
			$entry['environments']++;
			$entry['apps']        = array_values(array_unique(array_merge($entry['apps'], array_keys(InventoryDiff::appsById(apps: ($environment['apps'] ?? []))))));
			$entry['usersTotal'] += (int) ($environment['usersTotal'] ?? 0);
			$clients[$client]     = $entry;
		}

		foreach (self::future(windows: $windows, now: $now) as $window) {
			$client = ($envOf[EnvironmentRowRules::idOf(value: ($window['environment'] ?? null))] ?? null);
			if ($client !== null && $clients[$client]['nextWindow'] === null) {
				$clients[$client]['nextWindow'] = ['id' => (string) ($window['id'] ?? ''), 'startsAt' => $window['startsAt'], 'release' => ($window['release'] ?? null), 'title' => ($window['title'] ?? null)];
			}
		}

		$list = [];
		foreach ($clients as $entry) {
			$entry['appCount'] = count($entry['apps']);
			$list[] = $entry;
		}

		usort($list, static fn (array $a, array $b): int => strcmp($a['clientName'], $b['clientName']));
		return $list;
	}//end clients()

	/**
	 * Environment windows starting in the next 7 days.
	 *
	 * @param list<array<string, mixed>>          $windows      The environment windows.
	 * @param array<string, array<string, mixed>> $environments The active environments by id.
	 * @param DateTimeImmutable                   $now          The time of the read.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function upcoming(array $windows, array $environments, DateTimeImmutable $now): array {
		$until    = $now->modify('+7 days');
		$upcoming = [];
		foreach (self::future(windows: $windows, now: $now) as $window) {
			$environment = ($environments[EnvironmentRowRules::idOf(value: ($window['environment'] ?? null))] ?? null);
			$startsAt    = Freshness::parse(value: (string) $window['startsAt']);
			if ($environment === null || $startsAt === null || $startsAt > $until) {
				continue;
			}

			$upcoming[] = [
				'id' => (string) ($window['id'] ?? ''),
				'title' => ($window['title'] ?? null),
				'startsAt' => $window['startsAt'],
				'endsAt' => ($window['endsAt'] ?? null),
				'release' => ($window['release'] ?? null),
				'host' => ($environment['host'] ?? null),
				'clientName' => ($environment['clientName'] ?? null),
			];
		}

		return $upcoming;
	}//end upcoming()

	/**
	 * Planned environment windows that have not started, soonest first.
	 *
	 * @param list<array<string, mixed>> $windows The environment windows.
	 * @param DateTimeImmutable          $now     The time of the read.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function future(array $windows, DateTimeImmutable $now): array {
		$future = [];
		foreach ($windows as $window) {
			$startsAt = Freshness::parse(value: (string) ($window['startsAt'] ?? ''));
			if (($window['status'] ?? '') === 'planned' && $startsAt !== null && $startsAt >= $now) {
				$future[] = $window;
			}
		}

		usort($future, static fn (array $a, array $b): int => (Freshness::parse(value: (string) $a['startsAt']) <=> Freshness::parse(value: (string) $b['startsAt'])));
		return $future;
	}//end future()
}//end class
