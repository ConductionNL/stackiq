<?php

/**
 * Repair step that carries `oc_preferences` rows across the app-id rename.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Nextcloud namespaces `oc_preferences` BY APP ID exactly as it does
 * `oc_appconfig`, so every per-user preference this app stored under
 * `stackiq` became unreachable when the id moved to `stackiq`. The
 * app's preference reads all pass a default, so nothing errors — a user's saved
 * view mode, column choice and filter simply revert, which reads as "the app
 * forgot my settings" rather than as a failure.
 *
 * The user enumeration deliberately does NOT use
 * `IConfig::getUsersForUserValue()`. That method matches on a VALUE, and this
 * app's `pref_*` keys hold arbitrary user-chosen state — over an open value set
 * it matches nothing, migrates nothing, and reports success.
 *
 * Non-destructive (old rows are kept) and idempotent (a value already present
 * under the new id is left alone).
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
 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-user-preferences-survive-the-rename
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use Closure;
use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Copies per-user preferences from the legacy `stackiq` app id to `stackiq`.
 *
 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-user-preferences-survive-the-rename
 */
class MigrateUserPreferences implements IRepairStep {
	/**
	 * The app id every stored preference was written under before the rename.
	 */
	public const LEGACY_APP_ID = 'softwarecatalog';

	/**
	 * Number of preference values copied during the current run.
	 *
	 * @var int
	 */
	private int $copied = 0;

	/**
	 * Number of users that carried at least one legacy preference.
	 *
	 * @var int
	 */
	private int $users = 0;

	/**
	 * Constructor.
	 *
	 * @param IConfig $config The user config service.
	 * @param IUserManager $userManager The user manager.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IConfig $config,
		private readonly IUserManager $userManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Returns the name of this repair step.
	 *
	 * @return string The repair step name.
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-user-preferences-survive-the-rename
	 */
	#[Override]
	public function getName(): string {
		return 'Migrate user preferences from the stackiq app id to stackiq';
	}//end getName()

	/**
	 * Copy every legacy preference for every seen user.
	 *
	 * Both the READS and the WRITES sit inside the try. This step runs under
	 * `<install>` — the only hook that fires on the fresh install an app-id
	 * rename performs — so an escaping throw aborts the install and the app
	 * never enables at all.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-user-preferences-survive-the-rename
	 */
	#[Override]
	public function run(IOutput $output): void {
		$this->copied = 0;
		$this->users = 0;

		try {
			// The callback must return bool|null, not void: IUserManager treats a
			// `false` return as "stop iterating", so null means "keep going".
			// A void closure does not satisfy that contract.
			$this->userManager->callForSeenUsers(
				function (IUser $user): ?bool {
					$this->migrateUser(user: $user);
					return null;
				}
			);

			$output->info(
				sprintf(
					'Stackiq: migrated %d user preference value(s) for %d user(s) from "%s"',
					$this->copied,
					$this->users,
					self::LEGACY_APP_ID
				)
			);
		} catch (Throwable $e) {
			// Swallowed deliberately — see the docblock.
			$this->logger->error(
				'Stackiq: failed to migrate user preferences from the legacy app id: ' . $e->getMessage(),
				[
					'app' => AppIdentity::APP_ID,
					'exception' => $e,
				]
			);
			$output->warning('Stackiq: user preference migration failed; see the log. Users may see default view settings.');
		}//end try
	}//end run()

	/**
	 * Copy one user's legacy preferences into the new namespace.
	 *
	 * @param IUser $user The user to migrate.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-user-preferences-survive-the-rename
	 */
	protected function migrateUser(IUser $user): void {
		$userId = $user->getUID();

		// Exhaustive per-user enumeration. getUserKeys() lists the keys this
		// user actually holds under the old app id — it needs no value to match,
		// which is exactly why getUsersForUserValue() is unusable here.
		$keys = $this->config->getUserKeys($userId, self::LEGACY_APP_ID);
		if ($keys === []) {
			return;
		}

		if ($this->copyPreferences(userId: $userId, keys: $keys) === true) {
			$this->users++;
		}
	}//end migrateUser()

	/**
	 * Copy the user's legacy preferences under these keys into the new namespace.
	 *
	 * @param string             $userId The user.
	 * @param array<int, string> $keys   The keys the user holds under the legacy app id.
	 *
	 * @return bool True when at least one value was copied.
	 */
	private function copyPreferences(string $userId, array $keys): bool {
		$touched = false;
		foreach ($keys as $key) {
			if ($this->copyPreference(userId: $userId, key: $key) === true) {
				$touched = true;
			}
		}

		return $touched;
	}//end copyPreferences()

	/**
	 * Copy one legacy preference, unless it is empty or the new namespace already holds the key.
	 *
	 * @param string $userId The user.
	 * @param string $key    The preference key.
	 *
	 * @return bool True when the value was copied.
	 */
	private function copyPreference(string $userId, string $key): bool {
		$legacy = $this->config->getUserValue($userId, self::LEGACY_APP_ID, $key, '');
		if ($legacy === '') {
			return false;
		}

		// Never clobber a value the new namespace already holds.
		$current = $this->config->getUserValue($userId, AppIdentity::APP_ID, $key, '');
		if ($current !== '') {
			return false;
		}

		$this->config->setUserValue($userId, AppIdentity::APP_ID, $key, $legacy);
		$this->copied++;
		return true;
	}//end copyPreference()
}//end class
