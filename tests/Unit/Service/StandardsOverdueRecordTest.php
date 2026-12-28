<?php

/**
 * The stored overdue count of the standards bulk update.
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
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use DateTimeImmutable;
use OCA\Stackiq\Controller\StandardsOverdueController;
use OCA\Stackiq\Service\StandardsOverdueRecord;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\IAppConfig;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

#[CoversClass(\OCA\Stackiq\Service\StandardsOverdueRecord::class)]
#[CoversClass(\OCA\Stackiq\Controller\StandardsOverdueController::class)]
#[UsesClass(\OCA\Stackiq\Service\AppConfigJson::class)]
final class StandardsOverdueRecordTest extends TestCase {

	/**
	 * The stored value.
	 *
	 * @var string
	 */
	private string $stored = '';

	/**
	 * A store whose writes are read back.
	 *
	 * @return StandardsOverdueRecord
	 */
	private function record(): StandardsOverdueRecord {
		$config = $this->createMock(originalClassName: IAppConfig::class);
		$config->method('setValueString')->willReturnCallback(
			function (string $app, string $key, string $value): bool {
				$this->assertSame(expected: StandardsOverdueRecord::CONFIG_KEY, actual: $key);
				$this->stored = $value;
				return true;
			}
		);
		$config->method('getValueString')->willReturnCallback(fn (): string => $this->stored);

		return new StandardsOverdueRecord(config: $config);
	}//end record()

	/**
	 * A dry run keeps the modules it would update as the overdue count.
	 *
	 * @return void
	 */
	public function testADryRunKeepsWhatWouldChange(): void {
		$record = $this->record();

		$this->assertNull(actual: $record->read());

		$stored = $record->recordPreview(
			results: ['modulesUpdated' => 17, 'errors' => []],
			checkedAt: new DateTimeImmutable('2026-11-30T03:00:00+00:00')
		);

		$this->assertSame(expected: ['overdue' => 17, 'checkedAt' => '2026-11-30T03:00:00+00:00'], actual: $stored);
		$this->assertSame(expected: $stored, actual: $record->read());
	}//end testADryRunKeepsWhatWouldChange()

	/**
	 * After Update all only the modules that failed stay overdue.
	 *
	 * @return void
	 */
	public function testARealRunKeepsOnlyTheFailures(): void {
		$record = $this->record();

		$record->recordRun(
			results: ['modulesUpdated' => 17, 'errors' => ['Failed to process module m-1: down']],
			checkedAt: new DateTimeImmutable('2026-11-30T14:00:00+00:00')
		);

		$this->assertSame(expected: 1, actual: $record->read()['overdue']);
	}//end testARealRunKeepsOnlyTheFailures()

	/**
	 * A broken value reads as not counted.
	 *
	 * @return void
	 */
	public function testABrokenValueReadsNull(): void {
		$record = $this->record();

		$this->stored = '{oops';
		$this->assertNull(actual: $record->read());
		$this->stored = '{"overdue":3}';
		$this->assertNull(actual: $record->read());
	}//end testABrokenValueReadsNull()

	/**
	 * The route answers the stored count and is admin-only.
	 *
	 * @return void
	 */
	public function testTheRouteAnswersTheStoredCountToAdminsOnly(): void {
		$controller = new StandardsOverdueController(
			appName: 'stackiq',
			request: $this->createMock(originalClassName: IRequest::class),
			record: $this->record()
		);
		$this->stored = '{"overdue":4,"checkedAt":"2026-11-30T03:00:00+00:00"}';

		$this->assertSame(
			expected: ['success' => true, 'overdue' => ['overdue' => 4, 'checkedAt' => '2026-11-30T03:00:00+00:00']],
			actual: $controller->show()->getData()
		);

		$method = new ReflectionMethod(objectOrMethod: StandardsOverdueController::class, method: 'show');
		$this->assertSame(expected: [], actual: $method->getAttributes(name: NoAdminRequired::class));
		$this->assertSame(expected: [], actual: $method->getAttributes(name: PublicPage::class));
		$this->assertStringNotContainsString(needle: '@NoAdminRequired', haystack: (string) $method->getDocComment());
	}//end testTheRouteAnswersTheStoredCountToAdminsOnly()
}//end class
