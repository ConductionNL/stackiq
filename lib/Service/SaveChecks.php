<?php

/**
 * Save Checks.
 *
 * Which of OpenRegister's checks apply to one object save.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * The RBAC, multitenancy and schema-validation checks of one save; null keeps the object service's default.
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */
final class SaveChecks {
	/**
	 * The checks of one save.
	 *
	 * @param bool|null $rbac         Whether RBAC applies.
	 * @param bool|null $multitenancy Whether multitenancy applies.
	 * @param bool|null $validation   Whether the object is validated against its schema.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function __construct(
		public readonly ?bool $rbac=null,
		public readonly ?bool $multitenancy=null,
		public readonly ?bool $validation=null,
	) {
	}//end __construct()
}//end class
