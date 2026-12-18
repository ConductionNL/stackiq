<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\EnvironmentProbeImportController;
use OCA\Stackiq\Service\Environment\EnvironmentProbeImport;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * The import endpoint is for stackiq's admins, imports or previews a list, and
 * refuses a body that is no list.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
 */
class EnvironmentProbeImportControllerTest extends TestCase {

	private const LIST = [['name' => 'Zuiddrecht', 'url' => 'https://zuiddrecht.commonground.nu/status.php', 'interval' => 60, 'paused' => false]];

	private function controller(EnvironmentProbeImport $importer): EnvironmentProbeImportController {
		return new EnvironmentProbeImportController(request: $this->createMock(IRequest::class), importer: $importer, logger: $this->createMock(LoggerInterface::class));
	}//end controller()

	public function testOnlyStackiqAdminsMayImport(): void {
		$attributes = (new ReflectionMethod(EnvironmentProbeImportController::class, 'import'))->getAttributes(AuthorizedAdminSetting::class);
		$this->assertCount(1, $attributes);
	}//end testOnlyStackiqAdminsMayImport()

	public function testAListIsImported(): void {
		$importer = $this->createMock(EnvironmentProbeImport::class);
		$importer->expects($this->once())->method('import')->with(self::LIST)->willReturn(['created' => 1, 'updated' => 0, 'unchanged' => 0, 'refused' => []]);
		$response = $this->controller(importer: $importer)->import(monitors: self::LIST);
		$this->assertSame(200, $response->getStatus());
		$this->assertSame(1, $response->getData()['created']);
	}//end testAListIsImported()

	public function testAPreviewSavesNothing(): void {
		$importer = $this->createMock(EnvironmentProbeImport::class);
		$importer->expects($this->never())->method('import');
		$importer->expects($this->once())->method('preview')->willReturn(['created' => 1, 'updated' => 0, 'unchanged' => 0, 'refused' => []]);
		$this->assertSame(200, $this->controller(importer: $importer)->import(monitors: self::LIST, mode: 'preview')->getStatus());
	}//end testAPreviewSavesNothing()

	public function testABodyThatIsNoListIsRefused(): void {
		$importer = $this->createMock(EnvironmentProbeImport::class);
		$importer->expects($this->never())->method('import');
		$this->assertSame(400, $this->controller(importer: $importer)->import(monitors: [])->getStatus());
		$this->assertSame(400, $this->controller(importer: $importer)->import(monitors: ['url' => 'https://a.example.nl/'])->getStatus());
	}//end testABodyThatIsNoListIsRefused()

	public function testAFailedImportAnswers500(): void {
		$importer = $this->createMock(EnvironmentProbeImport::class);
		$importer->method('import')->willThrowException(new RuntimeException('database gone'));
		$this->assertSame(500, $this->controller(importer: $importer)->import(monitors: self::LIST)->getStatus());
	}//end testAFailedImportAnswers500()
}//end class
