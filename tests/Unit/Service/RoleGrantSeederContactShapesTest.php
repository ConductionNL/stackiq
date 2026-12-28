<?php

/**
 * Tests for how RoleGrantSeeder reads a user's contact person and roles in
 * the shapes the other suite does not use: roles that are not a list, a
 * contact person answered as a plain array, a result that is neither array
 * nor object, and a contact person without an id.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\RoleGrantSeeder;
use OCA\Stackiq\Service\RoleGroupMap;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\IGroupManager;
use OCP\IUser;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Pins the contact person and role shapes the seeder reads.
 */
#[CoversClass(\OCA\Stackiq\Service\RoleGrantSeeder::class)]
final class RoleGrantSeederContactShapesTest extends TestCase {

	/**
	 * Call a private method of a seeder.
	 *
	 * @param string $method The method.
	 * @param array  $args   Named arguments.
	 *
	 * @return mixed
	 */
	private function call(string $method, array $args): mixed {
		$seeder = new RoleGrantSeeder(
			roleGroupMap: $this->createMock(RoleGroupMap::class),
			groupManager: $this->createMock(IGroupManager::class),
			registerConfig: $this->createMock(RegisterConfigReaderInterface::class),
			logger: $this->createMock(LoggerInterface::class)
		);
		$reflection = new \ReflectionMethod(RoleGrantSeeder::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($seeder, $args);
	}//end call()

	/**
	 * Find a user's contact person in a search answering the given results.
	 *
	 * @param mixed $results The search results.
	 *
	 * @return array|null
	 */
	private function find(mixed $results): ?array {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturn($results);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('anna');

		return $this->call('findContactPerson', ['user' => $user, 'target' => ['objectService' => $objects, 'register' => 1, 'schema' => 2]]);
	}//end find()

	/**
	 * Roles that are not a list are none; only string roles count.
	 *
	 * @return void
	 */
	public function testRolesThatAreNotAListAreNone(): void {
		$this->assertSame([], $this->call('currentRoles', ['data' => ['roles' => 'beheerder']]));
		$this->assertSame(['beheerder'], $this->call('currentRoles', ['data' => ['roles' => ['beheerder', 3, null]]]));
	}//end testRolesThatAreNotAListAreNone()

	/**
	 * A contact person answered as an array is read by its @self id, id or uuid.
	 *
	 * @return void
	 */
	public function testAContactPersonAsAnArrayIsReadByItsId(): void {
		$this->assertSame(['cp-1', ['@self' => ['id' => 'cp-1'], 'username' => 'anna']], $this->find([['@self' => ['id' => 'cp-1'], 'username' => 'anna']]));
		$this->assertSame(['cp-2', ['uuid' => 'cp-2']], $this->find([['uuid' => 'cp-2']]));
	}//end testAContactPersonAsAnArrayIsReadByItsId()

	/**
	 * A result that is neither an object with a payload nor an array is no contact person.
	 *
	 * @return void
	 */
	public function testAResultWithoutPayloadIsNoContactPerson(): void {
		$this->assertNull($this->find(['just a string']));
		$this->assertNull($this->find(5));
	}//end testAResultWithoutPayloadIsNoContactPerson()

	/**
	 * A contact person without any id refuses, naming the user.
	 *
	 * @return void
	 */
	public function testAContactPersonWithoutAnIdRefuses(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The contact person of anna has no id.');

		$this->find([['username' => 'anna']]);
	}//end testAContactPersonWithoutAnIdRefuses()
}//end class
