<?php

/**
 * What the page hands the app shell as initial state.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\IUser;

/**
 * The initial-state keys the shell reads on boot, by name: `permissions`
 * (the menu filter), when the organisations are known `organisations`
 * (the switcher and OpenRegister's organisation header), and when the
 * catalogue register is readable `catalogue` (the register and schemas the
 * Dashboard's catalogue tables count). With them on the page the shell sends
 * no request of its own before the page's content.
 *
 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
 */
final class ShellState {

	/**
	 * Constructor.
	 *
	 * @param ShellPermissions        $permissions   Works out the menu permissions
	 * @param ShellOrganisations|null $organisations Lists the user's organisations
	 * @param ShellCatalogue|null     $catalogue     Describes the catalogue register
	 */
	public function __construct(
		private readonly ShellPermissions $permissions,
		private readonly ?ShellOrganisations $organisations = null,
		private readonly ?ShellCatalogue $catalogue = null,
	) {
	}//end __construct()

	/**
	 * The initial state for a user, key by key.
	 *
	 * @param IUser|null $user The signed-in user, or null.
	 *
	 * @return array<string, mixed> Each initial-state key and its value, permissions first.
	 *
	 * @spec openspec/specs/multi-org-membership/spec.md#requirement-the-organisation-switcher-must-list-only-the-authenticated-user-s-own-organisations-req-003
	 * @spec openspec/specs/fe-shell-navigation/spec.md
	 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
	 */
	public function forUser(?IUser $user): array {
		$state = ['permissions' => $this->permissions->forUser(user: $user)];
		if ($this->organisations !== null) {
			$state['organisations'] = $this->organisations->forUser(user: $user);
		}

		if ($this->catalogue !== null && $user !== null) {
			$state['catalogue'] = $this->catalogue->describe();
		}

		return $state;
	}//end forUser()
}//end class
