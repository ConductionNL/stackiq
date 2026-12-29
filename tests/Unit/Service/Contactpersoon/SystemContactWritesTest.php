<?php

/**
 * Unit tests for SystemContactWrites.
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

namespace OCA\Stackiq\Tests\Unit\Service\Contactpersoon;

use OCA\Stackiq\Service\Contactpersoon\SystemContactWrites;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(SystemContactWrites::class)]
final class SystemContactWritesTest extends TestCase
{
    public function testIsNotActiveOutsideARun(): void
    {
        $this->assertFalse((new SystemContactWrites())->isActive());
    }

    public function testIsActiveInsideARunAndReturnsTheWriteResult(): void
    {
        $writes = new SystemContactWrites();
        $seen = null;

        $result = $writes->run(function () use ($writes, &$seen): string {
            $seen = $writes->isActive();

            return 'done';
        });

        $this->assertSame('done', $result);
        $this->assertTrue($seen);
        $this->assertFalse($writes->isActive());
    }

    public function testNestedRunsStayActiveUntilTheOutermostEnds(): void
    {
        $writes = new SystemContactWrites();
        $afterInner = null;

        $writes->run(function () use ($writes, &$afterInner): void {
            $writes->run(static fn (): null => null);
            $afterInner = $writes->isActive();
        });

        $this->assertTrue($afterInner);
        $this->assertFalse($writes->isActive());
    }

    public function testAThrowingWriteStillEndsTheRun(): void
    {
        $writes = new SystemContactWrites();

        try {
            $writes->run(static function (): void {
                throw new \RuntimeException('write failed');
            });
            $this->fail('The exception should pass through.');
        } catch (\RuntimeException $e) {
            $this->assertSame('write failed', $e->getMessage());
        }

        $this->assertFalse($writes->isActive());
    }
}
