<?php

/**
 * Unit tests for StandardVersionCollector
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\ModuleCompliance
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

namespace OCA\Stackiq\Tests\Unit\Service\ModuleCompliance;

use OCA\Stackiq\Service\ModuleCompliance\StandardVersionCollector;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Tests the classification of standaardversie references on compliance objects.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
 */
#[CoversClass(StandardVersionCollector::class)]
class StandardVersionCollectorTest extends TestCase {

	/**
	 * Log records written by the collector, as [level, message]
	 *
	 * @var array<int, array{0: string, 1: string}>
	 */
	private array $records = [];

	/**
	 * A collector that writes its log records to $this->records
	 *
	 * @return StandardVersionCollector
	 */
	private function collector(): StandardVersionCollector {
		$records = &$this->records;
		return new StandardVersionCollector(
			logger: new class($records) extends AbstractLogger {
				/**
				 * Constructor
				 *
				 * @param array $records The records to append to
				 */
				public function __construct(private array &$records) {
				}

				/**
				 * Record a log entry
				 *
				 * @param mixed              $level   The level
				 * @param string|\Stringable $message The message
				 * @param array              $context The context
				 *
				 * @return void
				 */
				public function log($level, string|\Stringable $message, array $context = []): void {
					$this->records[] = [(string) $level, (string) $message];
				}
			}
		);
	}//end collector()

	/**
	 * A compliance object stub carrying one standaardversie value
	 *
	 * @param mixed $standardVersion The standaardversie value, or null for none
	 *
	 * @return object
	 */
	private static function compliance(mixed $standardVersion): object {
		return new class($standardVersion) {
			/**
			 * Constructor
			 *
			 * @param mixed $standardVersion The standaardversie value
			 */
			public function __construct(private mixed $standardVersion) {
			}

			/**
			 * The object's id
			 *
			 * @return int
			 */
			public function getId(): int {
				return 7;
			}

			/**
			 * The object's data
			 *
			 * @return array
			 */
			public function getObject(): array {
				if ($this->standardVersion === null) {
					return ['uuid' => 'c-1'];
				}

				return ['uuid' => 'c-1', 'standardVersion' => $this->standardVersion];
			}
		};
	}//end compliance()

	/**
	 * Every stored shape is classified, tallied and its UUID collected; missing and invalid values add none.
	 *
	 * @return void
	 */
	public function testEveryShapeIsTalliedAndItsUuidCollected(): void {
		$object       = new \stdClass();
		$object->uuid = 'sv-3';

		$collected = $this->collector()->collect(
			complianceObjects: [
				self::compliance(standardVersion: 'sv-1'),
				self::compliance(standardVersion: ['uuid' => 'sv-2']),
				self::compliance(standardVersion: $object),
				self::compliance(standardVersion: null),
				self::compliance(standardVersion: 5),
			]
		);

		$this->assertSame(expected: ['sv-1', 'sv-2', 'sv-3'], actual: $collected['uuids']);
		$this->assertSame(
			expected: [
				'withStandaardversie'    => 4,
				'withoutStandaardversie' => 1,
				'stringType'             => 1,
				'arrayType'              => 1,
				'objectType'             => 1,
				'invalidType'            => 1,
			],
			actual: $collected['tracking']
		);
	}//end testEveryShapeIsTalliedAndItsUuidCollected()

	/**
	 * Found, missing and invalid references are each logged at their own level.
	 *
	 * @return void
	 */
	public function testFoundMissingAndInvalidReferencesAreLogged(): void {
		$this->collector()->collect(
			complianceObjects: [
				self::compliance(standardVersion: 'sv-1'),
				self::compliance(standardVersion: null),
				self::compliance(standardVersion: ['name' => 'no uuid']),
			]
		);

		$this->assertSame(
			expected: [
				['debug', 'ModuleComplianceService: Found string standaardversie'],
				['debug', 'ModuleComplianceService: Compliance object missing standaardversie'],
				['warning', 'ModuleComplianceService: Invalid standaardversie type'],
			],
			actual: $this->records
		);
	}//end testFoundMissingAndInvalidReferencesAreLogged()

	/**
	 * An empty list collects nothing and logs nothing.
	 *
	 * @return void
	 */
	public function testAnEmptyListCollectsNothing(): void {
		$collected = $this->collector()->collect(complianceObjects: []);

		$this->assertSame(expected: [], actual: $collected['uuids']);
		$this->assertSame(expected: 0, actual: $collected['tracking']['withStandaardversie']);
		$this->assertSame(expected: [], actual: $this->records);
	}//end testAnEmptyListCollectsNothing()

	/**
	 * The UUID is read from an array key or an object property; anything else has none.
	 *
	 * @return void
	 */
	public function testNestedUuidIsReadFromAnArrayOrAnObject(): void {
		$collector    = $this->collector();
		$object       = new \stdClass();
		$object->uuid = 'mod-2';

		$this->assertSame(expected: 'mod-1', actual: $collector->nestedStandardVersionUuid(standardVersion: ['uuid' => 'mod-1']));
		$this->assertSame(expected: 'mod-2', actual: $collector->nestedStandardVersionUuid(standardVersion: $object));
		$this->assertNull(actual: $collector->nestedStandardVersionUuid(standardVersion: ['id' => 'mod-3']));
		$this->assertNull(actual: $collector->nestedStandardVersionUuid(standardVersion: 42));
	}//end testNestedUuidIsReadFromAnArrayOrAnObject()
}//end class
