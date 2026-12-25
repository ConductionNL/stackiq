<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use InvalidArgumentException;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
 */
class EnvironmentStaffGroupsTest extends TestCase {

	private function service(IAppConfig $config, ?IDBConnection $db=null, array $existing=['beheer']): EnvironmentStaffGroups {
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturnCallback(static fn (string $g): bool => in_array($g, $existing, true));

		return new EnvironmentStaffGroups(
			appConfig: $config,
			groupManager: $groups,
			db: ($db ?? $this->createMock(IDBConnection::class)),
			logger: $this->createMock(LoggerInterface::class)
		);
	}//end service()

	public function testAnEmptySettingMeansAdministratorsOnly(): void {
		$this->assertSame(
			['read' => ['admin'], 'create' => ['admin'], 'update' => ['admin'], 'delete' => ['admin']],
			EnvironmentStaffGroups::authorization(groups: [])
		);
		$this->assertSame(['read' => ['beheer'], 'create' => ['beheer'], 'update' => ['beheer'], 'delete' => ['beheer']], EnvironmentStaffGroups::authorization(groups: ['beheer']));
	}//end testAnEmptySettingMeansAdministratorsOnly()

	public function testAnUnreadableSettingFailsClosed(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('{not json');
		$this->assertSame([], $this->service(config: $config)->groups());

		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willThrowException(new \RuntimeException('db down'));
		$this->assertSame([], $this->service(config: $config)->groups());
	}//end testAnUnreadableSettingFailsClosed()

	public function testGroupsAreCleaned(): void {
		$this->assertSame(['beheer', 'support'], EnvironmentStaffGroups::clean(groups: [' beheer ', '', 3, 'support', 'beheer']));
		$this->assertSame([], EnvironmentStaffGroups::clean(groups: 'beheer'));
	}//end testGroupsAreCleaned()

	public function testAnUnknownGroupIsRefusedAndNothingIsStored(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('setValueString');

		$this->expectException(InvalidArgumentException::class);
		$this->service(config: $config)->save(groups: ['nobody']);
	}//end testAnUnknownGroupIsRefusedAndNothingIsStored()

	public function testANonListIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->service(config: $this->createMock(IAppConfig::class))->save(groups: ['a' => 'beheer']);
	}//end testANonListIsRefused()

	public function testSavingRewritesEveryEnvironmentSchemaAndKeepsOtherActions(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')->with('stackiq', 'environment_staff_groups', '["beheer"]');

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([['id' => 7, 'authorization' => '{"read":["admin"],"publish":["x"]}']]);

		$writes = [];
		$db     = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturn($result);
		$db->method('executeStatement')->willReturnCallback(static function (string $sql, array $params) use (&$writes): int {
			$writes[] = $params;
			return 1;
		});

		$saved = $this->service(config: $config, db: $db)->save(groups: ['beheer']);

		$this->assertSame(['groups' => ['beheer'], 'schemas' => 5], $saved, 'environment, environmentEvent, environmentCheck, availabilityDay, backupRun');
		$this->assertCount(5, $writes);
		$this->assertSame(
			['read' => ['beheer'], 'publish' => ['x'], 'create' => ['beheer'], 'update' => ['beheer'], 'delete' => ['beheer']],
			json_decode($writes[0][0], true)
		);
		$this->assertSame(7, $writes[0][1]);
	}//end testSavingRewritesEveryEnvironmentSchemaAndKeepsOtherActions()

	/**
	 * Staff are administrators and members of a configured group; an empty uid never is, whatever the group manager says.
	 *
	 * @return void
	 */
	public function testStaffAreAdministratorsAndConfiguredGroupMembers(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturn('["beheer","support"]');

		$groups = $this->createMock(IGroupManager::class);
		$groups->method('groupExists')->willReturn(true);
		$groups->method('isAdmin')->willReturnCallback(static fn (string $uid): bool => in_array($uid, ['root', ''], true));
		$groups->method('isInGroup')->willReturnCallback(
			static fn (string $uid, string $group): bool => [$uid, $group] === ['noor', 'support']
		);

		$staff = new EnvironmentStaffGroups(
			appConfig: $config,
			groupManager: $groups,
			db: $this->createMock(IDBConnection::class),
			logger: $this->createMock(LoggerInterface::class)
		);

		$this->assertTrue($staff->isStaff(uid: 'root'));
		$this->assertTrue($staff->isStaff(uid: 'noor'));
		$this->assertFalse($staff->isStaff(uid: 'jan'));
		$this->assertFalse($staff->isStaff(uid: ''));
	}//end testStaffAreAdministratorsAndConfiguredGroupMembers()

	/**
	 * A schema without a readable authorization gets the staff rule on its own.
	 *
	 * @return void
	 */
	public function testSavingOverAnUnreadableAuthorizationWritesOnlyTheStaffRule(): void {
		$config = $this->createMock(IAppConfig::class);

		$result = $this->createMock(IResult::class);
		$result->method('fetchAll')->willReturn([['id' => 3, 'authorization' => null]]);

		$writes = [];
		$db     = $this->createMock(IDBConnection::class);
		$db->method('executeQuery')->willReturn($result);
		$db->method('executeStatement')->willReturnCallback(static function (string $sql, array $params) use (&$writes): int {
			$writes[] = $params;
			return 1;
		});

		$this->service(config: $config, db: $db)->save(groups: []);

		$this->assertSame(
			['read' => ['admin'], 'create' => ['admin'], 'update' => ['admin'], 'delete' => ['admin']],
			json_decode($writes[0][0], true)
		);
	}//end testSavingOverAnUnreadableAuthorizationWritesOnlyTheStaffRule()
}//end class
