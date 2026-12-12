<?php

/**
 * In-memory environment records for tests.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Support
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Support;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\Stackiq\Service\Environment\EnvironmentRecords;
use OCA\Stackiq\Service\Environment\EnvironmentRowRules;

/**
 * Stores rows per schema slug in memory; search matches equality and list filters on top-level fields.
 */
final class FakeEnvironmentRecords extends EnvironmentRecords {

	/**
	 * Rows by slug, then by id.
	 *
	 * @var array<string, array<string, array<string, mixed>>>
	 */
	public array $rows = [];

	/**
	 * Schema ids by slug, for slugOf().
	 *
	 * @var array<string, int>
	 */
	public array $ids = ['environment' => 501, 'environmentEvent' => 502, 'environmentCheck' => 503, 'availabilityDay' => 504, 'backupRun' => 505, 'maintenanceWindow' => 506];

	/**
	 * Modules by Nextcloud app id.
	 *
	 * @var array<string, string>
	 */
	public array $modules = [];

	/**
	 * Every search made, as [slug, filters].
	 *
	 * @var list<array{0: string, 1: array<string, mixed>}>
	 */
	public array $searches = [];

	/**
	 * The next id handed out.
	 *
	 * @var integer
	 */
	private int $next = 1;

	/**
	 * No dependencies.
	 */
	public function __construct() {
	}//end __construct()

	/**
	 * Add a row.
	 *
	 * @param string               $slug The schema slug.
	 * @param string               $id   The id.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return void
	 */
	public function put(string $slug, string $id, array $data): void {
		$this->rows[$slug][$id] = $data + ['id' => $id];
	}//end put()

	/**
	 * {@inheritDoc}
	 */
	public function schemaId(string $slug): ?int {
		return ($this->ids[$slug] ?? null);
	}//end schemaId()

	/**
	 * {@inheritDoc}
	 */
	public function slugOf(ObjectEntityInterface $object): ?string {
		$slug = array_search((int) $object->getSchema(), $this->ids, true);
		return ($slug === false) ? null : (string) $slug;
	}//end slugOf()

	/**
	 * {@inheritDoc}
	 */
	public function find(string $slug, string $id): ?array {
		return ($this->rows[$slug][$id] ?? null);
	}//end find()

	/**
	 * {@inheritDoc}
	 */
	public function search(string $slug, array $filters=[], int $limit=self::LIMIT): array {
		$this->searches[] = [$slug, $filters];
		$found = [];
		foreach (($this->rows[$slug] ?? []) as $row) {
			if (self::matches(row: $row, filters: $filters) === true) {
				$found[] = $row;
			}
		}

		return array_slice($found, 0, $limit);
	}//end search()

	/**
	 * {@inheritDoc}
	 */
	public function save(string $slug, array $data, ?string $id=null): ?array {
		$id ??= $slug . '-' . $this->next++;
		$data['id'] = $id;
		$this->rows[$slug][$id] = $data;
		return $data;
	}//end save()

	/**
	 * {@inheritDoc}
	 */
	public function modulesByAppId(array $appIds): array {
		return array_intersect_key($this->modules, array_flip($appIds));
	}//end modulesByAppId()

	/**
	 * Whether a row matches the filters.
	 *
	 * @param array<string, mixed> $row     The row.
	 * @param array<string, mixed> $filters The filters.
	 *
	 * @return bool
	 */
	private static function matches(array $row, array $filters): bool {
		foreach ($filters as $field => $value) {
			$actual = $row[$field] ?? null;
			if ($field === 'environment') {
				$actual = EnvironmentRowRules::idOf(value: $actual);
			}

			if (is_array($value) === true ? in_array($actual, $value, true) === false : $actual !== $value) {
				return false;
			}
		}

		return true;
	}//end matches()
}//end class
