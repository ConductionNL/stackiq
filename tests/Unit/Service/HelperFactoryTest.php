<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMate\GemmaStandardLinker;
use OCA\Stackiq\Service\HelperFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The helper factory builds a fresh helper per call.
 */
#[CoversClass(\OCA\Stackiq\Service\HelperFactory::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\GemmaStandardLinker::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\GemmaObjectReader::class)]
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
