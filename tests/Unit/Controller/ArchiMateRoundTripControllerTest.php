<?php

/**
 * The admin route that answers the last ArchiMate round-trip check.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ArchiMateRoundTripController;
use OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * @covers \OCA\Stackiq\Controller\ArchiMateRoundTripController
 */
final class ArchiMateRoundTripControllerTest extends TestCase {

	/**
	 * The controller for a user, an admin or not, over a stored value.
	 *
	 * @param bool|null $isAdmin Whether the user is an admin; null for no signed-in user.
	 * @param string    $stored  The stored last check.
	 * @param bool      $read    Whether the store may be read.
	 *
	 * @return ArchiMateRoundTripController
	 */
	private function controller(?bool $isAdmin, string $stored = '', bool $read = true): ArchiMateRoundTripController {
		$userSession = $this->createMock(originalClassName: IUserSession::class);
		$groupManager = $this->createMock(originalClassName: IGroupManager::class);
		if ($isAdmin !== null) {
			$user = $this->createMock(originalClassName: IUser::class);
			$user->method('getUID')->willReturn('someone');
			$userSession->method('getUser')->willReturn($user);
			$groupManager->method('isAdmin')->willReturn($isAdmin);
		}

		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->expects($read === true ? $this->any() : $this->never())->method('getValueString')->willReturn($stored);

		return new ArchiMateRoundTripController(
			appName: 'stackiq',
			request: $this->createMock(originalClassName: IRequest::class),
			lastCheck: new LastRoundTripCheck(config: $config),
			userSession: $userSession,
			groupManager: $groupManager
		);
	}//end controller()

	/**
	 * A user who is not an admin gets 403 before the store is read.
	 *
	 * @return void
	 */
	public function testANonAdminIsRefusedBeforeTheStoreIsRead(): void {
		$response = $this->controller(isAdmin: false, read: false)->last();

		$this->assertSame(expected: Http::STATUS_FORBIDDEN, actual: $response->getStatus());
	}//end testANonAdminIsRefusedBeforeTheStoreIsRead()

	/**
	 * Without a signed-in user the answer is 401.
	 *
	 * @return void
	 */
	public function testNoUserIsRefused(): void {
		$response = $this->controller(isAdmin: null, read: false)->last();

		$this->assertSame(expected: Http::STATUS_UNAUTHORIZED, actual: $response->getStatus());
	}//end testNoUserIsRefused()

	/**
	 * Before any check an admin reads `last: null`.
	 *
	 * @return void
	 */
	public function testAnAdminReadsNullBeforeAnyCheck(): void {
		$response = $this->controller(isAdmin: true)->last();

		$this->assertSame(expected: Http::STATUS_OK, actual: $response->getStatus());
		$this->assertSame(expected: ['success' => true, 'last' => null], actual: $response->getData());
	}//end testAnAdminReadsNullBeforeAnyCheck()

	/**
	 * An admin reads the stored last check.
	 *
	 * @return void
	 */
	public function testAnAdminReadsTheLastCheck(): void {
		$stored = '{"imported":true,"lossless":true,"categories":{},"fileName":"model.xml","checkedAt":"2026-10-02T09:41:00+00:00"}';

		$data = $this->controller(isAdmin: true, stored: $stored)->last()->getData();

		$this->assertSame(expected: 'model.xml', actual: $data['last']['fileName']);
		$this->assertSame(expected: '2026-10-02T09:41:00+00:00', actual: $data['last']['checkedAt']);
	}//end testAnAdminReadsTheLastCheck()
}//end class
