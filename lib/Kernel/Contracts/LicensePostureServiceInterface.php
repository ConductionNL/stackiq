<?php

/**
 * Contract of LicensePostureService
 *
 * The public surface of LicensePostureService that other components call, so they depend
 * on this contract instead of the implementation.
 *
 * @category  Kernel
 * @package   OCA\Stackiq\Kernel\Contracts
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Kernel\Contracts;

use Exception;

/**
 * Contract of LicensePostureService.
 *
 * @category Kernel
 * @package  OCA\Stackiq\Kernel\Contracts
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec exclude Structural contract, no functional requirement.
 */
interface LicensePostureServiceInterface {

	/**
	 * The portfolio licence posture the caller may read, optionally for one consuming organisation.
	 *
	 * @param string|null $organisationUuid Only the usages this organisation consumes, or null for all.
	 * @param string      $saasScope        `outside-it` keeps only the SaaS subscriptions bought outside IT in `saas`; anything else keeps all.
	 *
	 * @return array<string,mixed> The open, closed and unknown counts, the open share and the licence mix.
	 *
	 * @throws Exception When OpenRegister or the register configuration is unavailable.
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
	 */
	public function portfolio(?string $organisationUuid, string $saasScope=''): array;
}//end interface
