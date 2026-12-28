<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\ProbeCheck;
use OCA\Stackiq\Service\Environment\ProbeSchedule;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Only due, unpaused probes of environments no integriq feed covers are taken,
 * oldest result first.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeScheduleTest extends TestCase {

	private function entity(string $uuid, array $object): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($object);
		return $entity;
	}//end entity()

	private function schedule(array $environments, array $checks): ProbeSchedule {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(function (array $query) use ($environments, $checks): array {
			if ($query['@self']['schema'] === 'environmentCheck') {
				return ['results' => $checks];
			}

			return ['results' => $environments];
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new ProbeSchedule(container: $container, check: new ProbeCheck(), logger: $this->createMock(LoggerInterface::class));
	}//end schedule()

	public function testOnlyDueProbesAreTakenOldestFirst(): void {
		$probe = ['url' => 'https://a.example.nl/status.php', 'intervalSeconds' => 60];
		$schedule = $this->schedule(
			environments: [
				$this->entity(uuid: 'recent', object: ['probe' => $probe]),
				$this->entity(uuid: 'old', object: ['probe' => $probe]),
				$this->entity(uuid: 'never', object: ['probe' => $probe]),
				$this->entity(uuid: 'paused', object: ['probe' => ['paused' => true] + $probe]),
				$this->entity(uuid: 'no-probe', object: ['name' => 'Zonder probe']),
				$this->entity(uuid: 'integriq', object: ['probe' => $probe, 'source' => 'instance', 'sourceRef' => 'src-1']),
				$this->entity(uuid: 'older', object: ['probe' => $probe]),
			],
			checks: [
				$this->entity(uuid: 'c1', object: ['environment' => 'recent', 'service' => 'workplace', 'checkedAt' => '2026-12-18T09:11:40+00:00']),
				$this->entity(uuid: 'c2', object: ['environment' => 'old', 'service' => 'workplace', 'checkedAt' => '2026-12-18T09:10:00+00:00']),
				$this->entity(uuid: 'c3', object: ['environment' => 'older', 'service' => 'workplace', 'checkedAt' => '2026-12-18T09:05:00+00:00']),
			]
		);

		$due = $schedule->due(now: new DateTimeImmutable('2026-12-18T09:12:00+00:00'));
		$this->assertSame(['never', 'older', 'old'], array_column($due, 'uuid'));
	}//end testOnlyDueProbesAreTakenOldestFirst()

	public function testTheNewestCheckWinsAndIsReadFirst(): void {
		$probe = ['url' => 'https://a.example.nl/status.php', 'intervalSeconds' => 60];
		$orders = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturnCallback(function (array $query) use ($probe, &$orders): array {
			if ($query['@self']['schema'] === 'environmentCheck') {
				$orders[] = $query['_order'] ?? null;
				return ['results' => [
					$this->entity(uuid: 'c2', object: ['environment' => 'e1', 'service' => 'workplace', 'checkedAt' => '2026-12-18T09:11:50+00:00']),
					$this->entity(uuid: 'c1', object: ['environment' => 'e1', 'service' => 'workplace', 'checkedAt' => '2026-12-18T08:00:00+00:00']),
				]];
			}

			return ['results' => [$this->entity(uuid: 'e1', object: ['probe' => $probe])]];
		});
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$schedule = new ProbeSchedule(container: $container, check: new ProbeCheck(), logger: $this->createMock(LoggerInterface::class));

		$due = $schedule->due(now: new DateTimeImmutable('2026-12-18T09:12:00+00:00'));

		$this->assertSame([['checkedAt' => 'DESC']], $orders);
		$this->assertSame([], $due, 'the newest check is ten seconds old, so the probe is not due');
	}//end testTheNewestCheckWinsAndIsReadFirst()

	public function testOneRunTakesAtMostTwenty(): void {
		$environments = [];
		for ($i = 0; $i < 25; $i++) {
			$environments[] = $this->entity(uuid: 'env-'.$i, object: ['probe' => ['url' => 'https://e'.$i.'.example.nl/']]);
		}

		$this->assertCount(ProbeSchedule::PER_RUN, $this->schedule(environments: $environments, checks: [])->due(now: new DateTimeImmutable()));
	}//end testOneRunTakesAtMostTwenty()

	public function testAReadThatFailsIsLoggedAndNothingIsDue(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willThrowException(new \RuntimeException('register missing'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->atLeastOnce())->method('warning')->with($this->stringContains('could not read'), $this->arrayHasKey('error'));

		$schedule = new ProbeSchedule(container: $container, check: new ProbeCheck(), logger: $logger);

		$this->assertSame([], $schedule->due(now: new DateTimeImmutable('2026-12-18T09:12:00+00:00')));
	}//end testAReadThatFailsIsLoggedAndNothingIsDue()
}//end class
