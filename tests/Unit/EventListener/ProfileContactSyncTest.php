<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\ProfileContactSync;
use OCP\IUser;
use OCP\User\Events\UserChangedEvent;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The parameter object that carries one profile change into the contact sync.
 */
#[CoversClass(\OCA\Stackiq\EventListener\ProfileContactSync::class)]
final class ProfileContactSyncTest extends TestCase {

	/**
	 * Build the carrier for a profile change.
	 *
	 * @param string      $feature  The changed feature.
	 * @param mixed       $value    The new value.
	 * @param mixed       $oldValue The old value.
	 * @param string|null $email    The user's current email address.
	 *
	 * @return ProfileContactSync
	 */
	private function sync(string $feature, mixed $value, mixed $oldValue, ?string $email='new@example.org'): ProfileContactSync {
		$user = $this->createMock(IUser::class);
		$user->method('getEMailAddress')->willReturn($email);
		$sync = new ProfileContactSync();
		$sync->event = new UserChangedEvent($user, $feature, $value, $oldValue);
		$sync->userId = 'alice';

		return $sync;
	}//end sync()

	/**
	 * The register, schema and self query read from the configuration.
	 *
	 * @return void
	 */
	public function testRegisterSchemaAndSelfQuery(): void {
		$sync = $this->sync('displayName', 'A', 'B');
		self::assertSame('', $sync->register());
		self::assertSame('', $sync->schema());

		$sync->voorzieningenConfig = ['register' => '4', 'contactpersoon_schema' => '9'];
		self::assertSame('4', $sync->register());
		self::assertSame('9', $sync->schema());
		self::assertSame(['register' => 4, 'schema' => 9], $sync->selfQuery());
	}//end testRegisterSchemaAndSelfQuery()

	/**
	 * Only string values count as new or previous values.
	 *
	 * @return void
	 */
	public function testNewAndPreviousValue(): void {
		self::assertSame('A', $this->sync('displayName', 'A', 'B')->newValue());
		self::assertSame('B', $this->sync('displayName', 'A', 'B')->previousValue());
		self::assertSame('', $this->sync('displayName', 5, 6)->newValue());
		self::assertNull($this->sync('displayName', 5, 6)->previousValue());
	}//end testNewAndPreviousValue()

	/**
	 * The contacts uid is trimmed, and empty when absent or not a string.
	 *
	 * @return void
	 */
	public function testContactsUid(): void {
		$sync = $this->sync('displayName', 'A', 'B');
		self::assertSame('', $sync->contactsUid());

		$sync->contactData = ['contactsUid' => 7];
		self::assertSame('', $sync->contactsUid());

		$sync->contactData = ['contactsUid' => ' uid-1 '];
		self::assertSame('uid-1', $sync->contactsUid());
	}//end testContactsUid()

	/**
	 * The email candidates are the previous address (on an email change), the current one and the user id.
	 *
	 * @return void
	 */
	public function testEmailCandidates(): void {
		self::assertSame(
			['old@example.org', 'new@example.org', 'alice'],
			$this->sync('eMailAddress', 'new@example.org', 'old@example.org')->emailCandidates()
		);
		self::assertSame(
			['new@example.org', 'alice'],
			$this->sync('displayName', 'A', 'old@example.org')->emailCandidates()
		);
		self::assertSame(['alice'], $this->sync('displayName', 'A', 'B', null)->emailCandidates());
	}//end testEmailCandidates()
}//end class
