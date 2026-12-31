<?php

/**
 * Unit tests for ViewOrigin.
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

use OCA\Stackiq\Service\ViewOrigin;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ViewOrigin::class)]
final class ViewOriginTest extends TestCase
{
    public function testMissingEmptyAndImportedOriginsCountAsImported(): void
    {
        $origin = new ViewOrigin();
        $this->assertTrue($origin->isImported(['title' => 'a']));
        $this->assertTrue($origin->isImported(['origin' => '']));
        $this->assertTrue($origin->isImported(['origin' => ViewOrigin::IMPORTED]));
    }

    public function testOtherOriginsAndNonArraysAreNotImported(): void
    {
        $origin = new ViewOrigin();
        $this->assertFalse($origin->isImported(['origin' => 'manual']));
        $this->assertFalse($origin->isImported('text'));
        $this->assertFalse($origin->isImported(null));
        $this->assertFalse($origin->isImported(new \stdClass()));
    }

    public function testJsonSerializableObjectIsReadThroughItsSerialisation(): void
    {
        $imported = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['origin' => ViewOrigin::IMPORTED];
            }
        };
        $manual = new class implements \JsonSerializable {
            public function jsonSerialize(): array
            {
                return ['origin' => 'manual'];
            }
        };
        $this->assertTrue((new ViewOrigin())->isImported($imported));
        $this->assertFalse((new ViewOrigin())->isImported($manual));
    }

    public function testImportedOnlyKeepsImportedObjectsAndReindexes(): void
    {
        $objects = [
            'a' => ['id' => 1, 'origin' => 'manual'],
            'b' => ['id' => 2],
            'c' => ['id' => 3, 'origin' => 'imported'],
        ];
        $this->assertSame([['id' => 2], ['id' => 3, 'origin' => 'imported']], (new ViewOrigin())->importedOnly($objects));
    }
}
