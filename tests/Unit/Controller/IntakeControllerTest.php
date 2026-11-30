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
		$intake = $this->createMock(IntakeService::class);
		$intake->expects($this->once())->method('submit')->with(['name' => 'Gemeente X'])->willReturn($result);
		return new IntakeController($this->request('203.0.113.9', ''), $intake, $this->createMock(ILimiter::class));

	}//end controller()

	/**
	 * A refused registration is 400 with the reason only.
	 *
	 * @return void
	 */
	public function testRefusalIs400WithTheReason(): void {
		$response = $this->controller(['ok' => false, 'reason' => 'name is required'])->submit(['name' => 'Gemeente X']);

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['message' => 'name is required'], $response->getData());

	}//end testRefusalIs400WithTheReason()

	/**
	 * An accepted registration is 202 with the uuid and status, never the stored object.
	 *
	 * @return void
	 */
	public function testAcceptedIs202AndEchoesNothingElse(): void {
		$response = $this->controller(['ok' => true, 'uuid' => 'u-1', 'status' => 'pending', 'object' => ['secret' => 'x']])->submit(['name' => 'Gemeente X']);

		$this->assertSame(202, $response->getStatus());
		$this->assertSame(
			[
				'ok' => true,
				'uuid' => 'u-1',
				'status' => 'pending',
				'message' => 'Registration received and queued for moderation',
			],
			$response->getData()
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
		$request = $this->createMock(IntakeTestRequest::class);
		$request->method('getRemoteAddress')->willReturn($address);
		$request->method('getHeader')->willReturnCallback(
			static fn (string $name): string => $name === IntakeController::PORTAL_HEADER ? $portalHeader : ''
		);
		$request->method('__get')->willReturnCallback(
			static fn (string $name): array => $name === 'server' ? ['SERVER_ADDR' => '192.0.2.10'] : []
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
		$limiter = $this->createMock(ILimiter::class);
		$limiter->expects($this->once())->method('registerAnonRequest')->willReturnCallback(
			static function (string $identifier, int $anonLimit, int $anonPeriod, string $ip) use (&$seen, $address): void {
				$seen = [$identifier, $anonLimit];
				TestCase::assertSame(3600, $anonPeriod);
				TestCase::assertSame($address, $ip);
			}
		);
		$intake = $this->createMock(IntakeService::class);
		$intake->method('submit')->willReturn(['ok' => true, 'uuid' => 'u-1', 'status' => 'pending']);
		(new IntakeController($this->request($address, $portalHeader), $intake, $limiter))->submit(['name' => 'Gemeente X']);
		return $seen;

	}//end budgetFor()

	/**
	 * A direct anonymous caller gets 5 an hour on its own address.
	 *
	 * @return void
	 */
	public function testADirectCallerHasTheDirectBudget(): void {
		$this->assertSame(['stackiq-intake-direct', IntakeController::DIRECT_LIMIT], $this->budgetFor('203.0.113.9', ''));
		$this->assertSame(5, IntakeController::DIRECT_LIMIT);

	}//end testADirectCallerHasTheDirectBudget()

	/**
	 * The portal's loopback forward (IPv4, IPv6, mapped, or the server's own address) shares the portal budget.
	 *
	 * @return void
	 */
	public function testThePortalForwardHasThePortalBudget(): void {
		foreach (['127.0.0.1', '::1', '::ffff:127.0.0.1', '192.0.2.10'] as $address) {
			$this->assertSame(['stackiq-intake-portal', IntakeController::PORTAL_LIMIT], $this->budgetFor($address, 'assertion'), $address);
		}

	}//end testThePortalForwardHasThePortalBudget()

	/**
	 * The header alone, from elsewhere, or loopback without the header, stays on the direct budget.
	 *
	 * @return void
	 */
	public function testTheHeaderOrLoopbackAloneIsNotAPortalForward(): void {
		$this->assertSame('stackiq-intake-direct', $this->budgetFor('203.0.113.9', 'assertion')[0]);
		$this->assertSame('stackiq-intake-direct', $this->budgetFor('127.0.0.1', '')[0]);
		$this->assertSame('stackiq-intake-direct', $this->budgetFor('1270.0.0.1', 'assertion')[0]);

	}//end testTheHeaderOrLoopbackAloneIsNotAPortalForward()

	/**
	 * A spent budget is 429 and never reaches the intake.
	 *
	 * @return void
	 */
	public function testASpentBudgetIs429(): void {
		$limiter = $this->createMock(ILimiter::class);
		$limiter->method('registerAnonRequest')->willThrowException($this->createMock(IRateLimitExceededException::class));
		$intake = $this->createMock(IntakeService::class);
		$intake->expects($this->never())->method('submit');

		$response = (new IntakeController($this->request('203.0.113.9', ''), $intake, $limiter))->submit(['name' => 'Gemeente X']);

		$this->assertSame(429, $response->getStatus());

	}//end testASpentBudgetIs429()
}//end class
