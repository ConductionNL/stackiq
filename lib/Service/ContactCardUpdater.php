<?php

/**
 * Contact card updater for Stackiq
 *
 * Writes a changed account value to the Nextcloud contact card a contact
 * person links by `contactsUid`, through OCP\Contacts\IManager.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\Constants;
use OCP\Contacts\IManager as IContactsManager;
use Psr\Log\LoggerInterface;

/**
 * Updates one property of a linked contact card in place.
 *
 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
 */
class ContactCardUpdater {

	/**
	 * Constructor.
	 *
	 * @param IContactsManager $contactsManager The Nextcloud contacts manager.
	 * @param LoggerInterface  $logger          The logger.
	 */
	public function __construct(
		private readonly IContactsManager $contactsManager,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Write a changed value to one property of the contact card with this UID.
	 *
	 * The card is updated in place in its own address book, and only when
	 * that address book is one the acting user may update. A card in the
	 * local system address book is left alone: Nextcloud keeps that one in
	 * step with the account itself.
	 *
	 * @param string      $uid      The contact UID.
	 * @param string      $property The vCard property, FN or EMAIL.
	 * @param string      $value    The new value.
	 * @param string|null $previous The previous value, so EMAIL replaces that address and keeps the others.
	 *
	 * @return bool True when the card was written.
	 *
	 * @spec openspec/changes/contact-card-on-user-changed/specs/contactpersoon-sync/spec.md
	 */
	public function update(string $uid, string $property, string $value, ?string $previous = null): bool {
		if ($uid === '' || $this->contactsManager->isEnabled() === false) {
			return false;
		}

		$card = $this->cardWithUid(uid: $uid);
		if ($card === null) {
			$this->logger->info('[ContactCardUpdater] No updatable contact card for UID', ['uid' => $uid]);
			return false;
		}

		$newValue = (new ContactCardChange())->valueFor(
			property: $property,
			current: ($card[$property] ?? null),
			value: $value,
			previous: $previous
		);
		if ($newValue === null) {
			return false;
		}

		return $this->writeCardProperty(card: $card, property: $property, value: $newValue);
	}//end update()

	/**
	 * The card whose UID is exactly this one, outside the local system address book.
	 *
	 * Searched with types, so a written EMAIL list keeps each address's type.
	 *
	 * @param string $uid The contact UID.
	 *
	 * @return array<string, mixed>|null The card, or null when there is none to update.
	 */
	private function cardWithUid(string $uid): ?array {
		$results = $this->contactsManager->search($uid, ['UID'], ['limit' => 5, 'strict_search' => true, 'types' => true]);
		foreach ($results as $result) {
			if (($result['UID'] ?? '') === $uid && empty($result['isLocalSystemBook']) === true && isset($result['URI']) === true) {
				return $result;
			}
		}

		return null;
	}//end cardWithUid()

	/**
	 * Write one property to a found card, when its address book may be updated.
	 *
	 * @param array<string, mixed> $card     The card as the contacts search returned it.
	 * @param string               $property The vCard property.
	 * @param mixed                $value    The value to write.
	 *
	 * @return bool True when the card was written.
	 */
	private function writeCardProperty(array $card, string $property, mixed $value): bool {
		$addressBookKey = (string) ($card['addressbook-key'] ?? '');
		if ($this->isUpdatableAddressBook(addressBookKey: $addressBookKey) === false) {
			$this->logger->warning(
				'[ContactCardUpdater] The address book of the contact card is not writable',
				['uid' => $card['UID'], 'addressBookKey' => $addressBookKey]
			);
			return false;
		}

		$written = $this->contactsManager->createOrUpdate(
			['URI' => $card['URI'], $property => $value],
			$addressBookKey
		);
		return is_array($written);
	}//end writeCardProperty()

	/**
	 * Whether the acting user may update cards in the address book with this key.
	 *
	 * @param string $addressBookKey The address book key.
	 *
	 * @return bool True when the user has update permission on it.
	 */
	private function isUpdatableAddressBook(string $addressBookKey): bool {
		foreach ($this->contactsManager->getUserAddressBooks() as $book) {
			if ((string) $book->getKey() === $addressBookKey) {
				return ($book->getPermissions() & Constants::PERMISSION_UPDATE) !== 0;
			}
		}

		return false;
	}//end isUpdatableAddressBook()
}//end class
