<?php

/**
 * Tests for Application::boot() and Application::register(): the register ids
 * the manifest's `@resolve:` sentinels receive, and the services, listeners
 * and observability controllers the app registers.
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

use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;
use OCA\Stackiq\AppInfo\Application;
use OCA\Stackiq\Controller\HealthController;
use OCA\Stackiq\Dashboard\ConceptOrganisatiesWidget;
use OCA\Stackiq\Listener\McpToolProvidersListener;
use OCA\Stackiq\Listener\OrganisationPublicationListener;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\IAppContainer;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * Pins the sentinel register ids boot() provides and what register() registers.
 */
#[CoversClass(\OCA\Stackiq\AppInfo\Application::class)]
#[UsesClass(\OCA\Stackiq\Service\ServiceRegistrar::class)]
#[UsesClass(\OCA\Stackiq\EventListener\ListenerRegistrar::class)]
#[UsesClass(\OCA\Stackiq\Middleware\MiddlewareRegistrar::class)]
#[UsesClass(\OCA\Stackiq\BackgroundJob\JobRegistrar::class)]
#[UsesClass(\OCA\Stackiq\Controller\ControllerRegistrar::class)]
#[UsesClass(\OCA\Stackiq\Controller\HealthController::class)]
#[UsesClass(\OCA\Stackiq\Service\ContractBindings::class)]
#[UsesClass(\OCA\Stackiq\Service\Registration\ServiceFactories::class)]
#[UsesClass(\OCA\Stackiq\Service\Registration\EolServiceFactories::class)]
#[UsesClass(\OCA\Stackiq\BackgroundJob\SyncJobRegistrar::class)]
#[CoversClass(\OCA\Stackiq\EventListener\CatalogueListenerRegistrar::class)]
#[CoversClass(\OCA\Stackiq\EventListener\EnvironmentListenerRegistrar::class)]
#[CoversClass(\OCA\Stackiq\EventListener\ObjectGuardRegistrar::class)]
final class ApplicationBootAndRegisterTest extends TestCase {

	/**
	 * Boot the app against this stored config and answer what it provided.
	 *
	 * @param array<string, string> $stored The stored app config values by key.
	 *
	 * @return array<string, mixed> The initial state values by key.
	 */
	private function boot(array $stored): array {
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(
			function (string $app, string $key, string $default='') use ($stored): string {
				$this->assertSame('stackiq', $app);
				return $stored[$key] ?? $default;
			}
		);

		$provided = [];
		$initialState = $this->createMock(IInitialState::class);
		$initialState->method('provideInitialState')->willReturnCallback(
			function (string $key, mixed $value) use (&$provided): void {
				$provided[$key] = $value;
			}
		);
		$initialState->expects($this->once())->method('provideLazyInitialState')->with('view_document_export');

		$container = $this->createMock(IAppContainer::class);
		$container->method('get')->willReturnMap(
			[
				[IInitialState::class, $initialState],
				[IAppConfig::class, $appConfig],
			]
		);

		$app = new class($container) extends Application {
			/**
			 * @param IAppContainer $testContainer The container boot() reads.
			 */
			public function __construct(private IAppContainer $testContainer) {
			}

			/**
			 * The app container, with the signature of OCP\AppFramework\App::getContainer().
			 *
			 * @return IAppContainer
			 */
			public function getContainer(): IAppContainer {
				return $this->testContainer;
			}
		};

		$app->boot($this->createMock(IBootContext::class));
		return $provided;
	}//end boot()

	/**
	 * The voorzieningen register comes from its config blob first.
	 *
	 * @return void
	 */
	public function testTheVoorzieningenRegisterComesFromItsConfigFirst(): void {
		$provided = $this->boot(
			[
				'voorzieningen_config' => '{"register":"11"}',
				'voorzieningen' => '{"configured":{"register":"12"}}',
				'voorzieningen_register' => '13',
			]
		);

		$this->assertSame('11', $provided['voorzieningen_register']);
	}//end testTheVoorzieningenRegisterComesFromItsConfigFirst()

	/**
	 * Without a usable config blob the configured envelope is used, then the legacy key.
	 *
	 * @return void
	 */
	public function testTheVoorzieningenRegisterFallsBackToTheEnvelopeThenTheLegacyKey(): void {
		$this->assertSame(
			'12',
			$this->boot(
				[
					'voorzieningen_config' => '{"register":""}',
					'voorzieningen' => '{"configured":{"register":12}}',
					'voorzieningen_register' => '13',
				]
			)['voorzieningen_register']
		);
		$this->assertSame(
			'13',
			$this->boot(
				[
					'voorzieningen_config' => 'not json',
					'voorzieningen' => '{"configured":{}}',
					'voorzieningen_register' => '13',
				]
			)['voorzieningen_register']
		);
	}//end testTheVoorzieningenRegisterFallsBackToTheEnvelopeThenTheLegacyKey()

	/**
	 * Without any source the sentinels are provided as null, never as an empty string.
	 *
	 * @return void
	 */
	public function testWithoutAnyRegisterTheSentinelsAreNull(): void {
		$provided = $this->boot([]);

		$this->assertSame(['voorzieningen_register' => null, 'amef_register' => null], $provided);
	}//end testWithoutAnyRegisterTheSentinelsAreNull()

	/**
	 * The AMEF register comes from `register`, then `register_id`, then the flat key.
	 *
	 * @return void
	 */
	public function testTheAmefRegisterComesFromItsConfigThenTheFlatKey(): void {
		$this->assertSame('21', $this->boot(['amef_config' => '{"register":21,"register_id":"22"}'])['amef_register']);
		$this->assertSame('22', $this->boot(['amef_config' => '{"register":"","register_id":"22"}'])['amef_register']);
		$this->assertSame(
			'23',
			$this->boot(['amef_config' => '"scalar"', 'amef_register_id' => '23'])['amef_register']
		);
	}//end testTheAmefRegisterComesFromItsConfigThenTheFlatKey()

	/**
	 * register() binds the observability controllers, the MCP and publication
	 * listeners and the dashboard widget.
	 *
	 * @return void
	 */
	public function testRegisterBindsTheControllersListenersAndWidget(): void {
		$services = [];
		$listeners = [];
		$widgets = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerService')->willReturnCallback(
			function (string $name, \Closure $factory) use (&$services): void {
				$services[$name] = $factory;
			}
		);
		$context->method('registerEventListener')->willReturnCallback(
			function (string $event, string $listener) use (&$listeners): void {
				$listeners[] = [$event, $listener];
			}
		);
		$context->method('registerDashboardWidget')->willReturnCallback(
			function (string $widget) use (&$widgets): void {
				$widgets[] = $widget;
			}
		);

		$app = (new \ReflectionClass(Application::class))->newInstanceWithoutConstructor();
		$app->register($context);

		$this->assertArrayHasKey('OCA\\Stackiq\\Controller\\HealthController', $services);
		$this->assertArrayHasKey('OCA\\Stackiq\\Controller\\MetricsController', $services);
		$this->assertContains([RegisterMcpToolProvidersEvent::class, McpToolProvidersListener::class], $listeners);
		$this->assertContains(
			['OCA\\OpenRegister\\Event\\OrganisationPublicationRequestedEvent', OrganisationPublicationListener::class],
			$listeners
		);
		$this->assertContains(ConceptOrganisatiesWidget::class, $widgets);

		if (class_exists('OCA\\OpenRegister\\AppHost\\Controller\\GenericHealthController') === false) {
			// Without OpenRegister's generic controller the app's own health controller is built.
			$container = $this->createMock(ContainerInterface::class);
			$container->method('get')->willReturnMap(
				[
					['OCP\\IRequest', $this->createMock(IRequest::class)],
					['OCP\\App\\IAppManager', $this->createMock(IAppManager::class)],
					['OCP\\IDBConnection', $this->createMock(IDBConnection::class)],
				]
			);
			$this->assertInstanceOf(HealthController::class, $services['OCA\\Stackiq\\Controller\\HealthController']($container));
		}
	}//end testRegisterBindsTheControllersListenersAndWidget()
}//end class
