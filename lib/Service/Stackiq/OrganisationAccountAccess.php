<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Stackiq;

use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Switches the Nextcloud accounts of an organisation's contact persons when the organisation leaves or returns to active.
 *
 * An account is only ever disabled or enabled, never deleted. The beheerders of the organisation keep their
 * access, so someone can always reactivate it.
 *
 * @category  Handler
 * @package   OCA\Stackiq\Service\Stackiq
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-the-system-shall-react-to-gebruiker-lifecycle-events-and-manage-account-access-req-003
 */
class OrganisationAccountAccess {
	/**
	 * OrganisationAccountAccess constructor.
	 *
	 * @param IUserManager    $_userManager User manager interface
	 * @param LoggerInterface $_logger      Logger interface
	 */
	public function __construct(
		private readonly IUserManager $_userManager,
		private readonly LoggerInterface $_logger,
	) {
	}//end __construct()

	/**
	 * Enables or disables the accounts of the given contact persons, except those of the beheerders.
	 *
	 * @param array<int|string, mixed> $contactPersons The contact persons of the organisation.
	 * @param array<int, string>       $beheerders     The usernames that keep their access.
	 * @param bool                     $enabled        True to restore access, false to block it.
	 *
	 * @return array<int, string> The usernames whose account was switched.
	 *
	 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-the-system-shall-react-to-gebruiker-lifecycle-events-and-manage-account-access-req-003
	 */
	public function switchAccounts(array $contactPersons, array $beheerders, bool $enabled): array {
		$switched = [];
		foreach ($this->usernames(contactPersons: $contactPersons) as $username) {
			if (in_array(needle: $username, haystack: $beheerders, strict: true) === true) {
				continue;
			}

			$user = $this->_userManager->get($username);
			if ($user === null) {
				$this->_logger->info('Stackiq: no account to switch for contact person', ['username' => $username]);
				continue;
			}

			$user->setEnabled($enabled);
			$switched[] = $username;
		}

		return $switched;
	}//end switchAccounts()

	/**
	 * The distinct usernames the contact persons name, in order.
	 *
	 * @param array<int|string, mixed> $contactPersons The contact persons of the organisation.
	 *
	 * @return array<int, string> The usernames.
	 */
	private function usernames(array $contactPersons): array {
		$usernames = [];
		foreach ($contactPersons as $contactPerson) {
			if (is_array($contactPerson) === false) {
				continue;
			}

			$username = ($contactPerson['username'] ?? $contactPerson['contactsUid'] ?? '');
			if (is_string($username) === true && $username !== '') {
				$usernames[$username] = $username;
			}
		}

		return array_values($usernames);
	}//end usernames()
}//end class
