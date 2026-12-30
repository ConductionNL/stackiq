<?php

/**
 * Unit tests for two state carriers: the schema slug rename step and the full sync run.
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

use OCA\Stackiq\Repair\SchemaSlugRename;
use OCA\Stackiq\Service\FullSyncRun;
use PHPUnit\Framework\TestCase;

/**
 * Both carriers start with the defaults their callers rely on and hold what is put in them.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @covers \OCA\Stackiq\Repair\SchemaSlugRename
 * @covers \OCA\Stackiq\Service\FullSyncRun
 */
class SyncCarriersTest extends TestCase
{
    /**
     * A new rename step names nothing and has no old or new schema yet.
     *
     * @return void
     */
    public function testSchemaSlugRenameStartsEmpty(): void
    {
        $rename = new SchemaSlugRename();

        $this->assertSame('', $rename->from);
        $this->assertSame('', $rename->to);
        $this->assertSame('', $rename->with);
        $this->assertNull($rename->old);
        $this->assertNull($rename->new);
    }//end testSchemaSlugRenameStartsEmpty()

    /**
     * The rename step holds the slugs and both schemas the repair step sets.
     *
     * @return void
     */
    public function testSchemaSlugRenameHoldsWhatIsSet(): void
    {
        $rename       = new SchemaSlugRename();
        $rename->from = 'application';
        $rename->to   = 'app';
        $rename->with = 'register-1';
        $rename->old  = ['slug' => 'application'];
        $rename->new  = ['slug' => 'app'];

        $this->assertSame('application', $rename->from);
        $this->assertSame('app', $rename->to);
        $this->assertSame('register-1', $rename->with);
        $this->assertSame(['slug' => 'application'], $rename->old);
        $this->assertSame(['slug' => 'app'], $rename->new);
    }//end testSchemaSlugRenameHoldsWhatIsSet()

    /**
     * A new full sync run looks ten minutes back, with empty schema references and no statistics.
     *
     * @return void
     */
    public function testFullSyncRunDefaults(): void
    {
        $run = new FullSyncRun();

        $this->assertSame(10, $run->minutesBack);
        $this->assertSame('', $run->register);
        $this->assertSame('', $run->organizationSchema);
        $this->assertSame('', $run->contactSchema);
        $this->assertSame([], $run->stats);
    }//end testFullSyncRunDefaults()

    /**
     * The run keeps the window, the register, the two schemas and the statistics the sync sets.
     *
     * @return void
     */
    public function testFullSyncRunHoldsWhatIsSet(): void
    {
        $run                     = new FullSyncRun();
        $run->minutesBack        = 60;
        $run->register           = 'reg-1';
        $run->organizationSchema = 'org';
        $run->contactSchema      = 'contact';
        $run->stats              = ['created' => 2, 'updated' => 5];

        $this->assertSame(60, $run->minutesBack);
        $this->assertSame('reg-1', $run->register);
        $this->assertSame('org', $run->organizationSchema);
        $this->assertSame('contact', $run->contactSchema);
        $this->assertSame(['created' => 2, 'updated' => 5], $run->stats);
    }//end testFullSyncRunHoldsWhatIsSet()
}//end class
