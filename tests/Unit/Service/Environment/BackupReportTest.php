<?php

/**
 * BackupReport: which environments take a back-up report, and which times a
 * report may carry.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Environment\BackupReport;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use RuntimeException;

/**
 * Refusals of BackupReport::accept and BackupReport::clean.
 */
#[CoversClass(BackupReport::class)]
class BackupReportTest extends TestCase {

	private const ENV = '0b9a7c3e-1f2d-4e5a-8b6c-7d8e9f0a1b2c';

	/**
	 * A well-formed report.
	 *
	 * @var array<string, mixed>
	 */
	private const BACKUP = [
		'kind' => 'daily',
		'startedAt' => '2026-12-12T02:10:00+01:00',
		'finishedAt' => '2026-12-12T02:40:00+01:00',
		'result' => 'succeeded',
		'sizeBytes' => 1024,
	];

	/**
	 * A BackupReport whose object service answers find() with $find.
	 *
	 * @param \Closure $find    Answers find().
	 * @param int      $saves   Expected number of saveObject calls.
	 * @param int      $stamps  Expected number of last-report writes.
	 *
	 * @return BackupReport
	 */
	private function report(\Closure $find, int $saves, int $stamps): BackupReport {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback($find);
		$objects->expects($this->exactly($saves))->method('saveObject');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->exactly($stamps))->method('setValueInt');

		return new BackupReport(container: $container, appConfig: $config);
	}

	/**
	 * A stored environment row of the given kind.
	 *
	 * @param string $kind Environment kind.
	 *
	 * @return ObjectEntityInterface
	 */
	private function row(string $kind): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getObject')->willReturn(['kind' => $kind, 'client' => 'c-1']);

		return $entity;
	}

	/**
	 * The report time.
	 *
	 * @return DateTimeImmutable
	 */
	private static function now(): DateTimeImmutable {
		return new DateTimeImmutable('2026-12-12T09:00:00+01:00');
	}

	/**
	 * An environment that cannot be read (lookup throws) takes no report and nothing is written.
	 *
	 * @return void
	 */
	public function testAnUnreadableEnvironmentTakesNoReport(): void {
		$report = $this->report(find: static function () {
			throw new \RuntimeException('not found');
		}, saves: 0, stamps: 0);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The environment does not take back-up reports');
		$report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());
	}

	/**
	 * The environment is read by its id from the environment schema, without RBAC or multitenancy.
	 *
	 * @return void
	 */
	public function testTheEnvironmentIsReadByIdWithoutRbacOrMultitenancy(): void {
		$seen = [];
		$report = $this->report(
			find: static function (mixed $id, mixed $options = null, bool $_rbac = true, bool $_multitenancy = true) use (&$seen) {
				$seen = [$id, $options->register, $options->schema, $_rbac, $_multitenancy];
				return null;
			},
			saves: 0,
			stamps: 0
		);

		try {
			$report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());
		} catch (RuntimeException) {
			// The environment is gone: only what was asked for matters here.
		}

		$this->assertSame([self::ENV, 'stackiq', 'clientEnvironment', false, false], $seen);
	}

	/**
	 * A deleted environment (find returns null) takes no report.
	 *
	 * @return void
	 */
	public function testAGoneEnvironmentTakesNoReport(): void {
		$report = $this->report(find: static fn () => null, saves: 0, stamps: 0);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The environment does not take back-up reports');
		$report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());
	}

	/**
	 * An environment that is not an instance (a hosted one) takes no report.
	 *
	 * @return void
	 */
	public function testANonInstanceEnvironmentTakesNoReport(): void {
		$report = $this->report(find: fn () => $this->row(kind: 'hosted'), saves: 0, stamps: 0);

		$this->expectException(RuntimeException::class);
		$report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());
	}

	/**
	 * A self-hosted environment is refused, with nothing stored and no last-report stamp.
	 *
	 * @return void
	 */
	public function testASelfHostedEnvironmentIsRefusedAndNothingIsStored(): void {
		$report = $this->report(find: fn () => $this->row(kind: 'self-hosted'), saves: 0, stamps: 0);

		$this->expectException(RuntimeException::class);
		$report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());
	}//end testASelfHostedEnvironmentIsRefusedAndNothingIsStored()

	/**
	 * An instance takes the report: one backupRun, one check, one last-report stamp.
	 *
	 * @return void
	 */
	public function testAnInstanceTakesTheReport(): void {
		$report = $this->report(find: fn () => $this->row(kind: 'instance'), saves: 2, stamps: 1);

		$run = $report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());

		$this->assertSame(self::ENV, $run['environment']);
		$this->assertSame('c-1', $run['client']);
		$this->assertSame('2026-12-12T02:40:00+01:00', $run['finishedAt']);
	}

	/**
	 * A date-time that matches the pattern but is not a real date (month 99) is refused.
	 *
	 * @return void
	 */
	public function testAnImpossibleStartedAtIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('backup.startedAt must be a past date-time');
		BackupReport::clean(backup: ['startedAt' => '2026-99-99T02:10:00Z', 'result' => 'failed'], now: self::now());
	}

	/**
	 * A finishedAt before startedAt is refused.
	 *
	 * @return void
	 */
	public function testAFinishBeforeTheStartIsRefused(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('backup.finishedAt must be a date-time between startedAt and now');
		BackupReport::clean(
			backup: ['startedAt' => '2026-12-12T02:10:00+01:00', 'finishedAt' => '2026-12-12T01:00:00+01:00', 'result' => 'failed'],
			now: self::now()
		);
	}

	/**
	 * The run lands in backupRun and its check in environmentCheck under the environment's own check id.
	 *
	 * @return void
	 */
	public function testTheRunAndItsCheckAreSavedInTheirOwnSchemas(): void {
		$saved   = [];
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturn($this->row(kind: 'instance'));
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, $options) use (&$saved): ObjectEntityInterface {
				$saved[] = ['schema' => $options->target->schema, 'uuid' => $options->uuid, 'client' => ($object['client'] ?? null)];

				return $this->createMock(ObjectEntityInterface::class);
			}
		);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$report = new BackupReport(container: $container, appConfig: $this->createMock(IAppConfig::class));

		$report->accept(environment: self::ENV, backup: self::BACKUP, now: self::now());

		$this->assertSame(['backupRun', 'environmentCheck'], array_column($saved, 'schema'));
		$this->assertNull($saved[0]['uuid']);
		$this->assertNotNull($saved[1]['uuid']);
		$this->assertSame(['c-1', 'c-1'], array_column($saved, 'client'));
	}

	/**
	 * A database back-up keeps its kind, an absent kind is daily, an unknown kind and a list are refused.
	 *
	 * @return void
	 */
	public function testTheKindIsKeptDefaultedOrRefused(): void {
		$start = ['startedAt' => '2026-12-12T02:10:00+01:00', 'result' => 'succeeded'];

		$this->assertSame('database', BackupReport::clean(backup: ($start + ['kind' => 'database']), now: self::now())['kind']);
		$this->assertSame('daily', BackupReport::clean(backup: $start, now: self::now())['kind']);

		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('backup.kind must be one of');
		BackupReport::clean(backup: ($start + ['kind' => 'weekly']), now: self::now());
	}

	/**
	 * A list is not a back-up object.
	 *
	 * @return void
	 */
	public function testAListIsNotABackupObject(): void {
		$this->expectException(InvalidArgumentException::class);
		$this->expectExceptionMessage('backup must be an object');
		BackupReport::clean(backup: ['2026-12-12T02:10:00+01:00', 'succeeded'], now: self::now());
	}
}
