<?php

/**
 * SyncValueCarriers Test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organization-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ContactAccount;
use OCA\Stackiq\Service\FullSyncRun;
use OCA\Stackiq\Service\RecipientRecording;
use PHPUnit\Framework\TestCase;

/**
 * The defaults and write rules of the carriers the sync and notification services pass around.
 */
final class SyncValueCarriersTest extends TestCase {

	/**
	 * A fresh full sync looks back ten minutes, with nothing configured and no statistics.
	 *
	 * @return void
	 */
	public function testFullSyncRunStartsWithTheTenMinuteWindowAndNoStats(): void {
		$run = new FullSyncRun();

		$this->assertSame(10, $run->minutesBack);
		$this->assertSame('', $run->register);
		$this->assertSame('', $run->organizationSchema);
		$this->assertSame('', $run->contactSchema);
		$this->assertSame([], $run->stats);
	}//end testFullSyncRunStartsWithTheTenMinuteWindowAndNoStats()

	/**
	 * The statistics of one run are its own, not shared with the next run.
	 *
	 * @return void
	 */
	public function testFullSyncRunsDoNotShareStatistics(): void {
		$first = new FullSyncRun();
		$first->stats['created'] = 3;
		$first->minutesBack = 0;

		$second = new FullSyncRun();

		$this->assertSame(['created' => 3], $first->stats);
		$this->assertSame([], $second->stats);
		$this->assertSame(10, $second->minutesBack);
	}//end testFullSyncRunsDoNotShareStatistics()

	/**
	 * A contact account has no stored username until the sync says so.
	 *
	 * @return void
	 */
	public function testContactAccountDefaultsToNoStoredUsername(): void {
		$account = new ContactAccount();

		$this->assertSame('', $account->email);
		$this->assertSame('', $account->username);
		$this->assertFalse($account->hasStoredUsername);
	}//end testContactAccountDefaultsToNoStoredUsername()

	/**
	 * The contact person is required: reading it before it is set is an error.
	 *
	 * @return void
	 */
	public function testContactAccountContactPersonMustBeSetBeforeItIsRead(): void {
		$account = new ContactAccount();

		$this->expectException(Error::class);
		$account->contactPerson;
	}//end testContactAccountContactPersonMustBeSetBeforeItIsRead()

	/**
	 * A contact account holds the object it was built for.
	 *
	 * @return void
	 */
	public function testContactAccountKeepsItsContactPerson(): void {
		$person = (object) ['email' => 'anna@example.test'];
		$account = new ContactAccount();
		$account->contactPerson = $person;
		$account->email = 'anna@example.test';
		$account->username = 'anna@example.test';

		$this->assertSame($person, $account->contactPerson);
		$this->assertSame($account->email, $account->username);
	}//end testContactAccountKeepsItsContactPerson()

	/**
	 * A recording has no module and no data until they are set, and demands its window and service.
	 *
	 * @return void
	 */
	public function testRecipientRecordingDefaultsAndRequiredParts(): void {
		$recording = new RecipientRecording();

		$this->assertSame([], $recording->data);
		$this->assertSame('', $recording->moduleId);

		$window = $this->createMock(ObjectEntityInterface::class);
		$service = $this->createMock(ObjectServiceInterface::class);
		$recording->window = $window;
		$recording->objectService = $service;

		$this->assertSame($window, $recording->window);
		$this->assertSame($service, $recording->objectService);
	}//end testRecipientRecordingDefaultsAndRequiredParts()

	/**
	 * Reading the window of a recording that has none is an error, not a silent null.
	 *
	 * @return void
	 */
	public function testRecipientRecordingWithoutAWindowRefusesToBeRead(): void {
		$recording = new RecipientRecording();

		$this->expectException(Error::class);
		$recording->window;
	}//end testRecipientRecordingWithoutAWindowRefusesToBeRead()
}//end class
