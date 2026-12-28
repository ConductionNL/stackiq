<?php

/**
 * Unit tests for the ArchiMateContext value object.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\ArchiMate
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\ArchiMate;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ArchiMate\ArchiMateContext;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The context carries exactly the dependencies it was given.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\ArchiMate
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMate\ArchiMateContext::class)]
class ArchiMateContextTest extends TestCase {

	/**
	 * Each dependency is exposed as the same instance.
	 *
	 * @return void
	 */
	public function testCarriesItsDependencies(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$settings = $this->createMock(RegisterConfigReaderInterface::class);
		$logger = $this->createMock(LoggerInterface::class);

		$context = new ArchiMateContext(objectService: $objects, settingsService: $settings, logger: $logger);

		$this->assertSame($objects, $context->objectService);
		$this->assertSame($settings, $context->settingsService);
		$this->assertSame($logger, $context->logger);
	}//end testCarriesItsDependencies()
}//end class
