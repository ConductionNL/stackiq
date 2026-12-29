<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use InvalidArgumentException;
use OCA\Stackiq\Service\Environment\BackupReport;
use OCA\Stackiq\Service\Environment\EnvironmentReportIntake;
use OCA\Stackiq\Service\Environment\EnvironmentReportService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests that a report is answered with the status its outcome calls for, and that only an unknown token throttles.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
class EnvironmentReportIntakeTest extends TestCase {
	/**
	 * @var EnvironmentReportService|MockObject
	 */
	private EnvironmentReportService|MockObject $reports;

	/**
	 * @var BackupReport|MockObject
	 */
	private BackupReport|MockObject $backups;

	/**
	 * @var LoggerInterface|MockObject
	 */
	private LoggerInterface|MockObject $logger;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reports = $this->createMock(EnvironmentReportService::class);
		$this->backups = $this->createMock(BackupReport::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The intake under test.
	 *
	 * @return EnvironmentReportIntake
	 */
	private function intake(): EnvironmentReportIntake {
		return new EnvironmentReportIntake($this->reports, $this->backups, $this->logger);
	}//end intake()

	/**
	 * A body reader that answers from an array and counts its calls.
	 *
	 * @param array<string, mixed> $body  The body.
	 * @param int                  $calls Counts the reads.
	 *
	 * @return callable
	 */
	private function param(array $body, int &$calls = 0): callable {
		return function (string $name) use ($body, &$calls) {
			$calls++;
			return ($body[$name] ?? null);
		};
	}//end param()

	/**
	 * An unknown token is refused with 401, throttles, and never reads the body.
	 *
	 * @return void
	 */
	public function testAnUnknownTokenIsRefusedAndThrottled(): void {
		$this->reports->method('environmentOf')->with('bad')->willReturn(null);
		$calls  = 0;
		$answer = $this->intake()->take('bad', $this->param([], $calls));
		$this->assertSame(401, $answer['status']);
		$this->assertTrue($answer['throttle']);
		$this->assertSame(0, $calls);
	}//end testAnUnknownTokenIsRefusedAndThrottled()

	/**
	 * A second report within the hour is answered 429 without throttling the token.
	 *
	 * @return void
	 */
	public function testASecondReportWithinTheHourIsTooSoon(): void {
		$this->reports->method('environmentOf')->willReturn('env-1');
		$this->reports->method('tooSoon')->willReturn(true);
		$this->reports->expects($this->never())->method('accept');
		$answer = $this->intake()->take('good', $this->param([]));
		$this->assertSame(429, $answer['status']);
		$this->assertFalse($answer['throttle']);
	}//end testASecondReportWithinTheHourIsTooSoon()

	/**
	 * A self-hosted client's versions are stored and the report time is answered.
	 *
	 * @return void
	 */
	public function testAReportStoresTheVersionsAndAnswersWhenItWasReported(): void {
		$this->reports->method('environmentOf')->willReturn('env-1');
		$this->reports->method('tooSoon')->willReturn(false);
		$this->reports->method('kindOf')->willReturn('self-hosted');
		$this->reports->expects($this->once())->method('accept')
			->with('env-1', '32.0.1', [['appId' => 'pipelinq']], $this->anything())
			->willReturn(['lastReportedAt' => '2026-12-28T10:00:00+00:00']);
		$answer = $this->intake()->take('good', $this->param(['nextcloudVersion' => '32.0.1', 'apps' => [['appId' => 'pipelinq']]]));
		$this->assertSame(200, $answer['status']);
		$this->assertSame(['reportedAt' => '2026-12-28T10:00:00+00:00'], $answer['body']);
		$this->assertFalse($answer['throttle']);
	}//end testAReportStoresTheVersionsAndAnswersWhenItWasReported()

	/**
	 * An instance reports its back-up and not its versions.
	 *
	 * @return void
	 */
	public function testAnInstanceReportsItsBackup(): void {
		$this->reports->method('environmentOf')->willReturn('env-2');
		$this->reports->method('tooSoon')->willReturn(false);
		$this->reports->method('kindOf')->willReturn('instance');
		$this->reports->expects($this->never())->method('accept');
		$this->backups->expects($this->once())->method('accept')->with('env-2', ['ok' => true], $this->anything())->willReturn([]);
		$answer = $this->intake()->take('good', $this->param(['backup' => ['ok' => true]]));
		$this->assertSame(200, $answer['status']);
		$this->assertArrayHasKey('reportedAt', $answer['body']);
	}//end testAnInstanceReportsItsBackup()

	/**
	 * A refused body is 400, a conflict is 409, and any other failure is a logged 500 without the cause in the answer.
	 *
	 * @return void
	 */
	public function testStoreFailuresMapToTheirStatus(): void {
		$this->reports->method('environmentOf')->willReturn('env-1');
		$this->reports->method('tooSoon')->willReturn(false);
		$this->reports->method('kindOf')->willReturn('self-hosted');
		$this->reports->method('accept')->willReturnOnConsecutiveCalls(
			$this->throwException(new InvalidArgumentException('apps must be a list')),
			$this->throwException(new RuntimeException('Environment is archived')),
			$this->throwException(new \LogicException('db password leaked'))
		);
		$this->logger->expects($this->once())->method('error');
		$intake = $this->intake();

		$bad = $intake->take('good', $this->param([]));
		$this->assertSame([400, ['error' => 'apps must be a list']], [$bad['status'], $bad['body']]);
		$conflict = $intake->take('good', $this->param([]));
		$this->assertSame([409, ['error' => 'Environment is archived']], [$conflict['status'], $conflict['body']]);
		$failed = $intake->take('good', $this->param([]));
		$this->assertSame([500, ['error' => 'The report could not be stored']], [$failed['status'], $failed['body']]);
	}//end testStoreFailuresMapToTheirStatus()

	/**
	 * Only staff may issue a token; an environment that takes no reports is 404; otherwise 201 with the token.
	 *
	 * @return void
	 */
	public function testIssuingATokenIsForStaffOnly(): void {
		$this->reports->method('issueToken')->willReturnMap([['env-1', 'secret-token'], ['gone', null]]);
		$intake = $this->intake();
		$this->assertSame(403, $intake->issue(false, 'env-1')['status']);
		$this->assertSame(404, $intake->issue(true, 'gone')['status']);
		$issued = $intake->issue(true, 'env-1');
		$this->assertSame([201, ['token' => 'secret-token']], [$issued['status'], $issued['body']]);
	}//end testIssuingATokenIsForStaffOnly()
}//end class
