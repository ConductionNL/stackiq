<?php

/**
 * Unit tests for EmailTemplateDefaults.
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

use OCA\Stackiq\Service\Settings\EmailTemplateDefaults;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EmailTemplateDefaults::class)]
final class EmailTemplateDefaultsTest extends TestCase
{
    private const NAMES = ['organization_registration', 'organization_activation', 'user_creation'];

    public function testEveryKnownTemplateHasNonEmptyHtml(): void
    {
        $defaults = new EmailTemplateDefaults();
        foreach (self::NAMES as $name) {
            $this->assertNotSame('', trim($defaults->template($name)), $name);
            $this->assertStringContainsString('<h1>', $defaults->template($name), $name);
        }
    }

    public function testUnknownTemplateHasNoBodyAndNoVariables(): void
    {
        $defaults = new EmailTemplateDefaults();
        $this->assertSame('', $defaults->template('nope'));
        $this->assertSame([], $defaults->variables('nope'));
    }

    public function testEveryPlaceholderUsedInATemplateIsDocumentedAsAVariable(): void
    {
        $defaults = new EmailTemplateDefaults();
        foreach (self::NAMES as $name) {
            preg_match_all('/\{\{\s*([a-z.]+)/', $defaults->template($name), $matches);
            $this->assertNotEmpty($matches[1], $name);
            foreach (array_unique($matches[1]) as $placeholder) {
                $this->assertArrayHasKey($placeholder, $defaults->variables($name), $name . ': ' . $placeholder);
            }
        }
    }

    public function testVariableDescriptionsAreNonEmptyStrings(): void
    {
        $defaults = new EmailTemplateDefaults();
        foreach (self::NAMES as $name) {
            foreach ($defaults->variables($name) as $description) {
                $this->assertNotSame('', $description);
            }
        }
    }
}
