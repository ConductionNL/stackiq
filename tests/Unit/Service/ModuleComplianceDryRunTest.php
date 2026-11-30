<?php

/**
 * The bulk sync's dry run: what would change is counted, nothing is saved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Stackiq\Service\ModuleComplianceService;
use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * @covers \OCA\Stackiq\Service\ModuleComplianceService
 */
final class ModuleComplianceDryRunTest extends TestCase {

	/**
	 * A stored object.
	 *
	 * @param array<string, mixed> $data The object data.
	 *
	 * @return ObjectEntity
	 */
	private function stored(array $data): ObjectEntity {
		return new class($data) extends ObjectEntity {
			/**
			 * A stored object.
			 *
			 * @param array<string, mixed> $data The object data.
			 */
			public function __construct(private array $data) {
			}

			/**
			 * The object id.
			 *
			 * @return int
			 */
			public function getId() {
				return 1;
			}

			/**
			 * The object UUID.
			 *
			 * @return string|null
			 */
			public function getUuid(): ?string {
				return $this->data['uuid'] ?? null;
			}

			/**
			 * The object data.
			 *
			 * @return array<string, mixed>
			 */
			public function getObject(): array {
				return $this->data;
			}

			/**
			 * The register id.
			 *
			 * @return string|null
			 */
			public function getRegister(): ?string {
				return '3';
			}

			/**
			 * The schema id.
			 *
			 * @return string|null
			 */
			public function getSchema(): ?string {
				return '9';
			}

			/**
			 * Replace the object data.
			 *
			 * @param mixed $object The data.
			 *
			 * @return static
			 */
			public function setObject($object = null) {
				$this->data = (array) $object;
				return $this;
			}

			/**
			 * The object as JSON.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return $this->data;
			}
		};
	}//end stored()

	/**
	 * The service over one up-to-date and one overdue module.
	 *
	 * @param ObjectServiceInterface&MockObject $objects The object service.
	 *
	 * @return ModuleComplianceService
	 */
	private function service(ObjectServiceInterface&MockObject $objects): ModuleComplianceService {
		$objects->method('searchObjects')->willReturn([
			$this->stored(['uuid' => 'c-1', 'module' => 'm-current', 'standardVersion' => 'sv-1']),
			$this->stored(['uuid' => 'c-2', 'module' => 'm-overdue', 'standardVersion' => 'sv-2']),
		]);
		$objects->method('find')->willReturnCallback(
			fn ($id): ObjectEntity => $this->stored(
				['uuid' => (string) $id, 'name' => (string) $id, 'standardVersions' => ($id === 'm-current' ? ['sv-1'] : [])]
			)
		);
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$settings = $this->createMock(originalClassName: SettingsService::class);
		$settings->method('getSchemaIdForObjectType')->willReturnCallback(fn (string $type): int => ($type === 'compliancy' ? 7 : 9));
		$settings->method('getVoorzieningenConfig')->willReturn(['register' => '3']);

		return new ModuleComplianceService(container: $container, settingsService: $settings, logger: $this->createMock(originalClassName: LoggerInterface::class));
	}//end service()

	/**
	 * A dry run counts the overdue module and saves nothing.
	 *
	 * @return void
	 */
	public function testADryRunCountsAndSavesNothing(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$results = $this->service(objects: $objects)->bulkSyncModuleStandards(dryRun: true);

		$this->assertSame(expected: 1, actual: $results['modulesUpdated']);
		$this->assertSame(expected: 1, actual: $results['modulesAlreadyUpToDate']);
		$this->assertSame(expected: 'm-overdue', actual: $results['samples']['modulesUpdated'][0]['uuid']);
	}//end testADryRunCountsAndSavesNothing()

	/**
	 * Without the flag the overdue module is saved, as before.
	 *
	 * @return void
	 */
	public function testARealRunSavesTheOverdueModule(): void {
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(fn (array $object): ObjectEntity => $this->stored($object));

		$results = $this->service(objects: $objects)->bulkSyncModuleStandards();

		$this->assertSame(expected: 1, actual: $results['modulesUpdated']);
	}//end testARealRunSavesTheOverdueModule()
}//end class
