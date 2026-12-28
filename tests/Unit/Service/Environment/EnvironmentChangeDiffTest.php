<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\EnvironmentChangeDiff;
use OCA\Stackiq\Service\Environment\EnvironmentModuleLinker;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentChangeDiffTest extends TestCase {

	private const AT = '2026-12-05T10:00:00+00:00';

	private function env(array $apps, ?string $nextcloud='31.0.4'): array {
		$list = [];
		foreach ($apps as $appId => $version) {
			$list[] = ['appId' => $appId, 'name' => ucfirst($appId), 'installedVersion' => $version, 'enabled' => true];
		}

		return ['host' => 'zuiddrecht.conduction.cloud', 'nextcloudVersion' => $nextcloud, 'apps' => $list];
	}//end env()

	public function testAnUpdateIsLogged(): void {
		$events = (new EnvironmentChangeDiff())->events(
			old: $this->env(['filinq' => '1.8.1', 'dossiq' => '2.4.1']),
			new: $this->env(['filinq' => '1.8.2', 'dossiq' => '2.4.1']),
			occurredAt: self::AT
		);

		$this->assertSame(
			[[
				'type' => 'app-updated',
				'label' => 'Filinq updated from 1.8.1 to 1.8.2',
				'occurredAt' => self::AT,
				'tone' => 'change',
				'appId' => 'filinq',
				'fromVersion' => '1.8.1',
				'toVersion' => '1.8.2',
			]],
			$events
		);
	}//end testAnUpdateIsLogged()

	public function testAnUnchangedReportWritesNoEvent(): void {
		$env = $this->env(['filinq' => '1.8.2', 'openregister' => '3.1.0']);
		$this->assertSame([], (new EnvironmentChangeDiff())->events(old: $env, new: $env, occurredAt: self::AT));
	}//end testAnUnchangedReportWritesNoEvent()

	public function testInstallRemoveAndNextcloudUpgradeEachBecomeOneEvent(): void {
		$events = (new EnvironmentChangeDiff())->events(
			old: $this->env(['filinq' => '1.8.2', 'pipelinq' => '1.5.2'], '31.0.4'),
			new: $this->env(['filinq' => '1.8.2', 'dossiq' => '2.4.1'], '32.0.1'),
			occurredAt: self::AT
		);

		$this->assertSame(['app-installed', 'app-removed', 'nextcloud-updated'], array_column($events, 'type'));
		$this->assertSame('dossiq', $events[0]['appId']);
		$this->assertSame('2.4.1', $events[0]['toVersion']);
		$this->assertArrayNotHasKey('fromVersion', $events[0]);
		$this->assertSame('pipelinq', $events[1]['appId']);
		$this->assertSame(['31.0.4', '32.0.1'], [$events[2]['fromVersion'], $events[2]['toVersion']]);
		$this->assertArrayNotHasKey('appId', $events[2]);
	}//end testInstallRemoveAndNextcloudUpgradeEachBecomeOneEvent()

	public function testAFirstVersionIsNoUpgrade(): void {
		$events = (new EnvironmentChangeDiff())->events(
			old: $this->env([], null),
			new: $this->env([], '31.0.4'),
			occurredAt: self::AT
		);
		$this->assertSame([], $events);
	}//end testAFirstVersionIsNoUpgrade()

	public function testRowsWithoutAnAppIdAreIgnored(): void {
		$events = (new EnvironmentChangeDiff())->events(
			old: ['apps' => [['name' => 'x'], 'junk']],
			new: ['apps' => 'not a list'],
			occurredAt: self::AT
		);
		$this->assertSame([], $events);
	}//end testRowsWithoutAnAppIdAreIgnored()

	/**
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-002-an-environment-holds-its-nextcloud-version-and-its-apps-with-installed-versions
	 */
	public function testAppsLinkToTheCatalogueByNextcloudAppId(): void {
		$apps = [
			['appId' => 'dossiq', 'installedVersion' => '2.4.1'],
			['appId' => 'unknownapp', 'installedVersion' => '1.0.0', 'module' => 'kept'],
			'junk',
		];

		$linked = (new EnvironmentModuleLinker())->link(apps: $apps, catalogue: ['modules' => ['dossiq' => 'uuid-dossiq']]);

		$this->assertSame('uuid-dossiq', $linked[0]['module']);
		$this->assertSame('kept', $linked[1]['module']);
		$this->assertSame('junk', $linked[2]);
		$this->assertSame($linked, (new EnvironmentModuleLinker())->link(apps: $linked, catalogue: ['modules' => ['dossiq' => 'uuid-dossiq']]));
	}//end testAppsLinkToTheCatalogueByNextcloudAppId()

	/**
	 * @spec openspec/changes/client-environments-app-icon/specs/client-environment-installation/spec.md
	 */
	public function testAppsCarryTheIconAndColourOfTheirApplication(): void {
		$apps = [
			['appId' => 'dossiq', 'installedVersion' => '2.4.1'],
			['appId' => 'plainapp', 'installedVersion' => '1.0.0', 'icon' => 'stale', 'color' => '#000000'],
		];
		$modules    = ['dossiq' => 'uuid-dossiq', 'plainapp' => 'uuid-plain'];
		$appearance = ['dossiq' => ['icon' => 'FolderOutline', 'color' => '#0082c9']];

		$linked = (new EnvironmentModuleLinker())->link(apps: $apps, catalogue: ['modules' => $modules, 'appearance' => $appearance]);

		$this->assertSame('FolderOutline', $linked[0]['icon']);
		$this->assertSame('#0082c9', $linked[0]['color']);
		$this->assertArrayNotHasKey('icon', $linked[1]);
		$this->assertArrayNotHasKey('color', $linked[1]);
		$this->assertSame($linked, (new EnvironmentModuleLinker())->link(apps: $linked, catalogue: ['modules' => $modules, 'appearance' => $appearance]));
	}//end testAppsCarryTheIconAndColourOfTheirApplication()
}//end class
