<?php

/**
 * Tests the progress-tracking lifecycle: start, update, record errors, complete, read back.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/progress-tracking/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ProgressTracker;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * One tracker on a shared in-memory cache, with a logger that records its calls.
 */
class ProgressTrackerLifecycleTest extends TestCase {

	/**
	 * The shared cache contents.
	 *
	 * @var array<string, mixed>
	 */
	private array $cacheData = [];

	/**
	 * Calls the logger received, as [level, message, context].
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $logged = [];

	/**
	 * Build a tracker on the shared cache.
	 *
	 * @return ProgressTracker The tracker.
	 */
	private function tracker(): ProgressTracker {
		$cache = $this->createMock(ICache::class);
		$cache->method('get')->willReturnCallback(fn ($key) => $this->cacheData[$key] ?? null);
		$cache->method('set')->willReturnCallback(
			function ($key, $value, $ttl = 0): bool {
				$this->cacheData[$key] = $value;
				return true;
			}
		);
		$cache->method('remove')->willReturnCallback(
			function ($key): bool {
				unset($this->cacheData[$key]);
				return true;
			}
		);
		$factory = $this->createMock(ICacheFactory::class);
		$factory->method('createDistributed')->willReturn($cache);
		$factory->method('isAvailable')->willReturn(true);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['info', 'warning', 'error', 'debug'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, $message, $context];
				}
			);
		}

		return new ProgressTracker(
			cacheFactory: $factory,
			userSession: $this->createMock(IUserSession::class),
			logger: $logger,
			config: $this->createConfiguredMock(IConfig::class, ['getSystemValueString' => '\\OC\\Memcache\\Redis']),
			appConfig: $this->createMock(IAppConfig::class)
		);
	}//end tracker()

	/**
	 * Levels of the log entries recorded so far.
	 *
	 * @return array<int, string> The levels.
	 */
	private function levels(): array {
		return array_column($this->logged, 0);
	}//end levels()

	/**
	 * A new operation gets a typed id and starts initializing with the given total.
	 *
	 * @return void
	 */
	public function testNewOperationReceivesAUniqueIdAndInitialState(): void {
		$tracker = $this->tracker();
		$id = $tracker->startOperation('import', ['total_items' => 42]);
		$other = $this->tracker()->startOperation('import');

		$this->assertMatchesRegularExpression('/^import_[0-9a-f.]+$/', $id);
		$this->assertNotSame($id, $other);
		$progress = $tracker->getProgress();
		$this->assertSame('initializing', $progress['phase']);
		$this->assertSame(42, $progress['total_items']);
		$this->assertSame(0, $progress['processed_items']);
		$this->assertEqualsWithDelta(time(), $progress['start_time'], 2);
	}//end testNewOperationReceivesAUniqueIdAndInitialState()

	/**
	 * The initial snapshot is persisted in the shared store before startOperation returns.
	 *
	 * @return void
	 */
	public function testInitialSnapshotIsPersistedImmediately(): void {
		$id = $this->tracker()->startOperation('export');

		$stored = $this->tracker()->getProgress($id);
		$this->assertNotNull($stored);
		$this->assertSame($id, $stored['operation_id']);
		$this->assertSame('initializing', $stored['phase']);
	}//end testInitialSnapshotIsPersistedImmediately()

	/**
	 * An unknown phase changes nothing and logs a warning naming it.
	 *
	 * @return void
	 */
	public function testUnknownPhaseIsRejected(): void {
		$tracker = $this->tracker();
		$tracker->startOperation('import');
		$tracker->setPhase('not-a-real-phase');

		$this->assertSame('initializing', $tracker->getProgress()['phase']);
		$this->assertContains(['warning', 'Unknown progress phase', ['phase' => 'not-a-real-phase']], $this->logged);
	}//end testUnknownPhaseIsRejected()

	/**
	 * incrementProgress advances the counter by one and names the current item.
	 *
	 * @return void
	 */
	public function testIncrementProgressAdvancesByOne(): void {
		$tracker = $this->tracker();
		$tracker->startOperation('import', ['total_items' => 10]);
		$tracker->updateProgress(processedItems: 5);
		$tracker->incrementProgress('Element-X', 'element');

		$progress = $tracker->getProgress();
		$this->assertSame(6, $progress['processed_items']);
		$this->assertSame('Element-X', $progress['current_item_name']);
		$this->assertSame('element', $progress['current_item_type']);
	}//end testIncrementProgressAdvancesByOne()

	/**
	 * updateStatistics merges into the existing map instead of replacing it.
	 *
	 * @return void
	 */
	public function testStatisticsAreMergedNotReplaced(): void {
		$tracker = $this->tracker();
		$tracker->startOperation('import', ['statistics' => ['elements' => 10]]);
		$tracker->updateStatistics(['relationships' => 5]);

		$this->assertSame(['elements' => 10, 'relationships' => 5], $tracker->getProgress()['statistics']);
	}//end testStatisticsAreMergedNotReplaced()

	/**
	 * An error is recorded with its context, persisted and logged at error level.
	 *
	 * @return void
	 */
	public function testErrorIsRecordedAndLogged(): void {
		$tracker = $this->tracker();
		$id = $tracker->startOperation('import');
		$tracker->addError('Parse failed', ['file' => 'a.xml']);

		$errors = $tracker->getProgress()['errors'];
		$this->assertCount(1, $errors);
		$this->assertSame('Parse failed', $errors[0]['message']);
		$this->assertSame(['file' => 'a.xml'], $errors[0]['context']);
		$this->assertSame('Parse failed', $this->tracker()->getProgress($id)['errors'][0]['message']);
		$this->assertContains(
			['error', 'Progress tracking error', ['operation_id' => $id, 'message' => 'Parse failed', 'context' => ['file' => 'a.xml']]],
			$this->logged
		);
	}//end testErrorIsRecordedAndLogged()

	/**
	 * A warning is recorded without an error-level log entry and does not stop the operation.
	 *
	 * @return void
	 */
	public function testWarningIsRecordedWithoutLoggingAnError(): void {
		$tracker = $this->tracker();
		$tracker->startOperation('import');
		$tracker->addWarning('Odd element', ['id' => 7]);

		$progress = $tracker->getProgress();
		$this->assertSame('Odd element', $progress['warnings'][0]['message']);
		$this->assertSame('running', $progress['status']);
		$this->assertNotContains('error', $this->levels());
	}//end testWarningIsRecordedWithoutLoggingAnError()

	/**
	 * Completion forces 100 percent, merges final statistics and logs duration.
	 *
	 * @return void
	 */
	public function testCompletionForcesFullPercentageAndMergesFinalStatistics(): void {
		$tracker = $this->tracker();
		$id = $tracker->startOperation('import', ['total_items' => 20, 'statistics' => ['processed' => 10]]);
		$tracker->updateProgress(processedItems: 5);
		$tracker->completeOperation(['skipped' => 2]);

		$progress = $tracker->getProgress();
		$this->assertSame('completed', $progress['phase']);
		$this->assertSame(100, $progress['percentage']);
		$this->assertSame(20, $progress['processed_items']);
		$this->assertSame(['processed' => 10, 'skipped' => 2], $progress['statistics']);
		$this->assertNotNull($progress['estimated_completion']);
		$completed = array_values(array_filter($this->logged, fn (array $l) => $l[1] === 'Operation completed'));
		$this->assertCount(1, $completed);
		$this->assertSame('info', $completed[0][0]);
		$this->assertSame($id, $completed[0][2]['operation_id']);
		$this->assertArrayHasKey('duration', $completed[0][2]);
	}//end testCompletionForcesFullPercentageAndMergesFinalStatistics()

	/**
	 * Reading without an id returns the active operation; an unknown id returns null.
	 *
	 * @return void
	 */
	public function testSnapshotsForActiveOperationAndUnknownId(): void {
		$fresh = $this->tracker();
		$this->assertNull($fresh->getProgress());
		$this->assertNull($fresh->getProgress('does-not-exist'));

		$id = $fresh->startOperation('import');
		$this->assertSame($id, $fresh->getProgress()['operation_id']);
		$this->assertNull($fresh->getProgress('does-not-exist'));
	}//end testSnapshotsForActiveOperationAndUnknownId()

	/**
	 * Cleanup only logs: stored entries expire on their own and are not dropped by hand.
	 *
	 * @return void
	 */
	public function testCleanupLeavesStoredProgressInPlace(): void {
		$tracker = $this->tracker();
		$id = $tracker->startOperation('import');
		$tracker->cleanupOldProgress(3600);

		$this->assertNotNull($this->tracker()->getProgress($id));
		$this->assertContains(['debug', 'Progress cleanup requested; stored entries expire on their own', ['max_age' => 3600]], $this->logged);
	}//end testCleanupLeavesStoredProgressInPlace()
}//end class
