<?php

/**
 * Tests for the server-sent progress stream of a long admin operation.
 *
 * Covers ProgressEventStream, the ProgressStreamRun state it keeps and the
 * ProgressStreamResponse that sends it.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-admin-controller/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ProgressEventStream;
use OCA\Stackiq\Controller\ProgressStreamResponse;
use OCA\Stackiq\Kernel\Contracts\ProgressTrackerInterface;
use OCP\AppFramework\Http\Response;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;
use RuntimeException;

/**
 * ProgressEventStream and ProgressStreamResponse.
 */
class ProgressEventStreamTest extends TestCase {

	/**
	 * Run the stream for an operation and return what it sent.
	 *
	 * @param ProgressTrackerInterface $tracker The progress tracker
	 * @param LoggerInterface|null     $logger  The logger, or a dummy
	 *
	 * @return string
	 */
	private function streamed(ProgressTrackerInterface $tracker, ?LoggerInterface $logger = null): string {
		$stream = new ProgressEventStream(progressTracker: $tracker, logger: ($logger ?? $this->createMock(LoggerInterface::class)));
		ob_start();
		$stream->stream(operationId: 'op-1');

		return (string)ob_get_clean();
	}//end streamed()

	/**
	 * A completed operation sends its progress, a completed event and the close event.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	public function testACompletedOperationSendsProgressCompletedAndClose(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->expects($this->once())->method('getProgress')->with('op-1')->willReturn(['phase' => 'completed', 'done' => 3]);

		$this->assertSame(
			"event: progress\ndata: {\"phase\":\"completed\",\"done\":3}\n\n"
			."event: completed\ndata: {\"phase\":\"completed\",\"done\":3}\n\n"
			."event: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$this->streamed(tracker: $tracker)
		);
	}//end testACompletedOperationSendsProgressCompletedAndClose()

	/**
	 * A running operation sends its progress and a heartbeat on the first poll, and nothing again while unchanged.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	public function testARunningOperationSendsProgressOnceAndAHeartbeat(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->method('getProgress')->willReturnOnConsecutiveCalls(
			['phase' => 'running', 'done' => 1],
			['phase' => 'running', 'done' => 2],
			['phase' => 'running', 'done' => 2],
			null
		);

		$out = $this->streamed(tracker: $tracker);

		preg_match_all('/^event: (\w+)$/m', $out, $events);
		$this->assertSame(
			['progress', 'heartbeat', 'progress', 'error', 'close'],
			$events[1],
			'a heartbeat on the first poll only (every tenth after), and an unchanged progress is not sent again'
		);
		$this->assertStringContainsString("data: {\"phase\":\"running\",\"done\":2}\n\n", $out);
		$this->assertStringEndsWith(
			"event: error\ndata: {\"error\":\"Operation not found\"}\n\nevent: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$out
		);
	}//end testARunningOperationSendsProgressOnceAndAHeartbeat()

	/**
	 * A tracker failure is logged, sent as an error event, and closes the stream; data is JSON with HTML hexed.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	public function testATrackerFailureIsLoggedAndSentAsAnError(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->method('getProgress')->willThrowException(new RuntimeException('<b>cache</b> down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with(
			'Progress streaming error',
			['operation_id' => 'op-1', 'error' => '<b>cache</b> down']
		);

		$this->assertSame(
			"event: error\ndata: {\"error\":\"\\u003Cb\\u003Ecache\\u003C\\/b\\u003E down\"}\n\n"
			."event: close\ndata: {\"reason\":\"Stream ended\"}\n\n",
			$this->streamed(tracker: $tracker, logger: $logger)
		);
	}//end testATrackerFailureIsLoggedAndSentAsAnError()

	/**
	 * The response is an uncached event stream whose body is the streamed events.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	public function testTheResponseStreamsTheEventsWithEventStreamHeaders(): void {
		$tracker = $this->createMock(ProgressTrackerInterface::class);
		$tracker->method('getProgress')->willReturn(null);
		$response = new ProgressStreamResponse(
			operationId: 'op-1',
			stream: new ProgressEventStream(progressTracker: $tracker, logger: $this->createMock(LoggerInterface::class))
		);

		// getHeaders() needs a running server for its defaults; read what the response itself added.
		$headers = (new ReflectionProperty(Response::class, 'headers'))->getValue($response);
		$this->assertSame('text/event-stream', $headers['Content-Type']);
		$this->assertSame('no-cache', $headers['Cache-Control']);
		$this->assertSame('keep-alive', $headers['Connection']);
		$this->assertSame('Cache-Control', $headers['Access-Control-Allow-Headers']);

		// render() drops the innermost output buffer first; the outer one catches the events.
		ob_start();
		ob_start();
		$body = $response->render();
		$out = (string)ob_get_clean();
		ob_implicit_flush(false);

		$this->assertSame('', $body);
		$this->assertStringStartsWith("event: error\ndata: {\"error\":\"Operation not found\"}", $out);
	}//end testTheResponseStreamsTheEventsWithEventStreamHeaders()
}//end class
