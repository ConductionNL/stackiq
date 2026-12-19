<?php

/**
 * Stackiq environment probe import controller.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Environment\EnvironmentProbeImport;
use OCA\Stackiq\Settings\StackiqAdmin;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AuthorizedAdminSetting;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * `POST /api/environments/probes/import` (admins of stackiq's settings only):
 * imports a monitor list as environments with uptime probes, the same as the
 * occ command (design D5). `mode: preview` reports without saving.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
 */
class EnvironmentProbeImportController extends Controller {

	/**
	 * Set the collaborators.
	 *
	 * @param IRequest               $request  The request.
	 * @param EnvironmentProbeImport $importer The import service.
	 * @param LoggerInterface        $logger   Logs a failed import.
	 */
	public function __construct(
		IRequest $request,
		private readonly EnvironmentProbeImport $importer,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Import (or preview) a monitor list.
	 *
	 * @param array<mixed> $monitors Rows of {name, url, interval, paused}.
	 * @param string       $mode     `apply` (default) or `preview`.
	 *
	 * @return JSONResponse 200 with the counts and refused rows; 400 for a body that is no list; 500 when the import failed.
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-003-a-monitor-list-imports-as-environments-with-probes-idempotently
	 */
	#[AuthorizedAdminSetting(settings: StackiqAdmin::class)]
	public function import(array $monitors = [], string $mode = 'apply'): JSONResponse {
		if ($monitors === [] || array_is_list($monitors) === false) {
			return new JSONResponse(['message' => 'Send monitors as a non-empty list of {name, url, interval, paused}.'], Http::STATUS_BAD_REQUEST);
		}

		try {
			if ($mode === 'preview') {
				return new JSONResponse($this->importer->preview(monitors: $monitors));
			}

			return new JSONResponse($this->importer->import(monitors: $monitors));
		} catch (Throwable $e) {
			$this->logger->error('stackiq probe import failed: '.$e->getMessage(), ['exception' => $e]);
			return new JSONResponse(['message' => 'The import failed; nothing after the failing row was saved.'], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}//end import()
}//end class
