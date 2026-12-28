<?php

/**
 * Unit tests for ConnectionFlows and the ArchiMateContext value object.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\ArchiMate
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\ArchiMate;

use JsonSerializable;
use OCA\Stackiq\Service\ArchiMate\ConnectionFlows;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A connection given as a serialisable entity becomes flows like an array does.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\ArchiMate
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMate\ConnectionFlows::class)]
class ConnectionFlowsTest extends TestCase {

	/**
	 * An entity connection is read through jsonSerialize(), its ends too.
	 *
	 * @return void
	 */
	public function testSerialisableConnectionBecomesAFlow(): void {
		$endB = new class implements JsonSerializable {
			/**
			 * The serialised end.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'mod-b']];
			}//end jsonSerialize()
		};
		$connection = new class ($endB) implements JsonSerializable {
			/**
			 * Constructor.
			 *
			 * @param JsonSerializable $endB End B.
			 */
			public function __construct(private JsonSerializable $endB) {
			}//end __construct()

			/**
			 * The serialised connection.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['id' => 'conn-1', 'moduleA' => 'mod-a', 'moduleB' => $this->endB, 'dataExchangeDirection' => 'AtoB', 'type' => 'API'];
			}//end jsonSerialize()
		};

		$result = (new ConnectionFlows())->flows(
			connections: [$connection, 'not-a-connection'],
			elements: ['mod-a' => 'id-a', 'mod-b' => 'id-b'],
			sourcePropDefId: 'id-bron'
		);

		$this->assertSame(1, $result['skipped']);
		$this->assertSame(
			[
				[
					'identifier' => 'id-swc-flow-conn-1-a',
					'xsi_type' => 'FlowRelationship',
					'source' => 'id-a',
					'target' => 'id-b',
					'bronPropDefId' => 'id-bron',
					'properties' => [
						['ref' => 'id-swc-propdef-connection-type', 'value' => 'API'],
						['ref' => 'id-swc-propdef-connection-direction', 'value' => 'AtoB'],
					],
				],
			],
			$result['relationships']
		);
	}//end testSerialisableConnectionBecomesAFlow()
}//end class
