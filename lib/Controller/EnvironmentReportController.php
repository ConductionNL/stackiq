<?php

/**
 * Stackiq self-hosted environment report controller.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use DateTimeImmutable;
use InvalidArgumentException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Environment\BackupReport;
use OCA\Stackiq\Service\Environment\EnvironmentReportService;
use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * A self-hosted client posts its versions here with its environment's token; staff issue
 * that token. The token is checked before anything of the body is used; a wrong token
 * answers 401 and counts for Nextcloud's brute-force protection.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
class EnvironmentReportController extends Controller {

	public const BRUTE_FORCE_ACTION = 'stackiq_environment_report';

	/**
	 * Constructor.
	 *
	 * @param IRequest                 $request The request.
	 * @param EnvironmentReportService $reports The reports.
	 * @param BackupReport             $backups The back-up reports of instances.
	 * @param EnvironmentStaffGroups   $staff   The staff groups.
	 * @param IUserSession             $session The user session.
	 * @param LoggerInterface          $logger  The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentReportService $reports,
		private readonly BackupReport $backups,
		private readonly EnvironmentStaffGroups $staff,
		private readonly IUserSession $session,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Accept a report: `Authorization: Bearer <token>`. A self-hosted environment posts
	 * {nextcloudVersion, apps: [{id, version, enabled}]}; an instance posts only
	 * {backup: {kind, startedAt, finishedAt, result, sizeBytes}} (design Q11). Any other field is dropped.
	 *
	 * @return JSONResponse 200 {reportedAt}, 401 for a token that matches none, 400 for a malformed
	 *                      report, 429 within an hour of the last report, 409 when the environment no
	 *                      longer takes reports, 500 when it could not be stored.
	 *
	 * @auth public token: a per-environment report token, checked before the body is read.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 3600)]
	#[BruteForceProtection(action: self::BRUTE_FORCE_ACTION)]
	public function report(): JSONResponse {
		$environment = $this->reports->environmentOf(token: self::bearer(header: $this->request->getHeader('Authorization')));
		if ($environment === null) {
			$response = new JSONResponse(['error' => 'Unknown report token'], Http::STATUS_UNAUTHORIZED);
			$response->throttle(['action' => self::BRUTE_FORCE_ACTION]);
			return $response;
		}

		$now = new DateTimeImmutable('now');
		if ($this->reports->tooSoon(environment: $environment, now: $now) === true) {
			return new JSONResponse(['error' => 'At most one report per hour'], Http::STATUS_TOO_MANY_REQUESTS);
		}

		try {
			if ($this->reports->kindOf(environment: $environment) === 'instance') {
				$this->backups->accept(environment: $environment, backup: $this->request->getParam('backup'), now: $now);
				return new JSONResponse(['reportedAt' => $now->format(DATE_ATOM)]);
			}

			$fields = $this->reports->accept(
				environment: $environment,
				nextcloudVersion: $this->request->getParam('nextcloudVersion'),
				apps: $this->request->getParam('apps'),
				now: $now
			);
		} catch (InvalidArgumentException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		} catch (RuntimeException $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_CONFLICT);
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentReportController: could not store a report', ['environment' => $environment, 'error' => $e->getMessage()]);
			return new JSONResponse(['error' => 'The report could not be stored'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(['reportedAt' => $fields['lastReportedAt']]);
	}//end report()

	/**
	 * Issue a new report token for a self-hosted or instance environment; it replaces the
	 * earlier one and is shown only in this answer.
	 *
	 * @param string $id The environment uuid.
	 *
	 * @return JSONResponse 201 {token}, 403 outside the staff groups, 404 when not a readable environment that takes reports.
	 *
	 * @auth staff group check on environment_staff_groups (administrators when empty).
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	#[NoAdminRequired]
	public function issueToken(string $id): JSONResponse {
		$user = $this->session->getUser();
		if ($user === null || $this->staff->isStaff(uid: $user->getUID()) === false) {
			return new JSONResponse(['error' => 'Only environment staff may issue report tokens'], Http::STATUS_FORBIDDEN);
		}

		$token = $this->reports->issueToken(environment: $id);
		if ($token === null) {
			return new JSONResponse(['error' => 'No environment with this id takes reports'], Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(['token' => $token], Http::STATUS_CREATED);
	}//end issueToken()

	/**
	 * The token of a bearer Authorization header, or ''.
	 *
	 * @param string $header The header value.
	 *
	 * @return string
	 */
	private static function bearer(string $header): string {
		if (preg_match('/^Bearer\s+(\S+)$/i', trim($header), $match) !== 1) {
			return '';
		}

		return $match[1];
	}//end bearer()
}//end class
