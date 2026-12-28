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
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCA\Stackiq\Service\ViewService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Covers ViewController::getView for the enrichment API scenarios.
 */
#[CoversClass(\OCA\Stackiq\Controller\ViewController::class)]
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
	private function controller(ViewService $views, array $params=[], ?ViewOpenRegisterAccess $organisations=null): ViewController {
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
			userSession: $session,
			organisations: $organisations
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

	/**
	 * An organization parameter that is not a UUID answers 400 and reads no view.
	 *
	 * @return void
	 */
	public function testAnInvalidOrganizationUuidAnswers400(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->never())->method('getView');
		$organisations = $this->createMock(originalClassName: ViewOpenRegisterAccess::class);
		$organisations->expects($this->never())->method('useOrganisation');

		$response = $this->controller($views, ['organization' => 'invalid', 'include_modules' => 'true'], $organisations)->getView(viewId: 'id-gemma-1');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('Invalid organization UUID', $response->getData()['error']);
	}

	/**
	 * An organisation the user has no access to answers 403 and reads no view.
	 *
	 * @return void
	 */
	public function testAnOrganizationWithoutAccessAnswers403(): void {
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->never())->method('getView');
		$organisations = $this->createMock(originalClassName: ViewOpenRegisterAccess::class);
		$organisations->method('useOrganisation')->willReturn(false);

		$response = $this->controller($views, ['organization' => 'BBBBBBBB-0000-4000-8000-000000000002'], $organisations)->getView(viewId: 'id-gemma-1');

		$this->assertSame(403, $response->getStatus());
	}

	/**
	 * The organization parameter is used for the request and the enrichment runs for it.
	 *
	 * @return void
	 */
	public function testTheOrganizationParameterOverridesTheActiveOrganisation(): void {
		$uuid = 'aaaaaaaa-0000-4000-8000-000000000001';
		$organisations = $this->createMock(originalClassName: ViewOpenRegisterAccess::class);
		$organisations->expects($this->once())->method('useOrganisation')->with($uuid)->willReturn(true);
		$organisations->method('currentOrganisation')->willReturn($uuid);
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->once())->method('getView')
			->with('id-gemma-1', ['include_modules' => true])
			->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1']]);

		$response = $this->controller($views, ['organization' => $uuid, 'include_modules' => 'true'], $organisations)->getView(viewId: 'id-gemma-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertArrayNotHasKey('X-Enrichment-Warning', $this->ownHeaders($response));
	}

	/**
	 * Without any organisation an enriched request gets the base view and a warning header.
	 *
	 * @return void
	 */
	public function testNoOrganisationAnswersTheBaseViewWithAWarningHeader(): void {
		$organisations = $this->createMock(originalClassName: ViewOpenRegisterAccess::class);
		$organisations->method('currentOrganisation')->willReturn(null);
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->expects($this->once())->method('getView')->with('id-gemma-1', [])
			->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1']]);

		$response = $this->controller($views, ['include_modules' => 'true'], $organisations)->getView(viewId: 'id-gemma-1');

		$this->assertSame(200, $response->getStatus());
		$this->assertSame('no-organization', $this->ownHeaders($response)['X-Enrichment-Warning'] ?? null);
	}

	/**
	 * A plain view request without enrichment needs no organisation and carries no warning.
	 *
	 * @return void
	 */
	public function testAPlainRequestNeedsNoOrganisation(): void {
		$organisations = $this->createMock(originalClassName: ViewOpenRegisterAccess::class);
		$organisations->expects($this->never())->method('currentOrganisation');
		$views = $this->createMock(originalClassName: ViewService::class);
		$views->method('getView')->willReturn(['success' => true, 'view' => ['id' => 'id-gemma-1']]);

		$response = $this->controller($views, ['include_modules' => 'false'], $organisations)->getView(viewId: 'id-gemma-1');

		$this->assertArrayNotHasKey('X-Enrichment-Warning', $this->ownHeaders($response));
	}

	/**
	 * The headers the response itself set; getHeaders() needs a running server for its defaults.
	 *
	 * @param \OCP\AppFramework\Http\Response $response The response.
	 *
	 * @return array<string, string>
	 */
	private function ownHeaders(\OCP\AppFramework\Http\Response $response): array {
		return (new \ReflectionProperty(\OCP\AppFramework\Http\Response::class, 'headers'))->getValue($response);
	}
}
