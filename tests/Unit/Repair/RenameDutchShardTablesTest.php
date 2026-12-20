<?php

/**
 * RenameDutchShardTables fails closed when the exempt GEMMA schemas cannot be
 * resolved, and skips quietly when the register cannot be found.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Repair;

use OCA\Stackiq\Repair\RenameDutchShardTables;
use OCP\DB\Exception;
use OCP\DB\IResult;
use OCP\IDBConnection;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The two lookups that guard the shard migration.
 */
#[CoversClass(RenameDutchShardTables::class)]
class RenameDutchShardTablesTest extends TestCase {

	/**
	 * When the register resolves but the exempt schemas cannot be read, the
	 * migration refuses: it logs an error and rethrows instead of migrating
	 * every shard including the GEMMA import contract.
	 *
	 * @return void
	 */
	public function testAnUnreadableExemptSetStopsTheMigration(): void {
		$register = $this->createMock(IResult::class);
		$register->method('fetchOne')->willReturn(5);
		$failure = new Exception('schemas table locked');

		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->exactly(2))->method('executeQuery')->willReturnCallback(
			static function (string $sql) use ($register, $failure) {
				if (str_contains($sql, 'openregister_registers') === true) {
					return $register;
				}

				throw $failure;
			}
		);
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			$this->stringContains('refusing to migrate anything'),
			['exception' => 'schemas table locked']
		);

		$repair = new RenameDutchShardTables(db: $db, logger: $logger, registerSlug: 'voorzieningen', wireSchemaSlugs: ['element', 'relation']);

		$this->expectExceptionObject($failure);
		$repair->inScope();
	}

	/**
	 * When the register itself cannot be resolved, nothing is in scope and the
	 * exempt schemas are not even looked up.
	 *
	 * @return void
	 */
	public function testAnUnresolvableRegisterLeavesNothingInScope(): void {
		$db = $this->createMock(IDBConnection::class);
		$db->expects($this->once())->method('executeQuery')->willThrowException(new Exception('no such table'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains('could not resolve the register'));
		$logger->expects($this->never())->method('error');

		$repair = new RenameDutchShardTables(db: $db, logger: $logger, registerSlug: 'voorzieningen', wireSchemaSlugs: ['element']);

		$this->assertSame([], $repair->inScope());
	}
}
