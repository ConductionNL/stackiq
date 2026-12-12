<?php

/**
 * Stackiq EnvironmentReportController
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use DateTimeImmutable;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Environment\EnvironmentService;
use OCA\Stackiq\Service\Environment\ReportPayload;
use OCA\Stackiq\Service\Environment\ReportTokens;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\ICacheFactory;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The report a self-hosted client (or the AIO back-up script) sends, guarded by a per-environment token.
 *
 * The token is checked before the body is read. A wrong token counts for
 * Nextcloud's brute-force protection; a valid one is rate-limited per
 * environment. Only the whitelisted fields are stored.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
class EnvironmentReportController extends Controller {

	/**
	 * The brute-force action of a refused token.
	 */
	public const THROTTLE_ACTION = 'stackiq_environment_report';

	/**
	 * Reports one environment may send per hour.
	 */
	public const REPORTS_PER_HOUR = 6;

	/**
	 * Constructor.
	 *
	 * @param IRequest           $request      The request.
	 * @param ReportTokens       $tokens       The report tokens.
	 * @param EnvironmentService $environments The environment actions.
	 * @param IThrottler         $throttler    Nextcloud's brute-force throttler.
	 * @param ICacheFactory      $caches       The cache factory, for the per-environment rate limit.
	 * @param LoggerInterface    $logger       The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly ReportTokens $tokens,
		private readonly EnvironmentService $environments,
		private readonly IThrottler $throttler,
		private readonly ICacheFactory $caches,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Receive a report.
	 *
	 * @return JSONResponse 202 stored, 400 malformed, 401 wrong token, 404 environment gone, 429 too often.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 60, period: 3600)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function report(): JSONResponse {
		$environmentId = $this->tokens->verify(token: self::bearer(header: (string) $this->request->getHeader('Authorization')));
		if ($environmentId === null) {
			$this->registerRefused();
			return new JSONResponse(['status' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->overLimit(environmentId: $environmentId) === true) {
			$response = new JSONResponse(['status' => 'too_many_reports'], Http::STATUS_TOO_MANY_REQUESTS);
			$response->addHeader('Retry-After', '600');
			return $response;
		}

		$report = ReportPayload::parse(body: $this->body());
		if ($report['refusal'] !== null) {
			return new JSONResponse(['status' => 'invalid', 'message' => $report['refusal']], Http::STATUS_BAD_REQUEST);
		}

		try {
			$stored = $this->environments->storeReport(environmentId: $environmentId, report: $report, now: new DateTimeImmutable());
		} catch (Throwable $e) {
			$this->logger->warning('EnvironmentReportController: the report was refused', ['environment' => $environmentId, 'error' => $e->getMessage()]);
			return new JSONResponse(['status' => 'refused'], Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		if ($stored === false) {
			return new JSONResponse(['status' => 'not_found'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['status' => 'stored'], Http::STATUS_ACCEPTED);
	}//end report()

	/**
	 * The token of a `Bearer` authorization header.
	 *
	 * @param string $header The header.
	 *
	 * @return string The token, '' when there is none.
	 */
	public static function bearer(string $header): string {
		if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $match) !== 1) {
			return '';
		}

		return $match[1];
	}//end bearer()

	/**
	 * The request body as parameters, without the framework's own.
	 *
	 * @return array<string, mixed>
	 */
	private function body(): array {
		$params = $this->request->getParams();
		unset($params['_route']);
		return $params;
	}//end body()

	/**
	 * Count a refused token for Nextcloud's brute-force protection.
	 *
	 * @return void
	 */
	private function registerRefused(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: $this->request->getRemoteAddress());
		} catch (Throwable $e) {
			$this->logger->warning('EnvironmentReportController: registering a refused token failed', ['error' => $e->getMessage()]);
		}
	}//end registerRefused()

	/**
	 * Count this report against the environment's hour, and say whether it is one too many.
	 *
	 * @param string $environmentId The environment.
	 *
	 * @return bool
	 */
	private function overLimit(string $environmentId): bool {
		try {
			$cache = $this->caches->createDistributed('stackiq-environment-report');
			$key   = $environmentId . '-' . gmdate('YmdH');
			$count = ((int) ($cache->get($key) ?? 0) + 1);
			$cache->set($key, $count, 3600);
		} catch (Throwable $e) {
			return false;
		}

		return $count > self::REPORTS_PER_HOUR;
	}//end overLimit()
}//end class
