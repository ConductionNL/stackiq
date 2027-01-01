<?php

/**
 * Reference component coverage controller for Stackiq.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-001-stackiq-shall-give-each-reference-component-a-coverage-state-for-one-organisation
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use Exception;
use OCA\Stackiq\Kernel\Contracts\PeerUsageServiceInterface;
use OCA\Stackiq\Kernel\Contracts\ReferenceCoverageServiceInterface;
use OCA\Stackiq\Service\ReferenceComponentPlate;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataDownloadResponse;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;

/**
 * Serves one organisation's reference component coverage, as JSON or CSV.
 *
 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-001-stackiq-shall-give-each-reference-component-a-coverage-state-for-one-organisation
 */
class ReferenceComponentCoverageController extends Controller {
	/**
	 * Constructor.
	 *
	 * @param string $appName The app name.
	 * @param IRequest $request The request.
	 * @param ReferenceCoverageServiceInterface $reportService Builds the report.
	 * @param OrganisationReportRequest $reportRequest The requested organisation and whether the user may read it.
	 * @param PeerUsageServiceInterface|null $peerUsage What comparable organisations use (REQ-GPL-002).
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ReferenceCoverageServiceInterface $reportService,
		private readonly OrganisationReportRequest $reportRequest,
		private readonly ?PeerUsageServiceInterface $peerUsage = null,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * The coverage of `?organisation=` (`format=csv` for CSV), refused before any query when the user may not read it.
	 *
	 * @return JSONResponse|DataDownloadResponse The coverage, or an error.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-001-stackiq-shall-give-each-reference-component-a-coverage-state-for-one-organisation
	 */
	#[NoAdminRequired]
	public function index(): JSONResponse|DataDownloadResponse {
		$refusal = $this->reportRequest->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$organisation = $this->reportRequest->organisation();

		try {
			return $this->report(organisation: $organisation);
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end index()

	/**
	 * The coverage report of an organisation, as a CSV download or as JSON.
	 *
	 * @param string $organisation The organisation uuid
	 *
	 * @return JSONResponse|DataDownloadResponse The report in the requested format
	 */
	private function report(string $organisation): JSONResponse|DataDownloadResponse {
		if ((string)$this->request->getParam('format', 'json') === 'csv') {
			$csv = $this->reportService->buildCsv(organisationUuid: $organisation);
			return new DataDownloadResponse($csv, 'reference-component-coverage-' . $organisation . '.csv', 'text/csv');
		}

		$report = $this->reportService->build(organisationUuid: $organisation);
		$report['plate'] = ReferenceComponentPlate::build(
			components: (array)($report['components'] ?? []),
			filter: (string)$this->request->getParam('state', 'all')
		);

		return new JSONResponse($report);
	}//end report()
	/**
	 * What comparable organisations use per reference component.
	 *
	 * The membership check runs before any query; the counts never name an
	 * organisation and a count below 3 is withheld.
	 *
	 * @return JSONResponse The peer counts, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-shows-what-comparable-organisations-use-req-gpl-002
	 */
	#[NoAdminRequired]
	public function peers(): JSONResponse {
		$refusal = $this->reportRequest->refusal();
		if ($refusal !== null) {
			return $refusal;
		}

		if ($this->peerUsage === null) {
			return new JSONResponse(['error' => 'Peer usage is not available'], Http::STATUS_SERVICE_UNAVAILABLE);
		}

		try {
			return new JSONResponse($this->peerUsage->build(organisationUuid: $this->reportRequest->organisation()));
		} catch (Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end peers()
}//end class
