<?php

/**
 * The usage schema's four last Dutch property names move to their English columns, on usage only.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Repair
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <dev@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Repair;

use OCA\Stackiq\Repair\RenameDutchCatalogColumns;
use OCP\DB\IPreparedStatement;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use ReflectionMethod;

/**
 * Stored usage values follow the renamed properties; tables whose schema still says Dutch keep their columns.
 */
class RenameDutchCatalogColumnsUsageNamesTest extends TestCase {
	/**
	 * @var IDBConnection|MockObject
	 */
	private IDBConnection|MockObject $db;

	/**
	 * The statements executeStatement() received.
	 *
	 * @var array<int, string>
	 */
	private array $statements = [];

	/**
	 * Set up a connection that quotes identifiers and records the statements it runs.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->db = $this->createMock(IDBConnection::class);
		$this->db->method('getDatabasePlatform')->willReturn(
			new class {
				/**
				 * @param string $identifier The identifier.
				 *
				 * @return string
				 */
				public function quoteSingleIdentifier(string $identifier): string {
					return '"' . $identifier . '"';
				}
			}
		);
		$this->db->method('executeStatement')->willReturnCallback(
			function (string $sql): int {
				$this->statements[] = $sql;
				return 1;
			}
		);
	}//end setUp()

	/**
	 * Migrate one table whose columns and declared properties are given.
	 *
	 * @param array<int, string> $columns  The table's columns.
	 * @param array<int, string> $declared The snake_cased properties its schema declares.
	 *
	 * @return array<string, int> The counts of the step.
	 */
	private function migrate(array $columns, array $declared): array {
		$statement = $this->createMock(IPreparedStatement::class);
		$statement->method('fetch')->willReturnOnConsecutiveCalls(
			...array_merge(array_map(static fn (string $name): array => ['column_name' => $name], $columns), [false])
		);
		$this->db->method('prepare')->willReturn($statement);

		$method = new ReflectionMethod(RenameDutchCatalogColumns::class, 'migrateTable');
		$method->setAccessible(true);
		return $method->invoke(new RenameDutchCatalogColumns($this->db, new NullLogger()), 't', $declared);
	}//end migrate()

	/**
	 * A usage table, whose schema declares the English names, moves every value to its new column.
	 *
	 * @return void
	 */
	public function testUsageValuesMoveToTheEnglishColumns(): void {
		$counts = $this->migrate(
			columns: ['id', 'cloud_dienstverleningsmodel', 'koppelingen', 'diensten', 'interne_annotation'],
			declared: ['cloud_service_model', 'connections', 'services', 'internal_annotation']
		);

		$this->assertSame(['renamed' => 4, 'copied' => 0, 'refused' => 0, 'deferred' => 0], $counts);
		$this->assertEqualsCanonicalizing(
			[
				'ALTER TABLE "t" RENAME COLUMN "cloud_dienstverleningsmodel" TO "cloud_service_model"',
				'ALTER TABLE "t" RENAME COLUMN "koppelingen" TO "connections"',
				'ALTER TABLE "t" RENAME COLUMN "diensten" TO "services"',
				'ALTER TABLE "t" RENAME COLUMN "interne_annotation" TO "internal_annotation"',
			],
			$this->statements
		);
	}//end testUsageValuesMoveToTheEnglishColumns()

	/**
	 * A usage table that never ran the earlier note rename goes straight to the English column.
	 *
	 * @return void
	 */
	public function testTheOlderNoteColumnSkipsTheIntermediateName(): void {
		$counts = $this->migrate(columns: ['id', 'interne_aantekening'], declared: ['internal_annotation']);

		$this->assertSame(1, $counts['renamed']);
		$this->assertSame(['ALTER TABLE "t" RENAME COLUMN "interne_aantekening" TO "internal_annotation"'], $this->statements);
	}//end testTheOlderNoteColumnSkipsTheIntermediateName()

	/**
	 * A table whose schema still declares the Dutch names (module, catalogService) keeps its columns.
	 *
	 * @return void
	 */
	public function testTablesThatStillDeclareTheDutchNamesAreLeftAlone(): void {
		$counts = $this->migrate(
			columns: ['id', 'cloud_dienstverleningsmodel', 'koppelingen', 'diensten'],
			declared: ['cloud_dienstverleningsmodel', 'koppelingen', 'diensten']
		);

		$this->assertSame(['renamed' => 0, 'copied' => 0, 'refused' => 0, 'deferred' => 3], $counts);
		$this->assertSame([], $this->statements);
	}//end testTablesThatStillDeclareTheDutchNamesAreLeftAlone()
}//end class
