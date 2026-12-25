<?php

/**
 * Unit tests for PortalAssertionVerifier.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Portal
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Portal;

use OCA\Stackiq\Portal\PortalAssertionVerifier;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A portal assertion is accepted only when it is a well-formed HS256 token from
 * portaliq, signed with its secret, current, and naming a subject.
 *
 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
 */
final class PortalAssertionVerifierTest extends TestCase {

	private const SECRET = 'a-portal-secret-of-32-characters';

	/**
	 * Base64url without padding.
	 *
	 * @param string $bytes The bytes.
	 *
	 * @return string
	 */
	private static function b64(string $bytes): string {
		return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
	}//end b64()

	/**
	 * A signed token.
	 *
	 * @param array<string, mixed>|string $claims The claims, or raw claim text.
	 * @param array<string, mixed>        $header The header.
	 * @param string                      $secret The signing secret.
	 *
	 * @return string
	 */
	private static function token(
		array|string $claims,
		array $header = ['alg' => 'HS256', 'typ' => 'JWT'],
		string $secret = self::SECRET
	): string {
		$head = self::b64((string)json_encode($header));
		$body = self::b64(is_string($claims) === true ? $claims : (string)json_encode($claims));

		return $head . '.' . $body . '.' . self::b64(hash_hmac('sha256', $head . '.' . $body, $secret, true));
	}//end token()

	/**
	 * Valid claims, with overrides.
	 *
	 * @param array<string, mixed> $overrides The changed claims; null removes one.
	 *
	 * @return array<string, mixed>
	 */
	private static function claims(array $overrides = []): array {
		$claims = array_merge(
			['use' => 'assertion', 'iss' => 'portaliq', 'sub' => 'supplier-1', 'iat' => time() - 10, 'exp' => time() + 300],
			$overrides
		);

		return array_filter($claims, static fn (mixed $value): bool => $value !== null);
	}//end claims()

	/**
	 * A verifier whose logger records the rejection reason.
	 *
	 * @param array<int, string> $reasons The recorded reasons.
	 * @param string|null        $secret  The secret override.
	 *
	 * @return PortalAssertionVerifier
	 */
	private function verifier(array &$reasons, ?string $secret = self::SECRET): PortalAssertionVerifier {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('debug')->willReturnCallback(
			static function (string $message, array $context) use (&$reasons): void {
				$reasons[] = $context['reason'];
			}
		);

		return new PortalAssertionVerifier(secretOverride: $secret, logger: $logger);
	}//end verifier()

	/**
	 * A valid assertion gives its claims and logs nothing.
	 *
	 * @return void
	 */
	public function testValidAssertionGivesItsClaims(): void {
		$reasons = [];
		$claims  = self::claims();

		$this->assertSame($claims, $this->verifier(reasons: $reasons)->verify(jwt: self::token(claims: $claims)));
		$this->assertSame([], $reasons);
	}//end testValidAssertionGivesItsClaims()

	/**
	 * The tokens refused and the reason logged for each.
	 *
	 * Each row builds its token when the test runs, not when the suite
	 * starts: provider data is created before any test runs, and a token
	 * timed against that moment no longer means the same thing on a slow run.
	 *
	 * @return array<string, array{0: callable(): string, 1: string}>
	 */
	public static function refusals(): array {
		return [
			'two parts' => [static fn (): string => 'a.b', 'malformed structure'],
			'empty part' => [static fn (): string => 'a..c', 'malformed structure'],
			'other algorithm' => [static fn (): string => self::token(claims: self::claims(), header: ['alg' => 'none']), 'unexpected algorithm'],
			'header not json' => [static fn (): string => self::b64('x') . '.' . self::b64('{}') . '.' . self::b64('s'), 'unexpected algorithm'],
			'wrong secret' => [static fn (): string => self::token(claims: self::claims(), secret: 'another-secret-of-enough-length'), 'signature mismatch'],
			'claims not json' => [static fn (): string => self::token(claims: 'not json'), 'malformed claims'],
			'not an assertion' => [static fn (): string => self::token(claims: self::claims(['use' => 'session'])), 'not an assertion'],
			'other issuer' => [static fn (): string => self::token(claims: self::claims(['iss' => 'someone'])), 'unexpected issuer'],
			'expired' => [static fn (): string => self::token(claims: self::claims(['exp' => time() - 1])), 'expired or missing exp'],
			'no exp' => [static fn (): string => self::token(claims: self::claims(['exp' => null])), 'expired or missing exp'],
			'no iat' => [static fn (): string => self::token(claims: self::claims(['iat' => null])), 'implausible iat'],
			'iat in the future' => [static fn (): string => self::token(claims: self::claims(['iat' => time() + 120])), 'implausible iat'],
			'no subject' => [static fn (): string => self::token(claims: self::claims(['sub' => null])), 'missing subject'],
			'empty subject' => [static fn (): string => self::token(claims: self::claims(['sub' => ''])), 'missing subject'],
		];
	}//end refusals()

	/**
	 * Each faulty token is refused with its own reason.
	 *
	 * @param callable(): string $jwt    Builds the token.
	 * @param string             $reason The logged reason.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testFaultyTokenIsRefused(callable $jwt, string $reason): void {
		$reasons = [];

		$this->assertNull($this->verifier(reasons: $reasons)->verify(jwt: $jwt()));
		$this->assertSame([$reason], $reasons);
	}//end testFaultyTokenIsRefused()

	/**
	 * An iat after exp, inside the leeway, is refused as implausible.
	 *
	 * The token is built here, not in the data provider: provider data is
	 * built when the suite starts and a 20 second exp would be long past by
	 * the time this test runs.
	 *
	 * @return void
	 */
	public function testIssuedAtAfterExpiryIsRefused(): void {
		$reasons = [];
		$now     = time();
		$jwt     = self::token(claims: self::claims(['iat' => $now + 30, 'exp' => $now + 20]));

		$this->assertNull($this->verifier(reasons: $reasons)->verify(jwt: $jwt));
		$this->assertSame(['implausible iat'], $reasons);
	}//end testIssuedAtAfterExpiryIsRefused()

	/**
	 * An iat within the leeway of now is accepted.
	 *
	 * @return void
	 */
	public function testIatWithinTheLeewayIsAccepted(): void {
		$reasons = [];
		$claims  = self::claims(['iat' => time() + 30]);

		$this->assertSame($claims, $this->verifier(reasons: $reasons)->verify(jwt: self::token(claims: $claims)));
	}//end testIatWithinTheLeewayIsAccepted()

	/**
	 * A secret shorter than 16 characters, or none at all, refuses every token.
	 *
	 * @return void
	 */
	public function testShortOrMissingSecretRefusesEverything(): void {
		$reasons = [];
		$this->assertNull($this->verifier(reasons: $reasons, secret: 'short')->verify(jwt: self::token(claims: self::claims())));
		$this->assertSame(['no usable signing secret'], $reasons);

		$this->assertNull((new PortalAssertionVerifier())->verify(jwt: self::token(claims: self::claims())));
	}//end testShortOrMissingSecretRefusesEverything()

	/**
	 * Without an override the secret is portaliq's own signing secret.
	 *
	 * @return void
	 */
	public function testSecretComesFromPortaliq(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')
			->with('portaliq', 'jwt_signing_secret', '', false)
			->willReturn(self::SECRET);

		$claims = self::claims();
		$this->assertSame(
			$claims,
			(new PortalAssertionVerifier(appConfig: $config))->verify(jwt: self::token(claims: $claims))
		);
	}//end testSecretComesFromPortaliq()
}//end class
