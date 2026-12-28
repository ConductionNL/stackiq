<?php

/**
 * Tests for the health and metrics factories when OpenRegister ships its generic controllers.
 *
 * OpenRegister is not on the unit autoloader, so the generics are test-only
 * stand-ins that record their arguments. They are loaded in a process of
 * this test's own: ObservabilityAdoptionTest and ApplicationBootAndRegisterTest
 * check the path without OpenRegister and must not see them.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\AppInfo;

use OCA\Stackiq\AppInfo\Application;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use ReflectionClass;
use ReflectionMethod;
use stdClass;

#[CoversClass(\OCA\Stackiq\AppInfo\Application::class)]
#[CoversClass(\Application::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApplicationGenericObservabilityControllersTest extends TestCase {

	private const HEALTH = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericHealthController';
	private const METRICS = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericMetricsController';

	/**
	 * Load the stand-ins, unless OpenRegister's own generics are already there.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		if (class_exists(self::HEALTH) === true || class_exists(self::METRICS) === true) {
			self::markTestSkipped('OpenRegister ships the generic controllers here; the app-host tests cover them');
		}

		require_once __DIR__ . '/../../Stubs/OpenRegister/AppHost/Controller/GenericHealthController.php';
		require_once __DIR__ . '/../../Stubs/OpenRegister/AppHost/Controller/GenericMetricsController.php';
	}//end setUp()

	/**
	 * The factories registered for the health and metrics controllers.
	 *
	 * @return array<string, \Closure>
	 */
	private function factories(): array {
		$registered = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, \Closure $factory) use (&$registered): void {
				$registered[$name] = $factory;
			}
		);
		$method = new ReflectionMethod(Application::class, 'registerObservabilityControllers');
		$method->invoke((new ReflectionClass(Application::class))->newInstanceWithoutConstructor(), $context);

		return $registered;
	}//end factories()

	/**
	 * A container that answers a distinct object per service id.
	 *
	 * @param array<string, object> $services Filled with what was handed out, by id.
	 *
	 * @return ContainerInterface
	 */
	private function container(array &$services): ContainerInterface {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use (&$services): object {
				$services[$id] = ($services[$id] ?? new stdClass());
				return $services[$id];
			}
		);

		return $container;
	}//end container()

	/**
	 * The health route is OpenRegister's generic, built for stackiq with the health check executor.
	 *
	 * @return void
	 */
	public function testHealthIsTheGenericBuiltFromTheContainer(): void {
		$services = [];
		$controller = $this->factories()['OCA\\Stackiq\\Controller\\HealthController']($this->container($services));

		self::assertInstanceOf(self::HEALTH, $controller);
		self::assertSame('stackiq', $controller->appName);
		self::assertSame($services['OCP\\IRequest'], $controller->request);
		self::assertSame($services['OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'], $controller->manifestLoader);
		self::assertSame($services['OCA\\OpenRegister\\AppHost\\Observability\\HealthCheckExecutor'], $controller->executor);
	}//end testHealthIsTheGenericBuiltFromTheContainer()

	/**
	 * The metrics route is OpenRegister's generic, built with the access guard so it does not refuse every caller.
	 *
	 * @return void
	 */
	public function testMetricsIsTheGenericBuiltWithTheAccessGuard(): void {
		$services = [];
		$controller = $this->factories()['OCA\\Stackiq\\Controller\\MetricsController']($this->container($services));

		self::assertInstanceOf(self::METRICS, $controller);
		self::assertSame('stackiq', $controller->appName);
		self::assertSame($services['OCP\\IRequest'], $controller->request);
		self::assertSame($services['OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'], $controller->manifestLoader);
		self::assertSame($services['OCA\\OpenRegister\\AppHost\\Observability\\MetricsEngine'], $controller->engine);
		self::assertSame($services['OCA\\OpenRegister\\AppHost\\Observability\\MetricsAccessGuard'], $controller->accessGuard);
	}//end testMetricsIsTheGenericBuiltWithTheAccessGuard()
}//end class
