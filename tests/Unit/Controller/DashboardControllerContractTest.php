<?php

/**
 * Wire-contract tests for DashboardController's registered public endpoints.
 *
 * `dashboard#page` (url `/`) is the SPA entrypoint: every route in the app is
 * served by it, so its contract is that it renders the `index` template and
 * attaches the Content-Security-Policy the bundle needs. A regression here
 * does not fail loudly — it produces a blank app — so it is asserted directly
 * rather than inferred from a browser test.
 *
 * `dashboard#index` is the companion JSON probe and carries the same
 * deny-before-grant guard as the rest of the API surface.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/dashboard-views-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\DashboardController;
use OCA\Stackiq\Service\ShellPermissions;
use OCA\Stackiq\Service\ShellState;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * Contract tests for dashboard#page and dashboard#index.
 */
class DashboardControllerContractTest extends TestCase {

	/**
	 * The mocked user session.
	 *
	 * @var IUserSession|MockObject
	 */
	private IUserSession|MockObject $userSession;

	/**
	 * Build the controller under test with fresh mocks.
	 *
	 * @return DashboardController The controller under test.
	 */
	private function makeController(): DashboardController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getParams')->willReturn([]);

		$this->userSession = $this->createMock(originalClassName: IUserSession::class);

		return new DashboardController(
			appName: 'stackiq',
			request: $request,
			userSession: $this->userSession
		);

	}//end makeController()

	/**
	 * GET / renders the `index` template of this app — the single entrypoint
	 * every SPA route is served from.
	 *
	 * @return void
	 */
	public function testPageRendersTheAppIndexTemplate(): void {
		$controller = $this->makeController();

		$response = $controller->page(null);

		$this->assertInstanceOf(expected: TemplateResponse::class, actual: $response);
		$this->assertSame(expected: 'index', actual: $response->getTemplateName());
		$this->assertSame(expected: 'stackiq', actual: $response->getApp());
		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());

	}//end testPageRendersTheAppIndexTemplate()

	/**
	 * GET / attaches a Content-Security-Policy that permits the outbound
	 * connections the bundle makes. Without it the SPA boots and then fails
	 * every fetch, which reads as a product outage rather than a policy bug.
	 *
	 * @return void
	 */
	public function testPageAttachesAContentSecurityPolicyAllowingAppConnections(): void {
		$controller = $this->makeController();

		$response = $controller->page(null);
		$csp = $response->getContentSecurityPolicy();

		$this->assertNotNull(actual: $csp);
		$this->assertStringContainsString(needle: 'connect-src', haystack: $csp->buildPolicy());
		$this->assertStringContainsString(needle: '*', haystack: $csp->buildPolicy());

	}//end testPageAttachesAContentSecurityPolicyAllowingAppConnections()

	/**
	 * The entrypoint does not depend on the optional query parameter — a
	 * deep-link with one renders the same template.
	 *
	 * @return void
	 */
	public function testPageIgnoresTheOptionalQueryParameter(): void {
		$controller = $this->makeController();

		$response = $controller->page('anything');

		$this->assertSame(expected: 'index', actual: $response->getTemplateName());

	}//end testPageIgnoresTheOptionalQueryParameter()

	/**
	 * The JSON probe rejects an anonymous caller with 401.
	 *
	 * @return void
	 */
	public function testIndexRejectsAnonymousWith401(): void {
		$controller = $this->makeController();
		$this->userSession->method('getUser')->willReturn(null);

		$response = $controller->index();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'Not authenticated'], actual: $response->getData());

	}//end testIndexRejectsAnonymousWith401()

	/**
	 * The JSON probe answers an authenticated caller with the documented
	 * `{results: []}` envelope.
	 *
	 * @return void
	 */
	public function testIndexReturnsTheResultsEnvelopeForAnAuthenticatedCaller(): void {
		$controller = $this->makeController();
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('alice');
		$this->userSession->method('getUser')->willReturn($user);

		$response = $controller->index();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['results' => []], actual: $response->getData());

	}//end testIndexReturnsTheResultsEnvelopeForAnAuthenticatedCaller()
	/**
	 * The page hands the shell the signed-in user's permission list, so the
	 * menu can hide Access review from a regular user.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
	 */
	public function testPageProvidesTheUsersPermissionList(): void {
		$request = $this->createMock(originalClassName: IRequest::class);
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('isAdmin')->with('pieter')->willReturn(false);
		$groupManager->method('getUserGroups')->willReturn([]);
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->expects($this->once())->method('provideInitialState')->with('permissions', ['user']);

		$controller = new DashboardController(
			appName: 'stackiq',
			request: $request,
			userSession: $session,
			initialState: $initialState,
			shellState: new ShellState(permissions: new ShellPermissions(groupManager: $groupManager))
		);

		$this->assertSame(expected: 'index', actual: $controller->page(getParameter: null)->getTemplateName());
	}//end testPageProvidesTheUsersPermissionList()

	/**
	 * When handing the shell its state fails, the page renders the error template
	 * with a 500 and the reason, instead of a blank page.
	 *
	 * @return void
	 */
	public function testPageRendersTheErrorTemplateWhenTheShellStateFails(): void {
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('pieter');
		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		$groupManager->method('getUserGroups')->willReturn([]);
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideInitialState')->willThrowException(new \RuntimeException('initial state refused'));

		$controller = new DashboardController(
			appName: 'stackiq',
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			initialState: $initialState,
			shellState: new ShellState(permissions: new ShellPermissions(groupManager: $groupManager))
		);

		$response = $controller->page(getParameter: null);

		$this->assertSame(expected: 'error', actual: $response->getTemplateName());
		$this->assertSame(expected: TemplateResponse::RENDER_AS_ERROR, actual: $response->getRenderAs());
		$this->assertSame(expected: Http::STATUS_INTERNAL_SERVER_ERROR, actual: $response->getStatus());
		$this->assertSame(expected: ['error' => 'initial state refused'], actual: $response->getParams());
	}//end testPageRendersTheErrorTemplateWhenTheShellStateFails()

}//end class
