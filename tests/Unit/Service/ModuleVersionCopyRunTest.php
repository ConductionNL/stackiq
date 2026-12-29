<?php

/**
 * Unit tests for ModuleVersionCopyRun.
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

use OCA\Stackiq\Service\ModuleVersionCopyRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleVersionCopyRun::class)]
final class ModuleVersionCopyRunTest extends TestCase
{
    public function testPageQueryAddsTheCurrentOffsetToTheVersionQuery(): void
    {
        $run = new ModuleVersionCopyRun(['module' => 'm-1', '_limit' => 50], []);
        $this->assertSame(['module' => 'm-1', '_limit' => 50, '_offset' => 0], $run->pageQuery());

        $run->offset = 100;
        $this->assertSame(['module' => 'm-1', '_limit' => 50, '_offset' => 100], $run->pageQuery());
    }

    public function testAnOffsetInTheVersionQueryWinsOverTheRunOffset(): void
    {
        // The page query is `versionQuery + ['_offset' => offset]`, so a key the query already holds is kept.
        // Callers therefore never put `_offset` in the version query, or every page would read the same rows.
        $run = new ModuleVersionCopyRun(['_offset' => 7], []);
        $run->offset = 3;
        $this->assertSame(['_offset' => 7], $run->pageQuery());
    }

    public function testAddPageAccumulatesWrittenAndFailedCounts(): void
    {
        $run = new ModuleVersionCopyRun([], ['x' => 1]);
        $this->assertSame(['written' => 0, 'failed' => 0], $run->result);

        $run->addPage(['written' => 3, 'failed' => 1]);
        $run->addPage(['written' => 2, 'failed' => 0]);

        $this->assertSame(['written' => 5, 'failed' => 1], $run->result);
        $this->assertSame(['x' => 1], $run->mirror);
    }
}
