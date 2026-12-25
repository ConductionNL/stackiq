<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Environment\EnvironmentProbeImport;
use OCA\Stackiq\Service\Environment\ProbeAddressGuard;
use OCA\Stackiq\Service\Environment\ProbeCheck;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Importing the same list twice: the first import creates the environments with
 * their probes, the second reports them unchanged; a refused URL is reported.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
 */
class EnvironmentProbeImportTest extends TestCase {

	/** @var array<string, array<string, mixed>> */
	private array $store = [];

	/** @var list<array{object: array, uuid: string|null}> */
	private array $saves = [];

	private function entity(string $uuid, array $object): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($object);
		return $entity;
	}//end entity()

	private function importer(): EnvironmentProbeImport {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(function (): array {
			$rows = [];
			foreach ($this->store as $uuid => $object) {
				$rows[] = $this->entity(uuid: $uuid, object: $object);
			}

			return ['results' => $rows];
		});
		$objects->method('saveObject')->willReturnCallback(function (array $object, ObjectSaveOptions $options): ObjectEntityInterface {
			$uuid               = ($options->uuid ?? 'env-'.(count($this->store) + 1));
			$this->store[$uuid] = $object;
			$this->saves[]      = ['object' => $object, 'uuid' => $options->uuid];
			return $this->entity(uuid: $uuid, object: $object);
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new EnvironmentProbeImport(
			container: $container,
			guard: new ProbeAddressGuard(resolver: static fn (string $host): array => ($host === 'intern.example.nl' ? ['10.0.0.9'] : ['145.131.10.20'])),
			check: new ProbeCheck()
		);
	}//end importer()

	private function list(): array {
		return [
			['name' => 'Zuiddrecht', 'url' => 'https://Zuiddrecht.commonground.nu/status.php', 'interval' => 60, 'paused' => false],
			['name' => 'WOO Zuiddrecht', 'url' => 'https://woo.zuiddrecht.nl/', 'interval' => 300, 'paused' => false],
			['name' => 'Oud', 'url' => 'https://oud.commonground.nu/status.php', 'interval' => 60, 'paused' => true],
			['name' => 'Intern', 'url' => 'https://intern.example.nl/status.php'],
		];
	}//end list()

	public function testImportingTheSameListTwice(): void {
		$importer = $this->importer();
		$first    = $importer->import(monitors: $this->list());
		$this->assertSame(['created' => 3, 'updated' => 0, 'unchanged' => 0, 'refused' => [['url' => 'https://intern.example.nl/status.php', 'reason' => 'private address']]], $first);

		$created = array_column($this->saves, 'object');
		$this->assertSame(
			['source' => 'probe', 'status' => 'active', 'name' => 'Zuiddrecht', 'host' => 'zuiddrecht.commonground.nu', 'kind' => 'instance', 'probe' => ['url' => 'https://zuiddrecht.commonground.nu/status.php', 'intervalSeconds' => 60, 'paused' => false]],
			$created[0]
		);
		$this->assertSame('website', $created[1]['kind']);
		$this->assertTrue($created[2]['probe']['paused']);
		$this->assertArrayNotHasKey('client', $created[0]);

		$second = $importer->import(monitors: $this->list());
		$this->assertSame(['created' => 0, 'updated' => 0, 'unchanged' => 3], array_slice($second, 0, 3, true));
		$this->assertCount(3, $this->saves, 'the second import saves nothing');
	}//end testImportingTheSameListTwice()

	public function testAChangedIntervalUpdatesTheFoundEnvironmentAndKeepsItsFields(): void {
		$this->store = ['env-a' => ['name' => 'Zuiddrecht', 'host' => 'zuiddrecht.commonground.nu', 'kind' => 'instance', 'status' => 'active', 'client' => 'client-1']];
		$report      = $this->importer()->import(monitors: [['name' => 'Zuiddrecht', 'url' => 'https://zuiddrecht.commonground.nu/status.php', 'interval' => 120]]);
		$this->assertSame(1, $report['updated']);
		$this->assertSame('env-a', $this->saves[0]['uuid']);
		$this->assertSame('client-1', $this->saves[0]['object']['client']);
		$this->assertSame('active', $this->saves[0]['object']['status']);
		$this->assertSame(120, $this->saves[0]['object']['probe']['intervalSeconds']);
	}//end testAChangedIntervalUpdatesTheFoundEnvironmentAndKeepsItsFields()

	public function testAnUpdateKeepsTheProbeSettingsTheImportDoesNotCarry(): void {
		$this->store = ['env-a' => ['name' => 'Zuiddrecht', 'host' => 'zuiddrecht.commonground.nu', 'kind' => 'instance', 'status' => 'active', 'probe' => ['url' => 'https://zuiddrecht.commonground.nu/status.php', 'intervalSeconds' => 60, 'allowHttp' => true]]];
		$this->importer()->import(monitors: [['name' => 'Zuiddrecht', 'url' => 'https://zuiddrecht.commonground.nu/status.php', 'interval' => 120]]);
		$this->assertTrue($this->saves[0]['object']['probe']['allowHttp']);
		$this->assertSame(120, $this->saves[0]['object']['probe']['intervalSeconds']);
	}//end testAnUpdateKeepsTheProbeSettingsTheImportDoesNotCarry()

	public function testARunningProbeIsActiveAndAPausedOneIsPlanned(): void {
		$this->importer()->import(monitors: $this->list());
		$created = array_column($this->saves, 'object');
		$this->assertSame('active', $created[0]['status'], 'not paused');
		$this->assertSame('active', $created[1]['status'], 'not paused');
		$this->assertSame('planned', $created[2]['status'], 'paused');
	}//end testARunningProbeIsActiveAndAPausedOneIsPlanned()

	public function testAnUpdateKeepsTheStatusAPersonSet(): void {
		$this->store = ['env-a' => ['name' => 'Zuiddrecht', 'host' => 'zuiddrecht.commonground.nu', 'kind' => 'instance', 'status' => 'planned']];
		$this->importer()->import(monitors: [['name' => 'Zuiddrecht', 'url' => 'https://zuiddrecht.commonground.nu/status.php', 'interval' => 60, 'paused' => false]]);
		$this->assertSame('env-a', $this->saves[0]['uuid']);
		$this->assertSame('planned', $this->saves[0]['object']['status']);
	}//end testAnUpdateKeepsTheStatusAPersonSet()

	public function testAPreviewSavesNothing(): void {
		$report = $this->importer()->preview(monitors: $this->list());
		$this->assertSame(3, $report['created']);
		$this->assertSame([], $this->saves);
	}//end testAPreviewSavesNothing()

	public function testAPortAndQueryAreKeptAndSchemeAndHostLowerCased(): void {
		$report = $this->importer()->import(monitors: [['name' => 'Health', 'url' => ' HTTPS://Status.Zuiddrecht.nl:8443/health/?probe=1 ', 'interval' => 60]]);

		$this->assertSame(1, $report['created']);
		$this->assertSame('https://status.zuiddrecht.nl:8443/health?probe=1', $this->saves[0]['object']['probe']['url']);
		$this->assertSame('status.zuiddrecht.nl', $this->saves[0]['object']['host']);
		$this->assertSame('website', $this->saves[0]['object']['kind']);
	}//end testAPortAndQueryAreKeptAndSchemeAndHostLowerCased()
}//end class
