<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use Exception;
use OCA\Stackiq\Controller\LicensePostureController;
use OCA\Stackiq\Kernel\Contracts\LicensePostureServiceInterface;
use OCA\Stackiq\Kernel\Contracts\OrganisationReportAccessInterface;
use OCP\AppFramework\Http;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;

/**
 * The posture endpoint refuses an unknown reader and an organisation they may not read, before any query.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */
final class LicensePostureControllerTest extends TestCase {
	public function testAnAnonymousCallerIsRefused(): void {
		$service = $this->createMock(LicensePostureServiceInterface::class);
		$service->expects($this->never())->method('portfolio');

		$response = $this->controller(user: null, organisation: '', mayRead: true, service: $service)->index();

		self::assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
	}//end testAnAnonymousCallerIsRefused()

	public function testAnOrganisationTheCallerMayNotReadIsRefusedBeforeAnyQuery(): void {
		$service = $this->createMock(LicensePostureServiceInterface::class);
		$service->expects($this->never())->method('portfolio');

		$response = $this->controller(user: $this->createMock(IUser::class), organisation: 'org-2', mayRead: false, service: $service)->index();

		self::assertSame(Http::STATUS_FORBIDDEN, $response->getStatus());
	}//end testAnOrganisationTheCallerMayNotReadIsRefusedBeforeAnyQuery()

	public function testNoOrganisationAsksForThePortfolio(): void {
		$service = $this->createMock(LicensePostureServiceInterface::class);
		$service->expects($this->once())->method('portfolio')->with(null)->willReturn(['total' => 3]);

		$response = $this->controller(user: $this->createMock(IUser::class), organisation: '', mayRead: false, service: $service)->index();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
		self::assertSame(['total' => 3], $response->getData());
	}//end testNoOrganisationAsksForThePortfolio()

	public function testAReadableOrganisationIsPassedOn(): void {
		$service = $this->createMock(LicensePostureServiceInterface::class);
		$service->expects($this->once())->method('portfolio')->with('org-1')->willReturn(['total' => 1]);

		$response = $this->controller(user: $this->createMock(IUser::class), organisation: 'org-1', mayRead: true, service: $service)->index();

		self::assertSame(Http::STATUS_OK, $response->getStatus());
	}//end testAReadableOrganisationIsPassedOn()

	public function testAFailingReadIsAServerError(): void {
		$service = $this->createMock(LicensePostureServiceInterface::class);
		$service->method('portfolio')->willThrowException(new Exception('OpenRegister app is not installed'));

		$response = $this->controller(user: $this->createMock(IUser::class), organisation: '', mayRead: true, service: $service)->index();

		self::assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		self::assertSame('OpenRegister app is not installed', $response->getData()['error']);
	}//end testAFailingReadIsAServerError()

	/**
	 * The controller over a request, a session and an access rule.
	 *
	 * @param IUser|null                     $user         The signed-in user.
	 * @param string                         $organisation The requested organisation.
	 * @param boolean                        $mayRead      Whether the user may read it.
	 * @param LicensePostureServiceInterface $service      The posture service.
	 *
	 * @return LicensePostureController The controller.
	 */
	private function controller(?IUser $user, string $organisation, bool $mayRead, LicensePostureServiceInterface $service): LicensePostureController {
		$request = $this->createMock(IRequest::class);
		$request->method('getParam')->willReturn($organisation);
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$access = $this->createMock(OrganisationReportAccessInterface::class);
		$access->method('mayRead')->willReturn($mayRead);

		return new LicensePostureController(appName: 'stackiq', request: $request, userSession: $session, posture: $service, access: $access);
	}//end controller()
}//end class
