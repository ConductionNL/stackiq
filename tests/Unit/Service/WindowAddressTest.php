<?php

/**
 * Tests for WindowAddress.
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

use OCA\Stackiq\Service\WindowAddress;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A window address starts empty and holds the id, register and schema it is given.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
#[CoversClass(WindowAddress::class)]
class WindowAddressTest extends TestCase {

	/**
	 * A new address names no window, register or schema.
	 *
	 * @return void
	 */
	public function testANewAddressIsEmpty(): void {
		$address = new WindowAddress();

		self::assertSame(expected: '', actual: $address->uuid);
		self::assertNull(actual: $address->register);
		self::assertNull(actual: $address->schema);
	}//end testANewAddressIsEmpty()

	/**
	 * The register and schema keep their type, a string or an id.
	 *
	 * @return void
	 */
	public function testRegisterAndSchemaKeepTheirType(): void {
		$address           = new WindowAddress();
		$address->uuid     = 'window-1';
		$address->register = 7;
		$address->schema   = 'schema-w';

		self::assertSame(expected: 'window-1', actual: $address->uuid);
		self::assertSame(expected: 7, actual: $address->register);
		self::assertSame(expected: 'schema-w', actual: $address->schema);
	}//end testRegisterAndSchemaKeepTheirType()

	/**
	 * The find options address the window's register and schema.
	 *
	 * @return void
	 */
	public function testFindOptionsAddressTheRegisterAndSchema(): void {
		$address           = new WindowAddress();
		$address->uuid     = 'window-1';
		$address->register = 7;
		$address->schema   = 'schema-w';

		$options = $address->findOptions();

		self::assertSame(expected: 7, actual: $options->register);
		self::assertSame(expected: 'schema-w', actual: $options->schema);
	}//end testFindOptionsAddressTheRegisterAndSchema()
}//end class
