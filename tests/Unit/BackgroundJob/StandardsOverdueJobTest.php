<?php

/**
 * The daily count of the overdue applications.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\StandardsOverdueJob;
use OCA\Stackiq\Service\ModuleStandardsPreview;
use OCA\Stackiq\Service\StandardsOverdueRecord;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

#[CoversClass(\OCA\Stackiq\BackgroundJob\StandardsOverdueJob::class)]
#[UsesClass(\OCA\Stackiq\Service\StandardsOverdueRecord::class)]
#[UsesClass(\OCA\Stackiq\Service\AppConfigJson::class)]
final class StandardsOverdueJobTest extends TestCase {

	/**
	 * What the job wrote.
	 *
	 * @var array<string, string>
	 */
	private array $written = [];

	/**
	 * Run the job's protected run() over a preview.
	 *
	 * @param ModuleStandardsPreview $preview The bulk sync as a dry run.
	 * @param LoggerInterface        $logger  The logger.
	 *
	 * @return StandardsOverdueJob
	 */
	private function runJob(ModuleStandardsPreview $preview, LoggerInterface $logger): StandardsOverdueJob {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->written[$key] = $value;
				return true;
			}
		);
		$job = new StandardsOverdueJob(
			timeFactory: $this->createMock(originalClassName: ITimeFactory::class),
			preview: $preview,
			record: new StandardsOverdueRecord(config: $config),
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
		$preview = $this->createMock(originalClassName: ModuleStandardsPreview::class);
		$preview->expects($this->once())->method('bulkSyncModuleStandards')->willReturn(['modulesUpdated' => 17, 'errors' => []]);

		$job = $this->runJob(preview: $preview, logger: $this->createMock(originalClassName: LoggerInterface::class));

		$this->assertSame(expected: 86400, actual: $job->getInterval());
		$this->assertSame(expected: 17, actual: json_decode($this->written[StandardsOverdueRecord::CONFIG_KEY], true)['overdue']);
	}//end testTheDailyDryRunKeepsTheCount()

	/**
	 * A failure (no OpenRegister, no register) is logged and keeps the last count.
	 *
	 * @return void
	 */
	public function testAFailureWritesNothing(): void {
		$failing = $this->createMock(originalClassName: ModuleStandardsPreview::class);
		$failing->method('bulkSyncModuleStandards')->willThrowException(new RuntimeException('ObjectService not available'));
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning');

		$this->runJob(preview: $failing, logger: $logger);

		$this->assertSame(expected: [], actual: $this->written);
	}//end testAFailureWritesNothing()
}//end class
