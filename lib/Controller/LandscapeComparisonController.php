<?php

/**
 * Landscape comparison controller for Stackiq.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-002-an-information-manager-shall-compare-todays-landscape-with-the-plan-on-a-date
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use DomainException;
use Exception;
use InvalidArgumentException;
use OCA\Stackiq\Kernel\Contracts\LandscapeComparisonServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OutOfBoundsException;

/**
 * Serves the comparison of one organisation's landscape today with the plan, or a scenario, on a date.
 *
 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-002-an-information-manager-shall-compare-todays-landscape-with-the-plan-on-a-date
 */
class LandscapeComparisonController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string                              $appName       The app name.
	 * @param IRequest                            $request       The request.
	 * @param LandscapeComparisonServiceInterface $comparison    Builds the comparison.
	 * @param OrganisationReportRequest           $reportRequest The requested organisation and whether the user may read it.
	 *
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-002-an-information-manager-shall-compare-todays-landscape-with-the-plan-on-a-date
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly LandscapeComparisonServiceInterface $comparison,
		private readonly OrganisationReportRequest $reportRequest,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The comparison for `?organisation=` on `?date=`, or for `?scenario=`; refused before any read when the user may not read the organisation.
	 *
	 * @return JSONResponse The comparison, or an error.
	 *
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-002-an-information-manager-shall-compare-todays-landscape-with-the-plan-on-a-date
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-003-an-information-manager-shall-write-a-scenario-of-additions-phase-outs-and-replacements
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse {
		return ($this->reportRequest->refusal() ?? $this->compared());
	}//end index()

	/**
	 * The comparison for the request, or the error its failure maps to.
	 *
	 * @return JSONResponse The comparison, or an error.
	 *
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-002-an-information-manager-shall-compare-todays-landscape-with-the-plan-on-a-date
	 */
	private function compared(): JSONResponse {
		try {
			return new JSONResponse($this->comparison->compare(
				organisationUuid: $this->reportRequest->organisation(),
				date: (string)$this->request->getParam('date', ''),
				scenarioId: (string)$this->request->getParam('scenario', '')
			));
		} catch (Exception $e) {
			return $this->failure(failure: $e);
		}
	}//end compared()

	/**
	 * The error response for a failed comparison: a bad request, a refused read, a missing scenario, or a server error.
	 *
	 * @param Exception $failure What the comparison threw.
	 *
	 * @return JSONResponse The error.
	 *
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-002-an-information-manager-shall-compare-todays-landscape-with-the-plan-on-a-date
	 */
	private function failure(Exception $failure): JSONResponse {
		$statuses = [
			InvalidArgumentException::class => Http::STATUS_BAD_REQUEST,
			DomainException::class          => Http::STATUS_FORBIDDEN,
			OutOfBoundsException::class     => Http::STATUS_NOT_FOUND,
		];
		foreach ($statuses as $class => $status) {
			if ($failure instanceof $class) {
				return new JSONResponse(['message' => $failure->getMessage()], $status);
			}
		}

		return new JSONResponse(['error' => $failure->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
	}//end failure()
}//end class
