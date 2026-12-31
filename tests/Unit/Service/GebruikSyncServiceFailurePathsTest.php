<?php

/**
 * Tests for the failure paths of GebruikSyncService the other suites leave
 * open: a gebruik object that cannot be read, and an AMEF element search
 * that throws for one id.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\Stackiq\Service\GebruikSyncService;
use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;
use OCA\Stackiq\Service\GebruikStatusDates;

/**
 * Pins how GebruikSyncService reports a gebruik it cannot process.
 */
#[CoversClass(\OCA\Stackiq\Service\GebruikSyncService::class)]
#[UsesClass(GebruikStatusDates::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchSelection::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchBounds::class)]
final class GebruikSyncServiceFailurePathsTest extends TestCase {

	/**
	 * Records every log call as [level, message, context].
	 *
	 * @var AbstractLogger
	 */
	private AbstractLogger $logger;

	/**
	 * Set up the logger spy.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->logger = new class extends AbstractLogger {
			/**
			 * The log calls.
			 *
			 * @var array<int, array{0: string, 1: string, 2: array}>
			 */
			public array $records = [];

			/**
			 * Record one log call.
			 *
			 * @param mixed              $level   The level.
			 * @param string|\Stringable $message The message.
			 * @param array              $context The context.
			 *
			 * @return void
			 */
			public function log($level, string|\Stringable $message, array $context = []): void {
				$this->records[] = [(string)$level, (string)$message, $context];
			}
		};
	}//end setUp()

	/**
	 * The records at one level.
	 *
	 * @param string $level The level.
	 *
	 * @return array<int, array{0: string, 1: string, 2: array}>
	 */
	private function at(string $level): array {
		return array_values(array_filter($this->logger->records, fn (array $record): bool => $record[0] === $level));
	}//end at()

	/**
	 * A gebruik object that cannot be read is reported in the stats and logged as an error.
	 *
	 * @return void
	 */
	public function testAnUnreadableGebruikIsReportedAndLogged(): void {
		$gebruik = $this->createMock(ObjectEntity::class);
		$gebruik->method('getUuid')->willReturn('g-1');
		$gebruik->method('getObject')->willThrowException(new \RuntimeException('broken object'));

		$service = new GebruikSyncService(
			$this->logger,
			$this->createMock(SettingsService::class),
			objectService: $this->createMock(ObjectServiceInterface::class),
		);

		$stats = $service->processSpecificGebruik($gebruik);

		$this->assertSame('g-1', $stats['gebruikId']);
		$this->assertSame(['broken object'], $stats['errors']);
		$this->assertSame(0, $stats['amefElementsProcessed']);
		$this->assertFalse($stats['statusUpdated']);
		$this->assertArrayNotHasKey('endTime', $stats);
		$errors = $this->at('error');
		$this->assertCount(1, $errors);
		$this->assertSame('GEBRUIK PROCESSING ERROR', $errors[0][1]);
		$this->assertSame('g-1', $errors[0][2]['gebruikId']);
		$this->assertSame('broken object', $errors[0][2]['exception']);
	}//end testAnUnreadableGebruikIsReportedAndLogged()

	/**
	 * A search that throws for one id is logged with that id and the other ids are still searched.
	 *
	 * @return void
	 */
	public function testAFailingElementSearchIsLoggedAndTheOtherIdsStillSearched(): void {
		$settings = $this->createMock(SettingsService::class);
		$settings->method('getVoorzieningenConfig')->willReturn(['amef_register' => '7', 'element_schema' => '8']);

		$searched = [];
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->method('searchObjects')->willReturnCallback(
			function (array $query = [], bool $rbac = true, bool $multitenancy = true, ?array $ids = null) use (&$searched): array {
				// The id travels as the selection where OpenRegister takes one, else in the query.
				$id = $ids[0] ?? $query['id'];
				$searched[] = $id;
				if ($id === 'r-1') {
					throw new \RuntimeException('search broke');
				}

				return [];
			}
		);

		$gebruik = $this->createMock(ObjectEntity::class);
		$gebruik->method('getUuid')->willReturn('g-1');
		$gebruik->method('getObject')->willReturn(['usedForReferenceComponents' => [['id' => 'r-1'], ['id' => 'r-2']]]);

		$service = new GebruikSyncService($this->logger, $settings, objectService: $objectService);
		$stats = $service->processSpecificGebruik($gebruik);

		$this->assertSame(['r-1', 'r-2'], $searched);
		$this->assertSame([], $stats['errors']);
		$this->assertSame(0, $stats['amefElementsProcessed']);
		$warnings = array_values(array_filter($this->at('warning'), fn (array $record): bool => $record[1] === 'Failed to search for AMEF element'));
		$this->assertSame([['warning', 'Failed to search for AMEF element', ['app' => 'stackiq', 'id' => 'r-1', 'error' => 'search broke']]], $warnings);
	}//end testAFailingElementSearchIsLoggedAndTheOtherIdsStillSearched()
}//end class
