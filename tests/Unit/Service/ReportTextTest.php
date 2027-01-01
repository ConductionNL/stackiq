<?php

/**
 * Unit tests for ReportText.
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

use OCA\Stackiq\Service\ReportText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ReportText::class)]
final class ReportTextTest extends TestCase
{

    public function testShortTextIsTrimmedOnly(): void
    {
        $this->assertSame('hello world', (new ReportText())->shorten("  hello world \n"));
    }

    public function testTextAtTheLimitIsKept(): void
    {
        $text = str_repeat('a', ReportText::REASON_LIMIT);
        $this->assertSame($text, (new ReportText())->shorten($text));
    }

    public function testLongTextIsCutAtTheLimitAndEndsWithEllipsis(): void
    {
        $result = (new ReportText())->shorten(str_repeat('b', ReportText::REASON_LIMIT + 50));
        $this->assertSame(str_repeat('b', ReportText::REASON_LIMIT) . '...', $result);
    }

    public function testCutDropsTrailingWhitespaceBeforeTheEllipsis(): void
    {
        $text = str_repeat('c', ReportText::REASON_LIMIT - 1) . ' ' . 'tail';
        $this->assertSame(str_repeat('c', ReportText::REASON_LIMIT - 1) . '...', (new ReportText())->shorten($text));
    }

    public function testMultibyteTextIsCutByCharacters(): void
    {
        $result = (new ReportText())->shorten(str_repeat('é', ReportText::REASON_LIMIT + 1));
        $this->assertSame(str_repeat('é', ReportText::REASON_LIMIT) . '...', $result);
    }

    public function testPeerHostReturnsTheHostOfAUrl(): void
    {
        $this->assertSame('peer.example.org', (new ReportText())->peerHost('https://peer.example.org:8443/api'));
    }

    public function testPeerHostFallsBackWhenThereIsNoHost(): void
    {
        $text = new ReportText();
        $this->assertSame('A peer', $text->peerHost(''));
        $this->assertSame('A peer', $text->peerHost('not a url'));
    }
}
