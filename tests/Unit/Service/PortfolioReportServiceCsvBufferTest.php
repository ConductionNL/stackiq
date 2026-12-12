<?php

/**
 * Tests for the portfolio report CSV renderer when its buffer cannot be read back.
 *
 * The call that fails here does not fail on a healthy disk, so the test
 * reaches the branch through the namespaced function shadows
 * (tests/Unit/Support/function-shadows.php).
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

use OCA\Stackiq\Service\PortfolioReportDerivation;
use OCA\Stackiq\Service\PortfolioReportService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * @covers \OCA\Stackiq\Service\PortfolioReportService
 * @uses   \OCA\Stackiq\Service\PortfolioReportDerivation
 */
#[CoversClass(PortfolioReportService::class)]
#[UsesClass(PortfolioReportDerivation::class)]
final class PortfolioReportServiceCsvBufferTest extends TestCase {

	/**
	 * Drop the overrides.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		FunctionShadow::reset();
		parent::tearDown();
	}//end tearDown()

	/**
	 * Render CSV lines with the report's private renderer.
	 *
	 * @param array<int, array<int, string>> $lines The lines.
	 *
	 * @return string
	 */
	private function render(array $lines): string {
		$service = new PortfolioReportService(
			catalogue: $this->createMock(CatalogueLocator::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			config: $this->createMock(IAppConfig::class),
			derivation: new PortfolioReportDerivation()
		);

		return (new ReflectionMethod(PortfolioReportService::class, 'renderCsv'))->invoke($service, $lines);
	}//end render()

	/**
	 * A readable buffer gives the CSV document, header first.
	 *
	 * @return void
	 */
	public function testTheLinesBecomeACsvDocument(): void {
		self::assertSame("Naam,Risico\nKlantportaal,3\n", $this->render([['Naam', 'Risico'], ['Klantportaal', '3']]));
	}//end testTheLinesBecomeACsvDocument()

	/**
	 * A buffer that cannot be read back gives an empty document, not a PHP false.
	 *
	 * @return void
	 */
	public function testAnUnreadableBufferGivesAnEmptyDocument(): void {
		FunctionShadow::override('stream_get_contents', static fn (array $args, callable $real): bool => false);

		self::assertSame('', $this->render([['Naam', 'Risico'], ['Klantportaal', '3']]));
	}//end testAnUnreadableBufferGivesAnEmptyDocument()
}//end class
