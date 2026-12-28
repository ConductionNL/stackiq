<?php

/**
 * GebruikService reads the voorzieningen configuration before it searches, and refuses without it.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/gebruik-services/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\GebruikService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The configuration getApplicationIds searches with, and the refusal when it is missing.
 */
class GebruikServiceConfigurationTest extends TestCase {

	/**
	 * A service over the given catalogue and logger, with OpenRegister installed.
	 *
	 * @param CatalogueLocator       $catalogue     The catalogue double.
	 * @param LoggerInterface        $logger        The logger double.
	 * @param ObjectServiceInterface $objectService The object service double.
	 *
	 * @return GebruikService
	 */
	private function service(CatalogueLocator $catalogue, LoggerInterface $logger, ObjectServiceInterface $objectService): GebruikService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn(['openregister']);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objectService);

		return new GebruikService($catalogue, $appManager, $container, $logger);
	}//end service()

	/**
	 * A complete configuration searches the module schema of the configured register.
	 *
	 * @return void
	 */
	public function testACompleteConfigurationSearchesTheModuleSchema(): void {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willReturn(['register' => 'reg-1', 'gebruik_schema' => 'gebruik', 'module_schema' => 'module']);
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->once())->method('searchObjectsPaginated')
			->with($this->callback(static fn (array $query): bool => $query['@self'] === ['register' => 'reg-1', 'schema' => 'module']))
			->willReturn(['results' => [['id' => 'app-1']]]);

		$ids = $this->service($catalogue, $this->createMock(LoggerInterface::class), $objectService)->getApplicationIds([]);

		$this->assertSame(['app-1'], $ids);
	}//end testACompleteConfigurationSearchesTheModuleSchema()

	/**
	 * Without a gebruik schema nothing is searched; the gap is logged and refused.
	 *
	 * @return void
	 */
	public function testAMissingGebruikSchemaIsLoggedAndRefused(): void {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willReturn(['register' => 'reg-1', 'module_schema' => 'module']);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Failed to get voorzieningen configuration - no fallback provided',
			[
				'registerId' => 'reg-1',
				'gebruikSchema' => null,
				'voorzieningenConfig' => ['register' => 'reg-1', 'module_schema' => 'module'],
				'applicatieSchema' => 'module',
			]
		);
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('searchObjectsPaginated');

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Voorzieningen configuration not found. Please configure the schemas in the admin panel.');

		$this->service($catalogue, $logger, $objectService)->getApplicationIds([]);
	}//end testAMissingGebruikSchemaIsLoggedAndRefused()

	/**
	 * A lookup that throws is warned about, then refused like a missing configuration.
	 *
	 * @return void
	 */
	public function testALookupThatThrowsIsWarnedAboutAndRefused(): void {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willThrowException(new Exception('no settings'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('Failed to get voorzieningen configuration from SettingsService', ['error' => 'no settings']);
		$logger->expects($this->once())->method('error')->with(
			'Failed to get voorzieningen configuration - no fallback provided',
			['registerId' => null, 'gebruikSchema' => null, 'voorzieningenConfig' => 'null', 'applicatieSchema' => 'null']
		);

		$this->expectException(Exception::class);
		$this->expectExceptionMessage('Voorzieningen configuration not found. Please configure the schemas in the admin panel.');

		$this->service($catalogue, $logger, $this->createMock(ObjectServiceInterface::class))->getApplicationIds([]);
	}//end testALookupThatThrowsIsWarnedAboutAndRefused()
}//end class
