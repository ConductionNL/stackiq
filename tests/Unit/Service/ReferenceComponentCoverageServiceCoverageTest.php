<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\ReferenceComponentCoverageDerivation;
use OCA\Stackiq\Service\ReferenceComponentCoverageService;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A failing read of the reference components.
 */
#[CoversClass(\OCA\Stackiq\Service\ReferenceComponentCoverageService::class)]
#[UsesClass(\OCA\Stackiq\Service\PortfolioReportDerivation::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchSelection::class)]
#[UsesClass(\OCA\Stackiq\Service\ReferenceComponentCoverageDerivation::class)]
final class ReferenceComponentCoverageServiceCoverageTest extends TestCase {

	/**
	 * A search that throws is logged as a warning and reads as no components.
	 *
	 * @return void
	 */
	public function testAFailingLookupIsLoggedAndReadsAsEmpty(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('searchObjectsPaginated')->willThrowException(new RuntimeException('index down'));
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getAmefConfig')->willReturn(['register' => '2', 'element_schema' => '30']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with(
			'ReferenceComponentCoverageService: lookup failed',
			['error' => 'index down']
		);
		$relations = new PortfolioReportDerivation();

		$service = new ReferenceComponentCoverageService(
			settingsService: $settings,
			appManager: $this->createMock(IAppManager::class),
			container: $container,
			logger: $logger,
			derivation: new ReferenceComponentCoverageDerivation($relations),
			relations: $relations
		);

		self::assertSame([], $service->readReferenceComponents());
	}//end testAFailingLookupIsLoggedAndReadsAsEmpty()
}//end class
