<?php

/**
 * The Nextcloud user a contact person stands for.
 *
 * A contact in the system address book carries the user id as its UID; any
 * other contact is matched to a user by an e-mail address exactly one user has.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\IUserManager;

/**
 * Matches a contact person to a Nextcloud user.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
final class ContactPersonUserResolver {

	/**
	 * Constructor.
	 *
	 * @param StackiqContactSyncService $contacts    The Nextcloud Contacts lookups.
	 * @param IUserManager              $userManager The Nextcloud user manager.
	 */
	public function __construct(
		private readonly StackiqContactSyncService $contacts,
		private readonly IUserManager $userManager,
	) {
	}//end __construct()

	/**
	 * The Nextcloud user a contact person stands for.
	 *
	 * A contact in the system address book carries the user id as its UID;
	 * any other contact is matched to a user by e-mail address.
	 *
	 * @param array<string, mixed> $person The contact person object.
	 *
	 * @return string|null The user id, or null when no user matches.
	 *
	 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
	 */
	public function userIdFor(array $person): ?string {
		$contact = $this->contacts->findContactByUid((string) ($person['contactsUid'] ?? ''));
		if ($contact === null) {
			return null;
		}

		if ($this->isSystemBookUser(contact: $contact) === true) {
			return (string) $contact['UID'];
		}

		return $this->userIdForContactEmail(contact: $contact);
	}//end userIdFor()

	/**
	 * Whether a contact is the system address book entry of an existing user.
	 *
	 * @param array<string, mixed> $contact The contact.
	 *
	 * @return bool True when its UID is the id of an existing user.
	 */
	private function isSystemBookUser(array $contact): bool {
		return ($contact['isLocalSystemBook'] ?? false) === true && $this->userManager->userExists((string) ($contact['UID'] ?? '')) === true;
	}//end isSystemBookUser()

	/**
	 * The user of the first e-mail address of a contact that exactly one user has.
	 *
	 * @param array<string, mixed> $contact The contact.
	 *
	 * @return string|null The user id, or null when no address matches exactly one user.
	 */
	private function userIdForContactEmail(array $contact): ?string {
		foreach ((array) ($contact['EMAIL'] ?? []) as $email) {
			$uid = $this->userIdForEmail(email: self::emailAddress(email: $email));
			if ($uid !== null) {
				return $uid;
			}
		}

		return null;
	}//end userIdForContactEmail()

	/**
	 * The address of a contact e-mail entry: a plain string, or an entry carrying a value.
	 *
	 * @param mixed $email The e-mail entry.
	 *
	 * @return string The address, or '' when the entry carries none.
	 */
	private static function emailAddress(mixed $email): string {
		if (is_array($email) === true) {
			$email = ($email['value'] ?? '');
		}

		if (is_string($email) === false) {
			return '';
		}

		return $email;
	}//end emailAddress()

	/**
	 * The user an e-mail address belongs to, when exactly one user has it.
	 *
	 * @param string $email The address.
	 *
	 * @return string|null The user id, or null for an empty address or none or several users.
	 */
	private function userIdForEmail(string $email): ?string {
		if ($email === '') {
			return null;
		}

		$users = $this->userManager->getByEmail($email);
		if (count($users) === 1) {
			return $users[0]->getUID();
		}

		return null;
	}//end userIdForEmail()
}//end class
