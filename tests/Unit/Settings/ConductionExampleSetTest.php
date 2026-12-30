<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Stackiq's part of the Conduction example set (lib/Settings/example-sets/conduction.json),
 * checked against the merged register the way OpenRegister's example-set loader reads it:
 * every key on its schema, required fields present, enum values allowed, references and
 * lookups resolvable, and the boards' three client environments.
 *
 * @spec openspec/changes/environment-status-feed/tasks.md
 */
class ConductionExampleSetTest extends TestCase {

	private const SET = __DIR__.'/../../../lib/Settings/example-sets/conduction.json';

	/**
	 * The set as decoded.
	 *
	 * @return array<string, mixed>
	 */
	private function set(): array {
		$set = json_decode((string) file_get_contents(self::SET), true);
		$this->assertIsArray($set, 'conduction.json is valid JSON');

		return $set;
	}//end set()

	/**
	 * The register with every register.d fragment merged, as SettingsService imports it.
	 *
	 * @return array<string, mixed>
	 */
	private function merged(): array {
		$dir    = __DIR__.'/../../../lib/Settings';
		$merged = json_decode((string) file_get_contents($dir.'/softwarecatalogus_register.json'), true);
		$merge  = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');

		$files = glob($dir.'/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$merged = $merge->invoke(null, $merged, json_decode((string) file_get_contents($file), true));
		}

		return $merged;
	}//end merged()

	/**
	 * The objects of one schema, by key.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function objectsOf(string $schema): array {
		$found = [];
		foreach ($this->set()['objects'] as $object) {
			if ($object['schema'] === $schema) {
				$found[$object['key']] = $object['data'];
			}
		}

		return $found;
	}//end objectsOf()

	public function testEveryObjectFitsItsSchema(): void {
		$set     = $this->set();
		$schemas = $this->merged()['components']['schemas'];
		$stackiq = $this->merged()['components']['registers']['stackiq']['schemas'];

		$this->assertSame('conduction', $set['set']);
		$keys = [];
		foreach ($set['objects'] as $object) {
			$key = $object['key'];
			$this->assertArrayNotHasKey($key, $keys, $key.' is declared once');
			$keys[$key] = true;

			$this->assertSame('stackiq', $object['register'], $key);
			$this->assertContains($object['schema'], $stackiq, $key.' targets a schema of the stackiq register');
			$schema = $schemas[$object['schema']];

			foreach (($schema['required'] ?? []) as $required) {
				$this->assertArrayHasKey($required, $object['data'], $key.' carries required '.$required);
			}

			foreach ($object['data'] as $field => $value) {
				$this->assertArrayHasKey($field, $schema['properties'], $key.'.'.$field.' is declared on '.$object['schema']);
				$enum = ($schema['properties'][$field]['enum'] ?? null);
				if ($enum !== null) {
					$this->assertContains($value, $enum, $key.'.'.$field);
				}
			}
		}
	}//end testEveryObjectFitsItsSchema()

	public function testReferencesPointBackAndClientsComeFromPipelinq(): void {
		$declared = [];
		foreach ($this->set()['objects'] as $object) {
			$raw = (string) json_encode($object['data'], JSON_UNESCAPED_UNICODE);
			preg_match_all('/\{\{object:([^.}]+)\.id\}\}/', $raw, $refs);
			foreach ($refs[1] as $ref) {
				$this->assertArrayHasKey($ref, $declared, $object['key'].' refers to '.$ref.' declared before it');
			}

			preg_match_all('/\{\{([a-z]+):/', $raw, $kinds);
			foreach ($kinds[1] as $kind) {
				$this->assertContains($kind, ['cast', 'date', 'datetime', 'object', 'lookup'], $object['key']);
			}

			$this->assertStringNotContainsString('@', (string) preg_replace('/\{\{[^{}]+\}\}/', '', $raw), $object['key'].' holds no mail address');

			$lookup = $object['lookups']['client'];
			$this->assertSame('pipelinq', $lookup['register'], $object['key']);
			$this->assertSame('client', $lookup['schema'], $object['key']);
			$this->assertMatchesRegularExpression('/^\{\{cast:(zuiddrecht|veldhuis|noorderwaard)\.identifier\}\}$/', $lookup['where']['customerNumber']);
			$this->assertSame('{{lookup:client}}', $object['data']['client'], $object['key'].' stores its client');

			$declared[$object['key']] = true;
		}
	}//end testReferencesPointBackAndClientsComeFromPipelinq()

	public function testTheBoardsThreeEnvironments(): void {
		$environments = $this->objectsOf('clientEnvironment');
		$this->assertSame(['cd-env-zuiddrecht', 'cd-env-veldhuis', 'cd-env-noorderwaard'], array_keys($environments));

		$zuiddrecht = $environments['cd-env-zuiddrecht'];
		$this->assertSame(['zuiddrecht.conduction.cloud', 'instance', '31.0.4', 'Procolix'], [$zuiddrecht['host'], $zuiddrecht['kind'], $zuiddrecht['nextcloudVersion'], $zuiddrecht['hostingParty']]);
		$this->assertCount(7, $zuiddrecht['apps']);
		$this->assertSame([212, 141], [$zuiddrecht['usersTotal'], $zuiddrecht['usersActiveToday']]);

		$veldhuis = $environments['cd-env-veldhuis'];
		$this->assertSame(['cloud.veldhuis.nl', 'self-hosted', 'self-report'], [$veldhuis['host'], $veldhuis['kind'], $veldhuis['source']]);

		$noorderwaard = $environments['cd-env-noorderwaard'];
		$this->assertSame(['noorderwaard.commonground.nu', 'platform', 'test.noorderwaard.commonground.nu'], [$noorderwaard['host'], $noorderwaard['kind'], $noorderwaard['testHost']]);
		// A commonground.nu surface never names an operator or hosting partner.
		$this->assertArrayNotHasKey('hostingParty', $noorderwaard);

		foreach ($environments as $key => $environment) {
			$this->assertSame('active', $environment['status'], $key);
			// The environment page's Versie column reads each app's installed version (board conduction/PtEnvironment).
			foreach ($environment['apps'] as $app) {
				$this->assertNotSame(expected: '', actual: (string) ($app['installedVersion'] ?? ''), message: $key.' '.$app['appId']);
			}
		}
	}//end testTheBoardsThreeEnvironments()

	/**
	 * Pipelinq's ticket T-2026-0880 is linked to Veldhuis's environment from this side of the install order.
	 */
	public function testTheVeldhuisTicketIsLinkedToItsEnvironment(): void {
		$set     = $this->set();
		$changes = $set['changes'] ?? [];
		$this->assertCount(1, $changes);

		$change = $changes[0];
		$this->assertSame(['pipelinq', 'ticket', ['reference' => 'T-2026-0880']], [$change['register'], $change['schema'], $change['where']]);
		$this->assertTrue($change['optional']);
		$this->assertSame(['environment' => '{{object:cd-env-veldhuis.id}}'], $change['set']);
		$this->assertArrayHasKey('cd-env-veldhuis', $this->objectsOf('clientEnvironment'), 'the environment the change points at is declared in this fragment');
	}//end testTheVeldhuisTicketIsLinkedToItsEnvironment()

	public function testAvailabilityMatchesTheBoards(): void {
		$days = $this->objectsOf('availabilityDay');
		$down = ['zd' => 0, 'nw' => 0];
		$all  = ['zd' => 0, 'nw' => 0];
		foreach ($days as $key => $day) {
			$which         = substr($key, 7, 2);
			$down[$which] += $day['downMinutes'];
			$all[$which]  += 1;
		}

		// PtEnvironment: 99,88% over 30 days; PtStart: 99,98% this month.
		$this->assertSame(30, $all['zd']);
		$this->assertSame('99.88', number_format(100 - (100 * $down['zd'] / ($all['zd'] * 1440)), 2));
		$this->assertSame('99.98', number_format(100 - (100 * $down['nw'] / ($all['nw'] * 1440)), 2));
	}//end testAvailabilityMatchesTheBoards()
}//end class
