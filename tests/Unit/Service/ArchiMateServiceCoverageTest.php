<?php

/**
 * Coverage tests for the ArchiMate facade: module merging and the status failure path.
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Stackiq\Service\ArchiMateExportService;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Tests for the ArchiMate facade paths the other suites leave out.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ObjectServiceLookup::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefRegisterId::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\CamelCaseNames::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
class ArchiMateServiceCoverageTest extends TestCase {

	/**
	 * Build the facade around the given app manager and object service.
	 *
	 * @param IAppManager            $appManager    The app manager.
	 * @param ObjectServiceInterface $objectService The object service.
	 * @param ArchiMateExportService $exportService The export service.
	 * @param LoggerInterface        $logger        The logger.
	 *
	 * @return ArchiMateService
	 */
	private function service(
		IAppManager $appManager,
		ObjectServiceInterface $objectService,
		ArchiMateExportService $exportService,
		LoggerInterface $logger
	): ArchiMateService {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectService::class)->willReturn($objectService);

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getAmefConfig')->willReturn(['register_id' => '8']);
		$settings->method('getVoorzieningenConfig')->willReturn(
			['register' => 5, 'organisatie_schema' => 6, 'gebruik_schema' => 7, 'module_schema' => 9]
		);

		return new ArchiMateService(
			$this->createMock(IAppConfig::class),
			$this->createMock(IUserSession::class),
			$appManager,
			$container,
			$logger,
			$settings,
			$this->createMock(ArchiMateImportService::class),
			$exportService,
			$this->createMock(ProgressTracker::class)
		);
	}//end service()

	/**
	 * Modules of the whole register that arrive as entities are read through
	 * jsonSerialize(): a known id is not added twice, a new one is appended.
	 *
	 * @return void
	 */
	public function testRegisterModulesAsEntitiesAreDeduplicatedByTheirSerialisedId(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn(true);

		$organisation = $this->createMock(ObjectEntity::class);
		$organisation->method('jsonSerialize')->willReturn(['name' => 'Gemeente Test']);

		$known = $this->createMock(ObjectEntity::class);
		$known->method('jsonSerialize')->willReturn(['id' => 'mod-known']);
		$fresh = $this->createMock(ObjectEntity::class);
		$fresh->method('jsonSerialize')->willReturn(['@self' => ['id' => 'mod-new']]);

		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('find')->willReturn($organisation);
		$calls = 0;
		$objectService->method('searchObjects')->willReturnCallback(
			function () use (&$calls, $known, $fresh): array {
				$calls++;
				return match ($calls) {
					1 => [['id' => 'gebruik-1']],
					2 => [['id' => 'mod-known']],
					3 => [['id' => 'deelname-1']],
					default => [$known, $fresh],
				};
			}
		);

		$exportService = $this->createMock(ArchiMateExportService::class);
		$exportService->expects($this->once())->method('exportOrganizationArchiMateXml')
			->with(
				$objectService,
				8,
				$this->isType('array'),
				'Gemeente Test',
				'org-uuid',
				[['id' => 'gebruik-1']],
				[['id' => 'mod-known'], $fresh],
				[['id' => 'deelname-1']],
				['deelnames' => true],
				[]
			)
			->willReturn('<org/>');

		$service = $this->service(
			appManager: $appManager,
			objectService: $objectService,
			exportService: $exportService,
			logger: $this->createMock(LoggerInterface::class)
		);

		$result = $service->exportOrgArchiMate('org-uuid', ['deelnames' => true]);

		$this->assertTrue($result['success']);
		$this->assertSame('<org/>', $result['xml']);
		$this->assertSame(4, $calls);
	}//end testRegisterModulesAsEntitiesAreDeduplicatedByTheirSerialisedId()

	/**
	 * An exception while reading the status is logged and answered as a failure.
	 *
	 * @return void
	 */
	public function testStatusFailureIsLoggedAndReported(): void {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willThrowException(new RuntimeException('app manager down'));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')
			->with('Failed to get ArchiMate status', ['error' => 'app manager down']);

		$service = $this->service(
			appManager: $appManager,
			objectService: $this->createMock(ObjectServiceInterface::class),
			exportService: $this->createMock(ArchiMateExportService::class),
			logger: $logger
		);

		$this->assertSame(
			['success' => false, 'error' => 'app manager down'],
			$service->getArchiMateStatus()
		);
	}//end testStatusFailureIsLoggedAndReported()
}//end class
