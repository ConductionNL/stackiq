<?php

/**
 * Characterisation tests for IntakeController::submit().
 *
 * Pins the refusal body and the acknowledgement (which never echoes the
 * stored object) before the acknowledgement is built in its own step.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\IntakeController;
use OCA\Stackiq\Service\IntakeService;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;
use PHPUnit\Framework\TestCase;

/**
 * The request with its magic read-only properties ($server), so a mock can answer them.
 */
interface IntakeTestRequest extends IRequest {
	/**
	 * A magic property of the real request.
	 *
	 * @param string $name The property
	 *
	 * @return mixed
	 */
	public function __get(string $name): mixed;
}//end interface

/**
 * Tests for the anonymous intake endpoint.
 */
class IntakeControllerTest extends TestCase {

	/**
	 * Build the controller on an intake service that answers $result.
	 *
	 * @param array $result The service answer
	 *
	 * @return IntakeController
	 */
	private function controller(array $result): IntakeController {
		$intake = $this->createMock(originalClassName: IntakeService::class);
		$intake->expects($this->once())->method('submit')->with(['name' => 'Gemeente X'])->willReturn($result);
		return new IntakeController(
			request: $this->request(address: '203.0.113.9', portalHeader: ''),
			intake: $intake,
			limiter: $this->createMock(originalClassName: ILimiter::class),
			l10n: $this->l10n()
		);

	}//end controller()

	/**
	 * A translator that answers the text it is given.
	 *
	 * @return IL10N
	 */
	private function l10n(): IL10N {
		$l10n = $this->createMock(originalClassName: IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		return $l10n;

	}//end l10n()

	/**
	 * A duplicate of a pending registration is 409 with the translated message, so the portal shows it.
	 *
	 * @return void
	 */
	public function testADuplicateIs409(): void {
		$result = ['ok' => false, 'reason' => 'dup', 'uuid' => null, 'status' => null, 'duplicate' => true];
		$response = $this->controller(result: $result)->submit(['name' => 'Gemeente X']);

		$this->assertSame(expected: 409, actual: $response->getStatus());
		$this->assertSame(
			expected: ['message' => 'This organisation has already registered and is waiting for review'],
			actual: $response->getData()
		);

	}//end testADuplicateIs409()

	/**
	 * A refused registration is 400 with the reason only.
	 *
	 * @return void
	 */
	public function testRefusalIs400WithTheReason(): void {
		$response = $this->controller(result: ['ok' => false, 'reason' => 'name is required'])->submit(['name' => 'Gemeente X']);

		$this->assertSame(expected: 400, actual: $response->getStatus());
		$this->assertSame(expected: ['message' => 'name is required'], actual: $response->getData());

	}//end testRefusalIs400WithTheReason()

	/**
	 * An accepted registration is 202 with the uuid and status, never the stored object.
	 *
	 * @return void
	 */
	public function testAcceptedIs202AndEchoesNothingElse(): void {
		$result = ['ok' => true, 'uuid' => 'u-1', 'status' => 'pending', 'object' => ['secret' => 'x']];
		$response = $this->controller(result: $result)->submit(['name' => 'Gemeente X']);

		$this->assertSame(expected: 202, actual: $response->getStatus());
		$this->assertSame(
			expected: [
				'ok' => true,
				'uuid' => 'u-1',
				'status' => 'pending',
				'message' => 'Registration received and queued for moderation',
			],
			actual: $response->getData()
		);

	}//end testAcceptedIs202AndEchoesNothingElse()

	/**
	 * A request from $address, with $portalHeader as the portal's header, on a server at 192.0.2.10.
	 *
	 * @param string $address      The caller's address
	 * @param string $portalHeader The X-Portal-Subject header ('' when absent)
	 *
	 * @return IRequest
	 */
	private function request(string $address, string $portalHeader): IRequest {
		$headers = [IntakeController::PORTAL_HEADER => $portalHeader];
		$magic = ['server' => ['SERVER_ADDR' => '192.0.2.10']];
		$request = $this->createMock(originalClassName: IntakeTestRequest::class);
		$request->method('getRemoteAddress')->willReturn($address);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => ($headers[$name] ?? '')
		);
		$request->method('__get')->willReturnCallback(
			static fn (string $name): array => ($magic[$name] ?? [])
		);
		return $request;

	}//end request()

	/**
	 * The budget the limiter is asked for, for a caller at $address with $portalHeader.
	 *
	 * @param string $address      The caller's address
	 * @param string $portalHeader The X-Portal-Subject header
	 *
	 * @return array{0: string, 1: int} The identifier and limit
	 */
	private function budgetFor(string $address, string $portalHeader): array {
		$seen = [];
		$limiter = $this->createMock(originalClassName: ILimiter::class);
		$limiter->expects($this->once())->method('registerAnonRequest')->willReturnCallback(
			static function (string $identifier, int $anonLimit, int $anonPeriod, string $ip) use (&$seen, $address): void {
				$seen = [$identifier, $anonLimit];
				TestCase::assertSame(expected: 3600, actual: $anonPeriod);
				TestCase::assertSame(expected: $address, actual: $ip);
			}
		);
		$intake = $this->createMock(originalClassName: IntakeService::class);
		$intake->method('submit')->willReturn(['ok' => true, 'uuid' => 'u-1', 'status' => 'pending']);
		$controller = new IntakeController(
			request: $this->request(address: $address, portalHeader: $portalHeader),
			intake: $intake,
			limiter: $limiter,
			l10n: $this->l10n()
		);
		$controller->submit(['name' => 'Gemeente X']);
		return $seen;

	}//end budgetFor()

	/**
	 * A direct anonymous caller gets 5 an hour on its own address.
	 *
	 * @return void
	 */
	public function testADirectCallerHasTheDirectBudget(): void {
		$budget = $this->budgetFor(address: '203.0.113.9', portalHeader: '');

		$this->assertSame(expected: ['stackiq-intake-direct', IntakeController::DIRECT_LIMIT], actual: $budget);
		$this->assertSame(expected: 5, actual: IntakeController::DIRECT_LIMIT);

	}//end testADirectCallerHasTheDirectBudget()

	/**
	 * The portal's loopback forward (IPv4, IPv6, mapped, or the server's own address) shares the portal budget.
	 *
	 * @return void
	 */
	public function testThePortalForwardHasThePortalBudget(): void {
		foreach (['127.0.0.1', '::1', '::ffff:127.0.0.1', '192.0.2.10'] as $address) {
			$this->assertSame(
				expected: ['stackiq-intake-portal', IntakeController::PORTAL_LIMIT],
				actual: $this->budgetFor(address: $address, portalHeader: 'assertion'),
				message: $address
			);
		}

	}//end testThePortalForwardHasThePortalBudget()

	/**
	 * The header alone, from elsewhere, or loopback without the header, stays on the direct budget.
	 *
	 * @return void
	 */
	public function testTheHeaderOrLoopbackAloneIsNotAPortalForward(): void {
		$cases = [
			['203.0.113.9', 'assertion'],
			['127.0.0.1', ''],
			['1270.0.0.1', 'assertion'],
		];
		foreach ($cases as [$address, $header]) {
			$budget = $this->budgetFor(address: $address, portalHeader: $header);
			$this->assertSame(expected: 'stackiq-intake-direct', actual: $budget[0], message: $address);
		}

	}//end testTheHeaderOrLoopbackAloneIsNotAPortalForward()

	/**
	 * A spent budget is 429 and never reaches the intake.
	 *
	 * @return void
	 */
	public function testASpentBudgetIs429(): void {
		$limiter = $this->createMock(originalClassName: ILimiter::class);
		$spent = $this->createMock(originalClassName: IRateLimitExceededException::class);
		$limiter->method('registerAnonRequest')->willThrowException($spent);
		$intake = $this->createMock(originalClassName: IntakeService::class);
		$intake->expects($this->never())->method('submit');

		$controller = new IntakeController(
			request: $this->request(address: '203.0.113.9', portalHeader: ''),
			intake: $intake,
			limiter: $limiter,
			l10n: $this->l10n()
		);
		$response = $controller->submit(['name' => 'Gemeente X']);

		$this->assertSame(expected: 429, actual: $response->getStatus());

	}//end testASpentBudgetIs429()
}//end class
