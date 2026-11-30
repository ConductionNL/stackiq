<?php

/**
 * The daily count of the overdue applications.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\StandardsOverdueJob;
use OCA\Stackiq\Kernel\Contracts\ModuleComplianceServiceInterface;
use OCA\Stackiq\Service\StandardsOverdueRecord;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * @covers \OCA\Stackiq\BackgroundJob\StandardsOverdueJob
 */
final class StandardsOverdueJobTest extends TestCase {

	/**
	 * What the job wrote.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Run the job's protected run() over a compliance service and the installed apps.
	 *
	 * @param ModuleComplianceServiceInterface $compliance The bulk sync.
	 * @param array<string>                    $apps       The installed apps.
	 * @param LoggerInterface                  $logger     The logger.
	 *
	 * @return StandardsOverdueJob
	 */
	private function runJob(ModuleComplianceServiceInterface $compliance, array $apps, LoggerInterface $logger): StandardsOverdueJob {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[$key] = $value;
				return true;
			}
		);
		$appManager = $this->createMock(originalClassName: IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($apps);

		$job = new StandardsOverdueJob(
			timeFactory: $this->createMock(originalClassName: ITimeFactory::class),
			compliance: $compliance,
			record: new StandardsOverdueRecord(config: $config),
			appManager: $appManager,
			logger: $logger
		);
		(new ReflectionMethod(objectOrMethod: $job, method: 'run'))->invoke($job, null);

		return $job;
	}//end runJob()

	/**
	 * The job runs a dry run once a day and keeps its count.
	 *
	 * @return void
	 */
	public function testTheDailyDryRunKeepsTheCount(): void {
		$compliance = $this->createMock(originalClassName: ModuleComplianceServiceInterface::class);
		$compliance->expects($this->once())->method('bulkSyncModuleStandards')->with(true)->willReturn(['modulesUpdated' => 17, 'errors' => []]);

		$job = $this->runJob(compliance: $compliance, apps: ['openregister', 'stackiq'], logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: 86400, actual: $job->getInterval());
		$this->assertSame(expected: 17, actual: json_decode($this->written[StandardsOverdueRecord::CONFIG_KEY], true)['overdue']);
	}//end testTheDailyDryRunKeepsTheCount()

	/**
	 * Without OpenRegister nothing runs; a failure is logged and keeps the last count.
	 *
	 * @return void
	 */
	public function testNoOpenRegisterOrAFailureWritesNothing(): void {
		$never = $this->createMock(originalClassName: ModuleComplianceServiceInterface::class);
		$never->expects($this->never())->method('bulkSyncModuleStandards');
		$this->runJob(compliance: $never, apps: ['stackiq'], logger: $this->createMock(originalClassName: LoggerInterface::class));

		$failing = $this->createMock(originalClassName: ModuleComplianceServiceInterface::class);
		$failing->method('bulkSyncModuleStandards')->willThrowException(new RuntimeException('register down'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');
		$this->runJob(compliance: $failing, apps: ['openregister'], logger: $logger);

		$this->assertSame(expected: [], actual: $this->written);
	}//end testNoOpenRegisterOrAFailureWritesNothing()
}//end class
