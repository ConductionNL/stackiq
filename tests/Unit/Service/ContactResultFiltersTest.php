<?php

/**
 * Tests for the filters the contact sync applies to address-book search results.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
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
 * ContactResultFilters.
 */
class ContactResultFiltersTest extends TestCase {

	/**
	 * The filters under test.
	 *
	 * @var ContactResultFilters
	 */
	private ContactResultFilters $filters;

	/**
	 * Build the filters.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->filters = new ContactResultFilters();
	}//end setUp()

	/**
	 * A search result becomes a summary with the first name and e-mail, every e-mail and the book key.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testContactSummaryTakesTheFirstValuesAndEveryEmail(): void {
		$summary = $this->filters->contactSummary(
			vCard: new RecordVCard(),
			result: [
				'UID' => 'uid-1',
				'FN' => ['Gemeente Utrecht'],
				'EMAIL' => [['value' => 'a@utrecht.nl'], 'b@utrecht.nl'],
				'addressbook-key' => 7,
			]
		);

		$this->assertSame(
			[
				'uid' => 'uid-1',
				'name' => 'Gemeente Utrecht',
				'email' => 'a@utrecht.nl',
				'emails' => ['a@utrecht.nl', 'b@utrecht.nl'],
				'addressBookKey' => '7',
			],
			$summary
		);
	}//end testContactSummaryTakesTheFirstValuesAndEveryEmail()

	/**
	 * A result without name, e-mail or book key gives empty strings and no e-mails.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testContactSummaryOfABareResultIsEmpty(): void {
		$summary = $this->filters->contactSummary(vCard: new RecordVCard(), result: ['UID' => 'uid-2']);

		$this->assertSame(
			['uid' => 'uid-2', 'name' => '', 'email' => '', 'emails' => [], 'addressBookKey' => ''],
			$summary
		);
	}//end testContactSummaryOfABareResultIsEmpty()

	/**
	 * Only results with a UID in the asked book are kept.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testResultsInAddressBookKeepsOnlyCardsWithAUidInThatBook(): void {
		$results = [
			['UID' => 'a', 'addressbook-key' => '3'],
			['UID' => 'b', 'addressbook-key' => '4'],
			['addressbook-key' => '3'],
			['UID' => 'c', 'addressbook-key' => 3],
		];

		$found = $this->filters->resultsInAddressBook(results: $results, key: '3');

		$this->assertSame(['a', 'c'], array_column($found, 'UID'));
	}//end testResultsInAddressBookKeepsOnlyCardsWithAUidInThatBook()

	/**
	 * An existing named book is reused; a missing one is created with its display name.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testNamedAddressBookIdReusesOrCreatesTheBook(): void {
		$backend = new class {
			/**
			 * Books by uri.
			 *
			 * @var array<string, array<string, mixed>>
			 */
			public array $books = ['existing' => ['id' => '12']];

			/**
			 * Calls to createAddressBook.
			 *
			 * @var list<array<int, mixed>>
			 */
			public array $created = [];

			/**
			 * Look up a book.
			 *
			 * @param string $principal The principal
			 * @param string $uri       The uri
			 *
			 * @return array<string, mixed>|null
			 */
			public function getAddressBooksByUri(string $principal, string $uri): ?array {
				return ($this->books[$uri] ?? null);
			}

			/**
			 * Create a book.
			 *
			 * @param string               $principal  The principal
			 * @param string               $uri        The uri
			 * @param array<string, mixed> $properties The properties
			 *
			 * @return int
			 */
			public function createAddressBook(string $principal, string $uri, array $properties): int {
				$this->created[] = [$principal, $uri, $properties];
				return 99;
			}
		};

		$this->assertSame(12, $this->filters->namedAddressBookId($backend, 'principals/system/system', 'existing', 'Existing'));
		$this->assertSame([], $backend->created, 'an existing book is not created again');

		$this->assertSame(99, $this->filters->namedAddressBookId($backend, 'principals/system/system', 'stackiq', 'Stackiq contacts'));
		$this->assertSame(
			[['principals/system/system', 'stackiq', ['{DAV:}displayname' => 'Stackiq contacts']]],
			$backend->created
		);
	}//end testNamedAddressBookIdReusesOrCreatesTheBook()

	/**
	 * The first result with the UID is returned, or null.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testFirstWithUid(): void {
		$results = [['UID' => 'x', 'n' => 1], ['UID' => 'y', 'n' => 2], ['UID' => 'y', 'n' => 3], ['n' => 4]];

		$this->assertSame(['UID' => 'y', 'n' => 2], $this->filters->firstWithUid(results: $results, uid: 'y'));
		$this->assertNull($this->filters->firstWithUid(results: $results, uid: 'z'));
	}//end testFirstWithUid()

	/**
	 * Results are kept when their book key is one of the keys, compared as strings.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testInAddressBooks(): void {
		$results = [
			['UID' => 'a', 'addressbook-key' => 1],
			['UID' => 'b', 'addressbook-key' => '2'],
			['UID' => 'c', 'addressbook-key' => '5'],
			['UID' => 'd'],
		];

		$this->assertSame(['a', 'b'], array_column($this->filters->inAddressBooks(results: $results, keys: ['1', '2']), 'UID'));
		$this->assertSame([], $this->filters->inAddressBooks(results: $results, keys: [1]), 'keys compare as strings, strictly');
	}//end testInAddressBooks()

	/**
	 * The first organisation card whose X-KVK or NICKNAME is the CBS code is found, case-insensitively.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	public function testFirstWithCbsCodeMatchesKvkOrNickname(): void {
		$results = [
			['UID' => 'none', 'X-KVK' => '123'],
			['UID' => 'nick', 'NICKNAME' => [['value' => ' GM0344 ']]],
			['UID' => 'kvk', 'X-KVK' => 'gm0344'],
		];

		$this->assertSame('nick', $this->filters->firstWithCbsCode(results: $results, cbsCode: 'gm0344')['UID']);
		$this->assertSame('kvk', $this->filters->firstWithCbsCode(results: array_slice($results, 2), cbsCode: 'GM0344')['UID']);
		$this->assertNull($this->filters->firstWithCbsCode(results: $results, cbsCode: 'GM0001'));
		$this->assertNull($this->filters->firstWithCbsCode(results: $results, cbsCode: ''), 'an empty code matches nothing');
	}//end testFirstWithCbsCodeMatchesKvkOrNickname()
}//end class
