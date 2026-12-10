<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMate\GemmaStandardLinker;
use OCA\Stackiq\Service\HelperFactory;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The helper factory builds a fresh helper per call.
 *
 * @covers \OCA\Stackiq\Service\HelperFactory
 * @uses   \OCA\Stackiq\Service\ArchiMate\GemmaStandardLinker
 * @uses   \OCA\Stackiq\Service\ArchiMate\GemmaObjectReader
 */
final class HelperFactoryTest extends TestCase {

	/**
	 * Each call gives a new GEMMA standard linker.
	 *
	 * @return void
	 */
	public function testGemmaStandardLinkerIsFreshPerCall(): void {
		$factory = new HelperFactory();
		$logger  = $this->createMock(LoggerInterface::class);

		$first = $factory->gemmaStandardLinker(logger: $logger);

		self::assertInstanceOf(GemmaStandardLinker::class, $first);
		self::assertNotSame($first, $factory->gemmaStandardLinker(logger: $logger));
	}//end testGemmaStandardLinkerIsFreshPerCall()
}//end class
