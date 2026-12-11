<?php

/**
 * Tests for ContactCardUpdater.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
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

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ContactCardChange;
use OCA\Stackiq\Service\ContactCardUpdater;
use OCP\Constants;
use OCP\Contacts\IManager;
use OCP\IAddressBook;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

/**
 * The linked contact card is updated in place, in its own writable address book.
 */
#[CoversClass(ContactCardUpdater::class)]
#[UsesClass(ContactCardChange::class)]
final class ContactCardUpdaterTest extends TestCase {

	/**
	 * Every createOrUpdate call as [properties, addressBookKey].
	 *
	 * @var list<array{0: array<string, mixed>, 1: string}>
	 */
	private array $written = [];

	/**
	 * Every search options array, in order.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $searchOptions = [];

	/**
	 * The service over a contacts manager that finds the given cards and lists the given address books.
	 *
	 * @param list<array<string, mixed>> $cards       The cards a UID search returns.
	 * @param array<string, int>         $permissions Address book key to permissions.
	 *
	 * @return ContactCardUpdater
	 */
	private function service(array $cards, array $permissions = ['5' => Constants::PERMISSION_ALL]): ContactCardUpdater {
		$manager = $this->createMock(IManager::class);
		$manager->method('isEnabled')->willReturn(true);
		$manager->method('search')->willReturnCallback(
			function (string $pattern, array $properties, array $options) use ($cards): array {
				$this->searchOptions[] = $options;
				return $cards;
			}
		);
		$books = [];
		foreach ($permissions as $key => $permission) {
			$book = $this->createMock(IAddressBook::class);
			$book->method('getKey')->willReturn((string) $key);
			$book->method('getPermissions')->willReturn($permission);
			$books[] = $book;
		}

		$manager->method('getUserAddressBooks')->willReturn($books);
		$manager->method('createOrUpdate')->willReturnCallback(
			function (array $properties, string $key): array {
				$this->written[] = [$properties, $key];
				return $properties;
			}
		);

		return new ContactCardUpdater(contactsManager: $manager, logger: new NullLogger());
	}

	/**
	 * A card in an address book of the user.
	 *
	 * @param array<string, mixed> $extra More card properties.
	 *
	 * @return array<string, mixed>
	 */
	private static function card(array $extra = []): array {
		return $extra + [
			'UID' => 'c-1',
			'URI' => 'c-1.vcf',
			'FN' => 'Alice',
			'EMAIL' => [['type' => 'WORK', 'value' => 'old@example.com'], ['type' => 'HOME', 'value' => 'home@example.com']],
			'addressbook-key' => '5',
		];
	}

	/**
	 * A changed address replaces the previous one on the card, keeping its type and the other addresses.
	 *
	 * @return void
	 */
	public function testANewAddressReplacesThePreviousOneOnTheCard(): void {
		$written = $this->service(cards: [self::card()])->update(uid: 'c-1', property: 'EMAIL', value: 'new@example.com', previous: 'old@example.com');

		self::assertTrue($written);
		self::assertSame(
			[[['URI' => 'c-1.vcf', 'EMAIL' => [['type' => 'WORK', 'value' => 'new@example.com'], ['type' => 'HOME', 'value' => 'home@example.com']]], '5']],
			$this->written
		);
		self::assertTrue($this->searchOptions[0]['types']);
		self::assertTrue($this->searchOptions[0]['strict_search']);
	}

	/**
	 * A changed display name becomes the card's FN.
	 *
	 * @return void
	 */
	public function testANewDisplayNameBecomesTheCardName(): void {
		$written = $this->service(cards: [self::card()])->update(uid: 'c-1', property: 'FN', value: 'Alice Doe', previous: 'Alice');

		self::assertTrue($written);
		self::assertSame([[['URI' => 'c-1.vcf', 'FN' => 'Alice Doe'], '5']], $this->written);
	}

	/**
	 * Only a card with exactly this UID is written.
	 *
	 * @return void
	 */
	public function testAnotherUidIsNotWritten(): void {
		$written = $this->service(cards: [self::card(['UID' => 'c-10'])])->update(uid: 'c-1', property: 'FN', value: 'Alice Doe');

		self::assertFalse($written);
		self::assertSame([], $this->written);
	}

	/**
	 * A card of the local system address book is left to Nextcloud.
	 *
	 * @return void
	 */
	public function testASystemAddressBookCardIsLeftAlone(): void {
		$written = $this->service(cards: [self::card(['isLocalSystemBook' => true])])->update(uid: 'c-1', property: 'FN', value: 'Alice Doe');

		self::assertFalse($written);
		self::assertSame([], $this->written);
	}

	/**
	 * A card in an address book the user may only read is not written.
	 *
	 * @return void
	 */
	public function testAReadOnlyAddressBookIsNotWritten(): void {
		$written = $this->service(cards: [self::card()], permissions: ['5' => Constants::PERMISSION_READ])
			->update(uid: 'c-1', property: 'FN', value: 'Alice Doe');

		self::assertFalse($written);
		self::assertSame([], $this->written);
	}

	/**
	 * A card in an address book the user does not list is not written.
	 *
	 * @return void
	 */
	public function testAnUnlistedAddressBookIsNotWritten(): void {
		$written = $this->service(cards: [self::card()], permissions: ['9' => Constants::PERMISSION_ALL])
			->update(uid: 'c-1', property: 'FN', value: 'Alice Doe');

		self::assertFalse($written);
		self::assertSame([], $this->written);
	}

	/**
	 * An unchanged value writes nothing.
	 *
	 * @return void
	 */
	public function testAnUnchangedNameWritesNothing(): void {
		$written = $this->service(cards: [self::card()])->update(uid: 'c-1', property: 'FN', value: 'Alice');

		self::assertFalse($written);
		self::assertSame([], $this->written);
	}

	/**
	 * An empty UID searches nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyUidSearchesNothing(): void {
		self::assertFalse($this->service(cards: [self::card()])->update(uid: '', property: 'FN', value: 'Alice Doe'));
		self::assertSame([], $this->searchOptions);
	}
}
