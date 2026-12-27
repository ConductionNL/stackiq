<?php

/**
 * Stackiq environment summary service.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateInterval;
use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\SearchSelection;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * The staff summary of all client environments (launchpad's LpToday): active
 * environments per kind, the 30-day availability over active hosted environments
 * with how many were counted and how many are stale, the open release plans,
 * app installations per day over the last 7 days, per client its environments,
 * apps, users and next window, and the windows starting in the next 7 days.
 *
 * The caller's membership of the environment staff groups is checked by the
 * controller before this reads anything; reads still run with the caller's rights.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
 *
 * @SuppressWarnings(PHPMD.StaticAccess)       SearchSelection and the pure helpers are stateless.
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) One read model composed from six collections.
 */
class EnvironmentSummaryService {

	public const REGISTER = 'stackiq';

	public const PERIOD_DAYS = 30;

	public const WEEK_DAYS = 7;

	/**
	 * Window states that are still ahead or running.
	 */
	public const OPEN_WINDOW = ['planned', 'in progress'];

	private const LIMIT = 1000;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Read and compose the summary.
	 *
	 * @param DateTimeImmutable $now The time of reading.
	 *
	 * @return array<string, mixed> The summary.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public function summary(DateTimeImmutable $now): array {
		$environments = $this->list(schema: 'clientEnvironment', filters: []);
		$days         = [];
		foreach ($environments as $environment) {
			if (self::isActiveHosted(environment: $environment) === true) {
				$id        = (string) ($environment['id'] ?? '');
				$days[$id] = $this->list(
					schema: 'availabilityDay',
					filters: ['environment' => $id, '_order' => ['date' => 'DESC'], '_limit' => (self::PERIOD_DAYS + 1)]
				);
			}
		}

		return self::withOutages(
			summary: self::compose(
				environments: $environments,
				days: $days,
				windows: $this->list(schema: 'maintenanceWindow', filters: []),
				events: $this->list(schema: 'environmentEvent', filters: ['type' => 'app-installed', '_order' => ['occurredAt' => 'DESC']]),
				now: $now
			),
			environments: $environments,
			checks: $this->list(schema: 'environmentCheck', filters: ['state' => 'failed'])
		);
	}//end summary()

	/**
	 * Compose the summary from the rows. Pure.
	 *
	 * @param list<array<string, mixed>>                $environments All environments (each with id).
	 * @param array<string, list<array<string, mixed>>> $days         Availability days per environment id.
	 * @param list<array<string, mixed>>                $windows      Maintenance windows.
	 * @param list<array<string, mixed>>                $events       Environment events (app-installed at least).
	 * @param DateTimeImmutable                         $now          The time of reading.
	 *
	 * @return array<string, mixed> {environments, uptime30d, releasePlan, installsPerDay, clients, upcomingWindows}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function compose(array $environments, array $days, array $windows, array $events, DateTimeImmutable $now): array {
		$active = array_values(
			array_filter(
				$environments,
				static fn (array $environment): bool => ($environment['status'] ?? 'active') === 'active'
			)
		);
		$byId   = [];
		foreach ($environments as $environment) {
			$byId[(string) ($environment['id'] ?? '')] = $environment;
		}

		return [
			'environments'    => self::countByKind(environments: $active),
			'uptime30d'       => self::uptime(environments: $active, days: $days, now: $now),
			'releasePlan'     => self::releasePlans(environments: $environments, windows: $windows),
			'installsPerDay'  => self::installs(events: $events, now: $now),
			'clients'         => self::clients(environments: $active, windows: $windows, now: $now),
			'upcomingWindows' => self::upcoming(windows: $windows, environments: $byId, now: $now),
		];
	}//end compose()

	/**
	 * The summary with its `outages` block.
	 *
	 * @param array<string, mixed>       $summary      What compose() answered.
	 * @param list<array<string, mixed>> $environments All environments.
	 * @param list<array<string, mixed>> $checks       Current checks (failed ones at least).
	 *
	 * @return array<string, mixed> The summary plus outages.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public static function withOutages(array $summary, array $environments, array $checks): array {
		$active = array_filter(
			$environments,
			static fn (array $environment): bool => ($environment['status'] ?? 'active') === 'active'
		);

		return $summary + ['outages' => self::outages(environments: array_values($active), checks: $checks)];
	}//end withOutages()

	/**
	 * The active environments with a failing check ("Omgevingen met storing",
	 * board conduction/LpToday) and those whose probe is paused. A paused
	 * probe is neither up nor down, so its environment never counts as
	 * failing, even while an older failed check still stands.
	 *
	 * @param list<array<string, mixed>> $environments The active environments.
	 * @param list<array<string, mixed>> $checks       Current checks.
	 *
	 * @return array{failing: int, paused: int}
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	private static function outages(array $environments, array $checks): array {
		$failingIds = self::failingIds(checks: $checks);
		$failing    = 0;
		$paused     = 0;
		foreach ($environments as $environment) {
			if (self::isPaused(environment: $environment) === true) {
				$paused++;
			} elseif (self::isFailing(environment: $environment, failingIds: $failingIds) === true) {
				$failing++;
			}
		}

		return ['failing' => $failing, 'paused' => $paused];
	}//end outages()

	/**
	 * The environments that have a failed check, keyed by environment id.
	 *
	 * @param list<array<string, mixed>> $checks Current checks.
	 *
	 * @return array<string, true> The ids.
	 */
	private static function failingIds(array $checks): array {
		$failingIds = [];
		foreach ($checks as $check) {
			if (($check['state'] ?? '') === 'failed') {
				$failingIds[(string) ($check['environment'] ?? '')] = true;
			}
		}

		return $failingIds;
	}//end failingIds()

	/**
	 * Whether an environment, by its id or uuid, has a failed check.
	 *
	 * @param array<string, mixed> $environment The environment.
	 * @param array<string, true>  $failingIds  The environments with a failed check.
	 *
	 * @return boolean
	 */
	private static function isFailing(array $environment, array $failingIds): bool {
		$id   = (string) ($environment['id'] ?? '');
		$uuid = (string) ($environment['uuid'] ?? $id);

		return isset($failingIds[$id]) === true || isset($failingIds[$uuid]) === true;
	}//end isFailing()

	/**
	 * Whether the probe of an environment is paused.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return boolean
	 */
	private static function isPaused(array $environment): bool {
		$probe = ($environment['probe'] ?? null);

		return is_array($probe) === true && ($probe['paused'] ?? false) === true;
	}//end isPaused()

	/**
	 * Whether an environment is active and hosted by Conduction (not self-hosted).
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public static function isActiveHosted(array $environment): bool {
		return ($environment['status'] ?? 'active') === 'active' && ($environment['kind'] ?? '') !== 'self-hosted';
	}//end isActiveHosted()

	/**
	 * Active environments, in total and per kind.
	 *
	 * @param list<array<string, mixed>> $environments The active environments.
	 *
	 * @return array{total: int, byKind: array<string, int>}
	 */
	private static function countByKind(array $environments): array {
		$byKind = [];
		foreach ($environments as $environment) {
			$kind          = (string) ($environment['kind'] ?? 'unknown');
			$byKind[$kind] = (($byKind[$kind] ?? 0) + 1);
		}

		ksort($byKind);

		return ['total' => count($environments), 'byKind' => $byKind];
	}//end countByKind()

	/**
	 * The time-weighted mean availability over the last 30 days (ending yesterday) of the
	 * active hosted environments, with how many had a recorded day and how many read stale.
	 *
	 * @param list<array<string, mixed>>                $environments The active environments.
	 * @param array<string, list<array<string, mixed>>> $days         Availability days per environment id.
	 * @param DateTimeImmutable                         $now          The time of reading.
	 *
	 * @return array<string, mixed> {from, to, uptimePercent, downMinutes, environments, counted, stale}
	 */
	private static function uptime(array $environments, array $days, DateTimeImmutable $now): array {
		$to      = $now->setTime(0, 0)->sub(new DateInterval('P1D'));
		$from    = $to->sub(new DateInterval('P'.(self::PERIOD_DAYS - 1).'D'));
		$context = ['days' => $days, 'from' => $from, 'to' => $to, 'now' => $now];
		$tally   = ['known' => 0, 'down' => 0, 'hosted' => 0, 'counted' => 0, 'stale' => 0];
		foreach ($environments as $environment) {
			if (self::isActiveHosted(environment: $environment) === true) {
				$tally = self::tallyEnvironment(tally: $tally, entry: ['environment' => $environment, 'context' => $context]);
			}
		}

		return self::uptimeReport(window: $context, tally: $tally);
	}//end uptime()

	/**
	 * The uptime block of the summary, from the tally of the window.
	 *
	 * @param array<string, mixed> $window The reading {from, to}.
	 * @param array<string, int>   $tally  The tally {known, down, hosted, counted, stale}.
	 *
	 * @return array<string, mixed> {from, to, uptimePercent, downMinutes, environments, counted, stale}
	 */
	private static function uptimeReport(array $window, array $tally): array {
		$percent = null;
		if ($tally['known'] > 0) {
			$percent = round(((float)($tally['known'] - $tally['down']) / (float)$tally['known']) * 100.0, 2);
		}

		return [
			'from'          => $window['from']->format('Y-m-d'),
			'to'            => $window['to']->format('Y-m-d'),
			'uptimePercent' => $percent,
			'downMinutes'   => $tally['down'],
			'environments'  => $tally['hosted'],
			'counted'       => $tally['counted'],
			'stale'         => $tally['stale'],
		];
	}//end uptimeReport()

	/**
	 * Add one active hosted environment to the uptime tally.
	 *
	 * @param array<string, int>                                                $tally The running tally {known, down, hosted, counted, stale}.
	 * @param array{environment: array<string, mixed>, context: array<string, mixed>} $entry The environment, and the reading {days, from, to, now}.
	 *
	 * @return array<string, int> The tally with this environment added.
	 */
	private static function tallyEnvironment(array $tally, array $entry): array {
		['environment' => $environment, 'context' => $context] = $entry;
		$tally['hosted']++;
		$tally['stale'] += (int) ((new EnvironmentFreshness())->ofEnvironment(environment: $environment, now: $context['now'])['stale'] === true);

		$days   = ($context['days'][(string) ($environment['id'] ?? '')] ?? []);
		$period = EnvironmentHealthService::period(days: $days, from: $context['from'], to: $context['to']);
		if ($period['knownDays'] === 0) {
			return $tally;
		}

		return [
			'counted' => ($tally['counted'] + 1),
			'known'   => ($tally['known'] + ($period['knownDays'] * EnvironmentHealthService::DAY_MINUTES)),
			'down'    => ($tally['down'] + $period['downMinutes']),
		] + $tally;
	}//end tallyEnvironment()

	/**
	 * Per open release (one with a planned or running environment window): planned against total.
	 *
	 * @param list<array<string, mixed>> $environments All environments.
	 * @param list<array<string, mixed>> $windows      The windows.
	 *
	 * @return list<array{release: string, planned: int, total: int}>
	 */
	private static function releasePlans(array $environments, array $windows): array {
		$releases = self::openReleases(windows: $windows);

		$plans = [];
		foreach ($releases as $release) {
			$release = (string) $release;
			$plans[] = ['release' => $release] + ReleasePlanService::count(environments: $environments, windows: $windows, release: $release);
		}

		return $plans;
	}//end releasePlans()

	/**
	 * The sorted names of the releases that have a planned or running window on an environment.
	 *
	 * @param list<array<string, mixed>> $windows The windows.
	 *
	 * @return list<string> The release names.
	 */
	private static function openReleases(array $windows): array {
		$releases = [];
		foreach ($windows as $window) {
			$release = ($window['release'] ?? null);
			if (is_string($release) === true && $release !== '' && self::isOpenOnEnvironment(window: $window) === true) {
				$releases[$release] = true;
			}
		}

		$releases = array_map('strval', array_keys($releases));
		sort($releases);

		return $releases;
	}//end openReleases()

	/**
	 * Whether a window is planned or running and names an environment.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return bool True when it is open on an environment.
	 */
	private static function isOpenOnEnvironment(array $window): bool {
		return is_string($window['environment'] ?? null) === true
			&& in_array(($window['status'] ?? 'planned'), self::OPEN_WINDOW, true) === true;
	}//end isOpenOnEnvironment()

	/**
	 * App installations per day over the last 7 days (today included), with the top app.
	 *
	 * @param list<array<string, mixed>> $events The events.
	 * @param DateTimeImmutable          $now    The time of reading.
	 *
	 * @return array{days: list<array{date: string, count: int}>, total: int, topApp: string|null}
	 */
	private static function installs(array $events, DateTimeImmutable $now): array {
		$tally = self::installTally(events: $events, now: $now);
		$days  = [];
		foreach ($tally['counts'] as $date => $count) {
			$days[] = ['date' => (string) $date, 'count' => $count];
		}

		return ['days' => $days, 'total' => $tally['total'], 'topApp' => self::mostFrequent(counts: $tally['apps'])];
	}//end installs()

	/**
	 * Count the app installations per day of the week and per app.
	 *
	 * @param list<array<string, mixed>> $events The events.
	 * @param DateTimeImmutable          $now    The time of reading.
	 *
	 * @return array{counts: array<string, int>, apps: array<string, int>, total: int}
	 */
	private static function installTally(array $events, DateTimeImmutable $now): array {
		$tally = ['counts' => self::emptyWeek(now: $now), 'apps' => [], 'total' => 0];
		foreach ($events as $event) {
			$hit = self::installInWeek(event: $event, week: ['now' => $now, 'counts' => $tally['counts']]);
			if ($hit === null) {
				continue;
			}

			$tally['counts'][$hit['date']]++;
			$tally['total']++;
			if ($hit['app'] !== null) {
				$tally['apps'][$hit['app']] = (($tally['apps'][$hit['app']] ?? 0) + 1);
			}
		}

		return $tally;
	}//end installTally()

	/**
	 * A zero count for each of the last 7 days, today included, keyed by date.
	 *
	 * @param DateTimeImmutable $now The time of reading.
	 *
	 * @return array<string, int> The counts.
	 */
	private static function emptyWeek(DateTimeImmutable $now): array {
		$counts = [];
		$today  = $now->setTime(0, 0);
		for ($i = (self::WEEK_DAYS - 1); $i >= 0; $i--) {
			$counts[$today->sub(new DateInterval('P'.$i.'D'))->format('Y-m-d')] = 0;
		}

		return $counts;
	}//end emptyWeek()

	/**
	 * The date and app of an app-installed event that falls in the week, or null.
	 *
	 * @param array<string, mixed>                                      $event The event.
	 * @param array{now: DateTimeImmutable, counts: array<string, int>} $week  The time of reading, and the week's dates.
	 *
	 * @return array{date: string, app: string|null}|null The hit.
	 */
	private static function installInWeek(array $event, array $week): ?array {
		$time = self::time(value: $event['occurredAt'] ?? null);
		if (($event['type'] ?? null) !== 'app-installed' || $time === null) {
			return null;
		}

		$date = $time->setTimezone($week['now']->getTimezone())->format('Y-m-d');
		if (isset($week['counts'][$date]) === false) {
			return null;
		}

		return ['date' => $date, 'app' => self::namedApp(event: $event)];
	}//end installInWeek()

	/**
	 * The app id of an event when it is a non-empty string, else null.
	 *
	 * @param array<string, mixed> $event The event.
	 *
	 * @return string|null The app id, or null.
	 */
	private static function namedApp(array $event): ?string {
		$appId = ($event['appId'] ?? null);

		if (is_string($appId) === true && $appId !== '') {
			return $appId;
		}

		return null;
	}//end namedApp()

	/**
	 * The key with the highest count, or null for none.
	 *
	 * @param array<string, int> $counts The counts.
	 *
	 * @return string|null The key.
	 */
	private static function mostFrequent(array $counts): ?string {
		if ($counts === []) {
			return null;
		}

		arsort($counts);

		return (string) array_key_first($counts);
	}//end mostFrequent()

	/**
	 * Per client of an active environment: its environments, apps, users and next window.
	 *
	 * @param list<array<string, mixed>> $environments The active environments.
	 * @param list<array<string, mixed>> $windows      The windows.
	 * @param DateTimeImmutable          $now          The time of reading.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function clients(array $environments, array $windows, DateTimeImmutable $now): array {
		$clients = [];
		$ofEnv   = [];
		foreach ($environments as $environment) {
			$client = ($environment['client'] ?? null);
			if (is_string($client) === false || $client === '') {
				continue;
			}

			$ofEnv[(string) ($environment['id'] ?? '')] = $client;
			$row              = ($clients[$client] ?? self::emptyClientRow(client: $client));
			$clients[$client] = self::withEnvironment(row: $row, environment: $environment);
		}

		$open = self::openWindows(windows: $windows, from: $now, until: null);

		return self::clientRows(clients: self::withNextWindows(clients: $clients, open: ['ofEnv' => $ofEnv, 'windows' => $open]));
	}//end clients()

	/**
	 * A client row with nothing folded in yet.
	 *
	 * @param string $client The client uuid.
	 *
	 * @return array<string, mixed> The row.
	 */
	private static function emptyClientRow(string $client): array {
		return [
			'client'       => $client,
			'clientName'   => null,
			'environments' => [],
			'apps'         => [],
			'usersTotal'   => 0,
			'nextWindow'   => null,
		];
	}//end emptyClientRow()

	/**
	 * The client rows with the earliest open window of one of their environments as nextWindow.
	 *
	 * @param array<string, array<string, mixed>>                                                         $clients The client rows.
	 * @param array{ofEnv: array<string, string>, windows: list<array<string, mixed>>} $open The client of each environment id, and the open windows.
	 *
	 * @return array<string, array<string, mixed>> The client rows.
	 */
	private static function withNextWindows(array $clients, array $open): array {
		foreach ($open['windows'] as $window) {
			$client = ($open['ofEnv'][$window['environment']] ?? null);
			if ($client !== null && $clients[$client]['nextWindow'] === null) {
				$clients[$client]['nextWindow'] = self::windowRow(window: $window, environment: null);
			}
		}

		return $clients;
	}//end withNextWindows()

	/**
	 * A client row with one more of its environments folded in: name, host, enabled apps and users.
	 *
	 * @param array<string, mixed> $row         The client row so far.
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return array<string, mixed>
	 */
	private static function withEnvironment(array $row, array $environment): array {
		$clientName = self::stringOrEmpty(value: $environment['clientName'] ?? null);
		if ($clientName !== '') {
			$row['clientName'] = $clientName;
		}

		$row['environments'][] = (string) ($environment['host'] ?? ($environment['name'] ?? ''));
		foreach (self::enabledAppIds(environment: $environment) as $appId) {
			$row['apps'][$appId] = true;
		}

		$row['usersTotal'] += self::userCount(environment: $environment);

		return $row;
	}//end withEnvironment()

	/**
	 * The value when it is a string, else an empty string.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string The string, or an empty string.
	 */
	private static function stringOrEmpty(mixed $value): string {
		if (is_string($value) === true) {
			return $value;
		}

		return '';
	}//end stringOrEmpty()

	/**
	 * The ids of the apps an environment has enabled.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return list<string> The app ids.
	 */
	private static function enabledAppIds(array $environment): array {
		$ids = [];
		foreach ((array) ($environment['apps'] ?? []) as $app) {
			if (is_array($app) === true && is_string($app['appId'] ?? null) === true && ($app['enabled'] ?? true) !== false) {
				$ids[] = $app['appId'];
			}
		}

		return $ids;
	}//end enabledAppIds()

	/**
	 * The number of users an environment reports, or 0 when it reports none.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return int The user count.
	 */
	private static function userCount(array $environment): int {
		$count = $environment['usersTotal'] ?? null;

		if (is_int($count) === true) {
			return $count;
		}

		return 0;
	}//end userCount()

	/**
	 * The client rows as listed: apps sorted, environments once each, rows by client name.
	 *
	 * @param array<string, array<string, mixed>> $clients The client rows by client id.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function clientRows(array $clients): array {
		$rows = [];
		foreach ($clients as $row) {
			$apps = array_keys($row['apps']);
			sort($apps);
			$row['apps']         = array_map('strval', $apps);
			$row['environments'] = array_values(array_unique($row['environments']));
			$rows[]              = $row;
		}

		usort(
			$rows,
			static fn (array $a, array $b): int => strcmp((string) ($a['clientName'] ?? $a['client']), (string) ($b['clientName'] ?? $b['client']))
		);

		return $rows;
	}//end clientRows()

	/**
	 * The environment windows starting in the next 7 days, soonest first.
	 *
	 * @param list<array<string, mixed>>          $windows      The windows.
	 * @param array<string, array<string, mixed>> $environments All environments by id.
	 * @param DateTimeImmutable                   $now          The time of reading.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function upcoming(array $windows, array $environments, DateTimeImmutable $now): array {
		$rows = [];
		foreach (self::openWindows(windows: $windows, from: $now, until: $now->add(new DateInterval('P'.self::WEEK_DAYS.'D'))) as $window) {
			$rows[] = self::windowRow(window: $window, environment: ($environments[$window['environment']] ?? null));
		}

		return $rows;
	}//end upcoming()

	/**
	 * Planned or running environment windows starting at or after $from (and before $until), soonest first.
	 *
	 * @param list<array<string, mixed>> $windows The windows.
	 * @param DateTimeImmutable          $from    The earliest start.
	 * @param DateTimeImmutable|null     $until   The latest start, exclusive, or null.
	 *
	 * @return list<array<string, mixed>> The windows, each with startsAtTime.
	 */
	private static function openWindows(array $windows, DateTimeImmutable $from, ?DateTimeImmutable $until): array {
		$open = [];
		foreach ($windows as $window) {
			$start = self::openStart(window: $window);
			if (self::startsWithin(start: $start, from: $from, until: $until) === false) {
				continue;
			}

			$open[] = $window + ['startsAtTime' => $start->getTimestamp()];
		}

		usort($open, static fn (array $a, array $b): int => ($a['startsAtTime'] <=> $b['startsAtTime']));

		return $open;
	}//end openWindows()

	/**
	 * The start of a window that is planned or running on a named environment, or null when it is not.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return DateTimeImmutable|null The start, or null.
	 */
	private static function openStart(array $window): ?DateTimeImmutable {
		if (self::isOpenOnNamedEnvironment(window: $window) === false) {
			return null;
		}

		return self::time(value: $window['startsAt'] ?? null);
	}//end openStart()

	/**
	 * Whether a window is planned or running and names its environment.
	 *
	 * @param array<string, mixed> $window The window.
	 *
	 * @return bool True when it is open on a named environment.
	 */
	private static function isOpenOnNamedEnvironment(array $window): bool {
		$named = (is_string($window['environment'] ?? null) === true && $window['environment'] !== '');

		return $named === true && in_array(($window['status'] ?? 'planned'), self::OPEN_WINDOW, true) === true;
	}//end isOpenOnNamedEnvironment()

	/**
	 * Whether a start lies at or after $from and before $until.
	 *
	 * @param DateTimeImmutable|null $start The start, or null when the window has none.
	 * @param DateTimeImmutable      $from  The earliest start.
	 * @param DateTimeImmutable|null $until The latest start, exclusive, or null for no upper bound.
	 *
	 * @return bool True when the start is within the range.
	 */
	private static function startsWithin(?DateTimeImmutable $start, DateTimeImmutable $from, ?DateTimeImmutable $until): bool {
		if ($start === null || $start < $from) {
			return false;
		}

		// Without $until there is no upper bound: a start is always before the day after it.
		return $start < ($until ?? $start->modify('+1 day'));
	}//end startsWithin()

	/**
	 * The fields of a window as the summary answers it.
	 *
	 * @param array<string, mixed>      $window      The window.
	 * @param array<string, mixed>|null $environment Its environment, when known.
	 *
	 * @return array<string, mixed>
	 */
	private static function windowRow(array $window, ?array $environment): array {
		return [
			'id'          => ($window['id'] ?? null),
			'title'       => ($window['title'] ?? null),
			'environment' => $window['environment'],
			'release'     => ($window['release'] ?? null),
			'startsAt'    => $window['startsAt'],
			'endsAt'      => ($window['endsAt'] ?? null),
			'status'      => ($window['status'] ?? 'planned'),
		] + self::hostFields(environment: $environment);
	}//end windowRow()

	/**
	 * The host and client of the environment a window is for, when it is known.
	 *
	 * @param array|null $environment The environment, or null.
	 *
	 * @return array<string, mixed> The host and client name, or nothing.
	 */
	private static function hostFields(?array $environment): array {
		if ($environment === null) {
			return [];
		}

		return ['host' => ($environment['host'] ?? null), 'clientName' => ($environment['clientName'] ?? null)];
	}//end hostFields()

	/**
	 * A stored date-time, or null when it does not parse.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function time(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end time()

	/**
	 * The rows of one schema, read with the caller's rights.
	 *
	 * @param string               $schema  The schema slug.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return list<array<string, mixed>> The rows, each with its id.
	 */
	private function list(string $schema, array $filters): array {
		$service = $this->container->get(ObjectServiceInterface::class);
		$found   = $service->searchObjectsBySlug(
			...(new SearchSelection())->bySlug(service: $service, register: self::REGISTER, schema: $schema),
			filters: $filters + ['_limit' => self::LIMIT],
			_rbac: true,
			_multitenancy: false
		);
		if (is_array($found) === false) {
			return [];
		}

		$rows = [];
		foreach (($found['results'] ?? $found) as $row) {
			if ($row instanceof ObjectEntityInterface) {
				$rows[] = $row->getObject() + ['id' => $row->getUuid()];
				continue;
			}

			if (is_array($row) === true) {
				$rows[] = $row;
			}
		}

		return $rows;
	}//end list()
}//end class
