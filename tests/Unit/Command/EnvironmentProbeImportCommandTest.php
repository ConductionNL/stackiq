<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Command;

use OCA\Stackiq\Command\EnvironmentProbeImportCommand;
use OCA\Stackiq\Service\Environment\EnvironmentProbeImport;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The occ import reads a JSON array of monitors, imports it (or only previews
 * it on --dry-run) and prints the counts and the refused rows.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
 */
class EnvironmentProbeImportCommandTest extends TestCase {

	private string $file;

	protected function setUp(): void {
		$this->file = tempnam(sys_get_temp_dir(), 'probes');
		file_put_contents($this->file, json_encode([['name' => 'Zuiddrecht', 'url' => 'https://zuiddrecht.commonground.nu/status.php', 'interval' => 60, 'paused' => false]]));
	}//end setUp()

	protected function tearDown(): void {
		unlink($this->file);
	}//end tearDown()

	public function testTheListIsImportedAndTheCountsPrinted(): void {
		$importer = $this->createMock(EnvironmentProbeImport::class);
		$importer->expects($this->once())->method('import')->willReturn(['created' => 1, 'updated' => 0, 'unchanged' => 0, 'refused' => [['url' => 'https://10.0.0.1/', 'reason' => 'private address']]]);
		$importer->expects($this->never())->method('preview');

		$tester = new CommandTester(new EnvironmentProbeImportCommand(importer: $importer));
		$this->assertSame(0, $tester->execute(['file' => $this->file]));
		$this->assertStringContainsString('created 1, updated 0, unchanged 0, refused 1', $tester->getDisplay());
		$this->assertStringContainsString('refused https://10.0.0.1/: private address', $tester->getDisplay());
	}//end testTheListIsImportedAndTheCountsPrinted()

	public function testADryRunOnlyPreviews(): void {
		$importer = $this->createMock(EnvironmentProbeImport::class);
		$importer->expects($this->never())->method('import');
		$importer->expects($this->once())->method('preview')->willReturn(['created' => 1, 'updated' => 0, 'unchanged' => 0, 'refused' => []]);

		$tester = new CommandTester(new EnvironmentProbeImportCommand(importer: $importer));
		$this->assertSame(0, $tester->execute(['file' => $this->file, '--dry-run' => true]));
		$this->assertStringContainsString('nothing was saved', $tester->getDisplay());
	}//end testADryRunOnlyPreviews()

	public function testAFileThatIsNoListIsRefused(): void {
		file_put_contents($this->file, '{"url": "https://a.example.nl/"}');
		$tester = new CommandTester(new EnvironmentProbeImportCommand(importer: $this->createMock(EnvironmentProbeImport::class)));
		$this->assertSame(1, $tester->execute(['file' => $this->file]));
	}//end testAFileThatIsNoListIsRefused()
}//end class
