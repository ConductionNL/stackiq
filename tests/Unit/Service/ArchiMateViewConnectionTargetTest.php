<?php

/**
 * A view connection without a target is left out of an imported view.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ArchiMateImportService;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * The view relationships an imported view gets from its connections (stackiq#3243).
 */
class ArchiMateViewConnectionTargetTest extends TestCase {

	/**
	 * The view relationships extracted from the given connections.
	 *
	 * @param array<int, array<string, mixed>> $connections The connections, as the XML reader gives them.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function extract(array $connections): array {
		$service = (new ReflectionClass(ArchiMateImportService::class))->newInstanceWithoutConstructor();
		$method  = new ReflectionMethod($service, 'extractViewRelationshipsRecursively');
		return $method->invoke($service, $connections);

	}//end extract()

	/**
	 * A connection with an identifier and a source but no target is skipped.
	 *
	 * @return void
	 */
	public function testAConnectionWithoutATargetIsSkipped(): void {
		$result = $this->extract(connections: [['_attributes' => ['identifier' => 'c1', 'source' => 'n1', 'relationshipRef' => 'r1']]]);

		$this->assertSame(expected: [], actual: $result);

	}//end testAConnectionWithoutATargetIsSkipped()

	/**
	 * A complete connection is kept with its source and target, next to a skipped one.
	 *
	 * @return void
	 */
	public function testACompleteConnectionIsKept(): void {
		$result = $this->extract(
			connections: [
				['_attributes' => ['identifier' => 'c1', 'source' => 'n1']],
				['_attributes' => ['identifier' => 'c2', 'source' => 'n1', 'target' => 'n2', 'relationshipRef' => 'r2']],
			]
		);

		$this->assertCount(expectedCount: 1, haystack: $result);
		$this->assertSame(expected: 'c2', actual: $result[0]['viewRelationshipId']);
		$this->assertSame(expected: 'n1', actual: $result[0]['sourceId']);
		$this->assertSame(expected: 'n2', actual: $result[0]['targetId']);
		$this->assertSame(expected: 'r2', actual: $result[0]['modelRelationshipId']);

	}//end testACompleteConnectionIsKept()
}//end class
