<?php

/**
 * Unit tests for PortalClaimedUsageController.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\PortalClaimedUsageController;
use OCA\Stackiq\Portal\PortalAssertionVerifier;
use OCA\Stackiq\Service\ClaimedUsageService;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Portaliq forwards a supplier's answer with its signed subject assertion; the
 * real verifier runs against a test secret.
 *
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
 */
#[CoversClass(\OCA\Stackiq\Controller\PortalClaimedUsageController::class)]
#[CoversClass(\OCA\Stackiq\Portal\PortalAssertionVerifier::class)]
class PortalClaimedUsageControllerTest extends TestCase {

	private const SECRET = 'a-test-secret-of-enough-length';

	/**
	 * The service double.
	 *
	 * @var ClaimedUsageService&MockObject
	 */
	private ClaimedUsageService&MockObject $claims;

	/**
	 * The throttler double.
	 *
	 * @var IThrottler&MockObject
	 */
	private IThrottler&MockObject $throttler;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->claims = $this->createMock(originalClassName: ClaimedUsageService::class);
		$this->throttler = $this->createMock(originalClassName: IThrottler::class);
	}//end setUp()

	/**
	 * A compact HS256 assertion as portaliq mints it.
	 *
	 * @param array<string, mixed> $claims Claims over the defaults.
	 * @param string               $secret The signing secret.
	 *
	 * @return string
	 */
	private static function assertion(array $claims = [], string $secret = self::SECRET): string {
		$encode = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
		$header = $encode((string)json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
		$body = $encode(
			(string)json_encode(
				array_merge(
					[
						'iss' => 'portaliq',
						'use' => 'assertion',
						'sub' => 'carla',
						'audience' => 'vendor-org',
						'organisation' => 'sc',
						'trust' => 'low',
						'jti' => 'j-1',
						'iat' => time(),
						'exp' => time() + 60,
					],
					$claims
				)
			)
		);
		return $header . '.' . $body . '.' . $encode(hash_hmac('sha256', $header . '.' . $body, $secret, true));
	}//end assertion()

	/**
	 * The controller for a request with this assertion and body.
	 *
	 * @param string               $assertion The X-Portal-Subject header value.
	 * @param array<string, mixed> $body      The forwarded body.
	 *
	 * @return PortalClaimedUsageController
	 */
	private function controller(string $assertion, array $body = ['usageId' => 'usage-1']): PortalClaimedUsageController {
		$request = $this->createMock(originalClassName: IRequest::class);
		$request->method('getHeader')->willReturnMap([['X-Portal-Subject', $assertion]]);
		$request->method('getParam')->willReturnCallback(static fn (string $key, mixed $default = null): mixed => ($body[$key] ?? $default));
		$request->method('getRemoteAddress')->willReturn('127.0.0.1');

		return new PortalClaimedUsageController(
			request: $request,
			verifier: new PortalAssertionVerifier(secretOverride: self::SECRET),
			claims: $this->claims,
			throttler: $this->throttler,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end controller()

	/**
	 * The proven usage and the asserted user reach the service; the client cannot name the user.
	 *
	 * @return void
	 */
	public function testTheAssertedUserAnswersTheForwardedUsage(): void {
		$this->claims->expects($this->exactly(count: 2))->method('answerAsMember')
			->willReturnCallback(
				static fn (string $uuid, string $answer, string $userId): array => [
					'status' => 'ok',
					'usage' => ['id' => $uuid, 'providerResponse' => $answer, 'by' => $userId],
				]
			);

		$accepted = $this->controller(assertion: self::assertion(), body: ['usageId' => 'usage-1', 'userId' => 'mallory'])->accept();
		self::assertSame(expected: 200, actual: $accepted->getStatus());
		self::assertSame(expected: ['id' => 'usage-1', 'providerResponse' => 'accepted', 'by' => 'carla'], actual: $accepted->getData()['usage']);

		$declined = $this->controller(assertion: self::assertion())->decline();
		self::assertSame(expected: 'declined', actual: $declined->getData()['usage']['providerResponse']);
	}//end testTheAssertedUserAnswersTheForwardedUsage()

	/**
	 * No assertion, a forged or expired one, or a session token: 401, throttled, nothing answered.
	 *
	 * @return void
	 */
	public function testWithoutAValidAssertionNothingIsAnswered(): void {
		$this->claims->expects($this->never())->method('answerAsMember');
		$this->throttler->expects($this->exactly(count: 4))->method('registerAttempt');

		$refused = [
			'',
			self::assertion(secret: 'another-secret-of-enough-length'),
			self::assertion(claims: ['exp' => time() - 1]),
			self::assertion(claims: ['use' => null]),
		];
		foreach ($refused as $assertion) {
			self::assertSame(expected: 401, actual: $this->controller(assertion: $assertion)->accept()->getStatus());
		}
	}//end testWithoutAValidAssertionNothingIsAnswered()

	/**
	 * A subject of another audience is refused before the service runs.
	 *
	 * @return void
	 */
	public function testAnotherAudienceIsRefused(): void {
		$this->claims->expects($this->never())->method('answerAsMember');

		$participant = $this->controller(assertion: self::assertion(claims: ['audience' => 'participant-org']));
		self::assertSame(expected: 403, actual: $participant->decline()->getStatus());
	}//end testAnotherAudienceIsRefused()

	/**
	 * The service's refusals map to their statuses, and a foreign usage is throttled.
	 *
	 * @return void
	 */
	public function testServiceRefusalsMapToStatuses(): void {
		$this->claims->method('answerAsMember')->willReturnOnConsecutiveCalls(
			['status' => 'forbidden'],
			['status' => 'not_found'],
			['status' => 'invalid'],
			['status' => 'unavailable']
		);
		$this->throttler->expects($this->exactly(count: 2))->method('registerAttempt');

		foreach ([403, 404, 400, 503] as $status) {
			self::assertSame(expected: $status, actual: $this->controller(assertion: self::assertion())->accept()->getStatus());
		}
	}//end testServiceRefusalsMapToStatuses()

	/**
	 * A usageId that is not text is passed on as empty, so the service answers
	 * it as invalid; a throttler that fails to register a refusal is logged,
	 * not raised.
	 *
	 * @return void
	 */
	public function testANonTextUsageIdIsEmptyAndAThrottlerFailureIsSwallowed(): void {
		$this->claims->expects($this->once())->method('answerAsMember')
			->with('', 'accepted', 'carla')
			->willReturn(['status' => 'invalid']);
		self::assertSame(expected: 400, actual: $this->controller(assertion: self::assertion(), body: ['usageId' => ['usage-1']])->accept()->getStatus());

		$this->throttler->method('registerAttempt')->willThrowException(new \RuntimeException('cache down'));
		self::assertSame(expected: 401, actual: $this->controller(assertion: '')->decline()->getStatus());
	}//end testANonTextUsageIdIsEmptyAndAThrottlerFailureIsSwallowed()
}//end class
