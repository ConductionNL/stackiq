<?php

/**
 * Unit tests for ContactResultFilters.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ContactResultFilters;
use OCA\Stackiq\Service\RecordVCard;
use PHPUnit\Framework\TestCase;

/**
 * The address-book search filters pick and shape the right contacts.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
final class ContactResultFiltersTest extends TestCase {

	/**
	 * The filters under test.
	 *
	 * @var ContactResultFilters
	 */
	private ContactResultFilters $filters;

	/**
	 * Set up the filters.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->filters = new ContactResultFilters();
	}//end setUp()

	/**
	 * A search result becomes a contact with its first name, first e-mail and every e-mail.
	 *
	 * @return void
	 */
	public function testContactSummaryShapesTheResult(): void {
		$summary = $this->filters->contactSummary(
			vCard: new RecordVCard(),
			result: [
				'UID' => 'uid-1',
				'FN' => ['Jan Jansen'],
				'EMAIL' => [['value' => 'jan@example.nl'], 'jan@thuis.nl'],
				'addressbook-key' => 12,
			]
		);

		$this->assertSame(
			[
				'uid' => 'uid-1',
				'name' => 'Jan Jansen',
				'email' => 'jan@example.nl',
				'emails' => ['jan@example.nl', 'jan@thuis.nl'],
				'addressBookKey' => '12',
			],
			$summary
		);
	}//end testContactSummaryShapesTheResult()

	/**
	 * A result without name, e-mail or address book key gives empty values.
	 *
	 * @return void
	 */
	public function testContactSummaryWithoutOptionalFields(): void {
		$summary = $this->filters->contactSummary(vCard: new RecordVCard(), result: ['UID' => 'uid-2']);

		$this->assertSame('', $summary['name']);
		$this->assertSame('', $summary['email']);
		$this->assertSame([], $summary['emails']);
		$this->assertSame('', $summary['addressBookKey']);
	}//end testContactSummaryWithoutOptionalFields()

	/**
	 * Only results with a UID from the given address book are kept.
	 *
	 * @return void
	 */
	public function testResultsInAddressBookKeepsUidResultsOfThatBook(): void {
		$results = [
			['UID' => 'a', 'addressbook-key' => '5'],
			['addressbook-key' => '5'],
			['UID' => 'b', 'addressbook-key' => '6'],
			['UID' => 'c', 'addressbook-key' => 5],
		];

		$found = $this->filters->resultsInAddressBook(results: $results, key: '5');

		$this->assertSame(['a', 'c'], array_column($found, 'UID'));
	}//end testResultsInAddressBookKeepsUidResultsOfThatBook()

	/**
	 * An existing address book is reused, its id returned, nothing is created.
	 *
	 * @return void
	 */
	public function testNamedAddressBookIdReusesAnExistingBook(): void {
		$backend = new class {
			/** @var array<int, array<int, mixed>> */
			public array $created = [];

			public function getAddressBooksByUri(string $principal, string $uri): ?array {
				return ['id' => '42', 'uri' => $uri];
			}

			public function createAddressBook(string $principal, string $uri, array $properties): int {
				$this->created[] = [$principal, $uri, $properties];
				return 99;
			}
		};

		$id = $this->filters->namedAddressBookId(
			backend: $backend,
			principal: 'principals/users/admin',
			uri: 'stackiq',
			displayName: 'Stackiq'
		);

		$this->assertSame(42, $id);
		$this->assertSame([], $backend->created);
	}//end testNamedAddressBookIdReusesAnExistingBook()

	/**
	 * A missing address book is created with the display name, and its new id returned.
	 *
	 * @return void
	 */
	public function testNamedAddressBookIdCreatesAMissingBook(): void {
		$backend = new class {
			/** @var array<int, array<int, mixed>> */
			public array $created = [];

			public function getAddressBooksByUri(string $principal, string $uri): ?array {
				return null;
			}

			public function createAddressBook(string $principal, string $uri, array $properties): int {
				$this->created[] = [$principal, $uri, $properties];
				return 99;
			}
		};

		$id = $this->filters->namedAddressBookId(
			backend: $backend,
			principal: 'principals/users/admin',
			uri: 'stackiq',
			displayName: 'Stackiq'
		);

		$this->assertSame(99, $id);
		$this->assertSame(
			[['principals/users/admin', 'stackiq', ['{DAV:}displayname' => 'Stackiq']]],
			$backend->created
		);
	}//end testNamedAddressBookIdCreatesAMissingBook()

	/**
	 * The first result with exactly this UID is returned, else null.
	 *
	 * @return void
	 */
	public function testFirstWithUidMatchesExactly(): void {
		$results = [
			['UID' => 'abc-1', 'FN' => 'one'],
			['UID' => 'abc', 'FN' => 'two'],
			['UID' => 'abc', 'FN' => 'three'],
		];

		$this->assertSame('two', $this->filters->firstWithUid(results: $results, uid: 'abc')['FN']);
		$this->assertNull($this->filters->firstWithUid(results: $results, uid: 'ab'));
	}//end testFirstWithUidMatchesExactly()

	/**
	 * Results from the listed address books are kept in order; a missing key counts as ''.
	 *
	 * @return void
	 */
	public function testInAddressBooksKeepsListedBooksInOrder(): void {
		$results = [
			['UID' => 'a', 'addressbook-key' => '2'],
			['UID' => 'b', 'addressbook-key' => '3'],
			['UID' => 'c', 'addressbook-key' => '1'],
			['UID' => 'd'],
		];

		$kept = $this->filters->inAddressBooks(results: $results, keys: ['1', '2']);

		$this->assertSame(['a', 'c'], array_column($kept, 'UID'));
	}//end testInAddressBooksKeepsListedBooksInOrder()

	/**
	 * A CBS code matches on the KvK field or on the nickname, else null.
	 *
	 * @return void
	 */
	public function testFirstWithCbsCodeMatchesKvkOrNickname(): void {
		$results = [
			['UID' => 'a', 'X-KVK' => '0999'],
			['UID' => 'b', 'NICKNAME' => ['GM0363']],
			['UID' => 'c', 'X-KVK' => 'GM0363'],
		];

		$this->assertSame('b', $this->filters->firstWithCbsCode(results: $results, cbsCode: 'GM0363')['UID']);
		$this->assertSame('a', $this->filters->firstWithCbsCode(results: $results, cbsCode: '0999')['UID']);
		$this->assertNull($this->filters->firstWithCbsCode(results: $results, cbsCode: 'GM0001'));
		$this->assertNull($this->filters->firstWithCbsCode(results: $results, cbsCode: ''));
	}//end testFirstWithCbsCodeMatchesKvkOrNickname()
}//end class
