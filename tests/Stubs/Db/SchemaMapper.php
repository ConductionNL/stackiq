<?php

/**
 * Test stub for OCA\OpenRegister\Db\SchemaMapper.
 *
 * The real mapper lives in the OpenRegister app, which is not available as a
 * Composer dependency in the Stackiq test environment. This stub
 * declares the narrow surface Stackiq unit tests mock (findBySlug),
 * used by SettingsService::verifyRegisterAgainstEffectiveConfig()
 * (register-import-reliability) to confirm a shipped schema slug actually
 * resolves in OpenRegister after import.
 *
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Stubs\Db
 */

declare(strict_types=1);

namespace OCA\OpenRegister\Db;

use OCA\OpenRegister\Db\SchemaListing\SchemaPage;
use OCA\OpenRegister\Db\SchemaListing\SchemaSearchConditions;
use OCA\OpenRegister\Kernel\Contracts\ListQuery;

/**
 * Stub for the OpenRegister SchemaMapper with the surface used by
 * Stackiq tests.
 */
abstract class SchemaMapper {

	/**
	 * Find schemas matching a slug.
	 *
	 * @param string $slug The slug to search for.
	 * @param int $limit Maximum number of results.
	 * @param int $offset Offset for pagination.
	 * @param bool $_rbac Whether to apply RBAC.
	 * @param bool $_multitenancy Whether to apply the organisation filter.
	 *
	 * @return array<int, object> Array of matching schema entities.
	 */
	abstract public function findBySlug(
		string $slug,
		int $limit = 10,
		int $offset = 0,
		bool $_rbac = true,
		bool $_multitenancy = true,
	): array;

	/**
	 * Schemas whose slug or former slug matches, as one page.
	 *
	 * @param string    $slug         The slug to search for.
	 * @param ListQuery $query        The limit and offset.
	 * @param bool      $multitenancy Whether to apply the organisation filter.
	 *
	 * @return array<int, object> Array of matching schema entities.
	 */
	abstract public function slugMatches(string $slug, ListQuery $query, bool $multitenancy): array;

	/**
	 * The schemas of a listing.
	 *
	 * @param SchemaSearchConditions $search The search conditions.
	 * @param SchemaPage             $page   The page and the organisation filter.
	 *
	 * @return array<int, object> Array of schema entities.
	 */
	abstract public function listSchemas(SchemaSearchConditions $search, SchemaPage $page): array;

}//end class
