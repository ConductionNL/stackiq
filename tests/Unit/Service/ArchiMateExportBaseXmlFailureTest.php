<?php

/**
 * Tests for the ArchiMate export when its base model XML does not parse.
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

use OCA\Stackiq\Service\ArchiMateExportService;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use RuntimeException;

#[CoversClass(\OCA\Stackiq\Service\ArchiMateExportService::class)]
#[CoversClass(\ArchiMateExportService::class)]
final class ArchiMateExportBaseXmlFailureTest extends TestCase {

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
	 * The base model parses into a model element; when it does not parse, the export stops.
	 *
	 * @return void
	 */
	public function testABaseModelThatDoesNotParseStopsTheExport(): void {
		$service = new ArchiMateExportService(logger: new NullLogger());
		self::assertSame('model', $service->createCleanArchiMateXml(modelMetadata: ['name' => 'Landschap'])->getName());

		FunctionShadow::override('simplexml_load_string', static fn (array $args, callable $real): bool => false);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('Failed to create base ArchiMate XML structure');
		$service->createCleanArchiMateXml(modelMetadata: ['name' => 'Landschap']);
	}//end testABaseModelThatDoesNotParseStopsTheExport()
}//end class
