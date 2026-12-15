<?php

/**
 * Federation Sync Background Job.
 *
 * Scheduled job that announces this instance to the directory and (once the
 * peer-pull leg lands) pulls subscribed peers. Delegates all work to
 * FederationService, which no-ops cleanly when OpenCatalogi is unavailable or
 * federation is disabled — so the job is always safe to run.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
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

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Kernel\Contracts\FederationConfigInterface;
use OCA\Stackiq\Kernel\Contracts\FederationServiceInterface;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Scheduled federation announce/pull job.
 */
class FederationSyncJob extends TimedJob {
	/**
	 * Constructor.
	 *
	 * @param ITimeFactory $timeFactory The time factory for scheduling.
	 * @param FederationServiceInterface $federation The federation service.
	 * @param FederationConfigInterface $config The federation config (interval).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		private readonly FederationServiceInterface $federation,
		FederationConfigInterface $config,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: $config->getSyncInterval());
	}//end __construct()

	/**
	 * Run the federation pass (announce; peer-pull lands with the OR predicate fix).
	 *
	 * @param mixed $argument Job arguments (not used).
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @spec                                          openspec/specs/federated-catalog-sync/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		if ($this->federation->isAvailable() === false) {
			$this->logger->info('[FederationSyncJob] OpenCatalogi unavailable, skipping run');
			return;
		}

		try {
			$this->announceAndPull();
		} catch (\Throwable $e) {
			$this->logger->error(
				'[FederationSyncJob] Fatal error during federation pass — cron pass protected',
				['error' => $e->getMessage(), 'file' => $e->getFile(), 'line' => $e->getLine()]
			);
		}
	}//end run()

	/**
	 * Announce this catalogue, then pull every subscribed peer.
	 *
	 * @return void
	 */
	private function announceAndPull(): void {
		$result = $this->federation->announce();
		$this->logger->info('[FederationSyncJob] Announce pass complete', ['result' => $result]);

		// Pull subscribed peers (each peer is isolated — one unreachable
		// peer cannot block the rest; failures mark mirrors stale, never
		// silently delete them).
		$pull = $this->federation->pullAllPeers();
		$this->logger->info('[FederationSyncJob] Peer-pull pass complete', ['result' => $pull]);
	}//end announceAndPull()
}//end class
