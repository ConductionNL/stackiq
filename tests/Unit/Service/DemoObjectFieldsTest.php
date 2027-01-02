<?php

/**
 * Unit tests for DemoObjectFields.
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

use OCA\Stackiq\Service\DemoObjectFields;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DemoObjectFields::class)]
final class DemoObjectFieldsTest extends TestCase
{
    public function testDataWithoutAnObjectsListIsReturnedUnchanged(): void
    {
        $data = ['components' => ['schemas' => []]];
        $this->assertSame($data, DemoObjectFields::map($data, fn (string $key, mixed $value): mixed => 'x'));
    }

    public function testEveryFieldOfEveryObjectIsRewritten(): void
    {
        $data = ['components' => ['objects' => [['name' => 'a', 'city' => 'b'], ['name' => 'c']]]];
        $result = DemoObjectFields::map($data, fn (string $key, mixed $value): string => $key . ':' . $value);
        $this->assertSame([['name' => 'name:a', 'city' => 'city:b'], ['name' => 'name:c']], $result['components']['objects']);
    }

    public function testNonArrayEntriesAndOtherKeysArePreserved(): void
    {
        $data = ['info' => 'keep', 'components' => ['objects' => ['scalar', ['k' => 'v']]]];
        $result = DemoObjectFields::map($data, fn (string $key, mixed $value): string => strtoupper((string) $value));
        $this->assertSame('keep', $result['info']);
        $this->assertSame(['scalar', ['k' => 'V']], $result['components']['objects']);
    }

    public function testNonArrayObjectsValueIsLeftAlone(): void
    {
        $data = ['components' => ['objects' => 'oops']];
        $this->assertSame($data, DemoObjectFields::map($data, fn (string $key, mixed $value): mixed => 'x'));
    }
}
