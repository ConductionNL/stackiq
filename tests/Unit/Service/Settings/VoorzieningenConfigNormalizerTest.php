<?php

/**
 * Unit tests for VoorzieningenConfigNormalizer.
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

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\Stackiq\Service\Settings\VoorzieningenConfigNormalizer;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(VoorzieningenConfigNormalizer::class)]
final class VoorzieningenConfigNormalizerTest extends TestCase
{
    public function testEmptyInputGivesAnEmptyRegisterAndEmptySchemaKeys(): void
    {
        $result = (new VoorzieningenConfigNormalizer())->normalize([]);

        $this->assertSame('', $result['register']);
        $this->assertCount(18, $result);
        foreach ($result as $key => $value) {
            $this->assertSame('', $value, $key);
        }
    }

    public function testRegisterAndSchemaValuesAreCastToStrings(): void
    {
        $result = (new VoorzieningenConfigNormalizer())->normalize(['register' => 4, 'module_schema' => 12, 'sector_schema' => '7']);

        $this->assertSame('4', $result['register']);
        $this->assertSame('12', $result['module_schema']);
        $this->assertSame('7', $result['sector_schema']);
    }

    public function testNullSchemaValueBecomesEmptyAndUnknownKeysAreDropped(): void
    {
        $result = (new VoorzieningenConfigNormalizer())->normalize(['dienst_schema' => null, 'source' => 'x', 'registers' => ['a']]);

        $this->assertSame('', $result['dienst_schema']);
        $this->assertArrayNotHasKey('source', $result);
        $this->assertArrayNotHasKey('registers', $result);
    }
}
