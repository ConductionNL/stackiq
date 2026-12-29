<?php

/**
 * Stackiq environment freshness.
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

use DateTimeImmutable;
use DateTimeInterface;
use Throwable;

/**
 * Every source writes on its own interval and every write is stamped with its time
 * and source (design "Frequency and freshness"). A row older than its source's stale
 * limit reads as stale with its last time, so a source that stops never shows as
 * current. Pure: no I/O.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
 */
class EnvironmentFreshness {

	/**
	 * Stale limits in minutes per data source: inventory (platform, instance) 120 minutes,
	 * checks 10 minutes, back-up runs 26 hours, self-hosted reports 8 days.
	 */
	public const LIMITS = [
		'platform'    => 120,
		'instance'    => 120,
		'check'       => 10,
		'backup'      => 1560,
		'self-report' => 11520,
	];

	/**
	 * The source a write of an environment's inventory comes from, by its kind.
	 */
	private const SOURCE_BY_KIND = [
		'platform'    => 'platform',
		'instance'    => 'instance',
		'self-hosted' => 'self-report',
	];

	/**
	 * Stamp a write with its time and source.
	 *
	 * @param array<string, mixed> $row    The fields to write.
	 * @param string               $source The source (a key of LIMITS, or another name such as manual).
	 * @param DateTimeImmutable    $now    The time of the write.
	 *
	 * @return array<string, mixed> The fields with lastReportedAt and reportSource.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
	 */
	public function stamp(array $row, string $source, DateTimeImmutable $now): array {
		$row['lastReportedAt'] = $now->format(DateTimeInterface::ATOM);
		$row['reportSource']   = $source;

		return $row;
	}//end stamp()

	/**
	 * The source an environment's data is judged by: its reportSource when that has a
	 * limit, else the source its kind reports through.
	 *
	 * @param array<string, mixed> $environment The environment.
	 *
	 * @return string|null The source, or null when nothing reports it (manual).
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
	 */
	public function sourceOf(array $environment): ?string {
		$reported = ($environment['reportSource'] ?? null);
		if (is_string($reported) === true && isset(self::LIMITS[$reported]) === true) {
			return $reported;
		}

		return $this->sourceOfKind(kind: ($environment['kind'] ?? null));
	}//end sourceOf()

	/**
	 * The source an environment kind is read from, or null when the kind is unknown.
	 *
	 * @param mixed $kind The environment kind.
	 *
	 * @return string|null The source, or null.
	 */
	private function sourceOfKind(mixed $kind): ?string {
		if (is_string($kind) === true && isset(self::SOURCE_BY_KIND[$kind]) === true) {
			return self::SOURCE_BY_KIND[$kind];
		}

		return null;
	}//end sourceOfKind()

	/**
	 * Read the freshness of a row: {stale, lastReportedAt, source, staleAfterMinutes}.
	 * A row of a known source without a parsable time is stale; a row nothing
	 * reports (manual) is never stale.
	 *
	 * @param string|null       $lastReportedAt The time of the last write.
	 * @param string|null       $source         The source, a key of LIMITS, or null.
	 * @param DateTimeImmutable $now            The time of reading.
	 *
	 * @return array{stale: bool, lastReportedAt: string|null, source: string|null, staleAfterMinutes: int|null}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
	 */
	public function read(?string $lastReportedAt, ?string $source, DateTimeImmutable $now): array {
		$limit = self::LIMITS[$source ?? ''] ?? null;
		$read = ['stale' => false, 'lastReportedAt' => $lastReportedAt, 'source' => $source, 'staleAfterMinutes' => $limit];
		if ($limit === null) {
			return $read;
		}

		$time          = $this->time(value: $lastReportedAt);
		$read['stale'] = ($time === null || (($now->getTimestamp() - $time->getTimestamp()) > ($limit * 60)));

		return $read;
	}//end read()

	/**
	 * The freshness of an environment's inventory.
	 *
	 * @param array<string, mixed> $environment The environment.
	 * @param DateTimeImmutable    $now         The time of reading.
	 *
	 * @return array{stale: bool, lastReportedAt: string|null, source: string|null, staleAfterMinutes: int|null}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-003-every-source-has-an-interval-and-late-data-reads-as-stale
	 */
	public function ofEnvironment(array $environment, DateTimeImmutable $now): array {
		$last = ($environment['lastReportedAt'] ?? null);
		if (is_string($last) === false) {
			$last = null;
		}

		return $this->read(lastReportedAt: $last, source: $this->sourceOf(environment: $environment), now: $now);
	}//end ofEnvironment()

	/**
	 * A stored date-time, or null when it does not parse.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private function time(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end time()
}//end class
