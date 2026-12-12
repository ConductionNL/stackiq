<?php

/**
 * The staff groups decide who reads client environments.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\EnvironmentStaffAccess;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * REQ-CEI-006 and the ADR-102 fail mode of `environment_staff_groups`.
 */
class EnvironmentStaffAccessTest extends TestCase {

	/**
	 * The access service over a stored setting and a group membership.
	 *
	 * @param string                      $stored     The stored setting.
	 * @param array<string, list<string>> $membership Groups per user.
	 * @param list<string>                $admins     The administrators.
	 *
	 * @return EnvironmentStaffAccess
	 */
	private function access(string $stored, array $membership=[], array $admins=[]): EnvironmentStaffAccess {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(static fn (string $app, string $key, string $default = ''): string => ($key === EnvironmentStaffAccess::CONFIG_KEY ? $stored : $default));
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array($uid, $admins, true));
		$groups->method('isInGroup')->willReturnCallback(static fn (string $uid, string $gid): bool => in_array($gid, ($membership[$uid] ?? []), true));
		return new EnvironmentStaffAccess($config, $groups, $this->createMock(IDBConnection::class), $this->createMock(ContainerInterface::class), new NullLogger());
	}//end access()

	/**
	 * A user double.
	 *
	 * @param string $uid The user id.
	 *
	 * @return IUser
	 */
	private function user(string $uid): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		return $user;
	}//end user()

	/**
	 * An empty setting means administrators only, never everyone.
	 *
	 * @return void
	 */
	public function testAnEmptySettingMeansAdministratorsOnly(): void {
		$access = $this->access(stored: '', membership: ['noor' => ['conduction-dienstverlening']], admins: ['admin']);

		$this->assertSame([], $access->groups());
		$this->assertTrue($access->isStaff(user: $this->user('admin')));
		$this->assertFalse($access->isStaff(user: $this->user('noor')));
		$this->assertFalse($access->isStaff(user: null));
	}//end testAnEmptySettingMeansAdministratorsOnly()

	/**
	 * A member of a staff group is staff; a broken setting is no groups.
	 *
	 * @return void
	 */
	public function testAMemberOfAStaffGroupIsStaff(): void {
		$access = $this->access(stored: '["conduction-dienstverlening"]', membership: ['noor' => ['conduction-dienstverlening'], 'fatima' => ['zuiddrecht']]);
		$this->assertTrue($access->isStaff(user: $this->user('noor')));
		$this->assertFalse($access->isStaff(user: $this->user('fatima')));

		$this->assertSame([], $this->access(stored: '{broken')->groups());
		$this->assertSame(['a'], EnvironmentStaffAccess::cleanGroups(groups: [' a ', 'a', '', 'public', 3]));
	}//end testAMemberOfAStaffGroupIsStaff()

	/**
	 * Scenario "A user outside the staff groups is refused": the schemas name administrators and the staff groups only.
	 *
	 * @return void
	 */
	public function testTheOwnSchemasNameOnlyAdministratorsAndStaff(): void {
		$authorization = EnvironmentStaffAccess::authorizationFor(slug: 'environment', authorization: ['read' => ['public']], groups: ['conduction-dienstverlening'], previous: []);

		$this->assertSame(['admin', 'conduction-dienstverlening'], $authorization['create']);
		$this->assertSame([['group' => 'admin', 'crossOrganisation' => true], ['group' => 'conduction-dienstverlening', 'crossOrganisation' => true]], $authorization['read']);
		$this->assertStringNotContainsString('public', json_encode($authorization));
	}//end testTheOwnSchemasNameOnlyAdministratorsAndStaff()

	/**
	 * The window keeps its own rules, gains the staff groups, loses a former one, and its public read is narrowed.
	 *
	 * @return void
	 */
	public function testTheWindowKeepsItsRulesAndNarrowsItsPublicRead(): void {
		$stored = [
			'create' => ['software-catalog-admins', 'aanbod-beheerder', 'oud-team'],
			'read' => [['group' => 'public', 'crossOrganisation' => true], ['group' => 'oud-team', 'crossOrganisation' => true]],
			'update' => ['software-catalog-admins'],
			'delete' => ['software-catalog-admins'],
		];

		$authorization = EnvironmentStaffAccess::authorizationFor(slug: 'maintenanceWindow', authorization: $stored, groups: ['conduction-dienstverlening'], previous: ['oud-team']);

		$this->assertSame(['software-catalog-admins', 'aanbod-beheerder', 'conduction-dienstverlening'], $authorization['create']);
		$this->assertSame(
			[['group' => 'public', 'crossOrganisation' => true, 'match' => ['environment' => ['$exists' => false]]], ['group' => 'conduction-dienstverlening', 'crossOrganisation' => true]],
			$authorization['read']
		);
	}//end testTheWindowKeepsItsRulesAndNarrowsItsPublicRead()
}//end class
