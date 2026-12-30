<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Stackiq;

use OCA\Stackiq\Service\Stackiq\OrganisationAccountAccess;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Tests that an organisation leaving or returning to active switches its contact persons' accounts.
 *
 * @spec openspec/specs/softwarecatalogue-orchestration/spec.md#requirement-the-system-shall-react-to-gebruiker-lifecycle-events-and-manage-account-access-req-003
 */
class OrganisationAccountAccessTest extends TestCase {
	/**
	 * Accounts by username; a null entry is a username without an account.
	 *
	 * @var array<string, IUser|null>
	 */
	private array $users = [];

	/**
	 * The service under test, over the accounts in $users.
	 *
	 * @return OrganisationAccountAccess
	 */
	private function access(): OrganisationAccountAccess {
		$manager = $this->createMock(IUserManager::class);
		$manager->method('get')->willReturnCallback(fn (string $uid) => ($this->users[$uid] ?? null));
		return new OrganisationAccountAccess($manager, $this->createMock(LoggerInterface::class));
	}//end access()

	/**
	 * A user whose enabled flag is expected to be set once to the given value, or never.
	 *
	 * @param bool|null $expected The expected flag, or null when it must not be touched.
	 *
	 * @return IUser
	 */
	private function user(?bool $expected): IUser {
		$user = $this->createMock(IUser::class);
		if ($expected === null) {
			$user->expects($this->never())->method('setEnabled');
			return $user;
		}

		$user->expects($this->once())->method('setEnabled')->with($expected);
		return $user;
	}//end user()

	/**
	 * An organisation that leaves active blocks the accounts of its contact persons.
	 *
	 * @return void
	 */
	public function testBlockingDisablesTheContactAccounts(): void {
		$this->users = ['anna' => $this->user(false), 'bram' => $this->user(false)];
		$switched    = $this->access()->switchAccounts(
			contactPersons: [['username' => 'anna'], ['username' => 'bram']],
			beheerders: [],
			enabled: false
		);
		$this->assertSame(['anna', 'bram'], $switched);
	}//end testBlockingDisablesTheContactAccounts()

	/**
	 * An organisation that returns to active restores the accounts.
	 *
	 * @return void
	 */
	public function testRestoringEnablesTheContactAccounts(): void {
		$this->users = ['anna' => $this->user(true)];
		$switched    = $this->access()->switchAccounts(contactPersons: [['username' => 'anna']], beheerders: [], enabled: true);
		$this->assertSame(['anna'], $switched);
	}//end testRestoringEnablesTheContactAccounts()

	/**
	 * A beheerder of the organisation keeps access, so someone can reactivate the organisation.
	 *
	 * @return void
	 */
	public function testABeheerderStaysActive(): void {
		$this->users = ['anna' => $this->user(null), 'bram' => $this->user(false)];
		$switched    = $this->access()->switchAccounts(
			contactPersons: [['username' => 'anna'], ['username' => 'bram']],
			beheerders: ['anna'],
			enabled: false
		);
		$this->assertSame(['bram'], $switched);
	}//end testABeheerderStaysActive()

	/**
	 * A contact person without an account, without a username, or listed twice is handled without error.
	 *
	 * @return void
	 */
	public function testContactsWithoutAccountOrDuplicatedAreSkipped(): void {
		$this->users = ['anna' => $this->user(false), 'ghost' => null];
		$switched    = $this->access()->switchAccounts(
			contactPersons: [['username' => 'anna'], ['username' => 'anna'], ['contactsUid' => 'anna'], ['username' => 'ghost'], ['role' => 'x'], 'text'],
			beheerders: [],
			enabled: false
		);
		$this->assertSame(['anna'], $switched);
	}//end testContactsWithoutAccountOrDuplicatedAreSkipped()

	/**
	 * A contacts UID names an address-book card, not an account, so it never switches one.
	 *
	 * @return void
	 */
	public function testAContactsUidIsNotTakenForAnAccount(): void {
		$this->users = ['card-123' => $this->user(null)];
		$switched    = $this->access()->switchAccounts(contactPersons: [['contactsUid' => 'card-123']], beheerders: [], enabled: false);
		$this->assertSame([], $switched);
	}//end testAContactsUidIsNotTakenForAnAccount()
}//end class
