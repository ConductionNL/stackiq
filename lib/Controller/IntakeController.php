<?php

/**
 * Anonymous registration intake controller.
 *
 * The public, write-only entry point for anonymous self-service organisation
 * registrations. It accepts a single POST, hands the payload to IntakeService
 * (which validates anti-spam, strips privileged keys, and stores it as
 * `registratiestatus = pending` WITHOUT a `publicatiedatum`), and returns only
 * a queued acknowledgement — never the stored object.
 *
 * AUTH (ADR-005): `#[PublicPage]` because the submitter is unauthenticated, but
 * it is write-only to the moderation queue and exposes no read surface, so
 * there is no IDOR exposure — the pending record is invisible to anonymous
 * readers (no publicatiedatum) and only an admin can approve it. The intake
 * throttles itself (anti-spam): a direct anonymous caller gets 5 registrations
 * an hour per address. The portal's sign-up form forwards through the instance
 * loopback, so every portal visitor arrives from this server's own address;
 * that forward (from this server, carrying the portal's X-Portal-Subject
 * header) shares a larger budget of its own, after the portal has applied its
 * per-visitor limit. `#[AnonRateLimit]` stays as the outer ceiling (ADR-082) at
 * the portal budget, per address. `#[NoCSRFRequired]` because an anonymous client has no
 * CSRF token.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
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

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\IntakeServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\Security\RateLimiting\ILimiter;
use OCP\Security\RateLimiting\IRateLimitExceededException;

/**
 * Public, write-only anonymous registration intake.
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 */
class IntakeController extends Controller {
	/**
	 * Registrations an hour a direct anonymous caller may send from one address.
	 */
	public const DIRECT_LIMIT = 5;

	/**
	 * Registrations an hour the portal's forwards share; the portal limits each visitor first.
	 */
	public const PORTAL_LIMIT = 60;

	/**
	 * The header the portal's action forward carries (its signed subject assertion).
	 */
	public const PORTAL_HEADER = 'X-Portal-Subject';

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param IntakeServiceInterface $intake The intake service.
	 * @param ILimiter $limiter The rate limiter.
	 * @param IL10N $l10n Translates the duplicate message.
	 */
	public function __construct(
		IRequest $request,
		private readonly IntakeServiceInterface $intake,
		private readonly ILimiter $limiter,
		private readonly IL10N $l10n,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Submit an anonymous organisation registration into the moderation queue.
	 *
	 * @param array<string,mixed> $organisation The registration payload.
	 *
	 * @return JSONResponse `{ok, uuid, status}` (202 Accepted), 409 for a duplicate of a pending registration, or a 400/429.
	 *
	 * @PublicPage
	 * @NoCSRFRequired
	 * @spec           openspec/specs/open-data-publishing/spec.md
	 * @spec           openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: self::PORTAL_LIMIT, period: 3600)]
	public function submit(array $organisation = []): JSONResponse {
		if ($this->withinRateLimit() === false) {
			return new JSONResponse(
				data: ['message' => 'Too many registrations, try again later'],
				statusCode: Http::STATUS_TOO_MANY_REQUESTS
			);
		}

		$result = $this->intake->submit($organisation);
		if (($result['duplicate'] ?? false) === true) {
			// 409: a duplicate of a still-pending registration. The portal shows this message to the visitor.
			return new JSONResponse(
				data: ['message' => $this->l10n->t('This organisation has already registered and is waiting for review')],
				statusCode: Http::STATUS_CONFLICT
			);
		}

		if ($result['ok'] === false) {
			return new JSONResponse(
				data: ['message' => $result['reason']],
				statusCode: Http::STATUS_BAD_REQUEST
			);
		}

		return self::acknowledged(result: $result);
	}//end submit()

	/**
	 * Count this registration against its budget; false when the budget is spent.
	 *
	 * A forward from the portal (this server's own address and the portal's
	 * header) counts against the shared portal budget, any other caller against
	 * its own address's direct budget.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md
	 */
	private function withinRateLimit(): bool {
		$address = $this->request->getRemoteAddress();
		$identifier = 'stackiq-intake-direct';
		$limit = self::DIRECT_LIMIT;
		if ($this->isPortalForward(address: $address) === true) {
			$identifier = 'stackiq-intake-portal';
			$limit = self::PORTAL_LIMIT;
		}

		try {
			$this->limiter->registerAnonRequest(
				identifier: $identifier,
				anonLimit: $limit,
				anonPeriod: 3600,
				ip: $address
			);
		} catch (IRateLimitExceededException) {
			return false;
		}

		return true;
	}//end withinRateLimit()

	/**
	 * Whether this request is the portal's forward: from this server, with the portal's header.
	 *
	 * @param string $address The caller's address.
	 *
	 * @return bool
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md
	 */
	private function isPortalForward(string $address): bool {
		if ($this->request->getHeader(self::PORTAL_HEADER) === '') {
			return false;
		}

		$serverAddress = (string)($this->request->server['SERVER_ADDR'] ?? '');
		if ($serverAddress !== '' && $address === $serverAddress) {
			return true;
		}

		return self::isLoopback(address: $address);
	}//end isPortalForward()

	/**
	 * Whether an address is a loopback address (127.0.0.0/8, ::1, or 127.x mapped into IPv6).
	 *
	 * @param string $address The address.
	 *
	 * @return bool
	 */
	private static function isLoopback(string $address): bool {
		if ($address === '::1') {
			return true;
		}

		if (str_starts_with(strtolower($address), '::ffff:') === true) {
			$address = substr($address, 7);
		}

		return filter_var($address, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false
			&& str_starts_with($address, '127.') === true;
	}//end isLoopback()

	/**
	 * The 202 acknowledgement of a queued registration.
	 *
	 * Acknowledge only — never echo the stored object back to the anonymous caller.
	 *
	 * @param array<string,mixed> $result The intake result, with `uuid` and `status`.
	 *
	 * @return JSONResponse
	 */
	private static function acknowledged(array $result): JSONResponse {
		return new JSONResponse(
			data: [
				'ok' => true,
				'uuid' => $result['uuid'],
				'status' => $result['status'],
				'message' => 'Registration received and queued for moderation',
			],
			statusCode: Http::STATUS_ACCEPTED
		);
	}//end acknowledged()
}//end class
