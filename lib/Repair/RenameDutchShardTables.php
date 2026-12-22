<?php

/**
 * The shard tables RenameDutchCatalogColumns may migrate.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every OpenRegister shard table of the stackiq register, by name with its
 * schema id, minus the tables of the GEMMA/ArchiMate wire schemas. Ids are
 * looked up at runtime, since they differ per install. Read failures are
 * logged and give no tables; a failure to resolve the exempt schemas is
 * rethrown, so nothing is migrated.
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/english-vocabulary-migration/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use OCP\DB\Exception;
use OCP\DB\IPreparedStatement;
use OCP\IDBConnection;
use Psr\Log\LoggerInterface;

/**
 * Lists the migratable shard tables of one register.
 *
 * @spec openspec/specs/english-vocabulary-migration/spec.md
 */
final class RenameDutchShardTables {

	/**
	 * Constructor.
	 *
	 * @param IDBConnection      $db              Database connection.
	 * @param LoggerInterface    $logger          Logger.
	 * @param string             $registerSlug    The register whose shards are listed.
	 * @param array<int, string> $wireSchemaSlugs The schemas exempt as external wire formats.
	 */
	public function __construct(
		private readonly IDBConnection $db,
		private readonly LoggerInterface $logger,
		private readonly string $registerSlug,
		private readonly array $wireSchemaSlugs,
	) {
	}//end __construct()

	/**
	 * Resolve the shard tables in scope: this register, minus the wire schemas.
	 *
	 * Ids are looked up at runtime — both the register id and the schema ids
	 * differ per install.
	 *
	 * Returns table name => schema id. The schema id is carried through rather
	 * than re-parsed in `run()` because the ordering guard needs it to read that
	 * schema's declared properties, and re-deriving it from the table name in a
	 * second place is one more thing that can drift.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/english-vocabulary-migration/spec.md
	 */
	public function inScope(): array {
		$registerId = $this->registerId();
		if ($registerId === false || $registerId === null) {
			return [];
		}

		$excluded = $this->wireSchemaIds();

		// Table discovery goes through information_schema, NOT IDBConnection.
		// OCP\IDBConnection exposes neither getSchema() nor getPrefix(); both
		// exist only on the concrete OC\DB\Connection. Calling them is a runtime
		// fatal that `php -l` and phpcs both report as clean — only phpstan
		// catches it. Pattern follows openregister's own RegisterService: anchor
		// on the `openregister_table_` MARKER, never on a computed prefix.
		$stmt = $this->shardTableStatement();
		if ($stmt === null) {
			return [];
		}

		$marker = 'openregister_table_' . ((int)$registerId) . '_';
		return $this->migratableShards(stmt: $stmt, scope: ['marker' => $marker, 'excluded' => $excluded]);
	}//end inScope()

	/**
	 * The id of this register, or null after a warning when it cannot be read.
	 *
	 * @return mixed The id, false when there is no such register, or null on a failed read.
	 */
	private function registerId(): mixed {
		try {
			return $this->db->executeQuery(
				'SELECT id FROM `*PREFIX*openregister_registers` WHERE slug = ?',
				[$this->registerSlug]
			)->fetchOne();
		} catch (Exception $e) {
			$this->logger->warning(
				'RenameDutchCatalogColumns: could not resolve the register; skipping.',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end registerId()

	/**
	 * The executed listing of every OpenRegister shard table, or null after a warning when it cannot run.
	 *
	 * @return IPreparedStatement|null
	 */
	private function shardTableStatement(): ?IPreparedStatement {
		try {
			return $this->listShardTables();
		} catch (\Throwable $e) {
			$this->logger->warning(
				'RenameDutchCatalogColumns: could not list tables; skipping.',
				['exception' => $e->getMessage()]
			);
			return null;
		}
	}//end shardTableStatement()

	/**
	 * List every OpenRegister shard table from information_schema.
	 *
	 * @return IPreparedStatement The executed listing.
	 */
	private function listShardTables(): IPreparedStatement {
		$stmt = $this->db->prepare(
			'SELECT table_name FROM information_schema.tables WHERE table_name LIKE :pattern'
		);
		$stmt->bindValue('pattern', '%openregister\_table\_%');
		$stmt->execute();

		return $stmt;
	}//end listShardTables()

	/**
	 * The listed tables that are migratable shards of this register, by name, with their schema id.
	 *
	 * @param IPreparedStatement $stmt The executed table listing.
	 * @param array{marker: string, excluded: array<int, int>} $scope `openregister_table_<registerId>_` and the
	 *                                                                exempt schema ids.
	 *
	 * @return array<string, int>
	 */
	private function migratableShards(IPreparedStatement $stmt, array $scope): array {
		$tables = [];
		while (($row = $stmt->fetch(\PDO::FETCH_ASSOC)) !== false) {
			$name = (string)($row['table_name'] ?? '');
			if ($this->isMigratableShard(table: $name, marker: $scope['marker'], excluded: $scope['excluded']) === true) {
				$tables[$name] = (int)substr($name, (strpos($name, $scope['marker']) + strlen($scope['marker'])));
			}
		}

		return $tables;
	}//end migratableShards()

	/**
	 * Whether a table is a shard of this register that is NOT wire-exempt.
	 *
	 * @param string $table Table name from information_schema.
	 * @param string $marker `openregister_table_<registerId>_`.
	 * @param array<int, int> $excluded Schema ids exempt as external wire formats.
	 *
	 * @return bool
	 */
	private function isMigratableShard(string $table, string $marker, array $excluded): bool {
		$offset = strpos($table, $marker);
		if ($offset === false) {
			return false;
		}

		// Everything after the marker must be the numeric schema id, so a
		// derived table (…_13_50_backup) or a non-shard (…_13_audit) is left
		// alone. Note this is NOT what stops register 13 matching register
		// 130's tables — the marker already ends in '_', so `…_table_13_` is
		// not a substring of `…_table_130_50` in the first place.
		$schemaId = substr($table, ($offset + strlen($marker)));
		if (ctype_digit($schemaId) === false) {
			return false;
		}

		// GEMMA/ArchiMate schemas carry an external wire format and are exempt.
		return in_array((int)$schemaId, $excluded, true) === false;
	}//end isMigratableShard()

	/**
	 * Resolve the schema ids of the externally-standardised schemas.
	 *
	 * @return array<int, int>
	 */
	private function wireSchemaIds(): array {
		$placeholders = implode(',', array_fill(0, count($this->wireSchemaSlugs), '?'));

		$sql = 'SELECT id FROM `*PREFIX*openregister_schemas` WHERE slug IN (' . $placeholders . ')';
		try {
			$ids = $this->db->executeQuery($sql, $this->wireSchemaSlugs)->fetchAll(\PDO::FETCH_COLUMN);
		} catch (Exception $e) {
			// Fail CLOSED: if the exempt set cannot be resolved, migrate nothing
			// rather than risk rewriting the GEMMA import contract.
			$this->logger->error(
				'RenameDutchCatalogColumns: could not resolve the exempt GEMMA schemas; refusing to migrate anything.',
				['exception' => $e->getMessage()]
			);
			throw $e;
		}

		return array_map('intval', $ids);
	}//end wireSchemaIds()
}//end class
