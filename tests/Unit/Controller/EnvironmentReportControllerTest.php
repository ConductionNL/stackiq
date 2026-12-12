<?php

/**
 * The token-guarded report endpoint.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\EnvironmentReportController;
use OCA\Stackiq\Service\Environment\EnvironmentService;
use OCA\Stackiq\Service\Environment\ReportTokens;
use OCA\Stackiq\Tests\Unit\Support\FakeEnvironmentRecords;
use OCP\AppFramework\Http;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../Support/FakeEnvironmentRecords.php';

/**
 * REQ-ESF-004 and REQ-ESF-004-b.
 */
class EnvironmentReportControllerTest extends TestCase {

	private const VELDHUIS = '5b2c0f4e-1111-4a9b-8c1d-9f0e1a2b3c4d';

	/**
	 * The records.
	 *
	 * @var FakeEnvironmentRecords
	 */
	private FakeEnvironmentRecords $records;

	/**
	 * The app config values.
	 *
	 * @var array<string, string>
	 */
	private array $config = [];

	/**
	 * The refused attempts registered.
	 *
	 * @var integer
	 */
	private int $attempts = 0;

	/**
	 * Whether the request body was read.
	 *
	 * @var boolean
	 */
	private bool $bodyRead = false;

	/**
	 * Veldhuis's environment.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->records = new FakeEnvironmentRecords();
		$this->records->put('environment', self::VELDHUIS, ['host' => 'cloud.veldhuis.nl', 'kind' => 'self-hosted', 'status' => 'active', 'client' => 'client-veldhuis', 'hostingParty' => null]);
	}//end setUp()

	/**
	 * The token service over an in-memory app config and a plain hasher.
	 *
	 * @return ReportTokens
	 */
	private function tokens(): ReportTokens {
		$config = $this->createMock(IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$config->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default));
		$hasher = $this->createMock(IHasher::class);
		$hasher->method('hash')->willReturnCallback(static fn (string $secret): string => 'h:' . hash('sha256', $secret));
		$hasher->method('verify')->willReturnCallback(static fn (string $secret, string $hash): bool => hash_equals($hash, 'h:' . hash('sha256', $secret)));
		$random = $this->createMock(ISecureRandom::class);
		$random->method('generate')->willReturn(str_repeat('a', 48));
		return new ReportTokens($config, $hasher, $random);
	}//end tokens()

	/**
	 * The controller for a request with this authorization header and body.
	 *
	 * @param ReportTokens         $tokens The tokens.
	 * @param string               $header The authorization header.
	 * @param array<string, mixed> $body   The body.
	 *
	 * @return EnvironmentReportController
	 */
	private function controller(ReportTokens $tokens, string $header, array $body): EnvironmentReportController {
		$request = $this->createMock(IRequest::class);
		$request->method('getHeader')->willReturn($header);
		$request->method('getRemoteAddress')->willReturn('203.0.113.7');
		$request->method('getParams')->willReturnCallback(function () use ($body): array {
			$this->bodyRead = true;
			return $body;
		});
		$throttler = $this->createMock(IThrottler::class);
		$throttler->method('registerAttempt')->willReturnCallback(function (): void {
			$this->attempts++;
		});
		$cache = $this->createMock(ICache::class);
		$caches = $this->createMock(ICacheFactory::class);
		$caches->method('createDistributed')->willReturn($cache);

		return new EnvironmentReportController($request, $tokens, new EnvironmentService($this->records, $tokens), $throttler, $caches, new NullLogger());
	}//end controller()

	/**
	 * Scenario "Veldhuis reports": the versions and the report time, nothing else.
	 *
	 * @return void
	 */
	public function testVeldhuisReports(): void {
		$tokens = $this->tokens();
		$token  = $tokens->issue(environmentId: self::VELDHUIS);
		$this->assertStringNotContainsString(substr($token, 37), implode('', $this->config), 'the secret is stored hashed only');

		$response = $this->controller($tokens, 'Bearer ' . $token, ['nextcloudVersion' => '31.0.4', 'apps' => [['id' => 'pipelinq', 'version' => '1.5.2', 'enabled' => true]], 'hostingParty' => 'Forged'])->report();

		$this->assertSame(Http::STATUS_ACCEPTED, $response->getStatus());
		$stored = $this->records->find('environment', self::VELDHUIS);
		$this->assertSame('31.0.4', $stored['nextcloudVersion']);
		$this->assertSame([['appId' => 'pipelinq', 'installedVersion' => '1.5.2', 'enabled' => true]], $stored['apps']);
		$this->assertSame('self-report', $stored['reportSource']);
		$this->assertNotEmpty($stored['lastReportedAt']);
		$this->assertNull($stored['hostingParty'], 'a report writes only the whitelisted fields');
	}//end testVeldhuisReports()

	/**
	 * Scenario "A wrong token changes nothing": 401, nothing stored, the body unread, the failure counted.
	 *
	 * @return void
	 */
	public function testAWrongTokenChangesNothing(): void {
		$tokens = $this->tokens();
		$tokens->issue(environmentId: self::VELDHUIS);
		$before = $this->records->rows;

		foreach (['Bearer ' . self::VELDHUIS . '.' . str_repeat('b', 48), 'Bearer nonsense', ''] as $header) {
			$response = $this->controller($tokens, $header, ['nextcloudVersion' => '1.0.0'])->report();
			$this->assertSame(Http::STATUS_UNAUTHORIZED, $response->getStatus());
		}

		$this->assertSame($before, $this->records->rows);
		$this->assertFalse($this->bodyRead, 'the token is checked before the body is read');
		$this->assertSame(3, $this->attempts);
	}//end testAWrongTokenChangesNothing()

	/**
	 * A malformed report is refused with 400 and stores nothing.
	 *
	 * @return void
	 */
	public function testAMalformedReportIsRefused(): void {
		$tokens = $this->tokens();
		$token  = $tokens->issue(environmentId: self::VELDHUIS);
		$before = $this->records->rows;

		$response = $this->controller($tokens, 'Bearer ' . $token, ['apps' => 'everything'])->report();

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertSame($before, $this->records->rows);
	}//end testAMalformedReportIsRefused()

	/**
	 * The bearer header is parsed strictly.
	 *
	 * @return void
	 */
	public function testBearer(): void {
		$this->assertSame('abc.def', EnvironmentReportController::bearer(header: 'Bearer abc.def'));
		$this->assertSame('', EnvironmentReportController::bearer(header: 'Basic abc'));
	}//end testBearer()
}//end class
