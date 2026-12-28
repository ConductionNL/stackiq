<?php

/**
 * Unit tests for three state carriers: the publication access check, the contact account and the recipient recording.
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

// phpcs:disable CustomSniffs.Functions.NamedParameters.RequireNamedParameters -- PHPUnit assertion helpers use positional args.

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Controller\PublicationAccessCheck;
use OCA\Stackiq\Service\ContactAccount;
use OCA\Stackiq\Service\RecipientRecording;
use OCP\IUser;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * Each carrier starts with the defaults the services rely on and holds what they put in it.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @covers \OCA\Stackiq\Controller\PublicationAccessCheck
 * @covers \OCA\Stackiq\Service\ContactAccount
 * @covers \OCA\Stackiq\Service\RecipientRecording
 */
class StateCarriersTest extends TestCase
{
    /**
     * A new access check has no caller and no data yet, and its type and uuid cannot change.
     *
     * @return void
     */
    public function testAccessCheckStartsWithoutCallerAndKeepsItsKey(): void
    {
        $check = new PublicationAccessCheck(objectType: 'application', uuid: 'u-1');

        $this->assertSame('application', $check->objectType);
        $this->assertSame('u-1', $check->uuid);
        $this->assertNull($check->user);
        $this->assertSame([], $check->data);

        $user         = $this->createMock(IUser::class);
        $check->user  = $user;
        $check->data  = ['status' => 'published'];
        $this->assertSame($user, $check->user);
        $this->assertSame(['status' => 'published'], $check->data);

        $this->expectException(Error::class);
        $check->uuid = 'u-2';
    }//end testAccessCheckStartsWithoutCallerAndKeepsItsKey()

    /**
     * A new contact account has empty e-mail and username and no stored username, and takes what the service sets.
     *
     * @return void
     */
    public function testContactAccountDefaultsAndAssignment(): void
    {
        $account = new ContactAccount();

        $this->assertSame('', $account->email);
        $this->assertSame('', $account->username);
        $this->assertFalse($account->hasStoredUsername);

        $person                     = new stdClass();
        $account->contactPerson     = $person;
        $account->email             = 'sam@example.org';
        $account->username          = 'sam';
        $account->hasStoredUsername = true;

        $this->assertSame($person, $account->contactPerson);
        $this->assertSame('sam@example.org', $account->email);
        $this->assertSame('sam', $account->username);
        $this->assertTrue($account->hasStoredUsername);
    }//end testContactAccountDefaultsAndAssignment()

    /**
     * The contact person has no default: reading it before it is set is an error, not a null.
     *
     * @return void
     */
    public function testContactPersonIsNotAvailableBeforeItIsSet(): void
    {
        $account = new ContactAccount();

        $this->expectException(Error::class);
        $this->assertNull($account->contactPerson);
    }//end testContactPersonIsNotAvailableBeforeItIsSet()

    /**
     * A new recipient recording has empty data and no module, and holds the window and object service it is given.
     *
     * @return void
     */
    public function testRecipientRecordingDefaultsAndAssignment(): void
    {
        $recording = new RecipientRecording();

        $this->assertSame([], $recording->data);
        $this->assertSame('', $recording->moduleId);

        $window  = $this->createMock(ObjectEntityInterface::class);
        $service = $this->createMock(ObjectServiceInterface::class);

        $recording->window        = $window;
        $recording->objectService = $service;
        $recording->moduleId      = 'mod-7';
        $recording->data          = ['title' => 'Onderhoud'];

        $this->assertSame($window, $recording->window);
        $this->assertSame($service, $recording->objectService);
        $this->assertSame('mod-7', $recording->moduleId);
        $this->assertSame(['title' => 'Onderhoud'], $recording->data);
    }//end testRecipientRecordingDefaultsAndAssignment()

    /**
     * The recording's window has no default either: reading it first is an error.
     *
     * @return void
     */
    public function testRecordingWindowIsNotAvailableBeforeItIsSet(): void
    {
        $recording = new RecipientRecording();

        $this->expectException(Error::class);
        $this->assertNull($recording->window);
    }//end testRecordingWindowIsNotAvailableBeforeItIsSet()
}//end class
