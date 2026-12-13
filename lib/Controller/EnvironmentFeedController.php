<?php

/**
 * Admin set-up of the environment feed flows integriq runs.
 *
 * AUTH (ADR-005): both endpoints are `#[AuthorizedAdminSetting(StackiqAdmin::class)]`;
 * the scheduled runs run as the administrator who set them up.
 *
 * @category Controller
 * @package  OCA\Stackiq\Controller
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\EnvironmentFeedService;
use OCA\Stackiq\Settings\StackiqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Shows and sets up the environment feed for one integriq source at a time.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 */
class EnvironmentFeedController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param IRequest               $request     The request.
	 * @param EnvironmentFeedService $feed        Sets up the flows.
	 * @param IUserSession           $userSession The signed-in user, who the runs run as.
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentFeedService $feed,
		private readonly IUserSession $userSession,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * The set-up sources, for the admin section.
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Stackiq\Settings\StackiqAdmin)
	 *
	 * @return JSONResponse The set-up.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 */
	#[AuthorizedAdminSetting(settings: StackiqAdmin::class)]
	public function config(): JSONResponse {
		return new JSONResponse($this->feed->status());
	}//end config()

	/**
	 * Set up, or set up again, the feed for one integriq source.
	 *
	 * @param string $kind   The environment kind: instance or self-hosted.
	 * @param string $source The integriq source, by slug, id or uuid.
	 *
	 * @AuthorizedAdminSetting(settings=OCA\Stackiq\Settings\StackiqAdmin)
	 *
	 * @return JSONResponse The outcome; 422 when nothing was created.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
	 */
	#[AuthorizedAdminSetting(settings: StackiqAdmin::class)]
	public function setUp(string $kind = '', string $source = ''): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['created' => false, 'message' => 'Sign in first.'], Http::STATUS_UNAUTHORIZED);
		}

		$result = $this->feed->setUp(kind: trim($kind), source: $source, runAs: $user->getUID());
		if ($result['created'] !== true) {
			return new JSONResponse($result, Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return new JSONResponse($result);
	}//end setUp()
}//end class
