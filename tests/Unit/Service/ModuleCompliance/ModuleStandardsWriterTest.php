<?php

/**
 * Unit tests for ModuleStandardsWriter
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


use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\ModuleCompliance\ModuleStandardsWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use RuntimeException;

/**
 * Tests that a module's standards are saved in its own register and schema, and that failures are logged.
 *
 * @spec openspec/specs/module-compliance-assessment/spec.md#requirement-module-standards-are-derived-by-the-compliance-subscriber
 */
#[CoversClass(ModuleStandardsWriter::class)]
class ModuleStandardsWriterTest extends TestCase {

	/**
	 * Log records, as [level, message, context]
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $records = [];

	/**
	 * Saves made, as [object, register, schema, uuid]
	 *
	 * @var array<int, array>
	 */
	private array $saved = [];

	/**
	 * A writer whose object service records saves, or throws the failure given
	 *
	 * @param \Exception|null $failure What getting the object service or saving throws
	 * @param bool            $onSave  Whether the failure comes from the save rather than from getting the service
	 *
	 * @return ModuleStandardsWriter
	 */
	private function writer(?\Exception $failure = null, bool $onSave = true): ModuleStandardsWriter {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options = new ObjectSaveOptions()) use ($failure) {
				if ($failure !== null) {
					throw $failure;
				}

				$this->saved[] = [$object, $options->target->register, $options->target->schema, $options->uuid];
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		$records = &$this->records;
		$logger  = new class($records) extends AbstractLogger {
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
				$this->records[] = [(string) $level, (string) $message, $context];
			}
		};

		$objectService = static fn (): ObjectServiceInterface => $objects;
		if ($failure !== null && $onSave === false) {
			$objectService = static fn (): ObjectServiceInterface => throw $failure;
		}

		return new ModuleStandardsWriter(logger: $logger, objectService: $objectService);
	}//end writer()

	/**
	 * A module in register 4 and schema 6 with the given data
	 *
	 * @param array $data The module's data
	 *
	 * @return object
	 */
	private static function module(array $data): object {
		return new class($data) {
			/**
			 * Constructor
			 *
			 * @param array $data The module's data
			 */
			public function __construct(private array $data) {
			}

			/**
			 * The id
			 *
			 * @return int
			 */
			public function getId(): int {
				return 11;
			}

			/**
			 * The uuid
			 *
			 * @return string
			 */
			public function getUuid(): string {
				return 'mod-1';
			}

			/**
			 * The register
			 *
			 * @return string
			 */
			public function getRegister(): string {
				return '4';
			}

			/**
			 * The schema
			 *
			 * @return string
			 */
			public function getSchema(): string {
				return '6';
			}

			/**
			 * The data
			 *
			 * @return array
			 */
			public function getObject(): array {
				return $this->data;
			}
		};
	}//end module()

	/**
	 * The standards replace the stored ones, the rest of the data is kept, and the update is logged.
	 *
	 * @return void
	 */
	public function testStandardsAreSavedInTheModulesRegisterAndSchema(): void {
		$module = self::module(data: ['uuid' => 'mod-1', 'name' => 'Zaak', 'standardVersions' => ['old']]);
		$this->writer()->write(moduleObject: $module, standaardversieUuids: ['sv-1']);

		$this->assertSame(expected: [[['uuid' => 'mod-1', 'name' => 'Zaak', 'standardVersions' => ['sv-1']], '4', '6', 'mod-1']], actual: $this->saved);
		$this->assertSame(
			expected: [
				['info', 'ModuleComplianceService: Updated module standaarden', ['moduleId' => 11, 'moduleUuid' => 'mod-1', 'standards' => ['sv-1']]],
			],
			actual: $this->records
		);
	}//end testStandardsAreSavedInTheModulesRegisterAndSchema()

	/**
	 * A failing save is logged with the module and the standards, then rethrown.
	 *
	 * @return void
	 */
	public function testAFailingSaveIsLoggedAndRethrown(): void {
		try {
			$writer = $this->writer(failure: new RuntimeException('disk full'));
			$writer->write(moduleObject: self::module(data: ['uuid' => 'mod-1']), standaardversieUuids: ['sv-1']);
			$this->fail(message: 'Expected the save failure to be rethrown.');
		} catch (RuntimeException $e) {
			$this->assertSame(expected: 'disk full', actual: $e->getMessage());
		}

		$this->assertSame(expected: [], actual: $this->saved);
		[$level, $message, $context] = $this->records[0];
		$this->assertSame(expected: ['error', 'ModuleComplianceService: Failed to update module standaarden'], actual: [$level, $message]);
		$this->assertSame(expected: [11, ['sv-1'], 'disk full'], actual: [$context['moduleId'], $context['standaardversieUuids'], $context['exception']]);
	}//end testAFailingSaveIsLoggedAndRethrown()

	/**
	 * Without an object service nothing is saved and the failure is logged and rethrown.
	 *
	 * @return void
	 */
	public function testAMissingObjectServiceIsLoggedAndRethrown(): void {
		$this->expectException(exception: RuntimeException::class);
		$this->expectExceptionMessage(message: 'ObjectService not available');

		try {
			$writer = $this->writer(failure: new RuntimeException('ObjectService not available'), onSave: false);
			$writer->write(moduleObject: self::module(data: []), standaardversieUuids: []);
		} finally {
			$this->assertSame(expected: [], actual: $this->saved);
			$this->assertSame(expected: 'error', actual: $this->records[0][0]);
		}
	}//end testAMissingObjectServiceIsLoggedAndRethrown()
}//end class
