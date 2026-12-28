<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\RoleGroupMap;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Malformed submissions and stored values of the role mapping.
 */
#[CoversClass(\OCA\Stackiq\Service\RoleGroupMap::class)]
final class RoleGroupMapCoverageTest extends TestCase {

	/**
	 * A role mapping or type defaults that are not maps are refused, and nothing is written.
	 *
	 * @return void
	 */
	public function testNonMapSubmissionsAreRefused(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnArgument(2);
		$config->expects($this->never())->method('setValueString');

		$result = (new RoleGroupMap(appConfig: $config))->update(['roleMapping' => 'admins', 'organisationTypeRoles' => 'Supplier']);

		self::assertFalse($result['success']);
		self::assertSame('The role mapping was not saved.', $result['message']);
		self::assertSame(
			['The role mapping must list groups per role.', 'The organisation type roles must name a role per type.'],
			$result['errors']
		);
	}//end testNonMapSubmissionsAreRefused()

	/**
	 * A stored default for an unknown organisation type is ignored; known types keep their stored role.
	 *
	 * @return void
	 */
	public function testAStoredUnknownOrganisationTypeIsIgnored(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static fn (string $app, string $key, string $default=''): string => $key === 'organisation_type_roles'
				? json_encode(['Alien' => 'Aanbod-beheerder', 'supplier' => null])
				: $default
		);

		$roles = (new RoleGroupMap(appConfig: $config))->organisationTypeRoles();

		self::assertArrayNotHasKey('Alien', $roles);
		self::assertSame(
			['Municipality' => 'Gebruik-beheerder', 'Supplier' => null, 'Collaboration' => 'Gebruik-beheerder', 'Community' => 'Aanbod-beheerder'],
			$roles
		);
	}//end testAStoredUnknownOrganisationTypeIsIgnored()
}//end class
