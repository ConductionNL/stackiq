<?php

/**
 * Dashboard Controller for Stackiq.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Service\ShellState;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Throwable;

class DashboardController extends Controller {
	/**
	 * Constructor for DashboardController.
	 *
	 * @param string $appName The app name
	 * @param IRequest $request The request object
	 * @param IUserSession $userSession The user session
	 * @param IInitialState|null $initialState Hands the shell its initial state
	 * @param ShellState|null $shellState Works out that state: permissions and organisations
	 * @param ContainerInterface|null $container Resolves the setup controller and the group manager only when the page renders
	 */
	public function __construct(
		$appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly ?IInitialState $initialState = null,
		private readonly ?ShellState $shellState = null,
		private readonly ?ContainerInterface $container = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Renders the main application page.
	 *
	 * @param string|null $getParameter Optional query parameter
	 *
	 * @return TemplateResponse The rendered page template
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @spec                                          openspec/specs/dashboard-views-api/spec.md
	 */
	public function page(?string $getParameter): TemplateResponse {
		try {
			return $this->indexPage();
		} catch (\Exception $e) {
			return new TemplateResponse(
				$this->appName,
				'error',
				['error' => $e->getMessage()],
				TemplateResponse::RENDER_AS_ERROR,
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}
	}//end page()

	/**
	 * The app's index template with a policy that lets it connect anywhere.
	 *
	 * @return TemplateResponse
	 */
	private function indexPage(): TemplateResponse {
		$this->provideShellState();
		$response = new TemplateResponse($this->appName, 'index', []);

		$csp = new ContentSecurityPolicy();
		$csp->addAllowedConnectDomain('*');
		$response->setContentSecurityPolicy($csp);

		return $response;
	}//end indexPage()

	/**
	 * Hand the shell its initial state: the signed-in user's permission list,
	 * which its menu filters entries such as Access review with, and their
	 * organisations with the active one, so the switcher and OpenRegister's
	 * organisation header are known on first paint instead of a request
	 * after the app mounts.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
	 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
	 */
	private function provideShellState(): void {
		if ($this->initialState === null) {
			return;
		}

		// Speed: an administrator's page carries the setup status, so the shell skips GET /api/setup/status.
		if ($this->container !== null) {
			$this->initialState->provideLazyInitialState('setup_status', fn (): ?array => $this->setupStatusPayload());
		}

		if ($this->shellState === null) {
			return;
		}

		foreach ($this->shellState->forUser(user: $this->userSession->getUser()) as $key => $value) {
			$this->initialState->provideInitialState($key, $value);
		}
	}//end provideShellState()

	/**
	 * The document `GET /api/setup/status` answers an administrator, or null for anyone else or on failure.
	 *
	 * Only a full administrator gets it; anyone else, a delegated admin included, is left to ask the endpoint,
	 * which decides. Null also means the shell asks, so a page never fails on it.
	 *
	 * @return array<string, mixed>|null The status document, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function setupStatusPayload(): ?array {
		$response = $this->adminSetupStatus();
		if ($response === null || $response->getStatus() !== Http::STATUS_OK) {
			return null;
		}

		$data = $response->getData();
		if (is_array($data) === false) {
			return null;
		}

		return $data;
	}//end setupStatusPayload()

	/**
	 * The setup status response for a full administrator, or null for anyone else or when it cannot be asked.
	 *
	 * @return JSONResponse|null The response of the setup controller, or null.
	 *
	 * @spec openspec/specs/first-time-setup/spec.md
	 */
	private function adminSetupStatus(): ?JSONResponse {
		try {
			$user = $this->userSession->getUser();
			if ($user === null || $this->container === null || $this->container->get(IGroupManager::class)->isAdmin($user->getUID()) !== true) {
				return null;
			}

			return $this->container->get(SetupController::class)->status();
		} catch (Throwable) {
			return null;
		}
	}//end adminSetupStatus()

	/**
	 * Returns an empty JSON result.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The JSON response with empty results
	 * @spec   openspec/specs/dashboard-views-api/spec.md
	 */
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(['results' => []]);
	}//end index()
}//end class
