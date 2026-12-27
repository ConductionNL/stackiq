<?php

/**
 * Save Target.
 *
 * Names where one object is saved: its register, its schema and, when it
 * already exists, its uuid.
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
 * Where an object is saved: register, schema and the uuid to update.
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */
final class SaveTarget {
	/**
	 * Name the place an object is saved.
	 *
	 * @param int|string|null $register The register id.
	 * @param int|string|null $schema   The schema id.
	 * @param string|null     $uuid     The uuid of the object to update, null to create.
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function __construct(
		public readonly int|string|null $register,
		public readonly int|string|null $schema,
		public readonly ?string $uuid=null,
	) {
	}//end __construct()
}//end class
