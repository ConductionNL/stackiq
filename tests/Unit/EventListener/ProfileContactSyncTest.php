<?php

/**
 * Unit tests for ProfileContactSync.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\ProfileContactSync;
use OCP\IUser;
use OCP\User\Events\UserChangedEvent;
use PHPUnit\Framework\TestCase;

/**
 * Where an account sync looks for the user's contactpersoon.
 *
 * @covers \OCA\Stackiq\EventListener\ProfileContactSync
 */
class ProfileContactSyncTest extends TestCase {
	/**
	 * Register and schema come from the voorzieningen configuration.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaComeFromTheConfiguration(): void {
		$sync                      = new ProfileContactSync();
		$sync->voorzieningenConfig = ['register' => '4', 'contactpersoon_schema' => 17, 'organisatie_schema' => 9];

		self::assertSame('4', $sync->register());
		self::assertSame(17, $sync->schema());
		self::assertSame(['register' => 4, 'schema' => 17], $sync->selfQuery());
	}

	/**
	 * Without configuration both are empty and the query asks for register and schema zero.
	 *
	 * @return void
	 */
	public function testAMissingConfigurationIsEmpty(): void {
		$sync = new ProfileContactSync();

		self::assertSame('', $sync->register());
		self::assertSame('', $sync->schema());
		self::assertSame(['register' => 0, 'schema' => 0], $sync->selfQuery());
		self::assertSame('', $sync->userId);
		self::assertSame([], $sync->patch);
	}

	/**
	 * A sync of one account change for user alice, whose current address is given.
	 *
	 * @param string $feature  The changed feature.
	 * @param mixed  $value    The new value.
	 * @param mixed  $oldValue The previous value.
	 * @param string $current  The account's current e-mail address.
	 *
	 * @return ProfileContactSync
	 */
	private function syncOf(string $feature, mixed $value, mixed $oldValue, string $current): ProfileContactSync {
		$user = $this->createMock(IUser::class);
		$user->method('getEMailAddress')->willReturn($current);

		$sync         = new ProfileContactSync();
		$sync->event  = new UserChangedEvent($user, $feature, $value, $oldValue);
		$sync->userId = 'alice';
		return $sync;
	}

	/**
	 * On an e-mail change the previous address is tried first, then the new one, then the user id.
	 *
	 * @return void
	 */
	public function testAnEmailChangeTriesThePreviousAddressFirst(): void {
		$sync = $this->syncOf(feature: 'eMailAddress', value: 'new@example.com', oldValue: 'old@example.com', current: 'new@example.com');

		self::assertSame(['old@example.com', 'new@example.com', 'alice'], $sync->emailCandidates());
	}

	/**
	 * Empty and repeated candidates are left out.
	 *
	 * @return void
	 */
	public function testEmptyAndRepeatedCandidatesAreLeftOut(): void {
		$sync = $this->syncOf(feature: 'eMailAddress', value: '', oldValue: null, current: '');

		self::assertSame(['alice'], $sync->emailCandidates());
	}

	/**
	 * The previous value of another feature is never taken for an address.
	 *
	 * @return void
	 */
	public function testThePreviousValueOfAnotherFeatureIsNotAnAddress(): void {
		$sync = $this->syncOf(feature: 'displayName', value: 'Alice', oldValue: 'Old Name', current: 'alice@example.com');

		self::assertSame(['alice@example.com', 'alice'], $sync->emailCandidates());
	}
}
