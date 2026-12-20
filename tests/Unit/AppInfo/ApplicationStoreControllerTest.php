<?php

/**
 * The store routes reach OpenRegister's generic store controller.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\AppInfo
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/platform-properties/spec.md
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

/**
 * Without the binding /api/store/items fell through to the SPA catch-all and
 * the Extensions tab said the registry did not answer.
 */
#[CoversClass(Application::class)]
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ApplicationStoreControllerTest extends TestCase {

	private const GENERIC = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericStoreController';
	private const SERVICES = 'OCA\\OpenRegister\\AppHost\\Controller\\Support\\GenericStoreControllerServices';

	/**
	 * The store controller resolves to the engine's controller under stackiq's app id.
	 *
	 * @return void
	 */
	public function testStoreControllerIsTheEnginesGenericController(): void {
		if (class_exists(self::GENERIC) === false) {
			require_once __DIR__ . '/../../Stubs/OpenRegister/AppHost/Controller/GenericStoreController.php';
		}

		$registered = [];
		$context    = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			static function (string $name, \Closure $factory) use (&$registered): void {
				$registered[$name] = $factory;
			}
		);
		$method = new ReflectionMethod(Application::class, 'registerStoreController');
		$method->invoke((new ReflectionClass(Application::class))->newInstanceWithoutConstructor(), $context);

		self::assertSame(['OCA\\Stackiq\\Controller\\StoreController'], array_keys($registered));

		$request   = new stdClass();
		$services  = new stdClass();
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCP\\IRequest' => $request,
				self::SERVICES => $services,
			}
		);

		$controller = $registered['OCA\\Stackiq\\Controller\\StoreController']($container);

		self::assertInstanceOf(self::GENERIC, $controller);
		self::assertSame('stackiq', $controller->appName);
		self::assertSame($services, $controller->services);
	}//end testStoreControllerIsTheEnginesGenericController()

	/**
	 * Both store routes are declared and name the store controller.
	 *
	 * @return void
	 */
	public function testStoreRoutesAreDeclared(): void {
		$routes = require __DIR__ . '/../../../appinfo/routes.php';
		$byName = [];
		foreach ($routes['routes'] as $route) {
			$byName[$route['name'] . ' ' . $route['verb']] = $route['url'];
		}

		self::assertSame('/api/store/items', ($byName['store#search GET'] ?? null));
		self::assertSame('/api/store/items/{slug}/install', ($byName['store#install POST'] ?? null));
	}//end testStoreRoutesAreDeclared()
}//end class
