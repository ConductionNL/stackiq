<?php

/**
 * Unit tests for four small value carriers: the CMDB owner lookup, the CMDB import request, the preference target and the address book search.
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
use OCA\Stackiq\Controller\PreferenceTarget;
use OCA\Stackiq\Service\Cmdb\CmdbImportRequest;
use OCA\Stackiq\Service\Cmdb\CmdbOwnerLookup;
use OCA\Stackiq\Service\NamedAddressBookSearch;
use PHPUnit\Framework\TestCase;

/**
 * Each carrier hands back exactly what it was built with, and refuses to be changed afterwards.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @covers \OCA\Stackiq\Service\Cmdb\CmdbOwnerLookup
 * @covers \OCA\Stackiq\Service\Cmdb\CmdbImportRequest
 * @covers \OCA\Stackiq\Controller\PreferenceTarget
 * @covers \OCA\Stackiq\Service\NamedAddressBookSearch
 */
class ValueCarriersTest extends TestCase
{
    /**
     * The owner lookup keeps the column and the mapped identity.
     *
     * @return void
     */
    public function testOwnerLookupKeepsItsColumnAndIdentity(): void
    {
        $identity = ['name' => 'Sam de Vries', 'email' => 'sam@example.org', 'role' => 'owner'];
        $lookup   = new CmdbOwnerLookup(column: 'Owner', identity: $identity);

        $this->assertSame('Owner', $lookup->column);
        $this->assertSame($identity, $lookup->identity);

        $this->expectException(Error::class);
        $lookup->column = 'Other';
    }//end testOwnerLookupKeepsItsColumnAndIdentity()

    /**
     * The import request keeps the file path, the options and the start time.
     *
     * @return void
     */
    public function testImportRequestKeepsPathOptionsAndStart(): void
    {
        $request = new CmdbImportRequest(path: '/tmp/cmdb.xlsx', options: ['dryRun' => true], startedAt: '2026-12-27T14:00:00+00:00');

        $this->assertSame('/tmp/cmdb.xlsx', $request->path);
        $this->assertSame(['dryRun' => true], $request->options);
        $this->assertSame('2026-12-27T14:00:00+00:00', $request->startedAt);

        $this->expectException(Error::class);
        $request->path = '/tmp/other.xlsx';
    }//end testImportRequestKeepsPathOptionsAndStart()

    /**
     * The preference target keeps the user id and the config key.
     *
     * @return void
     */
    public function testPreferenceTargetKeepsUserAndKey(): void
    {
        $target = new PreferenceTarget(userId: 'alice', configKey: 'pref_columns');

        $this->assertSame('alice', $target->userId);
        $this->assertSame('pref_columns', $target->configKey);

        $this->expectException(Error::class);
        $target->userId = 'bob';
    }//end testPreferenceTargetKeepsUserAndKey()

    /**
     * The address book search keeps its query and book, and its property list starts empty and can be set.
     *
     * @return void
     */
    public function testAddressBookSearchKeepsQueryBookAndAcceptsProperties(): void
    {
        $search = new NamedAddressBookSearch(query: 'jansen', addressBookUri: 'contacts');

        $this->assertSame('jansen', $search->query);
        $this->assertSame('contacts', $search->addressBookUri);
        $this->assertSame([], $search->properties);

        $search->properties = ['FN', 'EMAIL'];
        $this->assertSame(['FN', 'EMAIL'], $search->properties);

        $this->expectException(Error::class);
        $search->query = 'other';
    }//end testAddressBookSearchKeepsQueryBookAndAcceptsProperties()
}//end class
