<?php

/**
 * Unit tests for MergeRun.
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

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\MergeRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(MergeRun::class)]
final class MergeRunTest extends TestCase
{
    public function testFieldRepointCopiesTheMappingAndTheRunsSourceAndTarget(): void
    {
        $run = new MergeRun();
        $run->sourceUuid = 'org-source';
        $run->targetUuid = 'org-target';

        $repoint = $run->fieldRepoint('module', ['field' => 'owner', 'arrayField' => 'owners']);

        $this->assertSame('module', $repoint->objectType);
        $this->assertSame('owner', $repoint->field);
        $this->assertSame('owners', $repoint->arrayField);
        $this->assertSame('org-source', $repoint->source);
        $this->assertSame('org-target', $repoint->target);
    }

    public function testStatusIsCompletedWhenTheSourceWasNotYetTombstoned(): void
    {
        $run = new MergeRun();
        $run->wasAlreadyTombstoned = false;
        $this->assertSame('completed', $run->status());
    }

    public function testStatusIsAlreadyCompletedWhenTombstonedAndNothingWasRepointed(): void
    {
        $run = new MergeRun();
        $run->wasAlreadyTombstoned = true;
        $run->counts = ['unrelated' => 5];
        $this->assertSame('already_completed', $run->status());
    }

    public function testStatusIsCompletedWhenTombstonedButRelationsWereRepointed(): void
    {
        $run = new MergeRun();
        $run->wasAlreadyTombstoned = true;
        $run->counts = ['compliancy' => 2];
        $this->assertSame('completed', $run->status());
    }
}
