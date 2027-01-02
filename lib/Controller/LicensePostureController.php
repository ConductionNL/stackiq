<?php

/**
 * Serves the portfolio licence posture.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use Exception;
use OCA\Stackiq\Kernel\Contracts\LicensePostureServiceInterface;
use OCA\Stackiq\Kernel\Contracts\OrganisationReportAccessInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Serves the licence posture of the portfolio the caller may read.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */
class LicensePostureController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request, optionally carrying `?organisation=`.
	 * @param IUserSession $userSession The user session.
	 * @param LicensePostureServiceInterface $posture Builds the posture.
	 * @param OrganisationReportAccessInterface $access Who may read which organisation.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly IUserSession $userSession,
		private readonly LicensePostureServiceInterface $posture,
		private readonly OrganisationReportAccessInterface $access,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The portfolio posture, for one organisation when `?organisation=` is given.
	 *
	 * The answer also holds the per-vendor rollup (`vendors`), the SaaS subscriptions (`saas`, only those bought
	 * outside IT with `?saas=outside-it`), the seat rows of the counted licence contracts (`seats`) and, for an organisation, its open-source-first report (`organisation`).
	 * An organisation the caller may not read is refused before any query.
	 *
	 * @return JSONResponse The posture, or an error.
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		$organisation = (string)$this->request->getParam('organisation', '');
		$refusal      = $this->refusal(organisation: $organisation);
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$outsideItOnly = ((string)$this->request->getParam('saas', '') === 'outside-it');
			return new JSONResponse($this->posture->portfolio(organisationUuid: $this->nullIfEmpty(value: $organisation), outsideItOnly: $outsideItOnly));
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()

	/**
	 * A value, or null when it is empty.
	 *
	 * @param string $value The value.
	 *
	 * @return string|null The value or null.
	 */
	private function nullIfEmpty(string $value): ?string {
		if ($value === '') {
			return null;
		}

		return $value;
	}//end nullIfEmpty()

	/**
	 * The refusal of the request: 401 without a user, 403 for an organisation they may not read.
	 *
	 * @param string $organisation The requested organisation, empty for the whole portfolio.
	 *
	 * @return JSONResponse|null The refusal, or null when the posture may be built.
	 */
	private function refusal(string $organisation): ?JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($organisation !== '' && $this->access->mayRead(user: $user, organisationUuid: $organisation) === false) {
			return new JSONResponse(['message' => 'Not authorised for this organisation'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end refusal()
}//end class
