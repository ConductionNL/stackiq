<?php

/**
 * Factories for the background jobs
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Kernel\Contracts\EolSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\FederationConfigInterface;
use OCA\Stackiq\Kernel\Contracts\FederationServiceInterface;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the background jobs whose constructor arguments are wired by hand.
 *
 * @category BackgroundJob
 * @package  OCA\Stackiq\BackgroundJob
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class JobRegistrar {

	/**
	 * Register the background jobs that need a hand-built factory
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		(new SyncJobRegistrar())->register(context: $context);

		$context->registerService(
			FederationSyncJob::class,
			function ($container) {
				return self::federationSyncJob(container: $container);
			}
		);

		$context->registerService(
			EolSyncJob::class,
			function ($container) {
				return self::eolSyncJob(container: $container);
			}
		);
	}//end register()

	/**
	 * Build the federation sync job.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return FederationSyncJob The job.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function federationSyncJob(ContainerInterface $container): FederationSyncJob {
		return new FederationSyncJob(
			timeFactory: $container->get('OCP\AppFramework\Utility\ITimeFactory'),
			federation: $container->get(FederationServiceInterface::class),
			config: $container->get(FederationConfigInterface::class),
			logger: $container->get(LoggerInterface::class)
		);
	}//end federationSyncJob()

	/**
	 * Build the end-of-life sync job.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return EolSyncJob The job.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function eolSyncJob(ContainerInterface $container): EolSyncJob {
		return new EolSyncJob(
			timeFactory: $container->get('OCP\AppFramework\Utility\ITimeFactory'),
			eolSyncService: $container->get(EolSyncServiceInterface::class),
			logger: $container->get(LoggerInterface::class)
		);
	}//end eolSyncJob()
}//end class
