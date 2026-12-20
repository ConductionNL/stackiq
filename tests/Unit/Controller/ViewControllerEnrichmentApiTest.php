<?php

/**
 * The view enrichment API: how a view request turns into service options and status codes.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/view-enrichment-api/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use Exception;
use OCA\Stackiq\Controller\ViewController;
use OCA\Stackiq\Service\ViewService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers ViewController::getView for the enrichment API scenarios.
 *
 * @covers \OCA\Stackiq\Controller\ViewController
 */
final class ViewControllerEnrichmentApiTest extends TestCase {

	/**
	 * The logger the controller under test writes to.
	 *
	 * @var LoggerInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private $logger;

	/**
	 * A controller for a signed-in client sending the given query parameters.
	 *
	 * @param ViewService          $views  The view service.
	 * @param array<string, mixed> $params The query parameters sent.
	 *
	 * @return ViewController
	 */
	private function controller(ViewService $views, array $params=[]): ViewController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn($params);
		$request->method('getParam')->willReturnCallback(
			static fn (string $key, $default=null) => ($params[$key] ?? $default)
		);
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($this->createMock(originalClassName: IUser::class));
		$this->logger = $this->createMock(originalClassName: LoggerInterface::class);

		return new ViewController(
			appName: 'stackiq',
			request: $request,
			viewService: $views,
			logger: $this->logger,
			userSession: $session
		);
	}//end controller()

	/**
	 * A view id that does not exist answers 404 with an error message.
	 *
	 * @return void
	 */
	public function testAViewThatDoesNotExistAnswers404WithAnErrorMessage(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->method('getView')->willReturn(['success' => false, 'error' => 'View not found', 'view' => null]);

		$response = $this->controller(views: $views)->getView(viewId: 'no-such-view');

		$this->assertSame(expected: 404, actual: $response->getStatus());
		$this->assertSame(expected: 'View not found', actual: $response->getData()['error']);
	}

	/**
	 * A failing service answers 500 with a descriptive message and logs the error.
	 *
	 * @return void
	 */
	public function testAFailingServiceAnswers500WithAMessageAndLogsTheError(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->method('getView')->willThrowException(new Exception('ObjectService unavailable'));

		$controller = $this->controller(views: $views);
		$this->logger->expects($this->once())->method('error')->with(
			'API: Failed to get specific view',
			$this->callback(
				callback: static fn (array $context): bool => $context['view_id'] === 'id-gemma-1'
					&& $context['error'] === 'ObjectService unavailable'
			)
		);

		$response = $controller->getView(viewId: 'id-gemma-1');

		$this->assertSame(expected: 500, actual: $response->getStatus());
		$this->assertStringContainsString(needle: 'ObjectService unavailable', haystack: $response->getData()['error']);
		$this->assertNull(actual: $response->getData()['view']);
	}

	/**
	 * Several enrichment parameters together all reach the service as booleans.
	 *
	 * @return void
	 */
	public function testSeveralEnrichmentParametersAllReachTheService(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->once())->method('getView')->with(
			'id-gemma-1',
			[
				'include_modules' => true,
				'include_gebruik' => true,
				'include_deelnames_gebruik' => true,
			]
		)->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1'], 'enrichments_applied' => []]);

		$response = $this->controller(
			views: $views,
			params: ['include_modules' => 'true', 'include_gebruik' => 'true', 'include_deelnames_gebruik' => '1']
		)->getView(viewId: 'id-gemma-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
	}

	/**
	 * A query parameter the API does not know is ignored and the rest is applied.
	 *
	 * @return void
	 */
	public function testAnUnknownQueryParameterIsIgnored(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->once())->method('getView')->with('id-gemma-1', ['include_modules' => true])
			->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1'], 'enrichments_applied' => ['modules']]);

		$response = $this->controller(
			views: $views,
			params: ['include_modules' => 'true', 'unknown_param' => 'true']
		)->getView(viewId: 'id-gemma-1');

		$this->assertSame(expected: 200, actual: $response->getStatus());
		$this->assertSame(expected: ['modules'], actual: $response->getData()['enrichments_applied']);
	}

	/**
	 * A disabled filter reaches the service as false, not as an enrichment.
	 *
	 * @return void
	 */
	public function testADisabledFilterReachesTheServiceAsFalse(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->once())->method('getView')->with('id-gemma-1', ['include_gebruik' => false, 'include_products' => false])
			->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1'], 'enrichments_applied' => []]);

		$this->controller(
			views: $views,
			params: ['include_gebruik' => 'false', 'include_products' => '0']
		)->getView(viewId: 'id-gemma-1');
	}

	/**
	 * The boolean query parameters accept true, 1 and yes, and nothing else turns a filter on.
	 *
	 * @return void
	 */
	public function testBooleanQueryParametersAcceptTrueOneAndYes(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->once())->method('getView')->with(
			'id-gemma-1',
			[
				'include_modules' => true,
				'include_gebruik' => true,
				'include_deelnames_gebruik' => true,
				'include_products' => false,
			]
		)->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1'], 'enrichments_applied' => []]);

		$this->controller(
			views: $views,
			params: [
				'include_modules' => 'true',
				'include_gebruik' => '1',
				'include_deelnames_gebruik' => 'yes',
				'include_products' => 'nope',
			]
		)->getView(viewId: 'id-gemma-1');
	}
}
