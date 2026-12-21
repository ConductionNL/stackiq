<?php

/**
 * Stackiq probe collaborators.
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

use Psr\Log\LoggerInterface;

/**
 * The parts a probe run judges and records with, kept together so the runner
 * takes one argument for them (design D2).
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeCollaborators {

	/**
	 * Hold the parts.
	 *
	 * @param ProbeExpectation $expectation Judges an answer.
	 * @param ProbeAddressGuard $guard       Refuses private and non-https addresses.
	 * @param ProbeCheck       $check       Builds the check row and its fixed uuid.
	 * @param LoggerInterface  $logger      Logs a probe that could not be saved.
	 */
	public function __construct(
		public readonly ProbeExpectation $expectation,
		public readonly ProbeAddressGuard $guard,
		public readonly ProbeCheck $check,
		public readonly LoggerInterface $logger,
	) {
	}//end __construct()
}//end class
