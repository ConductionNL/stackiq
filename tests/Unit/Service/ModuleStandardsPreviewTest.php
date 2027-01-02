<?php

/**
 * The standards bulk sync as a preview: what would change is counted, nothing is saved.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Stackiq\Service\ModuleComplianceService;
use OCA\Stackiq\Service\ModuleStandardsPreview;
use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

#[CoversClass(\OCA\Stackiq\Service\ModuleStandardsPreview::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleComplianceService::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleCompliance\BulkSyncResults::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleCompliance\ModuleStandardsWriter::class)]
#[UsesClass(\OCA\Stackiq\Service\ModuleCompliance\StandardVersionCollector::class)]
final class ModuleStandardsPreviewTest extends TestCase {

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
	 * The object service over one up-to-date and one overdue module.
	 *
	 * @param ObjectServiceInterface&MockObject $objects The object service.
	 *
	 * @return array{0: ContainerInterface, 1: SettingsService} The container and the settings.
	 */
	private function doubles(ObjectServiceInterface&MockObject $objects): array {
		$objects->method('searchObjects')->willReturn([
			$this->stored(data: ['uuid' => 'c-1', 'module' => 'm-current', 'standardVersion' => 'sv-1']),
			$this->stored(data: ['uuid' => 'c-2', 'module' => 'm-overdue', 'standardVersion' => 'sv-2']),
		]);
		$objects->method('find')->willReturnCallback(fn ($id): ObjectEntity => $this->module(uuid: (string) $id));
		$container = $this->createMock(type: ContainerInterface::class);
		$container->method('get')->willReturn($objects);
		$settings = $this->createMock(type: SettingsService::class);
		$settings->method('getSchemaIdForObjectType')->willReturnMap([['compliancy', 7], ['module', 9]]);
		$settings->method('getRegisterIdForObjectType')->with('compliancy')->willReturn(3);
		$settings->expects($this->never())->method('getVoorzieningenConfig');

		return [$container, $settings];
	}//end doubles()

	/**
	 * A stored module: m-current carries its claimed standard, the other none.
	 *
	 * @param string $uuid The module UUID.
	 *
	 * @return ObjectEntity
	 */
	private function module(string $uuid): ObjectEntity {
		$versions = [];
		if ($uuid === 'm-current') {
			$versions = ['sv-1'];
		}

		return $this->stored(data: ['uuid' => $uuid, 'name' => $uuid, 'standardVersions' => $versions]);
	}//end module()

	/**
	 * The preview counts the overdue module and saves nothing.
	 *
	 * @return void
	 */
	public function testThePreviewCountsAndSavesNothing(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');
		[$container, $settings] = $this->doubles(objects: $objects);
		$logger = $this->createMock(type: LoggerInterface::class);

		$results = (new ModuleStandardsPreview(container: $container, settingsService: $settings, logger: $logger))->bulkSyncModuleStandards();

		$this->assertSame(expected: 1, actual: $results['modulesUpdated']);
		$this->assertSame(expected: 1, actual: $results['modulesAlreadyUpToDate']);
		$this->assertSame(expected: 'm-overdue', actual: $results['samples']['modulesUpdated'][0]['uuid']);
	}//end testThePreviewCountsAndSavesNothing()

	/**
	 * The bulk sync itself still saves the overdue module.
	 *
	 * @return void
	 */
	public function testTheBulkSyncSavesTheOverdueModule(): void {
		$objects = $this->createMock(type: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(fn (array $object): ObjectEntity => $this->stored(data: $object));
		[$container, $settings] = $this->doubles(objects: $objects);
		$logger = $this->createMock(type: LoggerInterface::class);

		$results = (new ModuleComplianceService(container: $container, settingsService: $settings, logger: $logger))->bulkSyncModuleStandards();

		$this->assertSame(expected: 1, actual: $results['modulesUpdated']);
	}//end testTheBulkSyncSavesTheOverdueModule()
}//end class
