<?php

/**
 * Stackiq CardDavAddressBookReader.
 *
 * Reads the signed-in user's address books from Nextcloud's CardDAV backend, split out of
 * StackiqContactSyncService, which keeps the search and the writes.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * The signed-in user's address books, read from the CardDAV backend.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
final class CardDavAddressBookReader
{

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface|null $container Resolves the CardDAV backend.
	 * @param IUserSession|null $userSession The user whose address books are read.
	 * @param LoggerInterface $logger The logger.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function __construct(
		private readonly ?ContainerInterface $container,
		private readonly ?IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The key of the signed-in user's address book with this URI, without creating it.
	 *
	 * @param string $addressBookUri The address book's URI.
	 *
	 * @return string|null The CardDAV address book id as a string, or null when there is none.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function existingNamedAddressBookKey(string $addressBookUri): ?string {
		$book = $this->readNamedAddressBook(addressBookUri: $addressBookUri);
		if (is_array($book) === false || isset($book['id']) === false) {
			return null;
		}

		return (string)$book['id'];
	}//end existingNamedAddressBookKey()
	/**
	 * Read the signed-in user's address book with this URI from the CardDAV backend.
	 *
	 * @param string $addressBookUri The address book's URI.
	 *
	 * @return mixed What the backend returns, or null without a backend, a user or on failure.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function readNamedAddressBook(string $addressBookUri): mixed {
		try {
			$backend = $this->container?->get(StackiqContactSyncService::CARDDAV_BACKEND_CLASS);
			$uid = $this->userSession?->getUser()?->getUID();
			if (is_object($backend) === false || $uid === null) {
				return null;
			}

			return $backend->getAddressBooksByUri('principals/users/' . $uid, $addressBookUri);
		} catch (Throwable $e) {
			$this->logger->warning('[StackiqContactSync] The named address book could not be read', ['exception' => get_class($e)]);
			return null;
		}
	}//end readNamedAddressBook()
	/**
	 * The keys of the signed-in user's own and shared address books.
	 *
	 * @return array<int, string> CardDAV address book ids as strings; empty without a backend or a user.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function userAddressBookKeys(): array {
		$books = $this->readUserAddressBooks();
		if (is_array($books) === false) {
			return [];
		}

		$keys = [];
		foreach ($books as $book) {
			if (is_array($book) === true && isset($book['id']) === true) {
				$keys[] = (string)$book['id'];
			}
		}

		return $keys;
	}//end userAddressBookKeys()
	/**
	 * Read the signed-in user's own and shared address books from the CardDAV backend.
	 *
	 * @return mixed What the backend returns, or null without a backend, a user or on failure.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function readUserAddressBooks(): mixed {
		try {
			$backend = $this->container?->get(StackiqContactSyncService::CARDDAV_BACKEND_CLASS);
			$uid = $this->userSession?->getUser()?->getUID();
			if (is_object($backend) === false || $uid === null) {
				return null;
			}

			return $backend->getAddressBooksForUser('principals/users/' . $uid);
		} catch (Throwable $e) {
			$this->logger->warning('[StackiqContactSync] The address books of the user could not be read', ['exception' => get_class($e)]);
			return null;
		}
	}//end readUserAddressBooks()
}//end class
