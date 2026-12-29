<?php

/**
 * Unit tests for OpenRegisterLookup.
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

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\OpenRegisterLookup;
use OCP\App\IAppManager;
use OCP\IUser;
use OCP\IUserSession;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(OpenRegisterLookup::class)]
final class OpenRegisterLookupTest extends TestCase
{
    private function lookup(array $apps, ContainerInterface $container, ?IUser $user, ?LoggerInterface $logger = null): OpenRegisterLookup
    {
        $appManager = $this->createMock(IAppManager::class);
        $appManager->method('getInstalledApps')->willReturn($apps);
        $session = $this->createMock(IUserSession::class);
        $session->method('getUser')->willReturn($user);

        return new OpenRegisterLookup($appManager, $container, $session, $logger ?? $this->createMock(LoggerInterface::class));
    }

    public function testObjectServiceRefusesWhenOpenRegisterIsNotInstalled(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->never())->method('get');

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('OpenRegister app is not installed');
        $this->lookup(['files'], $container, null)->objectService();
    }

    public function testObjectServiceReturnsTheServiceFromTheContainer(): void
    {
        $service = $this->createMock(ObjectServiceInterface::class);
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with('OCA\\OpenRegister\\Service\\ObjectService')->willReturn($service);

        $this->assertSame($service, $this->lookup(['files', 'openregister'], $container, null)->objectService());
    }

    public function testObjectServiceWrapsAContainerFailure(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willThrowException(new Exception('boom'));

        $this->expectException(Exception::class);
        $this->expectExceptionMessage('Failed to get OpenRegister service: boom');
        $this->lookup(['openregister'], $container, null)->objectService();
    }

    public function testActiveOrganisationIsNullWithoutASignedInUser(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->expects($this->never())->method('get');

        $this->assertNull($this->lookup(['openregister'], $container, null)->activeOrganisationUuid());
    }

    public function testActiveOrganisationUuidComesFromTheOrganisationService(): void
    {
        $service = new class {
            public function getActiveOrganisation(): object
            {
                return new class {
                    public function getUuid(): string
                    {
                        return 'org-42';
                    }
                };
            }
        };
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->with('OCA\\OpenRegister\\Service\\OrganisationService')->willReturn($service);

        $lookup = $this->lookup(['openregister'], $container, $this->createMock(IUser::class));
        $this->assertSame('org-42', $lookup->activeOrganisationUuid());
    }

    public function testActiveOrganisationIsNullAndLoggedWhenTheServiceFails(): void
    {
        $container = $this->createMock(ContainerInterface::class);
        $container->method('get')->willThrowException(new Exception('down'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $lookup = $this->lookup(['openregister'], $container, $this->createMock(IUser::class), $logger);
        $this->assertNull($lookup->activeOrganisationUuid());
    }
}
