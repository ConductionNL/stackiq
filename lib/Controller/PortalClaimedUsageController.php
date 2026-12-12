<?php

/**
 * Stackiq PortalClaimedUsageController
 *
 * Receives the accept and decline row actions portaliq forwards from the
 * supplier portal, for a usage another organisation claims of the
 * supplier's product.
 *
 * @category Controller
 * @package  OCA\Stackiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/portal-actions-and-sign-in/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\AppInfo\Application;
use OCA\Stackiq\Portal\PortalAssertionVerifier;
use OCA\Stackiq\Service\ClaimedUsageService;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\BruteForceProtection;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\Security\Bruteforce\IThrottler;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * POST /api/portal/claimed-usage/accept and /decline.
 *
 * Public pages, because portaliq calls them server to server without a
 * Nextcloud session. The only identity is portaliq's signed `X-Portal-Subject`
 * assertion: without a valid one the answer is 401. The subject must be a
 * `vendor-org` subject, and the service accepts the answer only from a member
 * of the usage's provider, checked before anything is written.
 *
 * @spec openspec/changes/portal-actions-and-sign-in/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
 */
class PortalClaimedUsageController extends Controller {

	/**
	 * The portal audience of a supplier's contacts.
	 *
	 * @var string
	 */
	public const AUDIENCE = 'vendor-org';

	/**
	 * Brute-force throttler action for refused assertions and foreign usages.
	 *
	 * @var string
	 */
	private const THROTTLE_ACTION = 'stackiq_portal_claimed_usage';

	/**
	 * HTTP status per service status.
	 *
	 * @var array<string, int>
	 */
	private const STATUS = [
		'ok'          => Http::STATUS_OK,
		'invalid'     => Http::STATUS_BAD_REQUEST,
		'forbidden'   => Http::STATUS_FORBIDDEN,
		'not_found'   => Http::STATUS_NOT_FOUND,
		'unavailable' => Http::STATUS_SERVICE_UNAVAILABLE,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest                $request   The request.
	 * @param PortalAssertionVerifier $verifier  Verifies portaliq's assertion.
	 * @param ClaimedUsageService     $claims    Records the answer.
	 * @param IThrottler              $throttler Counts refused calls.
	 * @param LoggerInterface         $logger    The logger.
	 */
	public function __construct(
		IRequest $request,
		private readonly PortalAssertionVerifier $verifier,
		private readonly ClaimedUsageService $claims,
		private readonly IThrottler $throttler,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: Application::APP_ID, request: $request);
	}//end __construct()

	/**
	 * `acceptClaimedUsage`: the supplier recognises the claim.
	 *
	 * @return JSONResponse 200 with the usage; 400, 401, 403, 404 or 503.
	 *
	 * @spec openspec/changes/portal-actions-and-sign-in/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function accept(): JSONResponse {
		return $this->answer(answer: 'accepted');
	}//end accept()

	/**
	 * `declineClaimedUsage`: the supplier does not recognise the claim; the usage stays.
	 *
	 * @return JSONResponse 200 with the usage; 400, 401, 403, 404 or 503.
	 *
	 * @spec openspec/changes/portal-actions-and-sign-in/specs/portal-contribution/spec.md#requirement-a-supplier-answers-a-claimed-usage-from-the-portal-req-port-006
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[BruteForceProtection(action: self::THROTTLE_ACTION)]
	public function decline(): JSONResponse {
		return $this->answer(answer: 'declined');
	}//end decline()

	/**
	 * Verify the subject, then record the answer.
	 *
	 * @param string $answer `accepted` or `declined`.
	 *
	 * @return JSONResponse
	 */
	private function answer(string $answer): JSONResponse {
		$claims = $this->verifier->verify(jwt: (string)$this->request->getHeader(PortalAssertionVerifier::HEADER));
		if ($claims === null) {
			$this->registerRefused();
			return new JSONResponse(['status' => 'unauthorized'], Http::STATUS_UNAUTHORIZED);
		}

		if (($claims['audience'] ?? '') !== self::AUDIENCE) {
			return new JSONResponse(['status' => 'forbidden'], Http::STATUS_FORBIDDEN);
		}

		$usageId = $this->request->getParam('usageId');
		if (is_string($usageId) === false) {
			$usageId = '';
		}

		$result = $this->claims->answerAsMember(uuid: trim($usageId), answer: $answer, userId: (string)$claims['sub']);
		if (in_array($result['status'], ['forbidden', 'not_found'], true) === true) {
			$this->registerRefused();
		}

		return new JSONResponse($result, (self::STATUS[$result['status']] ?? Http::STATUS_INTERNAL_SERVER_ERROR));
	}//end answer()

	/**
	 * Count a refused call with the brute-force throttler.
	 *
	 * @return void
	 */
	private function registerRefused(): void {
		try {
			$this->throttler->registerAttempt(action: self::THROTTLE_ACTION, ip: $this->request->getRemoteAddress());
		} catch (Throwable $e) {
			$this->logger->warning('Stackiq: registering a refused portal answer failed', ['exception' => $e->getMessage()]);
		}
	}//end registerRefused()
}//end class
