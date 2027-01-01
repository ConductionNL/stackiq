<?php

/**
 * ArchiMateService module merge test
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

use JsonSerializable;
use OCA\Stackiq\Service\ArchiMateService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The modules found for an organisation are merged with every module of the
 * register, each module once, by its id or its @self id.
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateService::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
class ArchiMateServiceMergeModulesTest extends TestCase {

	/**
	 * Modules already found stay first and in order; register modules are added once each,
	 * entities by their serialised id, and a search query is passed on bounded and unscoped.
	 *
	 * @return void
	 */
	public function testEveryModuleIsMergedOnce(): void {
		$entity = new class implements JsonSerializable {
			/**
			 * The serialised module.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return ['id' => 'm3'];
			}
		};
		$objects = new class ([['id' => 'm1'], $entity, ['@self' => ['id' => 'm2']], ['id' => 'm4'], ['id' => 'm4']]) {
			/**
			 * The search the merge made.
			 *
			 * @var array
			 */
			public array $search = [];

			/**
			 * Constructor.
			 *
			 * @param array $modules The modules every search answers.
			 */
			public function __construct(private array $modules) {
			}

			/**
			 * Record the search and answer the modules.
			 *
			 * @param array $query         The query.
			 * @param bool  $_rbac         Whether RBAC applies.
			 * @param bool  $_multitenancy Whether multitenancy applies.
			 *
			 * @return array
			 */
			public function searchObjects(array $query, bool $_rbac, bool $_multitenancy): array {
				$this->search = ['query' => $query, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				return $this->modules;
			}
		};

		$found  = [['id' => 'm1'], ['@self' => ['id' => 'm2']], 'not a module'];
		$merged = $this->merge(parts: ['objectService' => $objects, 'query' => ['@self' => ['schema' => 5]], 'modulesData' => $found]);

		$this->assertSame(expected: [...$found, $entity, ['id' => 'm4']], actual: $merged);
		$this->assertFalse(condition: $objects->search['rbac']);
		$this->assertFalse(condition: $objects->search['multitenancy']);
		$this->assertSame(expected: ['schema' => 5], actual: $objects->search['query']['@self']);
	}//end testEveryModuleIsMergedOnce()

	/**
	 * Call the private merge on a service without collaborators.
	 *
	 * @param array $parts The merge parts.
	 *
	 * @return array The merged modules.
	 */
	private function merge(array $parts): array {
		$service = (new ReflectionClass(objectOrClass: ArchiMateService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod(objectOrMethod: $service, method: 'mergeAllModules');
		$method->setAccessible(accessible: true);
		return $method->invoke($service, $parts);
	}//end merge()
}//end class
