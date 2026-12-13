<?php

/**
 * ContactPersonWithoutAccountException
 *
 * The contact person exists but has no Nextcloud user account (no username
 * stored, or the stored user no longer exists), so an account action such as
 * enable or disable cannot be applied.
 *
 * @category  Exception
 * @package   OCA\Stackiq\Exception
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/contactpersonen-api/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Exception;

use RuntimeException;

/**
 * The contact person has no user account; the account action answers conflict.
 *
 * @spec openspec/specs/contactpersonen-api/spec.md
 */
class ContactPersonWithoutAccountException extends RuntimeException {
}//end class
