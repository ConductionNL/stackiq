<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue;

use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueCandidates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * The candidates of a set of legacy rows, read from OpenRegister.
 */
#[CoversClass(\OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueCandidates::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class LegacyCatalogueCandidatesTest extends TestCase {

	/**
	 * Entities give their uuid, nested references are read by id, and unreadable results are skipped.
	 *
	 * @return void
	 */
	public function testCandidatesSkipUnreadableResultsAndReadNestedReferences(): void {
		$objectService = new class {
			/**
			 * The queries made.
			 *
			 * @var array<int,array<string,mixed>>
			 */
			public array $queries = [];

			/**
			 * Search one schema.
			 *
			 * @param array<string,mixed> $query          The query.
			 * @param bool                $_rbac          RBAC flag.
			 * @param bool                $_multitenancy  Multitenancy flag.
			 *
			 * @return mixed
			 */
			public function searchObjects(array $query, bool $_rbac=true, bool $_multitenancy=true): mixed {
				$this->queries[] = $query;
				if ($query['@self']['schema'] === 2) {
					// The module search is unreadable.
					return 'not a list';
				}

				$entity = new class {
					/**
					 * The object data.
					 *
					 * @return array<string,mixed>
					 */
					public function getObject(): array {
						return ['name' => ['id' => 'Acme']];
					}//end getObject()

					/**
					 * The uuid.
					 *
					 * @return string
					 */
					public function getUuid(): string {
						return 'org-1';
					}//end getUuid()
				};
				$empty = new class {
					/**
					 * No data.
					 *
					 * @return null
					 */
					public function getObject(): mixed {
						return null;
					}//end getObject()
				};

				return [$entity, $empty, ['name' => 'Acme'], ['name' => 'Acme', 'id' => 'org-2']];
			}//end searchObjects()
		};

		$candidates = new LegacyCatalogueCandidates(
			objectService: $objectService,
			register: 5,
			schemas: ['organization' => 1, 'module' => 2, 'moduleVersion' => 3]
		);

		$result = $candidates->forRows([['supplierName' => ['uuid' => ' Acme '], 'supplierKvk' => '']]);

		self::assertSame(['org-1', 'org-2'], array_column($result['organisations'], 'id'));
		self::assertSame([], $result['modules']);
		self::assertSame([], $result['versions']);
		// One organisation search by name, one module search per organisation, no version search.
		self::assertCount(3, $objectService->queries);
		self::assertSame('Acme', $objectService->queries[0]['name']);
		self::assertSame(['org-1', 'org-2'], array_column(array_slice($objectService->queries, 1), 'provider'));
	}//end testCandidatesSkipUnreadableResultsAndReadNestedReferences()

	/**
	 * An organisation found by its name and again by its KvK number is listed once, as the first search read it.
	 *
	 * @return void
	 */
	public function testAnOrganisationFoundTwiceKeepsTheFirstRead(): void {
		$objectService = new class {
			/**
			 * Answer each search with the same organisation, tagged by the field searched.
			 *
			 * @param array<string,mixed> $query         The query.
			 * @param bool                $_rbac         RBAC flag.
			 * @param bool                $_multitenancy Multitenancy flag.
			 *
			 * @return array<int,array<string,mixed>>
			 */
			public function searchObjects(array $query, bool $_rbac=true, bool $_multitenancy=true): array {
				if ($query['@self']['schema'] !== 1) {
					return [];
				}

				$field = 'registrationNumber';
				if (array_key_exists('name', $query) === true) {
					$field = 'name';
				}

				return [['id' => 'org-1', 'name' => 'Acme', 'registrationNumber' => '12345678', 'foundBy' => $field]];
			}//end searchObjects()
		};

		$schemas = ['organization' => 1, 'module' => 2, 'moduleVersion' => 3];
		$candidates = new LegacyCatalogueCandidates(objectService: $objectService, register: 5, schemas: $schemas);
		$result = $candidates->forRows([['supplierName' => 'Acme', 'supplierKvk' => '12345678']]);

		self::assertCount(1, $result['organisations']);
		self::assertSame('name', $result['organisations'][0]['foundBy']);
	}//end testAnOrganisationFoundTwiceKeepsTheFirstRead()

	/**
	 * A reference is read from an id, a uuid, a scalar, or nothing.
	 *
	 * @return void
	 */
	public function testReference(): void {
		self::assertSame('a', LegacyCatalogueCandidates::reference(['id' => ' a ']));
		self::assertSame('b', LegacyCatalogueCandidates::reference(['uuid' => 'b']));
		self::assertSame('7', LegacyCatalogueCandidates::reference(7));
		self::assertSame('', LegacyCatalogueCandidates::reference(['name' => 'x']));
	}//end testReference()
}//end class
