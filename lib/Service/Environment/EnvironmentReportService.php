<?php

/**
 * Stackiq self-hosted environment reports.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Environment
 * @author   Conduction Development Team <dev@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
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
 * A self-hosted client reports its Nextcloud version and apps with a token of its own
 * environment (design "Self-hosted reporting"); an instance whose back-up integriq cannot
 * read (Nextcloud AIO) reports only its back-up result with such a token (design Q11). The token is `<environment uuid>.<secret>`;
 * only a hash of it is stored, in app config, and staff see it once when they issue it.
 * A report is accepted at most once per 60 minutes per environment, keeps only the
 * Nextcloud version and the apps (id, version, enabled), and is stamped with its time
 * and source `self-report`.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
class EnvironmentReportService {

	public const REGISTER = 'stackiq';

	public const SOURCE = 'self-report';

	public const TOKEN_KEY = 'environment_report_token_';

	public const LAST_KEY = 'environment_report_last_';

	public const MIN_INTERVAL_SECONDS = 3600;

	public const MAX_APPS = 500;

	private const UUID = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';

	private const VERSION = '/^\d{1,4}(\.\d{1,6}){0,3}([-+][0-9A-Za-z.\-]{1,40})?$/';

	private const APP_ID = '/^[a-z0-9_\-]{1,64}$/i';

	/**
	 * The kinds that take a report: a self-hosted environment reports its versions and apps,
	 * an instance only its back-up result (design Q11: an AIO box whose back-up integriq
	 * cannot read). A platform environment is read from the platform and takes none.
	 */
	public const REPORTING_KINDS = ['self-hosted', 'instance'];

	/**
	 * The back-up kinds a report may name; a restore test is recorded by staff.
	 */
	public const BACKUP_KINDS = ['daily', 'database', 'offsite-copy'];

	/**
	 * The interval a reported back-up check expects: one a day, so a script that stops
	 * reporting turns the check stale after two days (REQ-EHB-002).
	 */
	public const BACKUP_INTERVAL_MINUTES = 1440;

	private const MAX_BYTES = 9007199254740991;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container The DI container, for OpenRegister's ObjectService.
	 * @param IAppConfig         $appConfig Holds the token hashes and the last report times.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * Issue a new token for a self-hosted or instance environment, replacing any earlier one. Read with
	 * the caller's rights, so only who can read the environment issues its token.
	 *
	 * @param string  $environment The environment uuid.
	 * @param boolean $rbac        Read with the caller's rights (false only for occ, which runs as the administrator).
	 *
	 * @return string|null The token, shown once; null when the environment is not readable or takes no reports.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function issueToken(string $environment, bool $rbac=true): ?string {
		if (preg_match(self::UUID, $environment) !== 1) {
			return null;
		}

		$row = $this->find(environment: $environment, rbac: $rbac);
		if ($row === null || in_array(($row['kind'] ?? null), self::REPORTING_KINDS, true) === false) {
			return null;
		}

		$environment = strtolower($environment);
		$token       = $environment.'.'.bin2hex(random_bytes(24));
		$this->appConfig->setValueString(AppIdentity::APP_ID, self::TOKEN_KEY.$environment, self::hashOf(token: $token), sensitive: true);

		return $token;
	}//end issueToken()

	/**
	 * The environment a token belongs to, or null when it matches none.
	 *
	 * @param string $token The presented token.
	 *
	 * @return string|null The environment uuid.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function environmentOf(string $token): ?string {
		$parts = explode('.', trim($token), 2);
		if (count($parts) !== 2 || preg_match(self::UUID, $parts[0]) !== 1 || strlen($parts[1]) < 32 || strlen($parts[1]) > 128) {
			return null;
		}

		$environment = strtolower($parts[0]);
		$hash        = $this->appConfig->getValueString(AppIdentity::APP_ID, self::TOKEN_KEY.$environment, '');
		if ($hash === '' || hash_equals($hash, self::hashOf(token: $environment.'.'.$parts[1])) === false) {
			return null;
		}

		return $environment;
	}//end environmentOf()

	/**
	 * The stored form of a token: its SHA-256. The secret carries 192 random bits, so a
	 * fast hash is enough, and unlike bcrypt it covers the whole token (bcrypt reads only
	 * the first 72 bytes, which a token of 85 characters exceeds).
	 *
	 * @param string $token The token.
	 *
	 * @return string The hex digest.
	 */
	private static function hashOf(string $token): string {
		return hash('sha256', $token);
	}//end hashOf()

	/**
	 * Whether the environment reported less than the minimum interval ago.
	 *
	 * @param string            $environment The environment uuid.
	 * @param DateTimeImmutable $now         The time of the report.
	 *
	 * @return boolean
	 */
	public function tooSoon(string $environment, DateTimeImmutable $now): bool {
		$last = $this->appConfig->getValueInt(AppIdentity::APP_ID, self::LAST_KEY.$environment, 0);

		return $last > 0 && ($now->getTimestamp() - $last) < self::MIN_INTERVAL_SECONDS;
	}//end tooSoon()

	/**
	 * Store a report on its environment.
	 *
	 * @param string            $environment      The environment uuid (from the token).
	 * @param mixed             $nextcloudVersion The reported Nextcloud version.
	 * @param mixed             $apps             The reported apps.
	 * @param DateTimeImmutable $now              The time of the report.
	 *
	 * @return array<string, mixed> The stored fields.
	 *
	 * @throws InvalidArgumentException When the report is malformed.
	 * @throws RuntimeException         When the environment is gone or no longer self-hosted.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public function accept(string $environment, mixed $nextcloudVersion, mixed $apps, DateTimeImmutable $now): array {
		$report = self::clean(nextcloudVersion: $nextcloudVersion, apps: $apps);
		$row    = $this->find(environment: $environment, rbac: false);
		if ($row === null || ($row['kind'] ?? null) !== 'self-hosted') {
			throw new RuntimeException('The environment does not take reports');
		}

		$fields = EnvironmentFreshness::stamp(
			row: [
				'nextcloudVersion' => $report['nextcloudVersion'],
				'apps'             => self::mergeApps(stored: (array) ($row['apps'] ?? []), reported: $report['apps']),
			],
			source: self::SOURCE,
			now: $now
		);

		$this->container->get(ObjectServiceInterface::class)->saveObject(
			object: array_merge($row, $fields),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'environment'),
				uuid: $environment
			),
			_rbac: false,
			_multitenancy: false
		);
		$this->appConfig->setValueInt(AppIdentity::APP_ID, self::LAST_KEY.$environment, $now->getTimestamp());

		return $fields;
	}//end accept()

	/**
	 * The kind of an environment as stored, read as the system, or null when it is gone.
	 *
	 * @param string $environment The environment uuid (from the token).
	 *
	 * @return string|null
	 */
	public function kindOf(string $environment): ?string {
		$kind = ($this->find(environment: $environment, rbac: false)['kind'] ?? null);

		return is_string($kind) === true ? $kind : null;
	}//end kindOf()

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
	public function acceptBackup(string $environment, mixed $backup, DateTimeImmutable $now): array {
		$run = self::cleanBackup(backup: $backup, now: $now);
		$row = $this->find(environment: $environment, rbac: false);
		if ($row === null || ($row['kind'] ?? null) !== 'instance') {
			throw new RuntimeException('The environment does not take back-up reports');
		}

		$client  = (is_string($row['client'] ?? null) === true ? ['client' => $row['client']] : []);
		$run     = ['environment' => $environment] + $client + $run;
		$objects = $this->container->get(ObjectServiceInterface::class);
		$objects->saveObject(
			object: $run,
			options: new ObjectSaveOptions(target: new ObjectFindTarget(register: self::REGISTER, schema: 'backupRun')),
			_rbac: false,
			_multitenancy: false
		);

		$objects->saveObject(
			object: ['environment' => $environment] + $client + [
				'service'                 => 'backup',
				'state'                   => ($run['result'] === 'succeeded' ? 'ok' : 'failed'),
				'checkedAt'               => ($run['finishedAt'] ?? $run['startedAt']),
				'expectedIntervalMinutes' => self::BACKUP_INTERVAL_MINUTES,
			],
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'environmentCheck'),
				uuid: self::backupCheckId(environment: $environment)
			),
			_rbac: false,
			_multitenancy: false
		);
		$this->appConfig->setValueInt(AppIdentity::APP_ID, self::LAST_KEY.$environment, $now->getTimestamp());

		return $run;
	}//end acceptBackup()

	/**
	 * Validate a reported back-up and keep only its allowed fields. Pure.
	 *
	 * @param mixed             $backup The back-up: {kind (default daily), startedAt, finishedAt, result, sizeBytes}.
	 * @param DateTimeImmutable $now    The time of the report; a back-up cannot start after it.
	 *
	 * @return array<string, mixed> {kind, startedAt, finishedAt?, result, sizeBytes?} with times in ATOM.
	 *
	 * @throws InvalidArgumentException When a field is missing or malformed.
	 */
	public static function cleanBackup(mixed $backup, DateTimeImmutable $now): array {
		if (is_array($backup) === false || array_is_list($backup) === true) {
			throw new InvalidArgumentException('backup must be an object {kind, startedAt, finishedAt, result, sizeBytes}');
		}

		$kind = ($backup['kind'] ?? 'daily');
		if (in_array($kind, self::BACKUP_KINDS, true) === false) {
			throw new InvalidArgumentException('backup.kind must be one of '.implode(', ', self::BACKUP_KINDS));
		}

		if (in_array(($backup['result'] ?? null), ['succeeded', 'failed'], true) === false) {
			throw new InvalidArgumentException('backup.result must be succeeded or failed');
		}

		$started = self::moment(value: ($backup['startedAt'] ?? null));
		if ($started === null || $started > $now) {
			throw new InvalidArgumentException('backup.startedAt must be a past date-time such as 2026-12-12T02:10:00+01:00');
		}

		$clean = ['kind' => $kind, 'startedAt' => $started->format(DATE_ATOM)];
		if (isset($backup['finishedAt']) === true) {
			$finished = self::moment(value: $backup['finishedAt']);
			if ($finished === null || $finished < $started || $finished > $now) {
				throw new InvalidArgumentException('backup.finishedAt must be a date-time between startedAt and now');
			}

			$clean['finishedAt'] = $finished->format(DATE_ATOM);
		}

		$clean['result'] = $backup['result'];
		if (isset($backup['sizeBytes']) === true) {
			if (is_int($backup['sizeBytes']) === false || $backup['sizeBytes'] < 0 || $backup['sizeBytes'] > self::MAX_BYTES) {
				throw new InvalidArgumentException('backup.sizeBytes must be a whole number of bytes');
			}

			$clean['sizeBytes'] = $backup['sizeBytes'];
		}

		return $clean;
	}//end cleanBackup()

	/**
	 * A date-time with an offset, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return DateTimeImmutable|null
	 */
	private static function moment(mixed $value): ?DateTimeImmutable {
		if (is_string($value) === false || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}(:\d{2})?(\.\d+)?(Z|[+-]\d{2}:\d{2})$/', $value) !== 1) {
			return null;
		}

		try {
			return new DateTimeImmutable($value);
		} catch (Throwable) {
			return null;
		}
	}//end moment()

	/**
	 * The fixed uuid of an environment's reported back-up check, so each report replaces it.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return string A version-5 style uuid.
	 */
	public static function backupCheckId(string $environment): string {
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
	}//end backupCheckId()

	/**
	 * Validate a report and keep only its allowed fields. Pure.
	 *
	 * @param mixed $nextcloudVersion The version.
	 * @param mixed $apps             The apps: a list of {id, version, enabled}.
	 *
	 * @return array{nextcloudVersion: string, apps: list<array{appId: string, installedVersion: string, enabled: bool}>}
	 *
	 * @throws InvalidArgumentException When a field is missing or malformed.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public static function clean(mixed $nextcloudVersion, mixed $apps): array {
		if (is_string($nextcloudVersion) === false || preg_match(self::VERSION, $nextcloudVersion) !== 1) {
			throw new InvalidArgumentException('nextcloudVersion must be a version such as 31.0.4');
		}

		if (is_array($apps) === false || array_is_list($apps) === false || count($apps) > self::MAX_APPS) {
			throw new InvalidArgumentException('apps must be a list of at most '.self::MAX_APPS.' apps');
		}

		$clean = [];
		foreach ($apps as $app) {
			if (is_array($app) === false
				|| is_string($app['id'] ?? null) === false || preg_match(self::APP_ID, $app['id']) !== 1
				|| is_string($app['version'] ?? null) === false || preg_match(self::VERSION, $app['version']) !== 1
				|| (isset($app['enabled']) === true && is_bool($app['enabled']) === false)
			) {
				throw new InvalidArgumentException('each app needs an id, a version and optionally enabled (true or false)');
			}

			$clean[$app['id']] = ['appId' => $app['id'], 'installedVersion' => $app['version'], 'enabled' => ($app['enabled'] ?? true)];
		}

		return ['nextcloudVersion' => $nextcloudVersion, 'apps' => array_values($clean)];
	}//end clean()

	/**
	 * The reported apps, keeping what stackiq itself set on an app it already knew
	 * (its name, catalogue link and first-seen time). Pure.
	 *
	 * @param array<int|string, mixed>   $stored   The apps as stored.
	 * @param list<array<string, mixed>> $reported The cleaned reported apps.
	 *
	 * @return list<array<string, mixed>>
	 */
	public static function mergeApps(array $stored, array $reported): array {
		$known = [];
		foreach ($stored as $app) {
			if (is_array($app) === true && is_string($app['appId'] ?? null) === true) {
				$known[$app['appId']] = array_intersect_key($app, array_flip(['name', 'module', 'firstSeenAt', 'updatedAt']));
			}
		}

		$merged = [];
		foreach ($reported as $app) {
			$merged[] = $app + ($known[$app['appId']] ?? []);
		}

		return $merged;
	}//end mergeApps()

	/**
	 * The environment as stored, or null when it is not found or not readable.
	 *
	 * @param string  $environment The environment uuid.
	 * @param boolean $rbac        Whether to read with the caller's rights.
	 *
	 * @return array<string, mixed>|null
	 */
	private function find(string $environment, bool $rbac): ?array {
		try {
			$entity = $this->container->get(ObjectServiceInterface::class)->find(
				id: $environment,
				options: new ObjectFindOptions(register: self::REGISTER, schema: 'environment'),
				_rbac: $rbac,
				_multitenancy: false
			);
		} catch (Throwable) {
			return null;
		}

		if ($entity === null) {
			return null;
		}

		return (array) ($entity->getObject() ?? []);
	}//end find()
}//end class
