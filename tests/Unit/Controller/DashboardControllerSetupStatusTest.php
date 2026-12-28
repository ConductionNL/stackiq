<?php

/**
 * Stackiq DashboardController setup status initial state test.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\DashboardController;
use OCA\Stackiq\Controller\SetupController;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;

/**
 * An administrator's page carries the setup status the shell would otherwise request.
 *
 *
 * @spec openspec/specs/first-time-setup/spec.md
 */
#[CoversClass(\OCA\Stackiq\Controller\DashboardController::class)]
final class DashboardControllerSetupStatusTest extends TestCase {

	/**
	 * Render the page and return what the lazy `setup_status` state answers.
	 *
	 * @param bool              $isAdmin Whether the signed-in user is an administrator.
	 * @param JSONResponse|null $status  What the setup controller answers.
	 * @param boolean           $signedIn Whether anybody is signed in.
	 *
	 * @return array{state: mixed, keys: array<int, string>} The state and the lazy keys provided.
	 */
	private function render(bool $isAdmin, ?JSONResponse $status, bool $signedIn=true): array {
		$user = null;
		if ($signedIn === true) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('sanne');
		}

		$session = $this->createMock(originalClassName: IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(originalClassName: IGroupManager::class);
		$groups->method('isAdmin')->willReturn($isAdmin);
		$setup = $this->createMock(originalClassName: SetupController::class);
		if ($status !== null) {
			$setup->method('status')->willReturn($status);
		}

		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturnMap([[IGroupManager::class, $groups], [SetupController::class, $setup]]);

		$closures     = [];
		$initialState = $this->createMock(originalClassName: IInitialState::class);
		$initialState->method('provideLazyInitialState')->willReturnCallback(
			static function (string $key, \Closure $fn) use (&$closures): void {
				$closures[$key] = $fn;
			}
		);

		$controller = new DashboardController(
			appName: 'stackiq',
			request: $this->createMock(originalClassName: IRequest::class),
			userSession: $session,
			initialState: $initialState,
			shellState: null,
			container: $container
		);
		$controller->page(getParameter: null);

		return ['state' => $closures['setup_status'](), 'keys' => array_keys($closures)];

	}//end render()

	/**
	 * An administrator's page carries the status document.
	 *
	 * @return void
	 */
	public function testAnAdministratorsPageCarriesTheSetupStatus(): void {
		// The shell state is null here, so only the setup status is provided lazily.
		$document = ['version' => 1, 'completed' => true, 'steps' => ['welcome' => ['done' => true]]];
		$rendered = $this->render(isAdmin: true, status: new JSONResponse($document));

		$this->assertSame(expected: $document, actual: $rendered['state']);

	}//end testAnAdministratorsPageCarriesTheSetupStatus()

	/**
	 * Anyone else, and a page nobody is signed in on, carries null so the shell asks the endpoint.
	 *
	 * @return void
	 */
	public function testAnyoneElseCarriesNothing(): void {
		$this->assertNull(actual: $this->render(isAdmin: false, status: new JSONResponse(['version' => 1]))['state']);
		$this->assertNull(actual: $this->render(isAdmin: true, status: new JSONResponse(['version' => 1]), signedIn: false)['state']);

	}//end testAnyoneElseCarriesNothing()

	/**
	 * A failing status read never fails the page.
	 *
	 * @return void
	 */
	public function testAFailedReadCarriesNothing(): void {
		$this->assertNull(actual: $this->render(isAdmin: true, status: new JSONResponse(['message' => 'no'], 500))['state']);

	}//end testAFailedReadCarriesNothing()
}//end class
