<?php

/**
 * Stackiq ConnectionOutcome
 *
 * What one run observed about a connection: a registry status and the
 * message that goes with it. Reported to integriq by ConnectionReportService.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * A connection's status and the message that says why.
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */
final class ConnectionOutcome {

	/**
	 * Name the status and the message.
	 *
	 * @param string $status  One of the six registry statuses.
	 * @param string $message What stackiq observed.
	 */
	public function __construct(
		public readonly string $status,
		public readonly string $message
	) {
	}//end __construct()
}//end class
