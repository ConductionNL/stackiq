<?php

/**
 * What the page hands the app shell as initial state.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\IConfig;
use OCP\IUser;

/**
 * The initial-state keys the shell reads on boot, by name: `permissions`
 * (the menu filter), when the organisations are known `organisations`
 * (the switcher and OpenRegister's organisation header), and when the
 * catalogue register is readable `catalogue` (the register and schemas the
 * Dashboard's catalogue tables count), and for a signed-in user
 * `walkthrough_preferences` (`{seen, progress}`, the two walkthrough
 * preferences nextcloud-vue's CnAppRoot otherwise asks `GET
 * /api/preferences/{key}` for), and once organisations are OpenRegister's
 * shared organisation `organisation_source` (the register and schema ids the
 * organisation pages then read), and when the config is at hand
 * `eol_warning_window_days` (the end-of-support warning window the
 * applications-in-use filter and the roadmap use). With them on the page the
 * shell sends no request of its own before the page's content.
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 */
final class ShellState {

	/**
	 * The walkthrough's `completionConfigKey` in `src/manifest.json`; its progress is this key plus `-progress`.
	 *
	 * @var string
	 */
	public const WALKTHROUGH_KEY = 'walkthrough_completed_version';

	/**
	 * The end-of-support warning window when `eol_warning_window_days` is unset or not positive.
	 *
	 * @var int
	 */
	public const DEFAULT_EOL_WARNING_WINDOW_DAYS = 180;

	/**
	 * Constructor.
	 *
	 * @param ShellPermissions        $permissions   Works out the menu permissions
	 * @param ShellOrganisations|null $organisations Lists the user's organisations
	 * @param ShellCatalogue|null     $catalogue     Describes the catalogue register
	 * @param IConfig|null            $config        Holds the per-user preferences
	 * @param CatalogueLocator|null   $locator       Tells where organisations live
	 */
	public function __construct(
		private readonly ShellPermissions $permissions,
		private readonly ?ShellOrganisations $organisations = null,
		private readonly ?ShellCatalogue $catalogue = null,
		private readonly ?IConfig $config = null,
		private readonly ?CatalogueLocator $locator = null,
	) {
	}//end __construct()

	/**
	 * The initial state for a user, key by key.
	 *
	 * @param IUser|null $user The signed-in user, or null.
	 *
	 * @return array<string, mixed> Each initial-state key and its value, permissions first.
	 *
	 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
	 * @spec openspec/specs/fe-shell-navigation/spec.md
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
	 */
	public function forUser(?IUser $user): array {
		$state = ['permissions' => $this->permissions->forUser(user: $user)] + $this->describedState(user: $user) + $this->settingsState();
		if ($this->config !== null && $user !== null) {
			$state += $this->preferenceState(user: $user);
		}

		return $state;
	}//end forUser()

	/**
	 * The organisations, catalogue and organisation source the page carries, when each is available.
	 *
	 * @param IUser|null $user The signed-in user, or null.
	 *
	 * @return array<string, mixed>
	 */
	private function describedState(?IUser $user): array {
		$state = [];
		if ($this->organisations !== null) {
			$state['organisations'] = $this->organisations->forUser(user: $user);
		}

		if ($this->catalogue !== null && $user !== null) {
			$state['catalogue'] = $this->catalogue->describe();
		}

		$organisationSource = $this->organisationSource();
		if ($organisationSource !== null) {
			$state['organisation_source'] = $organisationSource;
		}

		return $state;
	}//end describedState()

	/**
	 * The app settings the page carries when the config is at hand: the end-of-support warning window.
	 *
	 * @return array<string, int> `eol_warning_window_days`, or nothing without the config.
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md#requirement-end-of-support-is-surfaced-on-applications-in-use
	 */
	private function settingsState(): array {
		if ($this->config === null) {
			return [];
		}

		return ['eol_warning_window_days' => $this->eolWarningWindowDays()];
	}//end settingsState()

	/**
	 * The end-of-support warning window in days: `eol_warning_window_days`, or 180 when unset or not positive.
	 *
	 * @return int The window in days.
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md#requirement-end-of-support-is-surfaced-on-applications-in-use
	 */
	private function eolWarningWindowDays(): int {
		$days = (int)$this->config?->getAppValue(AppIdentity::APP_ID, 'eol_warning_window_days', (string)self::DEFAULT_EOL_WARNING_WINDOW_DAYS);
		if ($days <= 0) {
			return self::DEFAULT_EOL_WARNING_WINDOW_DAYS;
		}

		return $days;
	}//end eolWarningWindowDays()

	/**
	 * The preferences the page carries for a signed-in user: the walkthrough's two and every stored one.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array<string, mixed> `walkthrough_preferences` and `user_preferences`.
	 *
	 * @spec openspec/specs/fe-shell-navigation/spec.md#requirement-the-page-carries-the-reader-s-stored-preferences
	 */
	private function preferenceState(IUser $user): array {
		return [
			'walkthrough_preferences' => [
				'seen'     => $this->preference(user: $user, key: self::WALKTHROUGH_KEY),
				'progress' => $this->preference(user: $user, key: self::WALKTHROUGH_KEY.'-progress'),
			],
			'user_preferences'        => $this->userPreferences(user: $user),
		];
	}//end preferenceState()

	/**
	 * The shared organisation's register and schema ids, or null while organisations are local.
	 *
	 * A failed lookup counts as local: the pages then keep reading this app's
	 * own `organization` schema, as they did before.
	 *
	 * @return array{register: int, schema: int}|null The ids, or null.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	private function organisationSource(): ?array {
		try {
			return $this->locator?->sharedOrganisationSource();
		} catch (\Throwable $e) {
			return null;
		}
	}//end organisationSource()

	/**
	 * A stored preference as `GET /api/preferences/{key}` answers it: the value, or null when unset.
	 *
	 * The endpoint (PreferencesController) keeps a preference as the user value
	 * `pref_` plus the key in lower case with only a-z, 0-9 and `-` kept.
	 *
	 * @param IUser  $user The signed-in user.
	 * @param string $key  The preference key.
	 *
	 * @return string|null The stored value, or null.
	 *
	 * @spec openspec/specs/fe-shell-navigation/spec.md
	 */
	private function preference(IUser $user, string $key): ?string {
		$safeKey = substr((string)preg_replace(pattern: '/[^a-z0-9-]/', replacement: '', subject: strtolower($key)), offset: 0, length: 59);
		$value   = (string)$this->config?->getUserValue(userId: $user->getUID(), appName: AppIdentity::APP_ID, key: 'pref_'.$safeKey, default: '');
		if ($value === '') {
			return null;
		}

		return $value;
	}//end preference()

	/**
	 * Every preference the user stored, in the shape nextcloud-vue reads from the page.
	 *
	 * `{values: {<stored key>: <value>}}`, each key as `GET /api/preferences/{key}`
	 * stores it (`pref_` stripped); a key never set is absent, and `values` is
	 * always a JSON object, an empty one too. nextcloud-vue then answers the
	 * saved-view menu and list-column reads without asking the endpoint.
	 *
	 * @param IUser $user The signed-in user.
	 *
	 * @return array{values: object} The carried preferences.
	 *
	 * @spec openspec/specs/fe-shell-navigation/spec.md#requirement-the-page-carries-the-reader-s-stored-preferences
	 */
	private function userPreferences(IUser $user): array {
		$values = [];
		foreach ((array)$this->config?->getUserKeys(userId: $user->getUID(), appName: AppIdentity::APP_ID) as $stored) {
			$value = (string)$this->config?->getUserValue(userId: $user->getUID(), appName: AppIdentity::APP_ID, key: $stored, default: '');
			if (str_starts_with($stored, 'pref_') === true && strlen($stored) > 5 && $value !== '') {
				$values[substr($stored, 5)] = $value;
			}
		}

		return ['values' => (object)$values];
	}//end userPreferences()
}//end class
