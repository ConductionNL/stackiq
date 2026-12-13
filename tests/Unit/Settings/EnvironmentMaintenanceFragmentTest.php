<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The environment-maintenance-windows fragment, merged as the register import does.
 *
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-005-the-operator-plans-a-maintenance-window-on-one-client-environment
 */
class EnvironmentMaintenanceFragmentTest extends TestCase {

	private function window(): array {
		$dir    = __DIR__ . '/../../../lib/Settings';
		$merged = json_decode((string) file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$merge  = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$files  = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$merged = $merge->invoke(null, $merged, json_decode((string) file_get_contents($file), true));
		}

		return $merged['components']['schemas']['maintenanceWindow'];
	}//end window()

	public function testModuleIsRequiredOnlyWithoutAnEnvironment(): void {
		$window = $this->window();
		$this->assertNotContains('module', $window['required']);
		$this->assertSame(['title', 'startsAt', 'endsAt'], $window['required']);
		$this->assertSame([['if' => ['not' => ['required' => ['environment']]], 'then' => ['required' => ['module']]]], $window['allOf']);
	}//end testModuleIsRequiredOnlyWithoutAnEnvironment()

	public function testTheEnvironmentFieldsAndTheMergedVersion(): void {
		$window = $this->window();
		foreach (['environment', 'client', 'release', 'changes', 'downtimeMinutes', 'runbookUrl', 'testedOnTestEnvironmentAt', 'agreement', 'agreedBy', 'agreedAt', 'ticket'] as $field) {
			$this->assertArrayHasKey($field, $window['properties'], $field);
		}

		$this->assertSame(['not-asked', 'awaiting', 'agreed', 'move-requested'], $window['properties']['agreement']['enum']);
		$this->assertSame(['target', 'fromVersion', 'toVersion'], array_keys($window['properties']['changes']['items']['properties']));
		$this->assertSame('0.2.0', $window['version'], 'the version that merges last carries the new fields');
		$this->assertSame(['planned', 'in progress', 'completed', 'cancelled'], array_values(array_unique(array_merge(['planned'], array_map(fn ($t) => $t['to'], $window['configuration']['x-openregister-lifecycle']['transitions'])))));
	}//end testTheEnvironmentFieldsAndTheMergedVersion()
}//end class
