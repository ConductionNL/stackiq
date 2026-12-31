<?php

/**
 * Tests for a failure path of ArchiMateService the other suites leave
 * open: a round-trip check against the imported model without OpenRegister.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/archimate-import/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ObjectService;
use OCA\Stackiq\Service\ArchiMateExportService;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ArchiMateRoundTripService;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins how ArchiMateService answers when OpenRegister is missing.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ObjectServiceLookup::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefRegisterId::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\CamelCaseNames::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMateRoundTripService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMateModelComparator::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class ArchiMateServiceFailurePathsTest extends TestCase {

	/**
	 * Build the service.
	 *
	 * @param boolean                     $installed     Whether OpenRegister is installed.
	 * @param ObjectServiceInterface|null $objectService The object service the container answers.
	 *
	 * @return ArchiMateService
	 */
	private function service(bool $installed, ?ObjectServiceInterface $objectService = null): ArchiMateService {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($installed);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectService::class)->willReturn($objectService ?? $this->createMock(ObjectServiceInterface::class));

		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$settings->method('getAmefConfig')->willReturn(['register_id' => '7', 'register' => '7']);
		$settings->method('getSchemaIdForObjectType')->willReturn(11);

		return new ArchiMateService(
			$this->createMock(IAppConfig::class),
			$appManager,
			$container,
			$this->createMock(LoggerInterface::class),
			$settings,
			$this->createMock(ArchiMateImportService::class),
			$this->createMock(ArchiMateExportService::class),
			$this->createMock(ProgressTracker::class)
		);
	}//end service()

	/**
	 * A round-trip check against the imported model needs OpenRegister.
	 *
	 * @return void
	 */
	public function testARoundTripCheckAgainstTheImportedModelNeedsOpenRegister(): void {
		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('ObjectService not available');

		$this->service(installed: false)->checkRoundTrip('/tmp/model.xml', ArchiMateRoundTripService::MODE_AGAINST_IMPORTED);
	}//end testARoundTripCheckAgainstTheImportedModelNeedsOpenRegister()

	/**
	 * Without OpenRegister a typed object read answers an empty list.
	 *
	 * @return void
	 */
	public function testAnObjectReadWithoutOpenRegisterAnswersAnEmptyList(): void {
		$this->assertSame([], $this->service(installed: false)->getElementObjects());
	}//end testAnObjectReadWithoutOpenRegisterAnswersAnEmptyList()

	/**
	 * The pagination label is enabled only when the query asks for pagination.
	 *
	 * @return void
	 */
	public function testThePaginationLabelFollowsTheQuery(): void {
		$method = new \ReflectionMethod(ArchiMateService::class, 'paginationLabel');
		$service = $this->service(installed: false);

		$this->assertSame('enabled', $method->invoke($service, ['use_pagination' => true]));
		$this->assertSame('disabled', $method->invoke($service, ['use_pagination' => false]));
		$this->assertSame('disabled', $method->invoke($service, []));
	}//end testThePaginationLabelFollowsTheQuery()
}//end class
