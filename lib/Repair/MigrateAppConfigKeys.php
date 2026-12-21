<?php

/**
 * Repair step that carries `oc_appconfig` rows across the app-id rename.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Nextcloud namespaces `oc_appconfig` BY APP ID and offers no in-place app-id
 * upgrade, so the moment `stackiq` became `stackiq` every row this app
 * had ever written became unreachable. Nothing errors: every reader in this
 * codebase supplies a default, so an operator's federation URL, sync interval
 * and group configuration simply revert to their defaults and the instance
 * looks freshly installed.
 *
 * This step copies them. It is non-destructive (the old rows are never
 * deleted, so a rollback still finds its data) and idempotent (a key already
 * present under the new id is left alone, so re-running never clobbers a value
 * an admin has since changed).
 *
 * It is declared FIRST in both `<install>` and `<post-migration>` and MUST stay
 * there. `InitializeSettings` writes app config itself; if it ran first, every
 * key it touched would look "already present" here and the operator's real
 * value would stay stranded in the old namespace forever.
 *
 * All OCP service calls use POSITIONAL arguments (named args are FATAL on
 * `occ upgrade`).
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-app-config-survives-the-rename
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies app config from the legacy `stackiq` app id to `stackiq`.
 *
 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-app-config-survives-the-rename
 */
class MigrateAppConfigKeys implements IRepairStep {
	/**
	 * The app id every stored row was written under before the rename.
	 */
	public const LEGACY_APP_ID = 'softwarecatalog';

	/**
	 * Keys Nextcloud owns in every app's namespace. These MUST NOT be copied.
	 *
	 * `enabled` is the dangerous one. `AppManager::enableApp()` writes it as
	 * type MIXED; copying it with `setValueString()` stores it as STRING, and
	 * the next `occ app:enable` then fails permanently with
	 * `AppConfigTypeConflictException` — a conflict that is hit BEFORE the app
	 * can run anything that would repair it. `installed_version` and `types`
	 * are Nextcloud's own bookkeeping for the new id and are already correct.
	 */
	private const RESERVED_KEYS = [
		'enabled',
		'installed_version',
		'types',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The typed app config service.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Returns the name of this repair step.
	 *
	 * @return string The repair step name.
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-app-config-survives-the-rename
	 */
	#[Override]
	public function getName(): string {
		return 'Migrate app config from the stackiq app id to stackiq';
	}//end getName()

	/**
	 * Copy every non-reserved app config key from the legacy app id.
	 *
	 * Both the READS and the WRITE sit inside the try. This step runs under
	 * `<install>` — the only hook that fires on the fresh install an app-id
	 * rename performs — so an escaping throw aborts the install and the app
	 * never enables at all. A config key that fails to copy is a reverted
	 * setting; a failed install is no app.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-app-config-survives-the-rename
	 */
	#[Override]
	public function run(IOutput $output): void {
		try {
			$this->reportCopied(output: $output, counts: $this->copyLegacyKeys());
		} catch (Throwable $e) {
			// Swallowed deliberately — see the docblock. Logged at error level so
			// the reverted-settings symptom has a cause to find.
			$this->reportFailure(output: $output, exception: $e);
		}
	}//end run()

	/**
	 * Report how many keys were copied and skipped.
	 *
	 * @param IOutput             $output The output interface for progress reporting.
	 * @param array{0: int, 1: int} $counts The number of keys copied and skipped.
	 *
	 * @return void
	 */
	private function reportCopied(IOutput $output, array $counts): void {
		$output->info(
			sprintf(
				'Stackiq: migrated %d app config key(s) from "%s" (skipped %d)',
				$counts[0],
				self::LEGACY_APP_ID,
				$counts[1]
			)
		);
	}//end reportCopied()

	/**
	 * Log and report a migration that failed.
	 *
	 * @param IOutput   $output    The output interface for progress reporting.
	 * @param Throwable $exception What went wrong.
	 *
	 * @return void
	 */
	private function reportFailure(IOutput $output, Throwable $exception): void {
		$this->logger->error(
			'Stackiq: failed to migrate app config from the legacy app id: ' . $exception->getMessage(),
			[
				'app' => AppIdentity::APP_ID,
				'exception' => $exception,
			]
		);
		$output->warning('Stackiq: app config migration failed; see the log. Settings may have reverted to defaults.');
	}//end reportFailure()

	/**
	 * Copy every eligible legacy key and count what was copied and skipped.
	 *
	 * @return array{0: int, 1: int} The number of keys copied and skipped.
	 */
	private function copyLegacyKeys(): array {
		// Exhaustive enumeration. getKeys() lists every key stored under the
		// old app id regardless of value — the alternative shapes
		// (searchValues, getUsersForUserValue) all match on a VALUE, so over
		// an open value set they migrate nothing and report success.
		$keys = $this->appConfig->getKeys(self::LEGACY_APP_ID);

		// Values come from getAllValues() rather than the typed getters
		// because it returns each row in its STORED type without asserting
		// one. getValueString() on a key stored as MIXED or INT raises
		// AppConfigTypeConflictException, which would abort the whole copy
		// on the first typed key it met.
		$values = $this->appConfig->getAllValues(self::LEGACY_APP_ID);

		$copied = 0;
		foreach ($keys as $key) {
			if ($this->copyKey(key: $key, values: $values) === true) {
				$copied++;
			}
		}

		return [$copied, (count($keys) - $copied)];
	}//end copyLegacyKeys()

	/**
	 * Copy one legacy key unless it is reserved, already held or absent.
	 *
	 * @param string              $key    The config key.
	 * @param array<string,mixed> $values Every legacy value, in its stored type.
	 *
	 * @return bool True when a value was written.
	 */
	private function copyKey(string $key, array $values): bool {
		if (in_array($key, self::RESERVED_KEYS, true) === true) {
			return false;
		}

		// Never clobber a value the new namespace already holds — either
		// a previous run copied it, or an admin has since changed it.
		if ($this->appConfig->hasKey(AppIdentity::APP_ID, $key) === true) {
			return false;
		}

		return array_key_exists($key, $values) === true && $this->copyValue(key: $key, value: $values[$key]) === true;
	}//end copyKey()

	/**
	 * Write one legacy value into the new namespace in its own type.
	 *
	 * Empty strings and empty arrays are treated as "nothing stored" and are
	 * not copied — an empty value is indistinguishable from the default every
	 * reader already supplies, so copying it adds a row and changes nothing.
	 * Scalars are copied as-is: `false` and `0` are real, chosen values.
	 *
	 * @param string $key The config key.
	 * @param mixed $value The value as stored under the legacy app id.
	 *
	 * @return bool True when a value was written.
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-app-config-survives-the-rename
	 */
	protected function copyValue(string $key, mixed $value): bool {
		if (is_bool($value) === true || is_int($value) === true || is_float($value) === true) {
			$this->copyScalar(key: $key, value: $value);
			return true;
		}

		if (is_array($value) === true) {
			return $this->copyArray(key: $key, value: $value);
		}

		return $this->copyString(key: $key, value: (string)$value);
	}//end copyValue()

	/**
	 * Write a boolean, integer or float in its own type.
	 *
	 * @param string           $key   The config key.
	 * @param bool|int|float   $value The value.
	 *
	 * @return void
	 */
	private function copyScalar(string $key, bool|int|float $value): void {
		if (is_bool($value) === true) {
			$this->appConfig->setValueBool(AppIdentity::APP_ID, $key, $value);
			return;
		}

		if (is_int($value) === true) {
			$this->appConfig->setValueInt(AppIdentity::APP_ID, $key, $value);
			return;
		}

		$this->appConfig->setValueFloat(AppIdentity::APP_ID, $key, $value);
	}//end copyScalar()

	/**
	 * Write a non-empty array.
	 *
	 * @param string            $key   The config key.
	 * @param array<mixed>      $value The value.
	 *
	 * @return bool True when it was written.
	 */
	private function copyArray(string $key, array $value): bool {
		if ($value === []) {
			return false;
		}

		$this->appConfig->setValueArray(AppIdentity::APP_ID, $key, $value);
		return true;
	}//end copyArray()

	/**
	 * Write a non-empty string.
	 *
	 * @param string $key   The config key.
	 * @param string $value The value.
	 *
	 * @return bool True when it was written.
	 */
	private function copyString(string $key, string $value): bool {
		if ($value === '') {
			return false;
		}

		$this->appConfig->setValueString(AppIdentity::APP_ID, $key, $value);
		return true;
	}//end copyString()
}//end class
