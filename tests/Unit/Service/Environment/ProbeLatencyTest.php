<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\ProbeLatency;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The answer time is taken only from a transfer that got a response.
 */
#[CoversClass(ProbeLatency::class)]
class ProbeLatencyTest extends TestCase {

	/**
	 * Transfer statistics as the HTTP client hands them over.
	 *
	 * @param bool  $response Whether the transfer got a response.
	 * @param float $seconds  The transfer time in seconds.
	 *
	 * @return object The statistics.
	 */
	private static function stats(bool $response, float $seconds): object {
		return new class($response, $seconds) {
			public function __construct(private bool $response, private float $seconds) {
			}

			public function hasResponse(): bool {
				return $this->response;
			}

			public function getTransferTime(): float {
				return $this->seconds;
			}
		};
	}

	public function testAnAnsweredTransferRecordsItsTimeInMilliseconds(): void {
		$latency = new ProbeLatency();
		$latency->record(self::stats(true, 0.2346));
		self::assertSame(235, $latency->millis);
	}

	public function testATransferWithoutAResponseRecordsNoTime(): void {
		$latency = new ProbeLatency();
		$latency->record(self::stats(false, 3.0));
		self::assertNull($latency->millis);
	}

	public function testStatisticsWithoutATransferTimeRecordNoTime(): void {
		$latency = new ProbeLatency();
		$latency->record(new \stdClass());
		self::assertNull($latency->millis);
	}
}
