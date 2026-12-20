<?php

/**
 * Unit tests for ProgressEventStream.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ProgressEventStream;
use OCA\Stackiq\Kernel\Contracts\ProgressTrackerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The progress stream writes server-sent events until the operation completes, is missing or fails.
 *
 * @spec openspec/specs/settings-admin-controller/spec.md
 */
final class ProgressEventStreamTest extends TestCase {

	/**
	 * Run the stream and return what it wrote.
	 *
	 * @param ProgressTrackerInterface $tracker The progress tracker.
	 * @param LoggerInterface|null     $logger  The logger, a mock when null.
	 *
	 * @return string The event stream.
	 */
	private function streamed(ProgressTrackerInterface $tracker, ?LoggerInterface $logger = null): string {
		$stream = new ProgressEventStream(
			progressTracker: $tracker,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);

		ob_start();
		$stream->stream(operationId: 'op-1');

		return (string)ob_get_clean();
	}//end streamed()

	/**
	 * A missing operation gives an error event and the close event.
	 *
	 * @return void
	 */
	public function testMissingOperationSendsErrorAndCloses(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->expects($this->once())->method('getProgress')->with('op-1')->willReturn(null);

		$this->assertSame(
			"event: error\ndata: {\"error\":\"Operation not found\"}\n\n"
			. "event: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$this->streamed(tracker: $tracker)
		);
	}//end testMissingOperationSendsErrorAndCloses()

	/**
	 * A completed operation gives its progress, the completed event and the close event, without polling again.
	 *
	 * @return void
	 */
	public function testCompletedOperationSendsProgressCompletedAndCloses(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->expects($this->once())->method('getProgress')->willReturn(['phase' => 'completed', 'done' => 3]);

		$this->assertSame(
			"event: progress\ndata: {\"phase\":\"completed\",\"done\":3}\n\n"
			. "event: completed\ndata: {\"phase\":\"completed\",\"done\":3}\n\n"
			. "event: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$this->streamed(tracker: $tracker)
		);
	}//end testCompletedOperationSendsProgressCompletedAndCloses()

	/**
	 * A running operation gets each changed progress once and a heartbeat on the first poll only.
	 *
	 * @return void
	 */
	public function testRunningOperationSendsProgressOnceAndAHeartbeat(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->method('getProgress')->willReturnOnConsecutiveCalls(
			['phase' => 'running', 'note' => '<b>&\'"'],
			['phase' => 'running', 'note' => 'next'],
			['phase' => 'running', 'note' => 'next'],
			null
		);

		$output = $this->streamed(tracker: $tracker);

		$this->assertSame(2, substr_count($output, "event: progress\n"));
		$this->assertStringContainsString('\u003Cb\u003E\u0026\u0027\u0022', $output);
		$this->assertSame(1, substr_count($output, "event: heartbeat\n"));
		$this->assertMatchesRegularExpression('/^event: progress\ndata: [^\n]+\n\nevent: heartbeat\n/', $output);
		$this->assertStringEndsWith(
			"event: error\ndata: {\"error\":\"Operation not found\"}\n\n"
			. "event: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$output
		);
	}//end testRunningOperationSendsProgressOnceAndAHeartbeat()

	/**
	 * A tracker failure is logged and sent as an error event before the stream closes.
	 *
	 * @return void
	 */
	public function testTrackerFailureIsLoggedAndSent(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->method('getProgress')->willThrowException(new RuntimeException('cache down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Progress streaming error',
			['operation_id' => 'op-1', 'error' => 'cache down']
		);

		$this->assertSame(
			"event: error\ndata: {\"error\":\"cache down\"}\n\n"
			. "event: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$this->streamed(tracker: $tracker, logger: $logger)
		);
	}//end testTrackerFailureIsLoggedAndSent()
}//end class
