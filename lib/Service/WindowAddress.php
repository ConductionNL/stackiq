<?php

/**
 * Window address
 *
 * Where one maintenance window lives in OpenRegister: its id, register and schema.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;

/**
 * The id, register and schema that locate one maintenance window.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
final class WindowAddress {

	/**
	 * The window's id.
	 *
	 * @var string
	 */
	public string $uuid = '';

	/**
	 * The register the window lives in.
	 *
	 * @var string|int|null
	 */
	public string|int|null $register = null;

	/**
	 * The window's schema.
	 *
	 * @var string|int|null
	 */
	public string|int|null $schema = null;

	/**
	 * The find options that address the window's register and schema.
	 *
	 * @return ObjectFindOptions The options for OpenRegister's find.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function findOptions(): ObjectFindOptions {
		return new ObjectFindOptions(register: $this->register, schema: $this->schema);
	}//end findOptions()
}//end class
