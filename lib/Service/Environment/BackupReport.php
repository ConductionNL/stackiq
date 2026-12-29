<?php

/**
 * Stackiq: the back-up result an instance reports.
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
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use RuntimeException;
use Throwable;

/**
 * Stores the back-up result an instance posts to the report endpoint as a backupRun row
 * and the environment's back-up check (design D-Q11: a Nextcloud AIO box keeps its
 * back-up result where integriq cannot read it). The validation is pure.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
class BackupReport {

	/**
	 * The back-up kinds a report may name; a restore test is recorded by staff.
	 */
	public const KINDS = ['daily', 'database', 'offsite-copy'];

	/**
	 * The results a report may name.
	 */
	public const RESULTS = ['succeeded', 'failed'];

	/**
	 * The interval a reported back-up check expects: one a day, so a script that stops
	 * reporting turns the check stale after two days (REQ-EHB-002).
	 */
	public const INTERVAL_MINUTES = 1440;

	private const MAX_BYTES = 9007199254740991;

	private const DATE_TIME = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})$/';

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 * @param IAppConfig         $appConfig Holds the last report times.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Store the back-up result an instance reports (design Q11): one backupRun row and the
	 * environment's back-up check, which the report replaces. Until a first report the
	 * environment has neither, and its back-up reads as unknown ("onbekend").
	 *
	 * @param string            $environment The environment uuid (from the token).
	 * @param mixed             $backup      The reported back-up: {kind, startedAt, finishedAt, result, sizeBytes}.
	 * @param DateTimeImmutable $now         The time of the report.
	 *
	 * @return array<string, mixed> The stored back-up run.
	 *
	 * @throws InvalidArgumentException When the back-up is malformed.
	 * @throws RuntimeException         When the environment is gone or no longer an instance.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public function accept(string $environment, mixed $backup, DateTimeImmutable $now): array {
		$run     = self::clean(backup: $backup, now: $now);
		$client  = self::clientOf(row: $this->instanceRow(environment: $environment));
		$run     = ['environment' => $environment] + $client + $run;
		$this->store(schema: 'backupRun', saved: ['object' => $run, 'uuid' => null]);
		$this->store(
			schema: 'environmentCheck',
			saved: [
				'object' => (['environment' => $environment] + $client + self::check(run: $run)),
				'uuid'   => self::checkId(environment: $environment),
			]
		);
		$this->appConfig->setValueInt(AppIdentity::APP_ID, EnvironmentReportService::LAST_KEY.$environment, $now->getTimestamp());

		return $run;
	}//end accept()

	/**
	 * The stored row of an instance environment.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return array<string, mixed> The row.
	 *
	 * @throws RuntimeException When the environment is gone or no longer an instance.
	 */
	private function instanceRow(string $environment): array {
		$row = $this->environment(environment: $environment);
		if ($row === null || ($row['kind'] ?? null) !== 'instance') {
			throw new RuntimeException('The environment does not take back-up reports');
		}

		return $row;
	}//end instanceRow()

	/**
	 * The client reference of an environment row, as a field to merge, or nothing.
	 *
	 * @param array<string, mixed> $row The environment row.
	 *
	 * @return array<string, string> {client} or empty.
	 */
	private static function clientOf(array $row): array {
		if (is_string($row['client'] ?? null) === true) {
			return ['client' => $row['client']];
		}

		return [];
	}//end clientOf()

	/**
	 * Save one object in the environment register as the system.
	 *
	 * @param string                                                  $schema The schema.
	 * @param array{object: array<string, mixed>, uuid: string|null} $saved  The object, and the uuid to update or null to create.
	 *
	 * @return void
	 */
	private function store(string $schema, array $saved): void {
		$this->container->get(ObjectServiceInterface::class)->saveObject(
			object: $saved['object'],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: EnvironmentReportService::REGISTER, schema: $schema),
				uuid: $saved['uuid']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end store()

	/**
	 * The environment as stored, read as the system, or null when it is gone.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return array<string, mixed>|null
	 */
	private function environment(string $environment): ?array {
		try {
			$entity = $this->findEnvironment(environment: $environment);
		} catch (Throwable) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array) ($entity->getObject() ?? []);
	}//end environment()

	/**
	 * A client environment, read without RBAC and multitenancy.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return mixed The environment entity, or null when there is none.
	 */
	private function findEnvironment(string $environment): mixed {
		return $this->container->get(ObjectServiceInterface::class)->find(
			id: $environment,
			options: new ObjectFindOptions(register: EnvironmentReportService::REGISTER, schema: 'clientEnvironment'),
			_rbac: false,
			_multitenancy: false
		);
	}//end findEnvironment()

	/**
	 * Validate a reported back-up and keep only its allowed fields.
	 *
	 * @param mixed             $backup The back-up: {kind (default daily), startedAt, finishedAt, result, sizeBytes}.
	 * @param DateTimeImmutable $now    The time of the report; a back-up cannot start or end after it.
	 *
	 * @return array<string, mixed> {kind, startedAt, finishedAt?, result, sizeBytes?} with times in ATOM.
	 *
	 * @throws InvalidArgumentException When a field is missing or malformed.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public static function clean(mixed $backup, DateTimeImmutable $now): array {
		$started = self::checkedStart(backup: $backup, now: $now);
		$clean   = ['kind' => ($backup['kind'] ?? 'daily'), 'startedAt' => $started->format(DATE_ATOM)];
		if (isset($backup['finishedAt']) === true) {
			$finished = self::moment(value: $backup['finishedAt'], after: $started, now: $now);
			if ($finished === null) {
				throw new InvalidArgumentException('backup.finishedAt must be a date-time between startedAt and now');
			}

			$clean['finishedAt'] = $finished->format(DATE_ATOM);
		}

		$clean['result'] = $backup['result'];

		return $clean + self::size(backup: $backup);
	}//end clean()

	/**
	 * Check the shape, kind, result and start of a reported back-up and return its start.
	 *
	 * @param mixed             $backup The reported back-up.
	 * @param DateTimeImmutable $now    The time of the report.
	 *
	 * @return DateTimeImmutable The start.
	 *
	 * @throws InvalidArgumentException When one of them is missing or malformed.
	 */
	private static function checkedStart(mixed $backup, DateTimeImmutable $now): DateTimeImmutable {
		self::assertKindAndResult(backup: $backup);

		$started = self::moment(value: ($backup['startedAt'] ?? null), after: null, now: $now);
		if ($started === null) {
			throw new InvalidArgumentException('backup.startedAt must be a past date-time such as 2026-12-12T02:10:00+01:00');
		}

		return $started;
	}//end checkedStart()

	/**
	 * Check that a reported back-up is an object with a known kind and result.
	 *
	 * @param mixed $backup The reported back-up.
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When it is not an object, or its kind or result is unknown.
	 */
	private static function assertKindAndResult(mixed $backup): void {
		if (is_array($backup) === false || array_is_list($backup) === true) {
			throw new InvalidArgumentException('backup must be an object {kind, startedAt, finishedAt, result, sizeBytes}');
		}

		if (in_array(($backup['kind'] ?? 'daily'), self::KINDS, true) === false) {
			throw new InvalidArgumentException('backup.kind must be one of '.implode(', ', self::KINDS));
		}

		if (in_array(($backup['result'] ?? null), self::RESULTS, true) === false) {
			throw new InvalidArgumentException('backup.result must be succeeded or failed');
		}
	}//end assertKindAndResult()

	/**
	 * The back-up check a stored run sets: ok or failed, checked at its end.
	 *
	 * @param array<string, mixed> $run The cleaned run.
	 *
	 * @return array<string, mixed> {service, state, checkedAt, expectedIntervalMinutes}
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public static function check(array $run): array {
		$state = 'failed';
		if ($run['result'] === 'succeeded') {
			$state = 'ok';
		}

		return [
			'service'                 => 'backup',
			'state'                   => $state,
			'checkedAt'               => ($run['finishedAt'] ?? $run['startedAt']),
			'expectedIntervalMinutes' => self::INTERVAL_MINUTES,
		];
	}//end check()

	/**
	 * The fixed uuid of an environment's reported back-up check, so each report replaces it.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return string A version-5 style uuid.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public static function checkId(string $environment): string {
		$hash = sha1('stackiq:environment-backup-check:'.strtolower($environment));

		return sprintf(
			'%s-%s-5%s-%x%s-%s',
			substr($hash, 0, 8),
			substr($hash, 8, 4),
			substr($hash, 13, 3),
			((hexdec(substr($hash, 16, 1)) & 0x3) | 0x8),
			substr($hash, 17, 3),
			substr($hash, 20, 12)
		);
	}//end checkId()

	/**
	 * The size field, when the report names a valid one.
	 *
	 * @param array<string, mixed> $backup The reported back-up.
	 *
	 * @return array<string, int> {sizeBytes} or empty.
	 *
	 * @throws InvalidArgumentException When the size is not a whole number of bytes.
	 */
	private static function size(array $backup): array {
		if (isset($backup['sizeBytes']) === false) {
			return [];
		}

		$size = $backup['sizeBytes'];
		if (is_int($size) === false || $size < 0 || $size > self::MAX_BYTES) {
			throw new InvalidArgumentException('backup.sizeBytes must be a whole number of bytes');
		}

		return ['sizeBytes' => $size];
	}//end size()

	/**
	 * A date-time with an offset between $after (when given) and now, or null.
	 *
	 * @param mixed                  $value The value.
	 * @param DateTimeImmutable|null $after The earliest allowed moment.
	 * @param DateTimeImmutable      $now   The latest allowed moment.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function moment(mixed $value, ?DateTimeImmutable $after, DateTimeImmutable $now): ?DateTimeImmutable {
		$moment = self::parsedMoment(value: $value);
		// A moment in the future or before the earliest allowed one is out of range.
		if ($moment === null || $moment > $now) {
			return null;
		}

		if (self::isBefore(moment: $moment, after: $after) === true) {
			return null;
		}

		return $moment;
	}//end moment()

	/**
	 * Whether a moment lies before the earliest allowed one; with no earliest it never does.
	 *
	 * @param DateTimeImmutable      $moment The moment.
	 * @param DateTimeImmutable|null $after  The earliest allowed moment, or null.
	 *
	 * @return bool True when the moment is too early.
	 */
	private static function isBefore(DateTimeImmutable $moment, ?DateTimeImmutable $after): bool {
		return $after !== null && $moment < $after;
	}//end isBefore()

	/**
	 * A date-time with an offset parsed from a value, or null when it is not one.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function parsedMoment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match(self::DATE_TIME, $value) !== 1) {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end parsedMoment()
}//end class
