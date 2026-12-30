<?php

/**
 * Save Target Test.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SaveTarget;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The place an object is saved keeps what it was given.
 *
 * @spec openspec/specs/catalog-ratings/spec.md
 */
#[CoversClass(SaveTarget::class)]
final class SaveTargetTest extends TestCase {
	/**
	 * A target without a uuid creates; one with a uuid updates that object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/catalog-ratings/spec.md
	 */
	public function testKeepsRegisterSchemaAndUuid(): void {
		$create = new SaveTarget(register: 3, schema: '4');
		$this->assertSame(3, $create->register);
		$this->assertSame('4', $create->schema);
		$this->assertNull($create->uuid);

		$update = new SaveTarget(register: 'r', schema: null, uuid: 'u-1');
		$this->assertSame('r', $update->register);
		$this->assertNull($update->schema);
		$this->assertSame('u-1', $update->uuid);
	}//end testKeepsRegisterSchemaAndUuid()
}//end class
