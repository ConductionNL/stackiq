<?php

/**
 * Portfolio Rationalization Report Controller for Stackiq.
 *
 * Serves the per-organisation portfolio rationalization report (TIME
 * quadrant counts, EOL exposure, cloud-transition share, annualised cost)
 * as JSON, plus a CSV export variant of the same bounded, organisation-
 * scoped row set.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-and-csv-export-are-scoped-to-the-requesters-authorised-organisations
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use Exception;
use OCA\Stackiq\Kernel\Contracts\PortfolioReportServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Controller for the portfolio rationalization report endpoint.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 */
class PortfolioReportController extends Controller {
	/**
	 * Constructor for PortfolioReportController.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request object.
	 * @param PortfolioReportServiceInterface $reportService The report aggregation service.
	 * @param OrganisationReportRequest $reportRequest The requested organisation and whether the user may read it.
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly PortfolioReportServiceInterface $reportService,
		private readonly OrganisationReportRequest $reportRequest,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Serve the portfolio rationalization report for an organisation, as
	 * JSON (default) or CSV (`?format=csv`).
	 *
	 * Deny-before-query (REQ-001/REQ-005 of `vendor-visibility-rbac`,
	 * applied to this endpoint per `portfolio-rationalization-time`
	 * REQ "Report and CSV export are scoped..."): the caller's
	 * organisation-access is resolved and checked BEFORE
	 * `PortfolioReportService::buildReport()`/`buildCsv()` ever issues an
	 * OpenRegister query for the requested organisation.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse|DataDownloadResponse
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-and-csv-export-are-scoped-to-the-requesters-authorised-organisations
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
	 */
	public function index() {
		$refusal = $this->reportRequest->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$organisation = $this->reportRequest->organisation();

		$format = (string)$this->request->getParam('format', 'json');

		try {
			return $this->report(organisation: $organisation, format: $format);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()

	/**
	 * Build the report of an organisation as a CSV download or as JSON.
	 *
	 * @param string $organisation The organisation uuid.
	 * @param string $format       `csv` or `json`.
	 *
	 * @return DataDownloadResponse|JSONResponse The report.
	 */
	private function report(string $organisation, string $format): DataDownloadResponse|JSONResponse {
		if ($format === 'csv') {
			$csv = $this->reportService->buildCsv(organisationUuid: $organisation);
			return new DataDownloadResponse($csv, 'portfolio-report-' . $organisation . '.csv', 'text/csv');
		}

		return new JSONResponse($this->reportService->buildReport(organisationUuid: $organisation));
	}//end report()
}//end class
