<?php

/**
 * Tests for edges of LandscapeComparisonService: OpenRegister not installed,
 * a change search that answers a count, no reference components to compare,
 * an overlap that appears, and a usage id that is not in the list.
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
use OCA\Stackiq\Service\LandscapeAtDateDerivation;
use OCA\Stackiq\Service\LandscapeComparisonService;
use OCA\Stackiq\Service\LandscapeScenarioReader;
use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\ReferenceComponentCoverageDerivation;
use OCA\Stackiq\Service\ReferenceComponentCoverageService;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins the edges of the landscape comparison.
 */
#[CoversClass(\OCA\Stackiq\Service\LandscapeComparisonService::class)]
#[UsesClass(\OCA\Stackiq\Service\PortfolioReportDerivation::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchSelection::class)]
#[CoversClass(\OCA\Stackiq\Service\LandscapeScenarioReader::class)]
final class LandscapeComparisonServiceEdgesTest extends TestCase {

	/**
	 * Build the service.
	 *
	 * @param ObjectServiceInterface|null           $objectService The object service, or null without OpenRegister.
	 * @param ReferenceComponentCoverageService|null $reads        The coverage reads.
	 *
	 * @return LandscapeComparisonService
	 */
	private function service(?ObjectServiceInterface $objectService = null, ?ReferenceComponentCoverageService $reads = null): LandscapeComparisonService {
		$registers = $this->createMock(RegisterConfigReaderInterface::class);
		$registers->method('getObjectService')->willReturn($objectService);

		return new LandscapeComparisonService(
			reads: $reads ?? $this->createMock(ReferenceComponentCoverageService::class),
			landscapes: $this->createMock(LandscapeAtDateDerivation::class),
			coverage: $this->createMock(ReferenceComponentCoverageDerivation::class),
			relations: new PortfolioReportDerivation(),
			registers: $registers,
			time: $this->createMock(ITimeFactory::class)
		);
	}//end service()

	/**
	 * Build the scenario reader the service reads scenarios with.
	 *
	 * @param ObjectServiceInterface|null $objectService The object service, or null without OpenRegister.
	 *
	 * @return LandscapeScenarioReader
	 */
	private function scenarioReader(?ObjectServiceInterface $objectService = null): LandscapeScenarioReader {
		$registers = $this->createMock(RegisterConfigReaderInterface::class);
		$registers->method('getObjectService')->willReturn($objectService);

		return new LandscapeScenarioReader(registers: $registers, relations: new PortfolioReportDerivation());
	}//end scenarioReader()

	/**
	 * Call a private method.
	 *
	 * @param LandscapeComparisonService $service The service.
	 * @param string                     $method  The method.
	 * @param array                      $args    Named arguments.
	 *
	 * @return mixed
	 */
	private static function call(LandscapeComparisonService $service, string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(LandscapeComparisonService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($reflection->isStatic() === true ? null : $service, $args);
	}//end call()

	/**
	 * Without OpenRegister the comparison refuses.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterTheComparisonRefuses(): void {
		$this->expectExceptionMessage('OpenRegister app is not installed');

		$reflection = new \ReflectionMethod(LandscapeScenarioReader::class, 'objectService');
		$reflection->setAccessible(true);
		$reflection->invoke($this->scenarioReader());
	}//end testWithoutOpenRegisterTheComparisonRefuses()

	/**
	 * A change search that answers a count has no open changes.
	 *
	 * @return void
	 */
	public function testACountShapedChangeSearchHasNoChanges(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjectsBySlug')->willReturn(3);

		$this->assertSame([], $this->scenarioReader(objectService: $objects)->openChanges(scenarioId: 's-1'));
	}//end testACountShapedChangeSearchHasNoChanges()

	/**
	 * Without reference components there are no coverage differences.
	 *
	 * @return void
	 */
	public function testWithoutReferenceComponentsThereAreNoCoverageDifferences(): void {
		$reads = $this->createMock(ReferenceComponentCoverageService::class);
		$reads->method('readReferenceComponents')->willReturn([]);

		$this->assertSame([], self::call($this->service(reads: $reads), 'coverageDifferences', ['now' => [['id' => 'u-1']], 'future' => []]));
	}//end testWithoutReferenceComponentsThereAreNoCoverageDifferences()

	/**
	 * Every change of coverage state has its meaning, an overlap appearing included.
	 *
	 * @return void
	 */
	public function testEveryCoverageChangeHasItsMeaning(): void {
		$service = $this->service();

		$this->assertSame('gap closed', self::call($service, 'coverageChange', ['today' => 'gap', 'future' => 'covered']));
		$this->assertSame('gap opened', self::call($service, 'coverageChange', ['today' => 'covered', 'future' => 'gap']));
		$this->assertSame('overlap resolved', self::call($service, 'coverageChange', ['today' => 'overlap', 'future' => 'covered']));
		$this->assertSame('overlap created', self::call($service, 'coverageChange', ['today' => 'covered', 'future' => 'overlap']));
	}//end testEveryCoverageChangeHasItsMeaning()

	/**
	 * A usage is found by its relation id; an unknown id finds nothing.
	 *
	 * @return void
	 */
	public function testAUsageIsFoundByItsId(): void {
		$service = $this->service();
		$usages = [['id' => ['uuid' => 'u-1'], 'module' => 'm-1'], ['id' => 'u-2', 'module' => 'm-2']];

		$this->assertSame('m-2', self::call($service, 'usageById', ['usages' => $usages, 'usageId' => 'u-2'])['module']);
		$this->assertSame([], self::call($service, 'usageById', ['usages' => $usages, 'usageId' => 'u-9']));
	}//end testAUsageIsFoundByItsId()
}//end class
