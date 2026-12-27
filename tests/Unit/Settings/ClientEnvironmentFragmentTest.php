<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The client-environment-installation fragment, as the register import sees it.
 *
 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-001-an-environment-is-recorded-with-its-client-address-kind-and-hosting
 */
class ClientEnvironmentFragmentTest extends TestCase {

	private function merged(): array {
		$dir    = __DIR__ . '/../../../lib/Settings';
		$merged = json_decode((string) file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$merge  = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');

		$files = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			$this->assertIsArray($fragment, basename($file).' is valid JSON');
			$merged = $merge->invoke(null, $merged, $fragment);
		}

		return $merged;
	}//end merged()

	public function testTheStackiqRegisterCarriesBothSchemas(): void {
		$list = $this->merged()['components']['registers']['stackiq']['schemas'];
		$this->assertContains('clientEnvironment', $list);
		$this->assertContains('environmentEvent', $list);
		$this->assertContains('module', $list);
	}//end testTheStackiqRegisterCarriesBothSchemas()

	public function testAnActiveEnvironmentNeedsAClientAndAPlannedOneDoesNot(): void {
		$env = $this->merged()['components']['schemas']['clientEnvironment'];
		$this->assertTrue($env['hardValidation']);
		$this->assertSame(['host', 'kind'], $env['required']);
		$this->assertSame(
			[
				[
					'if' => ['properties' => ['status' => ['not' => ['const' => 'planned']], 'source' => ['not' => ['const' => 'probe']]]],
					'then' => ['required' => ['client']],
				],
			],
			$env['allOf']
		);
		$this->assertSame(['planned', 'active', 'suspended', 'retired'], $env['properties']['status']['enum']);
		$this->assertSame(['platform', 'instance', 'self-hosted', 'website'], $env['properties']['kind']['enum']);
		$this->assertSame(['NL', 'EU', 'US', 'Elsewhere'], $env['properties']['hostingLocation']['enum']);
	}//end testAnActiveEnvironmentNeedsAClientAndAPlannedOneDoesNot()

	/**
	 * An environment an uptime probe found is created active without a client, so the
	 * client rule leaves it alone; a person's own active environment still needs one.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	public function testOnlyAnEnvironmentNotFoundByAProbeNeedsAClientWhenActive(): void {
		$rule = $this->merged()['components']['schemas']['clientEnvironment']['allOf'][0];

		$this->assertSame([], $this->missingUnder(rule: $rule, object: ['status' => 'active', 'source' => 'probe']));
		$this->assertSame([], $this->missingUnder(rule: $rule, object: ['status' => 'planned', 'source' => 'manual']));
		$this->assertSame(['client'], $this->missingUnder(rule: $rule, object: ['status' => 'active', 'source' => 'manual']));
		$this->assertSame(['client'], $this->missingUnder(rule: $rule, object: ['status' => 'active']));
		$this->assertSame([], $this->missingUnder(rule: $rule, object: ['status' => 'active', 'source' => 'manual', 'client' => 'c-1']));
	}//end testOnlyAnEnvironmentNotFoundByAProbeNeedsAClientWhenActive()

	/**
	 * The properties an if/then rule of the shape `properties: {name: {not: {const}}}` requires
	 * of an object and the object lacks; an absent property satisfies its `if` clause, as in JSON Schema.
	 *
	 * @param array<string, mixed> $rule   The rule.
	 * @param array<string, mixed> $object The object.
	 *
	 * @return list<string>
	 */
	private function missingUnder(array $rule, array $object): array {
		foreach ($rule['if']['properties'] as $name => $condition) {
			if (array_key_exists($name, $object) === true && $object[$name] === $condition['not']['const']) {
				return [];
			}
		}

		return array_values(array_diff($rule['then']['required'], array_keys($object)));
	}//end missingUnder()

	/**
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-001-an-environment-can-carry-one-http-probe
	 */
	public function testAnEnvironmentCanCarryOneProbe(): void {
		$env   = $this->merged()['components']['schemas']['clientEnvironment']['properties'];
		$probe = $env['probe'];
		$this->assertSame('object', $probe['type']);
		$this->assertSame(['url'], $probe['required']);
		$this->assertSame(30, $probe['properties']['intervalSeconds']['minimum']);
		$this->assertSame(60, $probe['properties']['intervalSeconds']['default']);
		$this->assertSame(['status', 'keyword', 'json'], array_keys($probe['properties']['expect']['properties']));
		$this->assertContains('probe', $env['source']['enum']);
	}//end testAnEnvironmentCanCarryOneProbe()

	/**
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-004-an-environment-holds-what-the-client-uses-and-how-it-signs-in
	 */
	public function testInUseNumbersOnlyNoContractedOnes(): void {
		$props = $this->merged()['components']['schemas']['clientEnvironment']['properties'];
		foreach (['storageUsedBytes', 'usersTotal', 'usersActive30d', 'certificateValidUntil', 'identityProvider', 'groupSync', 'secondFactorForAdmins'] as $field) {
			$this->assertArrayHasKey($field, $props);
		}

		foreach (array_keys($props) as $field) {
			$this->assertDoesNotMatchRegularExpression('/contract(ed)?Storage|licen[cs]e/i', $field);
		}

		// A maximum over 2^31 makes OpenRegister store it in a bigint column; 612 GB overflowed an integer (seen live).
		$this->assertGreaterThan(2147483647, $props['storageUsedBytes']['maximum']);

		$this->assertSame(
			['appId', 'name', 'installedVersion', 'enabled', 'module', 'icon', 'color', 'firstSeenAt', 'updatedAt', 'usage', 'state', 'plannedFor'],
			array_keys($props['apps']['items']['properties'])
		);
	}//end testInUseNumbersOnlyNoContractedOnes()

	/**
	 * Active users come from serverinfo's 24-hour figure (design Q12, decided 13 Dec 2026).
	 *
	 * @spec openspec/changes/environment-status-feed/design.md
	 */
	public function testActiveUsersAreTheTwentyFourHourFigure(): void {
		$props = $this->merged()['components']['schemas']['clientEnvironment']['properties'];
		$this->assertSame('integer', $props['usersActiveToday']['type']);
		$this->assertSame(0, $props['usersActiveToday']['minimum']);
		$this->assertSame('Active today', $props['usersActiveToday']['title']);
	}//end testActiveUsersAreTheTwentyFourHourFigure()

	/**
	 * @spec openspec/specs/client-environment-installation/spec.md#requirement-req-cei-006-staff-see-and-edit-environments-nobody-else-reads-them-directly
	 */
	public function testBothSchemasStartAtAdministratorsOnly(): void {
		$schemas = $this->merged()['components']['schemas'];
		foreach (['clientEnvironment', 'environmentEvent'] as $slug) {
			$this->assertSame(
				['read' => ['admin'], 'create' => ['admin'], 'update' => ['admin'], 'delete' => ['admin']],
				$schemas[$slug]['authorization'],
				$slug
			);
		}
	}//end testBothSchemasStartAtAdministratorsOnly()

	public function testEventTypesAndTheModuleAppId(): void {
		$merged = $this->merged()['components']['schemas'];
		$this->assertSame(
			['app-installed', 'app-updated', 'app-removed', 'nextcloud-updated', 'setting-changed', 'incident', 'maintenance-completed', 'restore-test'],
			$merged['environmentEvent']['properties']['type']['enum']
		);
		$this->assertSame(['environment', 'type', 'occurredAt'], $merged['environmentEvent']['required']);
		$this->assertArrayHasKey('nextcloudAppId', $merged['module']['properties']);
	}//end testEventTypesAndTheModuleAppId()
	/**
	 * OpenRegister refuses a union type such as ["string","null"] and then drops the whole schema
	 * from the import (seen live: "Invalid type ... at /apps/items/properties/module").
	 */
	public function testNoPropertyUsesAUnionType(): void {
		$fragment = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/client-environment-installation.json'), true);
		$unions   = [];
		$walk = static function (array $node, string $path) use (&$walk, &$unions): void {
			foreach ($node as $key => $value) {
				if ($key === 'type' && is_array($value) === true && array_is_list($value) === true) {
					$unions[] = $path;
				}

				if (is_array($value) === true) {
					$walk($value, $path . '/' . $key);
				}
			}
		};
		$walk($fragment, '');

		$this->assertSame([], $unions);
	}//end testNoPropertyUsesAUnionType()
}//end class
