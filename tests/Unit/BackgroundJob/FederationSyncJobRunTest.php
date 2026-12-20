<?php

/**
 * Unit tests for the federation sync job's run pass.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/federated-catalog-sync/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\FederationSyncJob;
use OCA\Stackiq\Kernel\Contracts\FederationConfigInterface;
use OCA\Stackiq\Kernel\Contracts\FederationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;
use RuntimeException;

/**
 * Tests FederationSyncJob::run(): announce, then pull every subscribed peer.
 */
#[CoversClass(FederationSyncJob::class)]
final class FederationSyncJobRunTest extends TestCase {

	/**
	 * The federation service the job delegates to.
	 *
	 * @var FederationServiceInterface&MockObject
	 */
	private FederationServiceInterface&MockObject $federation;

	/**
	 * The logger the job reports to.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Build the mocks.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->federation = $this->createMock(FederationServiceInterface::class);
		$this->logger     = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * Run the job once.
	 *
	 * @return void
	 */
	private function runJob(): void {
		$config = $this->createMock(FederationConfigInterface::class);
		$config->method('getSyncInterval')->willReturn(3600);
		$job = new FederationSyncJob($this->createMock(ITimeFactory::class), $this->federation, $config, $this->logger);

		(new ReflectionMethod($job, 'run'))->invoke($job, null);
	}//end runJob()

	/**
	 * A reachable run announces and then pulls all peers.
	 *
	 * @return void
	 */
	public function testARunAnnouncesThenPullsEverySubscribedPeer(): void {
		$order = [];
		$this->federation->method('isAvailable')->willReturn(true);
		$this->federation->expects($this->once())->method('announce')->willReturnCallback(
			function () use (&$order): array {
				$order[] = 'announce';
				return ['announced' => true];
			}
		);
		$this->federation->expects($this->once())->method('pullAllPeers')->willReturnCallback(
			function () use (&$order): array {
				$order[] = 'pull';
				return ['pulled' => 2];
			}
		);
		$this->logger->expects($this->exactly(2))->method('info');
		$this->logger->expects($this->never())->method('error');

		$this->runJob();

		$this->assertSame(['announce', 'pull'], $order);
	}//end testARunAnnouncesThenPullsEverySubscribedPeer()

	/**
	 * Without OpenCatalogi the run does nothing.
	 *
	 * @return void
	 */
	public function testARunIsSkippedWhenOpenCatalogiIsUnavailable(): void {
		$this->federation->method('isAvailable')->willReturn(false);
		$this->federation->expects($this->never())->method('announce');
		$this->federation->expects($this->never())->method('pullAllPeers');
		$this->logger->expects($this->once())->method('info')->with($this->stringContains('unavailable'));

		$this->runJob();
	}//end testARunIsSkippedWhenOpenCatalogiIsUnavailable()

	/**
	 * A failing pass is logged and never reaches the cron runner.
	 *
	 * @return void
	 */
	public function testAFailingPassIsLoggedAndDoesNotEscape(): void {
		$this->federation->method('isAvailable')->willReturn(true);
		$this->federation->method('announce')->willThrowException(new RuntimeException('peer down'));
		$this->federation->expects($this->never())->method('pullAllPeers');
		$this->logger->expects($this->once())->method('error')->with(
			$this->stringContains('Fatal error'),
			$this->callback(static fn (array $ctx): bool => $ctx['error'] === 'peer down')
		);

		$this->runJob();
	}//end testAFailingPassIsLoggedAndDoesNotEscape()
}//end class
