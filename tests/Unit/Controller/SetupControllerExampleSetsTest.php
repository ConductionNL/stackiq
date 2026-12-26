<?php

/**
 * Unit tests for the setup controller's cross-app example sets.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/setup-example-set-contract/specs/first-time-setup/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\SetupController;
use OCA\Stackiq\Service\DemoDataService;
use OCA\Stackiq\Service\Setup\ExampleSetOffer;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The status lists the offered sets, and posted sets run through OpenRegister instead of the dataset import.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Controller
 *
 * @covers \OCA\Stackiq\Controller\SetupController
 * @uses   \OCA\Stackiq\Service\Setup\ExampleSetOffer
 */
class SetupControllerExampleSetsTest extends TestCase {

	/**
	 * The status carries the offered sets and reports the example-sets step.
	 *
	 * @return void
	 */
	public function testTheStatusListsTheOfferedSets(): void {
		$controller = $this->controller(request: $this->createMock(originalClassName: IRequest::class), service: $this->service(started: $started));

		$data = $controller->status()->getData();

		$this->assertSame(expected: ['conduction'], actual: array_column($data['exampleSets'], 'id'));
		$this->assertArrayHasKey(key: 'example-sets', array: $data['steps']);

	}//end testTheStatusListsTheOfferedSets()

	/**
	 * Posted sets with dryRun queue a check through OpenRegister and import no dataset.
	 *
	 * @return void
	 */
	public function testPostedSetsRunThroughTheOffer(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ['sets' => ['conduction'], 'dryRun' => 'true'][$key] ?? $default
		);
		$demoData   = $this->createMock(originalClassName: DemoDataService::class);
		$demoData->expects($this->never())->method($this->anything());
		$controller = $this->controller(request: $request, service: $this->service(started: $started), demoData: $demoData);

		$response = $controller->runAction(actionId: 'load-example-set');

		$this->assertSame(expected: 202, actual: $response->getStatus());
		$this->assertSame(expected: [['check', 'conduction']], actual: $started->list);

	}//end testPostedSetsRunThroughTheOffer()

	/**
	 * The example-sets step polls the run it queued and gets the new accounts as users.
	 *
	 * @return void
	 */
	public function testTheStepPollsTheRunReport(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, mixed $default = null): mixed => ['set' => 'conduction'][$key] ?? $default
		);
		$controller = $this->controller(request: $request, service: $this->service(started: $started));

		$response = $controller->runAction(actionId: 'example-set-run');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: [['username' => 'ann', 'password' => 'pw-1']], actual: $response->getData()['users']);
		$this->assertSame(expected: [], actual: $started->list);

	}//end testTheStepPollsTheRunReport()

	/**
	 * A controller with an offer over the given service.
	 *
	 * @param IRequest             $request  The request.
	 * @param object               $service  OpenRegister's example-set service stand-in.
	 * @param DemoDataService|null $demoData The dataset service.
	 *
	 * @return SetupController The controller.
	 */
	private function controller(IRequest $request, object $service, ?DemoDataService $demoData = null): SetupController {
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($service);

		return new SetupController(
			request: $request,
			appConfig: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			demoDataService: ($demoData ?? $this->createMock(originalClassName: DemoDataService::class)),
			exampleSets: new ExampleSetOffer(container: $container)
		);

	}//end controller()

	/**
	 * A stand-in for OpenRegister's example-set service with one set that carries a stackiq part.
	 *
	 * @param object|null $started Receives the recorder of started runs.
	 *
	 * @return object The stand-in.
	 */
	private function service(?object &$started): object {
		$started = new class {

			/**
			 * The started runs, as [action, set].
			 *
			 * @var array<int, array{0: string, 1: string}>
			 */
			public array $list = [];
		};

		return new class ($started) {

			/**
			 * Constructor.
			 *
			 * @param object $started The recorder.
			 */
			public function __construct(private readonly object $started) {
			}

			/**
			 * The sets.
			 *
			 * @return array<int, array<string, mixed>>
			 */
			public function sets(): array {
				return [['id' => 'conduction', 'apps' => ['stackiq'], 'loaded' => false, 'run' => null]];
			}

			/**
			 * Record a start.
			 *
			 * @param string $action The action.
			 * @param string $set    The set.
			 *
			 * @return array<string, mixed>
			 */
			public function start(string $action, string $set): array {
				$this->started->list = array_merge($this->started->list, [[$action, $set]]);

				return ['outcome' => 'queued', 'message' => 'queued', 'run' => ['id' => 'r']];
			}

			/**
			 * The last run, with one new account.
			 *
			 * @param string $set The set.
			 *
			 * @return array<string, mixed>
			 */
			public function status(string $set): array {
				return ['status' => 'done', 'passwords' => ['ann' => 'pw-1']];
			}
		};

	}//end service()
}//end class
