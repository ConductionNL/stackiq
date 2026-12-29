<?php

/**
 * Unit tests for RelationReference.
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

use OCA\Stackiq\Service\RelationReference;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RelationReference::class)]
final class RelationReferenceTest extends TestCase
{

    public function testPlainStringIsItsOwnId(): void
    {
        $this->assertSame('abc-1', (new RelationReference())->idOf('abc-1'));
    }

    public function testEmptyStringAndNullHaveNoId(): void
    {
        $reference = new RelationReference();
        $this->assertNull($reference->idOf(''));
        $this->assertNull($reference->idOf(null));
        $this->assertNull($reference->idOf(42));
    }

    public function testRelationObjectUsesIdBeforeUuid(): void
    {
        $this->assertSame('the-id', (new RelationReference())->idOf(['id' => 'the-id', 'uuid' => 'the-uuid']));
    }

    public function testRelationObjectFallsBackToUuidWhenIdIsEmptyOrMissing(): void
    {
        $reference = new RelationReference();
        $this->assertSame('the-uuid', $reference->idOf(['id' => '', 'uuid' => 'the-uuid']));
        $this->assertSame('the-uuid', $reference->idOf(['uuid' => 'the-uuid']));
    }

    public function testRelationObjectWithoutUsableKeysHasNoId(): void
    {
        $reference = new RelationReference();
        $this->assertNull($reference->idOf([]));
        $this->assertNull($reference->idOf(['id' => 7, 'uuid' => null]));
    }
}
