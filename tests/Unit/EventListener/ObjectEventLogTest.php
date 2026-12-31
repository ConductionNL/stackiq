<?php

/**
 * Unit tests for ObjectEventLog: what the object listener writes to the log for each event.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\ObjectEventLog;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Creation and update are logged at info level with their ids, unhandled ones at debug level.
 */
#[CoversClass(ObjectEventLog::class)]
class ObjectEventLogTest extends TestCase {

	/**
	 * A plain event is not one of the ignored lifecycle events and is not logged.
	 *
	 * @return void
	 */
	public function testOtherEventsAreNotLogged(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('debug');

		(new ObjectEventLog())->logIgnoredLifecycleEvent(new Event(), $logger);
	}//end testOtherEventsAreNotLogged()

	/**
	 * The creation log carries the ids and the object data as JSON.
	 *
	 * @return void
	 */
	public function testCreationLogCarriesIdsAndObjectJson(): void {
		$object = new class {
			/**
			 * The stored data.
			 *
			 * @return array<string, string>
			 */
			public function getObject(): array {
				return ['name' => 'Acme'];
			}
		};
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')->with(
			'Stackiq: Processing object creation',
			['objectId' => 'o1', 'schemaId' => 's1', 'schemaIdInt' => 7, 'registerId' => 'r1', 'objectData' => '{"name":"Acme"}']
		);

		(new ObjectEventLog())->logObjectCreation(
			['logger' => $logger, 'objectId' => 'o1', 'schemaId' => 's1', 'schemaIdInt' => 7, 'registerId' => 'r1', 'object' => $object]
		);
	}//end testCreationLogCarriesIdsAndObjectJson()

	/**
	 * The schema lookup log names each supported schema id and the object's own schema.
	 *
	 * @return void
	 */
	public function testSchemaLookupLogNamesEverySupportedSchema(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Stackiq: Configuration lookup results',
			[
				'organisatieSchemaId' => 1,
				'contactpersoonSchemaId' => 2,
				'contactgegevensSchemaId' => 3,
				'gebruikSchemaId' => 4,
				'objectSchemaId' => 9,
			]
		);

		(new ObjectEventLog())->logCatalogSchemaLookup(
			['logger' => $logger, 'schemaIdInt' => 9],
			['organization' => 1, 'contactPerson' => 2, 'contactgegevens' => 3, 'usage' => 4]
		);
	}//end testSchemaLookupLogNamesEverySupportedSchema()

	/**
	 * An unsupported creation is logged at debug level with the supported schemas.
	 *
	 * @return void
	 */
	public function testUnhandledCreationListsSupportedSchemas(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'Stackiq: Object creation not handled - not a supported object type',
			['objectId' => 'o1', 'schemaId' => 9, 'registerId' => 'r1', 'supportedSchemas' => ['organization' => 1]]
		);

		(new ObjectEventLog())->logUnhandledCreation(
			['logger' => $logger, 'objectId' => 'o1', 'schemaIdInt' => 9, 'registerId' => 'r1'],
			['organization' => 1]
		);
	}//end testUnhandledCreationListsSupportedSchemas()

	/**
	 * The update log says whether there was an old object.
	 *
	 * @return void
	 */
	public function testUpdateLogSaysWhetherThereWasAnOldObject(): void {
		$seen = [];
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			static function (string $message, array $context) use (&$seen): void {
				$seen[] = [$message, $context['hasOldObject']];
			}
		);
		$base = ['logger' => $logger, 'objectId' => 'o1', 'schemaId' => 's1', 'schemaIdInt' => 7, 'registerId' => 'r1'];
		$log = new ObjectEventLog();

		$log->logObjectUpdate($base + ['oldObject' => new \stdClass()]);
		$log->logObjectUpdate($base + ['oldObject' => null]);

		$this->assertSame([['Stackiq: Processing object update', true], ['Stackiq: Processing object update', false]], $seen);
	}//end testUpdateLogSaysWhetherThereWasAnOldObject()

	/**
	 * An unhandled update lists the organisation schema first, then the other handled schemas, and the id type.
	 *
	 * @return void
	 */
	public function testUnhandledUpdateListsHandledSchemasAndIdType(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			$this->stringContains('Object update not handled'),
			$this->callback(static fn (array $c): bool => $c['schemaIdType'] === 'string'
				&& $c['handledSchemas'] === ['organization' => 1, 'usage' => 4]
				&& $c['registerId'] === 'r1')
		);

		(new ObjectEventLog())->logUnhandledUpdate(
			['logger' => $logger, 'objectId' => 'o1', 'schemaId' => 's1', 'schemaIdInt' => 9, 'registerId' => 'r1', 'organisationSchemaId' => 1],
			['usage' => 4]
		);
	}//end testUnhandledUpdateListsHandledSchemasAndIdType()
}//end class
