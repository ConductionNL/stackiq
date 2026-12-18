<?php

/**
 * Stackiq ContactResultFilters.
 *
 * Picks and shapes the contacts an address-book search returns, split out of StackiqContactSyncService.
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


/**
 * Picks and shapes the contacts an address-book search returns, split out of StackiqContactSyncService.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
final class ContactResultFilters
{
	/**
	 * One search result as a contact: uid, name, first and every e-mail address, address book key.
	 *
	 * @param RecordVCard          $vCard  The vCard value reader.
	 * @param array<string, mixed> $result The search result.
	 *
	 * @return array<string, mixed> The contact.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function contactSummary(RecordVCard $vCard, array $result): array {
		return [
			'uid' => (string)$result['UID'],
			'name' => $vCard->firstValue(value: ($result['FN'] ?? '')),
			'email' => $vCard->firstValue(value: ($result['EMAIL'] ?? '')),
			'emails' => array_map(
				fn (mixed $email): string => $vCard->firstValue(value: [$email]),
				array_values((array)($result['EMAIL'] ?? []))
			),
			'addressBookKey' => (string)($result['addressbook-key'] ?? ''),
		];
	}//end contactSummary()
	/**
	 * The results with a UID that come from the address book with this key.
	 *
	 * @param iterable $results The contacts search results.
	 * @param string   $key     The CardDAV address book id.
	 *
	 * @return array<int, array<string, mixed>>
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function resultsInAddressBook(iterable $results, string $key): array {
		$found = [];
		foreach ($results as $result) {
			if (isset($result['UID']) === true && (string)($result['addressbook-key'] ?? '') === $key) {
				$found[] = $result;
			}
		}

		return $found;
	}//end resultsInAddressBook()
	/**
	 * The id of a principal's address book with this URI, created when absent.
	 *
	 * @param object $backend The CardDAV backend.
	 * @param string $principal The principal URI.
	 * @param string $uri The address book URI.
	 * @param string $displayName The display name for a new address book.
	 *
	 * @return int
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function namedAddressBookId(object $backend, string $principal, string $uri, string $displayName): int {
		$book = $backend->getAddressBooksByUri($principal, $uri);
		if (is_array($book) === true && isset($book['id']) === true) {
			return (int)$book['id'];
		}

		return (int)$backend->createAddressBook($principal, $uri, ['{DAV:}displayname' => $displayName]);
	}//end namedAddressBookId()
	/**
	 * The first search result whose UID is exactly this one.
	 *
	 * @param iterable $results The contacts search results.
	 * @param string $uid The contact UID.
	 *
	 * @return ?array<string, mixed> The contact, or null when none matches exactly.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function firstWithUid(iterable $results, string $uid): ?array {
		foreach ($results as $result) {
			if (($result['UID'] ?? '') === $uid) {
				return $result;
			}
		}

		return null;
	}//end firstWithUid()
	/**
	 * The search results that come from one of these address books, in order.
	 *
	 * @param iterable $results The contacts search results.
	 * @param array<int, string> $keys The address book keys a result may come from.
	 *
	 * @return array<int, array<string, mixed>> The results from those address books.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function inAddressBooks(iterable $results, array $keys): array {
		$inBooks = [];
		foreach ($results as $result) {
			$key = (string)($result['addressbook-key'] ?? '');
			if (in_array($key, $keys, true) === true) {
				$inBooks[] = $result;
			}
		}

		return $inBooks;
	}//end inAddressBooks()
	/**
	 * The first search result whose KvK field or nickname equals the CBS code.
	 *
	 * @param iterable $results The contacts search results.
	 * @param string $cbsCode The CBS code.
	 *
	 * @return ?array<string, mixed> The matched contact, or null.
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function firstWithCbsCode(iterable $results, string $cbsCode): ?array {
		$vCard = new RecordVCard();
		foreach ($results as $result) {
			if ($vCard->valueMatches(value: ($result['X-KVK'] ?? ''), needle: $cbsCode) === true
				|| $vCard->valueMatches(value: ($result['NICKNAME'] ?? ''), needle: $cbsCode) === true
			) {
				return $result;
			}
		}

		return null;
	}//end firstWithCbsCode()
}//end class
