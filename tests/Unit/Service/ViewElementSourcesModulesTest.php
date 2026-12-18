<?php

/**
 * Unit tests for the modules enrichment of ViewElementSources
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\ViewElementSources;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * modulesData() never throws: no object service or a failing read gives an empty list.
 *
 * @covers \OCA\Stackiq\Service\ViewElementSources
 */
final class ViewElementSourcesModulesTest extends TestCase {

	/**
	 * Without an object service there is nothing to enrich with.
	 *
	 * @return void
	 */
	public function testNoObjectServiceGivesNoModules(): void {
		$access = $this->createMock(ViewOpenRegisterAccess::class);
		$access->method('objectService')->willReturn(null);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::never())->method('error');

		$sources = new ViewElementSources($logger, $this->createMock(RegisterConfigReaderInterface::class), $access);

		self::assertSame([], $sources->modulesData());
	}//end testNoObjectServiceGivesNoModules()

	/**
	 * A failing read is logged as an error and gives no modules.
	 *
	 * @return void
	 */
	public function testAFailingReadIsLoggedAndGivesNoModules(): void {
		$access = $this->createMock(ViewOpenRegisterAccess::class);
		$access->method('objectService')->willThrowException(new RuntimeException('register gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects(self::once())->method('error')->with('Failed to get modules data', ['error' => 'register gone']);

		$sources = new ViewElementSources($logger, $this->createMock(RegisterConfigReaderInterface::class), $access);

		self::assertSame([], $sources->modulesData());
	}//end testAFailingReadIsLoggedAndGivesNoModules()
}//end class
