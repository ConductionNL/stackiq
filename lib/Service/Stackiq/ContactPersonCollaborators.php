<?php

/**
 * The optional collaborators of the contact person handler.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCA\Stackiq\Portal\PortalSignIn;
use OCA\Stackiq\Service\RoleGroupMap;

/**
 * The role map, the contact email resolver and the portal sign-in a contact
 * person handler may be given. Each one left out keeps the handler's fallback.
 *
 * @category Handler
 * @package  OCA\Stackiq\Service\Stackiq
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
 */
final class ContactPersonCollaborators {

	/**
	 * Collect the optional collaborators.
	 *
	 * @param RoleGroupMap|null       $roleGroupMap       The catalogue role map; null reads it from the handler's app config.
	 * @param ContactPersonEmail|null $contactPersonEmail Resolves the email address from the linked Nextcloud contact.
	 * @param PortalSignIn|null       $portalSignIn       The portal account and first-password link of a new contact; null gives neither.
	 *
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-002-a-person-shall-be-in-exactly-the-role-groups-of-the-roles-they-derive
	 */
	public function __construct(
		public readonly ?RoleGroupMap $roleGroupMap = null,
		public readonly ?ContactPersonEmail $contactPersonEmail = null,
		public readonly ?PortalSignIn $portalSignIn = null,
	) {
	}//end __construct()
}//end class
