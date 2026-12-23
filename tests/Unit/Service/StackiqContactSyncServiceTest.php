<?php

/**
 * Tests for the named address book of StackiqContactSyncService.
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

use OCA\Stackiq\Service\NamedAddressBookSync;
use OCA\Stackiq\Service\StackiqContactSyncService;
use OCP\Contacts\IManager;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * A new contact goes into the user's named address book, created once.
 */
class StackiqContactSyncServiceTest extends TestCase {
	/**
	 * A CardDAV backend over memory.
	 *
	 * @return object
	 */
	private function backend(): object {
		return new class {
			/**
			 * Address books: principal|uri => [id, displayname].
			 *
			 * @var array<string, array{id: int, displayname: string}>
			 */
			public array $books = [];

			/**
			 * Cards: [addressBookId, uri, data].
			 *
			 * @var array<int, array{0: int, 1: string, 2: string}>
			 */
			public array $cards = [];

			public function getAddressBooksByUri(string $principal, string $uri): ?array {
				$book = ($this->books[$principal . '|' . $uri] ?? null);
				return $book === null ? null : ['id' => $book['id'], 'uri' => $uri];
			}

			public function createAddressBook(string $principal, string $uri, array $properties): int {
				$id = (count($this->books) + 7);
				$this->books[$principal . '|' . $uri] = ['id' => $id, 'displayname' => (string)$properties['{DAV:}displayname']];
				return $id;
			}

			public function getCard(int $addressBookId, string $cardUri): array|false {
				foreach ($this->cards as $card) {
					if ($card[0] === $addressBookId && $card[1] === $cardUri) {
						return ['uri' => $cardUri, 'carddata' => $card[2]];
					}
				}

				return false;
			}

			public function createCard(int $addressBookId, string $cardUri, string $cardData): string {
				if ($this->getCard($addressBookId, $cardUri) !== false) {
					throw new \RuntimeException('UidConflict');
				}

				$this->cards[] = [$addressBookId, $cardUri, $cardData];
				return 'etag';
			}
		};
	}//end backend()

	/**
	 * The service for user "admin", with the given contacts (none by default) across their address books.
	 *
	 * @param object $backend The CardDAV backend.
	 * @param array<int, array<string, mixed>> $contacts What the contacts manager's search finds, each with its addressbook-key.
	 *
	 * @return StackiqContactSyncService
	 */
	private function service(object $backend, array $contacts = []): StackiqContactSyncService {
		$manager = $this->createMock(IManager::class);
		$manager->method('isEnabled')->willReturn(true);
		$manager->method('search')->willReturnCallback(
			function (string $pattern, array $properties) use ($contacts): array {
				return array_values(
					array_filter(
						$contacts,
						static function (array $contact) use ($pattern, $properties): bool {
							foreach ($properties as $property) {
								if (str_contains(mb_strtolower(json_encode($contact[$property] ?? '', JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)), mb_strtolower($pattern)) === true) {
									return true;
								}
							}

							return false;
						}
					)
				);
			}
		);
		$manager->expects($this->never())->method('createOrUpdate');
		$manager->expects($this->never())->method('getUserAddressBooks');

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(fn (string $id): object => $id === StackiqContactSyncService::CARDDAV_BACKEND_CLASS ? $backend : new \stdClass());
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);

		return new StackiqContactSyncService(contactsManager: $manager, logger: new NullLogger(), container: $container, userSession: $session);
	}//end service()

	/**
	 * A name lookup skips the system address book and matches the UID exactly.
	 *
	 * With enumeration and fullmatch both off, Nextcloud's contacts manager
	 * skips the local system address book (one card per local user, UID =
	 * user id); a result from any book outside the user's own and shared
	 * ones (such as a book synced from a trusted server) is dropped, so a
	 * contactsUid set to a local or remote user id names nobody.
	 *
	 * @spec openspec/specs/application-usage-pages/spec.md#requirement-req-uap-003-a-usage-names-a-business-owner-and-a-technical-owner
	 *
	 * @return void
	 */
	public function testANameLookupSkipsTheSystemAddressBookAndMatchesExactly(): void {
		$manager = $this->createMock(IManager::class);
		$manager->method('isEnabled')->willReturn(true);
		$manager->expects($this->exactly(3))
			->method('search')
			->with(
				$this->anything(),
				['UID'],
				['limit' => 5, 'strict_search' => true, 'enumeration' => false, 'fullmatch' => false]
			)
			->willReturnCallback(
				static fn (string $uid): array => match ($uid) {
					// Book 7 is the user's own; 99 is a book synced from a trusted server.
					'uid-a' => [
						['UID' => 'uid-a-longer', 'FN' => 'Other', 'addressbook-key' => '7'],
						['UID' => 'uid-a', 'FN' => 'Owner', 'addressbook-key' => '7'],
					],
					'remote-user' => [['UID' => 'remote-user', 'FN' => 'Remote User', 'addressbook-key' => '99']],
					default => [],
				}
			);
		$backend = new class {
			public function getAddressBooksForUser(string $principal): array {
				return $principal === 'principals/users/admin' ? [['id' => 7, 'uri' => 'contacts'], ['id' => 8, 'uri' => 'shared_by_bob']] : [];
			}
		};
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($backend);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$service = new StackiqContactSyncService(contactsManager: $manager, logger: new NullLogger(), container: $container, userSession: $session);

		$this->assertSame('Owner', $service->findOwnContactByUid(uid: 'uid-a')['FN']);
		$this->assertNull($service->findOwnContactByUid(uid: 'remote-user'));
		$this->assertNull($service->findOwnContactByUid(uid: 'admin'));
		$this->assertNull($service->findOwnContactByUid(uid: ''));

		$noUser = new StackiqContactSyncService(contactsManager: $manager, logger: new NullLogger(), container: $container);
		$this->assertNull($noUser->findOwnContactByUid(uid: 'uid-a'));
	}//end testANameLookupSkipsTheSystemAddressBookAndMatchesExactly()

	/**
	 * The first contact creates the address book; the second reuses it; neither touches another address book.
	 *
	 * @return void
	 */
	public function testNewContactsGoIntoTheNamedAddressBook(): void {
		$backend = $this->backend();
		$service = $this->service(backend: $backend);

		$first = $service->syncToNamedAddressBook(sync: self::namedSync(objectType: 'contactPerson', record: ['voornaam' => 'Voornaam', 'achternaam' => 'Achternaam', 'role' => 'Hoofd; ICT, beheer'], addressBookUri: 'stackiq-cmdb-owners', displayName: 'Stackiq CMDB owners'));
		$second = $service->syncToNamedAddressBook(sync: self::namedSync(objectType: 'contactPerson', record: ['achternaam' => 'Functioneel Beheer'], addressBookUri: 'stackiq-cmdb-owners', displayName: 'Stackiq CMDB owners'));

		$this->assertSame(['principals/users/admin|stackiq-cmdb-owners' => ['id' => 7, 'displayname' => 'Stackiq CMDB owners']], $backend->books);
		$this->assertCount(2, $backend->cards);
		$this->assertSame([7, 7], array_column($backend->cards, 0));
		$this->assertSame($first . '.vcf', $backend->cards[0][1]);
		$this->assertNotSame($first, $second);
		$this->assertMatchesRegularExpression('/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/', (string)$first);

		$card = $backend->cards[0][2];
		$this->assertStringStartsWith("BEGIN:VCARD\r\nVERSION:3.0\r\nUID:" . $first . "\r\n", $card);
		$this->assertStringContainsString("\r\nFN:Voornaam Achternaam\r\n", $card);
		$this->assertStringContainsString("\r\nN:Achternaam;Voornaam;;;\r\n", $card);
		$this->assertStringContainsString("\r\nTITLE:Hoofd\; ICT\\, beheer\r\n", $card, 'text values are escaped');
		$this->assertStringEndsWith("END:VCARD\r\n", $card);
	}//end testNewContactsGoIntoTheNamedAddressBook()

	/**
	 * A caller that gives a UID gets a new contact with exactly that UID, so it can find it again by UID.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	public function testANewContactTakesTheGivenUid(): void {
		$backend = $this->backend();
		$service = $this->service(backend: $backend);

		$uid = $service->syncToNamedAddressBook(sync: self::namedSync(
			objectType: 'contactPerson',
			record: ['voornaam' => 'Voornaam', 'achternaam' => 'Achternaam', 'email' => 'owner@example.org'],
			addressBookUri: 'stackiq-cmdb-owners',
			displayName: 'Stackiq CMDB owners',
			fixedUid: 'stackiq-cmdb-owner-abc'
		));

		$this->assertSame('stackiq-cmdb-owner-abc', $uid);
		$this->assertSame('stackiq-cmdb-owner-abc.vcf', $backend->cards[0][1]);
		$this->assertStringStartsWith("BEGIN:VCARD\r\nVERSION:3.0\r\nUID:stackiq-cmdb-owner-abc\r\n", $backend->cards[0][2]);
		$this->assertStringContainsString("\r\nEMAIL:owner@example.org\r\n", $backend->cards[0][2]);
	}//end testANewContactTakesTheGivenUid()

	/**
	 * A card that already has the given UID is the contact: a second call returns it and creates nothing.
	 *
	 * Nextcloud's createCard refuses a duplicate UID; the owners' import must
	 * not lose the owner when the contacts search does not show the card.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	public function testAnExistingCardWithTheGivenUidIsReused(): void {
		$backend = $this->backend();
		$service = $this->service(backend: $backend);
		$call = fn (): ?string => $service->syncToNamedAddressBook(sync: self::namedSync(
			objectType: 'contactPerson',
			record: ['voornaam' => 'Voornaam', 'achternaam' => 'Achternaam'],
			addressBookUri: 'stackiq-cmdb-owners',
			displayName: 'Stackiq CMDB owners',
			fixedUid: 'stackiq-cmdb-owner-abc'
		));

		$this->assertSame('stackiq-cmdb-owner-abc', $call());
		$this->assertSame('stackiq-cmdb-owner-abc', $call());
		$this->assertCount(1, $backend->cards);
	}//end testAnExistingCardWithTheGivenUidIsReused()

	/**
	 * With a given UID the e-mail address matches no existing contact, so a shared mailbox does not merge two owners.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	public function testAGivenUidIsNotOverriddenByAnEmailMatch(): void {
		$backend = $this->backend();
		$backend->books['principals/users/admin|stackiq-cmdb-owners'] = ['id' => 7, 'displayname' => 'Stackiq CMDB owners'];
		$contacts = [['UID' => 'owners-1', 'FN' => 'Voornaam Achternaam', 'EMAIL' => 'team@example.org', 'addressbook-key' => '7']];
		$service = $this->service(backend: $backend, contacts: $contacts);

		$uid = $service->syncToNamedAddressBook(sync: self::namedSync(
			objectType: 'contactPerson',
			record: ['voornaam' => 'Voornaam', 'achternaam' => 'Achternaam', 'email' => 'team@example.org'],
			addressBookUri: 'stackiq-cmdb-owners',
			displayName: 'Stackiq CMDB owners',
			fixedUid: 'stackiq-cmdb-owner-def'
		));

		$this->assertSame('stackiq-cmdb-owner-def', $uid);
		$this->assertCount(1, $backend->cards, 'a new contact, not the one with the same e-mail address');
	}//end testAGivenUidIsNotOverriddenByAnEmailMatch()

	/**
	 * A record that already links a contact that still exists keeps it, and nothing is created.
	 *
	 * @return void
	 */
	public function testALinkedContactThatStillExistsIsKept(): void {
		$backend = $this->backend();
		$contacts = [['UID' => 'owners-1', 'FN' => 'Voornaam Achternaam', 'addressbook-key' => '7']];
		$service = $this->service(backend: $backend, contacts: $contacts);

		$uid = $service->syncToNamedAddressBook(sync: self::namedSync(
			objectType: 'contactPerson',
			record: ['voornaam' => 'Ander', 'achternaam' => 'Persoon', 'contactsUid' => 'owners-1'],
			addressBookUri: 'stackiq-cmdb-owners',
			displayName: 'Stackiq CMDB owners'
		));

		$this->assertSame('owners-1', $uid);
		$this->assertSame([], $backend->cards);
		$this->assertSame([], $backend->books);
	}//end testALinkedContactThatStillExistsIsKept()

	/**
	 * An e-mail address matches only a contact in the named address book; a personal contact with it is not linked.
	 *
	 * @return void
	 */
	public function testAnExistingContactIsMatchedOnlyInTheNamedAddressBook(): void {
		$backend = $this->backend();
		$backend->books['principals/users/admin|stackiq-cmdb-owners'] = ['id' => 7, 'displayname' => 'Stackiq CMDB owners'];
		$contacts = [
			['UID' => 'personal-1', 'FN' => 'Voornaam Achternaam', 'EMAIL' => 'owner@example.org', 'addressbook-key' => '3'],
			['UID' => 'owners-1', 'FN' => 'Functioneel Beheer', 'EMAIL' => 'beheer@example.org', 'addressbook-key' => '7'],
		];
		$service = $this->service(backend: $backend, contacts: $contacts);

		$matched = $service->syncToNamedAddressBook(sync: self::namedSync(objectType: 'contactPerson', record: ['achternaam' => 'Functioneel Beheer', 'email' => 'beheer@example.org'], addressBookUri: 'stackiq-cmdb-owners', displayName: 'Stackiq CMDB owners'));
		$this->assertSame('owners-1', $matched);
		$this->assertSame([], $backend->cards, 'a match creates nothing');

		$created = $service->syncToNamedAddressBook(sync: self::namedSync(objectType: 'contactPerson', record: ['voornaam' => 'Voornaam', 'achternaam' => 'Achternaam', 'email' => 'owner@example.org'], addressBookUri: 'stackiq-cmdb-owners', displayName: 'Stackiq CMDB owners'));
		$this->assertNotSame('personal-1', $created, 'the personal contact with that address is not linked');
		$this->assertCount(1, $backend->cards);
		$this->assertSame(7, $backend->cards[0][0], 'the new contact goes into the named address book');

		$this->assertSame(['owners-1'], array_column($service->searchNamedAddressBook(query: 'e', addressBookUri: 'stackiq-cmdb-owners', properties: ['FN']), 'uid'));
	}//end testAnExistingContactIsMatchedOnlyInTheNamedAddressBook()

	/**
	 * A search result lists every e-mail address of the contact, so a match on the second one is possible.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-10-30-cmdb-import-owner-identity/tasks.md#task-2
	 */
	public function testASearchResultListsEveryEmailAddress(): void {
		$backend = $this->backend();
		$backend->books['principals/users/admin|stackiq-cmdb-owners'] = ['id' => 7, 'displayname' => 'Stackiq CMDB owners'];
		$contacts = [['UID' => 'owners-1', 'FN' => 'Voornaam Achternaam', 'EMAIL' => ['eerste@example.org', ['value' => 'tweede@example.org']], 'addressbook-key' => '7']];

		$found = $this->service(backend: $backend, contacts: $contacts)->searchNamedAddressBook(query: 'tweede', addressBookUri: 'stackiq-cmdb-owners', properties: ['EMAIL']);

		$this->assertSame('eerste@example.org', $found[0]['email']);
		$this->assertSame(['eerste@example.org', 'tweede@example.org'], $found[0]['emails']);
	}//end testASearchResultListsEveryEmailAddress()

	/**
	 * A blank query finds nothing, and results without a UID or from another book are left out.
	 *
	 * @return void
	 */
	public function testANamedSearchKeepsOnlyCardsOfTheNamedBook(): void {
		$backend = $this->backend();
		$backend->books['principals/users/admin|stackiq-cmdb-owners'] = ['id' => 7, 'displayname' => 'Stackiq CMDB owners'];
		$contacts = [
			['FN' => 'Zonder Uid', 'EMAIL' => 'a@example.org', 'addressbook-key' => '7'],
			['UID' => 'other-1', 'FN' => 'Ander Boek', 'EMAIL' => 'a@example.org', 'addressbook-key' => '8'],
			['UID' => 'owners-1', 'FN' => 'Eigen Boek', 'EMAIL' => 'a@example.org', 'addressbook-key' => 7],
			['UID' => 'owners-2', 'FN' => 'Zonder Sleutel', 'EMAIL' => 'a@example.org'],
		];
		$service = $this->service(backend: $backend, contacts: $contacts);

		$this->assertSame([], $service->searchNamedAddressBook(query: '   ', addressBookUri: 'stackiq-cmdb-owners', properties: ['EMAIL']));
		$this->assertSame(
			[['uid' => 'owners-1', 'name' => 'Eigen Boek', 'email' => 'a@example.org', 'emails' => ['a@example.org'], 'addressBookKey' => '7']],
			$service->searchNamedAddressBook(query: 'a@example.org', addressBookUri: 'stackiq-cmdb-owners', properties: ['EMAIL'])
		);
		$this->assertSame('owners-1', $service->syncToNamedAddressBook(sync: self::namedSync(objectType: 'contactPerson', record: ['achternaam' => 'X', 'e-mailadres' => ' a@example.org '], addressBookUri: 'stackiq-cmdb-owners', displayName: 'Stackiq CMDB owners')));
	}//end testANamedSearchKeepsOnlyCardsOfTheNamedBook()

	/**
	 * Without the named address book a search finds nothing and creates no address book.
	 *
	 * @return void
	 */
	public function testSearchingAMissingNamedAddressBookFindsNothing(): void {
		$backend = $this->backend();
		$contacts = [['UID' => 'personal-1', 'FN' => 'Voornaam Achternaam', 'EMAIL' => '', 'addressbook-key' => '3']];

		$found = $this->service(backend: $backend, contacts: $contacts)->searchNamedAddressBook(query: 'Voornaam Achternaam', addressBookUri: 'stackiq-cmdb-owners', properties: ['FN']);

		$this->assertSame([], $found);
		$this->assertSame([], $backend->books);
	}//end testSearchingAMissingNamedAddressBookFindsNothing()

	/**
	 * A long value is folded at 75 octets without splitting a character.
	 *
	 * @return void
	 */
	public function testLongLinesAreFolded(): void {
		$card = StackiqContactSyncService::serialiseVCard(uid: 'u-1', properties: ['FN' => str_repeat('é', 60)]);

		foreach (explode("\r\n", $card) as $line) {
			$this->assertLessThanOrEqual(75, strlen($line));
			$this->assertTrue(mb_check_encoding($line, 'UTF-8'));
		}

		$unfolded = str_replace("\r\n ", '', $card);
		$this->assertStringContainsString('FN:' . str_repeat('é', 60), $unfolded);
	}//end testLongLinesAreFolded()

	/**
	 * A named address book request, as the callers build it.
	 *
	 * @param string               $objectType     The relationship type.
	 * @param array<string, mixed> $record         The relationship record.
	 * @param string               $addressBookUri The address book's URI.
	 * @param string               $displayName    The display name for a new address book.
	 * @param string|null          $fixedUid       The UID for a new contact.
	 *
	 * @return NamedAddressBookSync The request.
	 */
	private static function namedSync(string $objectType, array $record, string $addressBookUri, string $displayName, ?string $fixedUid = null): NamedAddressBookSync {
		$sync = new NamedAddressBookSync(objectType: $objectType, record: $record);
		$sync->addressBookUri = $addressBookUri;
		$sync->displayName    = $displayName;
		$sync->fixedUid       = $fixedUid;
		return $sync;
	}
}//end class
