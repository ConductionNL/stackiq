<?php

/**
 * Tests for the demo data service when its shipped descriptor cannot be read.
 *
 * The call that fails here does not fail on a healthy disk, so the test
 * reaches the branch through the namespaced function shadows
 * (tests/Unit/Support/function-shadows.php).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\DemoDataService;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

#[CoversClass(\OCA\Stackiq\Service\DemoDataService::class)]
#[CoversClass(\DemoDataService::class)]
class DemoDataServiceUnreadableDescriptorTest extends TestCase {

	/**
	 * The fake app directory.
	 *
	 * @var string
	 */
	private string $appPath;

	/**
	 * The descriptor in the fake app directory.
	 *
	 * @var string
	 */
	private string $descriptor;

	/**
	 * A fake app directory that ships a valid descriptor, which then cannot be read.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->appPath = sys_get_temp_dir() . '/stackiq-demo-unreadable-' . bin2hex(random_bytes(4));
		mkdir($this->appPath . '/lib/Settings', 0777, true);
		$this->descriptor = $this->appPath . '/lib/Settings/stackiq_mock_register.json';
		file_put_contents($this->descriptor, '{"components":{"objects":[{"@self":{"schema":"a"}}]}}');
		$descriptor = $this->descriptor;
		FunctionShadow::override(
			'file_get_contents',
			static fn (array $args, callable $real): string|false => ($args[0] === $descriptor) ? false : $real(...$args)
		);
	}//end setUp()

	/**
	 * Drop the override and the fake app directory.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		unlink($this->descriptor);
		rmdir($this->appPath . '/lib/Settings');
		rmdir($this->appPath . '/lib');
		rmdir($this->appPath);
		parent::tearDown();
	}//end tearDown()

	/**
	 * The service over the fake app directory, with an importer that must never be reached.
	 *
	 * @return DemoDataService
	 */
	private function service(): DemoDataService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getAppPath')->willReturn($this->appPath);
		$appManager->method('getAppVersion')->willReturn('1.2.3');
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		return new DemoDataService(
			$appManager,
			$container,
			$this->createMock(LoggerInterface::class),
			$this->createMock(ITimeFactory::class)
		);
	}//end service()

	/**
	 * install() names the descriptor it could not read and imports nothing.
	 *
	 * @return void
	 */
	public function testInstallRefusesADescriptorThatCannotBeRead(): void {
		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('The demo dataset could not be read: ' . $this->descriptor);

		$this->service()->install();
	}//end testInstallRefusesADescriptorThatCannotBeRead()

	/**
	 * The wizard offers only "None" when the shipped descriptor cannot be read.
	 *
	 * @return void
	 */
	public function testTheWizardOffersOnlyNoneForAnUnreadableDescriptor(): void {
		$service = $this->service();

		self::assertTrue($service->isAvailable());
		self::assertSame(['none'], array_column($service->listChoices(), 'id'));
	}//end testTheWizardOffersOnlyNoneForAnUnreadableDescriptor()
}//end class
