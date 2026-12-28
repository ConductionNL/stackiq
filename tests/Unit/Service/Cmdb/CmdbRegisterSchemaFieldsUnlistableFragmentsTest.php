<?php

/**
 * Tests for the CMDB register field list when the register fragments cannot be listed.
 *
 * The call that fails here does not fail on a healthy disk, so the test
 * reaches the branch through the namespaced function shadows
 * (tests/Unit/Support/function-shadows.php).
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbRegisterSchemaFields;
use OCA\Stackiq\Tests\Unit\Support\FunctionShadow;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(\OCA\Stackiq\Service\Cmdb\CmdbRegisterSchemaFields::class)]
#[UsesClass(\OCA\Stackiq\Exception\CmdbImportException::class)]
#[CoversClass(\CmdbRegisterSchemaFields::class)]
#[UsesClass(\CmdbImportException::class)]
final class CmdbRegisterSchemaFieldsUnlistableFragmentsTest extends TestCase {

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
	 * The shipped settings directory.
	 *
	 * @return string
	 */
	private static function settings(): string {
		return dirname(__DIR__, 4) . '/lib/Settings';
	}//end settings()

	/**
	 * The shipped register reads; fragments that cannot be listed fail closed.
	 *
	 * @return void
	 */
	public function testFragmentsThatCannotBeListedFailClosed(): void {
		self::assertNotSame([], (new CmdbRegisterSchemaFields(settingsDirectory: self::settings()))->fields());

		FunctionShadow::override('glob', static fn (array $args, callable $real): bool => false);

		try {
			(new CmdbRegisterSchemaFields(settingsDirectory: self::settings()))->fields();
			self::fail('The fields were answered without the fragments');
		} catch (CmdbImportException $e) {
			self::assertSame(CmdbImportException::MAPPING_UNAVAILABLE, $e->getErrorCode());
			self::assertSame(
				'The stackiq register fragments cannot be listed, so the CMDB import packs cannot be checked',
				$e->getMessage()
			);
		}
	}//end testFragmentsThatCannotBeListedFailClosed()
}//end class
