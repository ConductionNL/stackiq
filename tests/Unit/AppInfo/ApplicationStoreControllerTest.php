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
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-properties/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\AppInfo;

use OCA\Stackiq\AppInfo\Application;
use OCA\Stackiq\Middleware\Support\ApiPathAliases;
use OCA\Stackiq\Middleware\Support\StandardProtocolPaths;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\Attributes\UsesClass;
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
#[UsesClass(ApiPathAliases::class)]
#[UsesClass(StandardProtocolPaths::class)]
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

		$factory   = $registered['OCA\\Stackiq\\Controller\\StoreController'];
		$request   = $this->createMock(IRequest::class);
		$container = $this->createMock(ContainerInterface::class);

		if (class_exists(self::SERVICES) === true) {
			// OpenRegister's own store services bundle is final and needs the
			// engine's container: the factory must ask for it by that id.
			$container->method('get')->willReturnCallback(
				static function (string $id) use ($request): object {
					if ($id === 'OCP\\IRequest') {
						return $request;
					}

					throw new \RuntimeException('asked: '.$id);
				}
			);
			$this->expectExceptionMessage('asked: '.self::SERVICES);
			$factory($container);
			return;
		}

		$services = new stdClass();
		$container->method('get')->willReturnCallback(
			static fn (string $id): object => match ($id) {
				'OCP\\IRequest' => $request,
				self::SERVICES => $services,
			}
		);

		$controller = $factory($container);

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
