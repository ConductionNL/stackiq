<?php

/**
 * Unit tests for ModuleLookup.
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

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ModuleLookup;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Psr\Container\ContainerInterface;
use RuntimeException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ModuleLookup::class)]
final class ModuleLookupTest extends TestCase
{
    public function testFindRefusesWhenTheObjectServiceIsNotAvailable(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(ObjectServiceInterface::class)->willReturn(new \stdClass());
        $lookup = new ModuleLookup($container, $this->createMock(ObjectTypeLocatorInterface::class));

        $this->expectException(RuntimeException::class);
        $lookup->find('module-1');
    }

    public function testFindAsksTheObjectServiceForTheModuleByUuidWithoutRbac(): void
    {
        $entity = $this->createMock(ObjectEntityInterface::class);
        $service = $this->createMock(ObjectServiceInterface::class);
        $service->expects($this->once())->method('find')
            ->with(
                $this->identicalTo('module-1'),
                $this->callback(static fn ($options): bool => $options->register === 3 && $options->schema === 8),
                $this->identicalTo(false),
                $this->identicalTo(false),
            )
            ->willReturn($entity);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with(ObjectServiceInterface::class)->willReturn($service);
        $locator = $this->createMock(ObjectTypeLocatorInterface::class);
        $locator->method('getRegisterIdForObjectType')->with('module')->willReturn(3);
        $locator->method('getSchemaIdForObjectType')->with('module')->willReturn(8);

        $this->assertSame($entity, (new ModuleLookup($container, $locator))->find('module-1'));
    }
}
