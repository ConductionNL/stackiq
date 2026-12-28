<?php

/**
 * Unit tests for the initial state the page hands the app shell.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ShellCatalogue;
use OCA\Stackiq\Service\ShellOrganisations;
use OCA\Stackiq\Service\ShellPermissions;
use OCA\Stackiq\Service\ShellState;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The shell reads `permissions` and `organisations` by name.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ShellState::class)]
#[UsesClass(\OCA\Stackiq\Service\ShellPermissions::class)]
#[UsesClass(\OCA\Stackiq\Service\ShellOrganisations::class)]
#[UsesClass(\OCA\Stackiq\Service\ShellCatalogue::class)]
#[UsesClass(\OCA\Stackiq\Service\SyncAccessPolicy::class)]
class ShellStateTest extends TestCase {

	/**
	 * The page carries the end-of-support warning window from the config.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md#requirement-end-of-support-is-surfaced-on-applications-in-use
	 */
	public function testTheEolWarningWindowComesFromTheAppConfig(): void {
		$state = $this->stateWithWindow(stored: 90);

		$this->assertSame(expected: 90, actual: $state->forUser(user: null)['eol_warning_window_days']);

	}//end testTheEolWarningWindowComesFromTheAppConfig()

	/**
	 * Unset, the window is the config's default of 180 days; a value that is not positive also means 180.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/application-lifecycle-tracking/spec.md#requirement-end-of-support-is-surfaced-on-applications-in-use
	 */
	public function testTheEolWarningWindowFallsBackTo180Days(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->expects($this->once())->method('getAppValue')
			->with('stackiq', 'eol_warning_window_days', '180')
			->willReturnArgument(2);
		$unset = new ShellState(permissions: new ShellPermissions(groupManager: $groups), config: $config);

		$this->assertSame(expected: 180, actual: $unset->forUser(user: null)['eol_warning_window_days']);
		$this->assertSame(expected: 180, actual: $this->stateWithWindow(stored: 0)->forUser(user: null)['eol_warning_window_days']);
		$this->assertSame(expected: 180, actual: $this->stateWithWindow(stored: -5)->forUser(user: null)['eol_warning_window_days']);

	}//end testTheEolWarningWindowFallsBackTo180Days()

	/**
	 * A shell state whose config stores the given window.
	 *
	 * @param int $stored The stored `eol_warning_window_days`.
	 *
	 * @return ShellState The state.
	 */
	private function stateWithWindow(int $stored): ShellState {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getAppValue')->willReturn((string)$stored);

		return new ShellState(permissions: new ShellPermissions(groupManager: $groups), config: $config);

	}//end stateWithWindow()

	/**
	 * Without the organisations service only the permissions are provided.
	 *
	 * @return void
	 */
	public function testOnlyThePermissionsWithoutOrganisations(): void {
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);

		$state = new ShellState(permissions: new ShellPermissions(groupManager: $groups));

		$this->assertSame(expected: ['permissions' => []], actual: $state->forUser(user: null));

	}//end testOnlyThePermissionsWithoutOrganisations()

	/**
	 * With it, the organisations follow the permissions.
	 *
	 * @return void
	 */
	public function testThePermissionsThenTheOrganisations(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('henk');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);
		$groups->method('isInGroup')->willReturn(true);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));

		$state = new ShellState(
			permissions: new ShellPermissions(groupManager: $groups),
			organisations: new ShellOrganisations(
				groupManager: $groups,
				container: $container,
				logger: $this->createMock(originalClassName: LoggerInterface::class)
			)
		);

		$this->assertSame(
			expected: [
				'permissions'   => ['user'],
				'organisations' => ['active' => null, 'all' => [], 'isBeheerder' => true],
			],
			actual: $state->forUser(user: $user)
		);

	}//end testThePermissionsThenTheOrganisations()

	/**
	 * With the catalogue service a signed-in user also gets `catalogue`;
	 * without a user nothing is looked up.
	 *
	 * @return void
	 */
	public function testTheCatalogueForASignedInUserOnly(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('henk');
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('getUserGroups')->willReturn([]);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('no OpenRegister'));

		$state = new ShellState(
			permissions: new ShellPermissions(groupManager: $groups),
			catalogue: new ShellCatalogue(container: $container, logger: $this->createMock(originalClassName: LoggerInterface::class))
		);

		$this->assertSame(expected: ['permissions' => ['user'], 'catalogue' => null], actual: $state->forUser(user: $user));
		$this->assertSame(expected: ['permissions' => []], actual: $state->forUser(user: null));

	}//end testTheCatalogueForASignedInUserOnly()
	/**
	 * A signed-in user's page carries the two walkthrough preferences, as the preferences endpoint stores them.
	 *
	 * @return void
	 */
	public function testASignedInUserCarriesTheWalkthroughPreferences(): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturnMap(
			[
				['beheerder', 'stackiq', 'pref_walkthroughcompletedversion', '', '0.2.0'],
				['beheerder', 'stackiq', 'pref_walkthroughcompletedversion-progress', '', ''],
			]
		);
		$permissions = new ShellPermissions(groupManager: $this->createMock(IGroupManager::class));

		$state = (new ShellState(permissions: $permissions, config: $config))->forUser(user: $user);

		$this->assertSame(['seen' => '0.2.0', 'progress' => null], $state['walkthrough_preferences']);
	}//end testASignedInUserCarriesTheWalkthroughPreferences()

	/**
	 * Signed out, or without the config, the page carries no preferences and the shell asks as before.
	 *
	 * @return void
	 */
	public function testNoUserCarriesNoWalkthroughPreferences(): void {
		$permissions = new ShellPermissions(groupManager: $this->createMock(IGroupManager::class));

		$this->assertArrayNotHasKey('walkthrough_preferences', (new ShellState(permissions: $permissions, config: $this->createMock(IConfig::class)))->forUser(user: null));
		$this->assertArrayNotHasKey('walkthrough_preferences', (new ShellState(permissions: $permissions))->forUser(user: $this->createMock(IUser::class)));
	}//end testNoUserCarriesNoWalkthroughPreferences()

	/**
	 * A signed-in user's page carries every stored preference as `user_preferences`, under the stored key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/fe-shell-navigation/spec.md
	 */
	public function testASignedInUserCarriesEveryStoredPreference(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$stored = [
			'pref_cnsavedviewmenu' => '[{"id":"a"}]',
			'pref_columnsapps'     => '["name"]',
			'pref_emptyone'        => '',
			'unrelated'            => 'x',
		];
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserKeys')->willReturn(array_keys(array: $stored));
		$config->method('getUserValue')->willReturnCallback(
			static fn (string $uid, string $app, string $key, mixed $default=''): string => $stored[$key] ?? ''
		);
		$permissions = new ShellPermissions(groupManager: $this->createMock(originalClassName: IGroupManager::class));

		$state = (new ShellState(permissions: $permissions, config: $config))->forUser(user: $user);

		$expected = ['values' => (object)['cnsavedviewmenu' => '[{"id":"a"}]', 'columnsapps' => '["name"]']];
		$this->assertEquals(expected: $expected, actual: $state['user_preferences']);
	}//end testASignedInUserCarriesEveryStoredPreference()

	/**
	 * Nothing stored still carries a JSON object; signed out carries nothing.
	 *
	 * @return void
	 */
	public function testUserPreferencesIsAnObjectAndNeedsAUser(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('beheerder');
		$config = $this->createMock(originalClassName: IConfig::class);
		$config->method('getUserKeys')->willReturn([]);
		$permissions = new ShellPermissions(groupManager: $this->createMock(originalClassName: IGroupManager::class));

		$state = (new ShellState(permissions: $permissions, config: $config))->forUser(user: $user);
		$this->assertSame(expected: '{}', actual: json_encode(value: $state['user_preferences']['values']));
		$this->assertArrayNotHasKey(key: 'user_preferences', array: (new ShellState(permissions: $permissions, config: $config))->forUser(user: null));
	}//end testUserPreferencesIsAnObjectAndNeedsAUser()
	/**
	 * Once organisations are the shared organisation the page carries its ids as
	 * `organisation_source`; while they are local, or the lookup fails, it carries nothing.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function testTheOrganisationSourceOnlyOnceOrganisationsAreShared(): void {
		$permissions = new ShellPermissions(groupManager: $this->createMock(originalClassName: IGroupManager::class));

		$shared = $this->createMock(originalClassName: CatalogueLocator::class);
		$shared->method('sharedOrganisationSource')->willReturn(['register' => 5, 'schema' => 777]);
		$state = (new ShellState(permissions: $permissions, locator: $shared))->forUser(user: null);
		$this->assertSame(expected: ['register' => 5, 'schema' => 777], actual: $state['organisation_source']);

		$local = $this->createMock(originalClassName: CatalogueLocator::class);
		$local->method('sharedOrganisationSource')->willReturn(null);
		$localState = (new ShellState(permissions: $permissions, locator: $local))->forUser(user: null);
		$this->assertSame(expected: ['permissions' => []], actual: $localState);

		$failing = $this->createMock(originalClassName: CatalogueLocator::class);
		$failing->method('sharedOrganisationSource')->willThrowException(new \RuntimeException('no OpenRegister'));
		$failingState = (new ShellState(permissions: $permissions, locator: $failing))->forUser(user: null);
		$this->assertSame(expected: ['permissions' => []], actual: $failingState);
	}//end testTheOrganisationSourceOnlyOnceOrganisationsAreShared()
}//end class
