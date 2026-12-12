<?php

/**
 * Stackiq EnvironmentService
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
use DateTimeInterface;
use InvalidArgumentException;

/**
 * The staff actions on client environments: the summary, the release plan, the report token and a report.
 *
 * The caller checks that the user is staff (or the report token) before
 * calling any of these.
 *
 * @spec openspec/changes/environment-status-feed/design.md
 */
class EnvironmentService {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentRecords $records The environment records.
	 * @param ReportTokens       $tokens  The report tokens.
	 */
	public function __construct(
		private readonly EnvironmentRecords $records,
		private readonly ReportTokens $tokens,
	) {
	}//end __construct()

	/**
	 * The staff summary.
	 *
	 * @param DateTimeImmutable $now The time of the read.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-007-staff-read-a-summary-of-all-client-environments
	 */
	public function summary(DateTimeImmutable $now): array {
		$windows = array_values(array_filter(
			$this->records->search(slug: 'maintenanceWindow', filters: ['status' => ReleasePlan::COUNTED]),
			static fn (array $window): bool => EnvironmentRowRules::idOf(value: ($window['environment'] ?? null)) !== ''
		));
		$recent = array_values(array_filter(
			$this->records->search(slug: 'environmentEvent', filters: ['type' => 'app-installed']),
			static fn (array $event): bool => (Freshness::parse(value: (string) ($event['occurredAt'] ?? '')) ?? new DateTimeImmutable('@0')) >= $now->modify('-8 days')
		));

		return SummaryBuilder::build(
			rows: [
				'environments' => $this->records->search(slug: 'environment'),
				'windows' => $windows,
				'days' => $this->days(from: $now->modify('-30 days')),
				'checks' => $this->records->search(slug: 'environmentCheck', filters: ['service' => 'workplace']),
				'events' => $recent,
			],
			now: $now
		);
	}//end summary()

	/**
	 * The release plan of one release.
	 *
	 * @param string $release The release.
	 *
	 * @return array{release: string, planned: int, total: int}
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function releasePlan(string $release): array {
		return ReleasePlan::count(
			environments: $this->records->search(slug: 'environment'),
			windows: $this->records->search(slug: 'maintenanceWindow', filters: ['release' => $release]),
			release: $release
		);
	}//end releasePlan()

	/**
	 * Plan one release for several environments: one window each, on the active hosted ones.
	 *
	 * @param array<string, mixed> $plan `{release, environments[], startsAt, endsAt, title?, changes?, downtimeMinutes?, runbookUrl?}`.
	 *
	 * @return array{created: list<string>, skipped: list<string>}
	 *
	 * @throws InvalidArgumentException When the plan names no release, no environment or no valid times.
	 *
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-007-staff-see-how-many-environments-have-planned-a-release
	 */
	public function planRelease(array $plan): array {
		$window = self::windowOf(plan: $plan);
		$created = [];
		$skipped = [];
		foreach (array_unique(array_map('strval', (array) ($plan['environments'] ?? []))) as $environmentId) {
			$environment = $this->records->find(slug: 'environment', id: $environmentId);
			if ($environment === null || ReleasePlan::isHostedAndActive(environment: $environment) === false) {
				$skipped[] = $environmentId;
				continue;
			}

			$saved = $this->records->save(slug: 'maintenanceWindow', data: $window + ['environment' => $environmentId, 'title' => ($window['title'] ?? ('Release ' . $window['release'] . ' bij ' . ($environment['host'] ?? '')))]);
			if ($saved !== null) {
				$created[] = (string) $saved['id'];
			}
		}

		return ['created' => $created, 'skipped' => $skipped];
	}//end planRelease()

	/**
	 * Issue a report token for an environment; null when it does not exist.
	 *
	 * @param string $environmentId The environment.
	 *
	 * @return string|null The token, shown once.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function issueReportToken(string $environmentId): ?string {
		$environment = $this->records->find(slug: 'environment', id: $environmentId);
		if ($environment === null) {
			return null;
		}

		$token = $this->tokens->issue(environmentId: $environmentId);
		$environment['reportTokenIssuedAt'] = (new DateTimeImmutable())->format(DateTimeInterface::ATOM);
		$this->records->save(slug: 'environment', data: $environment, id: $environmentId);
		return $token;
	}//end issueReportToken()

	/**
	 * Store a report for an environment the token named.
	 *
	 * @param string               $environmentId The environment.
	 * @param array<string, mixed> $report        The whitelisted report (ReportPayload::parse()).
	 * @param DateTimeImmutable    $now           The time of the report.
	 *
	 * @return bool False when the environment is gone or retired.
	 *
	 * @throws \Throwable When OpenRegister refuses a write.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public function storeReport(string $environmentId, array $report, DateTimeImmutable $now): bool {
		$environment = $this->records->find(slug: 'environment', id: $environmentId);
		if ($environment === null || ($environment['status'] ?? '') === 'retired') {
			return false;
		}

		if ($report['inventory'] !== []) {
			$environment = array_merge($environment, $report['inventory'], ['lastReportedAt' => $now->format(DateTimeInterface::ATOM), 'reportSource' => 'self-report']);
			$this->records->save(slug: 'environment', data: $environment, id: $environmentId);
		}

		if ($report['backupRun'] !== null) {
			$this->records->save(slug: 'backupRun', data: $report['backupRun'] + ['environment' => $environmentId]);
		}

		return true;
	}//end storeReport()

	/**
	 * The day rows from a date on.
	 *
	 * @param DateTimeImmutable $from The first day.
	 *
	 * @return list<array<string, mixed>>
	 */
	private function days(DateTimeImmutable $from): array {
		$first = $from->format('Y-m-d');
		return array_values(array_filter(
			$this->records->search(slug: 'availabilityDay'),
			static fn (array $day): bool => (string) ($day['date'] ?? '') >= $first
		));
	}//end days()

	/**
	 * The window fields of a release plan.
	 *
	 * @param array<string, mixed> $plan The plan.
	 *
	 * @return array<string, mixed>
	 *
	 * @throws InvalidArgumentException When a required part is missing.
	 */
	private static function windowOf(array $plan): array {
		$release  = trim((string) ($plan['release'] ?? ''));
		$startsAt = Freshness::parse(value: (string) ($plan['startsAt'] ?? ''));
		$endsAt   = Freshness::parse(value: (string) ($plan['endsAt'] ?? ''));
		if ($release === '' || $startsAt === null || $endsAt === null || $endsAt <= $startsAt || (array) ($plan['environments'] ?? []) === []) {
			throw new InvalidArgumentException('A release plan needs a release, environments and a start before its end.');
		}

		$window = [
			'release' => $release,
			'startsAt' => $startsAt->format(DateTimeInterface::ATOM),
			'endsAt' => $endsAt->format(DateTimeInterface::ATOM),
			'status' => 'planned',
			'agreement' => 'not-asked',
			'impact' => 'unavailable',
		];
		foreach (['title' => 'string', 'runbookUrl' => 'string', 'downtimeMinutes' => 'integer', 'changes' => 'array'] as $field => $type) {
			if (isset($plan[$field]) === true && gettype($plan[$field]) === $type) {
				$window[$field] = $plan[$field];
			}
		}

		return $window;
	}//end windowOf()
}//end class
