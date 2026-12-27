<?php

/**
 * Stackiq self-hosted environment reports.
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
	 * @param string $environment The environment uuid.
	 *
	 * @return string|null The token, shown once; null when the environment is not readable or takes no reports.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function issueToken(string $environment): ?string {
		return $this->issue(environment: $environment, rbac: true);
	}//end issueToken()

	/**
	 * Issue a new token as the administrator (occ), without the caller's rights.
	 *
	 * @param string $environment The environment uuid.
	 *
	 * @return string|null The token, shown once; null when no environment with this id takes reports.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function issueTokenAsAdmin(string $environment): ?string {
		return $this->issue(environment: $environment, rbac: false);
	}//end issueTokenAsAdmin()

	/**
	 * Issue a new token, replacing any earlier one.
	 *
	 * @param string  $environment The environment uuid.
	 * @param boolean $rbac        Read with the caller's rights.
	 *
	 * @return string|null The token, shown once; null when the environment is not readable or takes no reports.
	 */
	private function issue(string $environment, bool $rbac): ?string {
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
	}//end issue()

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
		if ($this->isWellFormed(parts: $parts) === false) {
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
	 * Whether a token split at its first dot is an environment uuid and a secret of a plausible length.
	 *
	 * @param array<int, string> $parts The token split in two.
	 *
	 * @return bool True when both parts are well formed.
	 */
	private function isWellFormed(array $parts): bool {
		if (count($parts) !== 2 || preg_match(self::UUID, $parts[0]) !== 1) {
			return false;
		}

		return strlen($parts[1]) >= 32 && strlen($parts[1]) <= 128;
	}//end isWellFormed()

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
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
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

		$fields = self::stamped(stored: ['row' => $row, 'report' => $report], now: $now);
		$this->store(saved: ['environment' => $environment, 'row' => $row, 'fields' => $fields], now: $now);

		return $fields;
	}//end accept()

	/**
	 * The reported versions merged over the stored apps, stamped as freshly reported.
	 *
	 * @param array{row: array<string, mixed>, report: array<string, mixed>} $stored The stored row and the cleaned report.
	 * @param DateTimeImmutable                                               $now    The time of the report.
	 *
	 * @return array<string, mixed> The stamped fields.
	 */
	private static function stamped(array $stored, DateTimeImmutable $now): array {
		$row    = $stored['row'];
		$report = $stored['report'];

		return (new EnvironmentFreshness())->stamp(
			row: [
				'nextcloudVersion' => $report['nextcloudVersion'],
				'apps'             => self::mergeApps(stored: (array) ($row['apps'] ?? []), reported: $report['apps']),
			],
			source: self::SOURCE,
			now: $now
		);
	}//end stamped()

	/**
	 * Save the stamped fields on the environment row and note when it last reported.
	 *
	 * @param array{environment: string, row: array<string, mixed>, fields: array<string, mixed>} $saved The uuid, the stored row and the stamped fields.
	 * @param DateTimeImmutable                                                                   $now   The time of the report.
	 *
	 * @return void
	 */
	private function store(array $saved, DateTimeImmutable $now): void {
		$this->container->get(ObjectServiceInterface::class)->saveObject(
			object: array_merge($saved['row'], $saved['fields']),
			options: new ObjectSaveOptions(
				target: new ObjectFindTarget(register: self::REGISTER, schema: 'clientEnvironment'),
				uuid: $saved['environment']
			),
			_rbac: false,
			_multitenancy: false
		);
		$this->appConfig->setValueInt(AppIdentity::APP_ID, self::LAST_KEY.$saved['environment'], $now->getTimestamp());
	}//end store()

	/**
	 * The kind of an environment as stored, read as the system, or null when it is gone.
	 *
	 * @param string $environment The environment uuid (from the token).
	 *
	 * @return string|null
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
	 */
	public function kindOf(string $environment): ?string {
		$kind = ($this->find(environment: $environment, rbac: false)['kind'] ?? null);
		if (is_string($kind) === false) {
			return null;
		}

		return $kind;
	}//end kindOf()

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
		self::assertShape(nextcloudVersion: $nextcloudVersion, apps: $apps);

		return ['nextcloudVersion' => $nextcloudVersion, 'apps' => self::cleanApps(apps: $apps)];
	}//end clean()

	/**
	 * Validate each app and key the list by app id, so a repeated id keeps the last entry.
	 *
	 * @param array $apps The submitted apps
	 *
	 * @return array The validated apps in the stored shape
	 * @throws InvalidArgumentException When an app is not valid
	 */
	private static function cleanApps(array $apps): array {
		$clean = [];
		foreach ($apps as $app) {
			if (self::isValidApp(app: $app) === false) {
				throw new InvalidArgumentException('each app needs an id, a version and optionally enabled (true or false)');
			}

			$clean[$app['id']] = ['appId' => $app['id'], 'installedVersion' => $app['version'], 'enabled' => ($app['enabled'] ?? true)];
		}

		return array_values($clean);
	}//end cleanApps()

	/**
	 * Refuse a report whose Nextcloud version or app list is malformed.
	 *
	 * @param mixed $nextcloudVersion The reported Nextcloud version
	 * @param mixed $apps             The reported app list
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When either part is malformed
	 */
	private static function assertShape(mixed $nextcloudVersion, mixed $apps): void {
		if (is_string($nextcloudVersion) === false || preg_match(self::VERSION, $nextcloudVersion) !== 1) {
			throw new InvalidArgumentException('nextcloudVersion must be a version such as 31.0.4');
		}

		self::assertApps(apps: $apps);
	}//end assertShape()

	/**
	 * Refuse a report whose app list is not a list of at most the allowed number of apps.
	 *
	 * @param mixed $apps The reported app list
	 *
	 * @return void
	 *
	 * @throws InvalidArgumentException When the list is malformed or too long
	 */
	private static function assertApps(mixed $apps): void {
		if (is_array($apps) === false || array_is_list($apps) === false || count($apps) > self::MAX_APPS) {
			throw new InvalidArgumentException('apps must be a list of at most '.self::MAX_APPS.' apps');
		}
	}//end assertApps()

	/**
	 * Whether one reported app has a valid id, a valid version and, when given, a boolean enabled.
	 *
	 * @param mixed $app One entry of the reported apps list.
	 *
	 * @return boolean
	 */
	private static function isValidApp(mixed $app): bool {
		if (is_array($app) === false) {
			return false;
		}

		if (self::matches(value: ($app['id'] ?? null), pattern: self::APP_ID) === false) {
			return false;
		}

		if (self::matches(value: ($app['version'] ?? null), pattern: self::VERSION) === false) {
			return false;
		}

		return (isset($app['enabled']) === false || is_bool($app['enabled']) === true);
	}//end isValidApp()

	/**
	 * Whether a reported value is a string that matches a pattern.
	 *
	 * @param mixed  $value   The reported value.
	 * @param string $pattern The pattern.
	 *
	 * @return bool
	 */
	private static function matches(mixed $value, string $pattern): bool {
		return is_string($value) === true && preg_match($pattern, $value) === 1;
	}//end matches()

	/**
	 * The reported apps, keeping what stackiq itself set on an app it already knew
	 * (its name, catalogue link and first-seen time). Pure.
	 *
	 * @param array<int|string, mixed>   $stored   The apps as stored.
	 * @param list<array<string, mixed>> $reported The cleaned reported apps.
	 *
	 * @return list<array<string, mixed>>
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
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
				id: $environment, options: new ObjectFindOptions(register: self::REGISTER, schema: 'clientEnvironment'),
				_rbac: $rbac, _multitenancy: false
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
