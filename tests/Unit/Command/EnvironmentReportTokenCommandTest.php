<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Command;

use OCA\Stackiq\Command\EnvironmentReportTokenCommand;
use OCA\Stackiq\Service\Environment\EnvironmentReportService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
 */
class EnvironmentReportTokenCommandTest extends TestCase {

	public function testPrintsTheTokenOnce(): void {
		$reports = $this->createMock(EnvironmentReportService::class);
		$reports->expects($this->once())->method('issueTokenAsAdmin')->with('env-1')->willReturn('env-1.secret');
		$tester = new CommandTester(new EnvironmentReportTokenCommand($reports));

		$this->assertSame(0, $tester->execute(['environment' => 'env-1']));
		$this->assertSame(1, substr_count($tester->getDisplay(), 'env-1.secret'));
	}//end testPrintsTheTokenOnce()

	public function testRefusesAnEnvironmentThatIsNotSelfHosted(): void {
		$reports = $this->createMock(EnvironmentReportService::class);
		$reports->method('issueTokenAsAdmin')->willReturn(null);
		$tester = new CommandTester(new EnvironmentReportTokenCommand($reports));

		$this->assertSame(1, $tester->execute(['environment' => 'env-2']));
		$this->assertStringContainsString('No environment with this id takes reports', $tester->getDisplay());
	}//end testRefusesAnEnvironmentThatIsNotSelfHosted()
}//end class
