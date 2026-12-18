<?php

/**
 * The HTTP status of a refused attestation answer.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 * @spec      openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use DomainException;
use OCP\AppFramework\Http;
use OutOfBoundsException;
use Throwable;
use UnexpectedValueException;

/**
 * Maps the refusals of the attestation answer service to an HTTP status: not
 * the assignee is 403, a missing request or entry 404, an answered request 409.
 *
 * @category Controller
 * @package  OCA\Stackiq\Controller
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
 */
final class AttestationAnswerRefusal {

	/**
	 * The status for a refusal, or null when the error is not one.
	 *
	 * @param Throwable $error What the answer service threw.
	 *
	 * @return int|null The HTTP status, or null for an unexpected error.
	 *
	 * @spec openspec/changes/archive/2026-11-25-landscape-owner-attestation/specs/owner-attestation/spec.md#requirement-req-oat-003-an-owner-confirms-or-corrects-each-entry
	 */
	public function statusFor(Throwable $error): ?int {
		return match (true) {
			$error instanceof DomainException => Http::STATUS_FORBIDDEN,
			$error instanceof OutOfBoundsException => Http::STATUS_NOT_FOUND,
			$error instanceof UnexpectedValueException => Http::STATUS_CONFLICT,
			default => null,
		};
	}//end statusFor()
}//end class
