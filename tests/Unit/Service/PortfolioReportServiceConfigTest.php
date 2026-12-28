<?php

/**
 * Tests for the configuration edges of PortfolioReportService: the page-size
 * ceiling, the voorzieningen register and schema ids, OpenRegister being
 * absent or unbuildable, and the contract read that needs a schema, gebruik
 * ids and an owning organisation.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\PortfolioReportRun;
use OCA\Stackiq\Service\PortfolioReportService;
use OCA\Stackiq\Service\PortfolioReportSource;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the configuration edges of the portfolio report.
 */
#[CoversClass(\OCA\Stackiq\Service\PortfolioReportSource::class)]
#[UsesClass(\OCA\Stackiq\Service\PortfolioReportRun::class)]
final class PortfolioReportServiceConfigTest extends TestCase {

	/**
	 * Build the report's data source.
	 *
	 * @param array           $config         The voorzieningen configuration.
	 * @param IAppConfig|null $appConfig      The app configuration.
	 * @param array           $installedApps  The installed apps.
	 * @param \Throwable|null $containerError Thrown by the container.
	 *
	 * @return PortfolioReportSource
	 */
	private function service(
		array $config = ['register' => '5'],
		?IAppConfig $appConfig = null,
		array $installedApps = ['openregister'],
		?\Throwable $containerError = null,
	): PortfolioReportSource {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willReturn($config);
		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn($installedApps);
		$container = $this->createMock(ContainerInterface::class);
		if ($containerError !== null) {
			$container->method('get')->willThrowException($containerError);
		}

		return new PortfolioReportSource(
			catalogue: $catalogue,
			appManager: $apps,
			container: $container,
			logger: $this->createMock(LoggerInterface::class),
			config: $appConfig ?? $this->createMock(IAppConfig::class),
			derivation: new PortfolioReportDerivation()
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param PortfolioReportSource $service The source.
	 * @param string                $method  The method.
	 * @param array                 $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(PortfolioReportSource $service, string $method, array $args = []): mixed {
		$reflection = new \ReflectionMethod(PortfolioReportSource::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * An unreadable or non-positive ceiling falls back to the default; a positive one is used.
	 *
	 * @return void
	 */
	public function testThePageSizeCeilingFallsBackToTheDefault(): void {
		$broken = $this->createMock(IAppConfig::class);
		$broken->method('getValueInt')->willThrowException(new \RuntimeException('config broke'));
		$zero = $this->createMock(IAppConfig::class);
		$zero->method('getValueInt')->willReturn(0);
		$set = $this->createMock(IAppConfig::class);
		$set->method('getValueInt')->willReturn(120);

		$this->assertSame(PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING, $this->call($this->service(appConfig: $broken), 'pageSizeCeiling'));
		$this->assertSame(PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING, $this->call($this->service(appConfig: $zero), 'pageSizeCeiling'));
		$this->assertSame(120, $this->call($this->service(appConfig: $set), 'pageSizeCeiling'));
	}//end testThePageSizeCeilingFallsBackToTheDefault()

	/**
	 * Without a voorzieningen register the report refuses.
	 *
	 * @return void
	 */
	public function testAReportWithoutRegisterRefuses(): void {
		$this->expectException(\Exception::class);
		$this->expectExceptionMessage('Voorzieningen configuration not found');

		$this->call($this->service(config: ['gebruik_schema' => '3']), 'registerConfig');
	}//end testAReportWithoutRegisterRefuses()

	/**
	 * Unset or empty schema ids are null, set ones are integers.
	 *
	 * @return void
	 */
	public function testSchemaIdsAreIntegersOrNull(): void {
		$config = $this->call(
			$this->service(config: ['register' => '5', 'gebruik_schema' => '3', 'contract_schema' => '', 'module_schema' => 0]),
			'registerConfig'
		);

		$this->assertSame(
			['registerId' => 5, 'gebruikSchema' => 3, 'contractSchema' => null, 'moduleSchema' => null, 'moduleVersieSchema' => null],
			$config
		);
	}//end testSchemaIdsAreIntegersOrNull()

	/**
	 * Without OpenRegister installed the report refuses before asking the container.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheReportRefuses(): void {
		$this->expectExceptionMessage('OpenRegister app is not installed');

		$this->call($this->service(installedApps: ['files']), 'objectService');
	}//end testWithoutOpenRegisterTheReportRefuses()

	/**
	 * An object service the container cannot build is reported with the cause.
	 *
	 * @return void
	 */
	public function testAnUnbuildableObjectServiceIsReported(): void {
		$this->expectExceptionMessage('Failed to get OpenRegister service: container broke');

		$this->call($this->service(containerError: new \RuntimeException('container broke')), 'objectService');
	}//end testAnUnbuildableObjectServiceIsReported()

	/**
	 * Without gebruik ids or a contract schema no contracts are read.
	 *
	 * @return void
	 */
	public function testContractsNeedGebruikIdsAndASchema(): void {
		$service = $this->service(installedApps: []);
		$run = new PortfolioReportRun();
		$run->cfg = ['contractSchema' => null];

		$this->assertSame([], $this->call($service, 'contractsFor', ['gebruikIds' => ['g1'], 'run' => $run]));

		$run->cfg = ['contractSchema' => 9];
		$this->assertSame([], $this->call($service, 'contractsFor', ['gebruikIds' => [], 'run' => $run]));
	}//end testContractsNeedGebruikIdsAndASchema()

	/**
	 * Without an organisation no contract is owned; with one only its own contracts are.
	 *
	 * @return void
	 */
	public function testOnlyTheOrganisationsOwnContractsAreKept(): void {
		$service = $this->service();
		$contracts = [
			['id' => 'c1', '@self' => ['organisation' => 'org-1']],
			['id' => 'c2', '_organisation' => 'org-1'],
			['id' => 'c3', '@self' => ['organisation' => 'org-2']],
			['id' => 'c4'],
		];

		$this->assertSame([], $this->call($service, 'ownedContracts', ['contracts' => $contracts, 'organisationUuid' => '']));
		$this->assertSame(
			['c1', 'c2'],
			array_column($this->call($service, 'ownedContracts', ['contracts' => $contracts, 'organisationUuid' => 'org-1']), 'id')
		);
	}//end testOnlyTheOrganisationsOwnContractsAreKept()
}//end class
