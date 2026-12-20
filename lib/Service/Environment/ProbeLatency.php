<?php

/**
 * Stackiq probe latency.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

/**
 * The answer time of one probe call, filled by the HTTP client's transfer
 * statistics; null while no answer came.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeLatency {

	/**
	 * The answer time in milliseconds, or null.
	 *
	 * @var integer|null
	 */
	public ?int $millis = null;

	/**
	 * Take the transfer time from the client's statistics object.
	 *
	 * @param object $stats Guzzle's TransferStats (getTransferTime() in seconds, hasResponse()).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function record(object $stats): void {
		if (method_exists($stats, 'hasResponse') === true && $stats->hasResponse() === false) {
			return;
		}

		if (method_exists($stats, 'getTransferTime') === true) {
			$this->millis = (int) round(((float) $stats->getTransferTime()) * 1000.0);
		}
	}//end record()
}//end class
