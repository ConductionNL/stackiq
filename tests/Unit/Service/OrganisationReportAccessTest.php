<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\OrganisationReportAccess;
use OCP\IConfig;
use OCP\IGroup;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * The organisation check the portfolio, data quality and coverage reports share.
 */
final class OrganisationReportAccessTest extends TestCase {
	/**
	 * @return array<string,array{0: array<int,string>, 1: string, 2: bool}>
	 */
	public static function cases(): array {
		return [
			'admin reads any organisation' => [['admin'], '', true],
			'civil servant reads any organisation' => [['ambtenaar'], '', true],
			'civil servant of another organisation still reads it' => [['ambtenaar'], 'alblasserdam', true],
			'civil servant who is also gebruik-beheerder elsewhere still reads it' => [['gebruik-beheerder', 'ambtenaar'], 'alblasserdam', true],
			'own organisation' => [['gebruik-beheerder'], 'zuiddrecht', true],
			'another organisation' => [['gebruik-beheerder'], 'alblasserdam', false],
			'no organisation set' => [[], '', false],
		];
	}//end cases()

	/**
	 * @param array<int,string> $groups The user's groups.
	 *
	 * @spec openspec/specs/vendor-visibility-rbac/spec.md#scenario-ambtenaar-retains-the-unrestricted-read
	 * @spec openspec/specs/vendor-visibility-rbac/spec.md#municipality-user-is-denied-another-municipality-s-report
	 */
	#[DataProvider('cases')]
	public function testMayRead(array $groups, string $ownOrganisation, bool $expected): void {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$groupManager = $this->createMock(IGroupManager::class);
		$groupManager->method('getUserGroups')->willReturn(array_map(function (string $gid): IGroup {
			$group = $this->createMock(IGroup::class);
			$group->method('getGID')->willReturn($gid);
			return $group;
		}, $groups));
		$config = $this->createMock(IConfig::class);
		$config->method('getUserValue')->willReturn($ownOrganisation);

		self::assertSame($expected, (new OrganisationReportAccess($groupManager, $config))->mayRead($user, 'zuiddrecht'));
	}//end testMayRead()
}//end class
