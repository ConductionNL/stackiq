<?php

/**
 * Factories for the contact sync and contract status background jobs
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

use OCA\Stackiq\Kernel\Contracts\ContractStatusServiceInterface;
use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Service\Contactpersoon\ContactsUidLink;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Registers the hand-wired organisation contact sync and contract status jobs.
 *
 * @category BackgroundJob
 * @package  OCA\Stackiq\BackgroundJob
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class SyncJobRegistrar {

	/**
	 * Register the organisation contact sync job and the contract status job
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function register(IRegistrationContext $context): void {
		// Register background job for organization contact synchronization.
		$context->registerService(
			OrganizationContactSyncJob::class,
			function ($container) {
				return self::contactSyncJob(container: $container);
			}
		);

		$context->registerService(
			ContractStatusJob::class,
			function ($container) {
				return self::contractStatusJob(container: $container);
			}
		);
	}//end register()
	/**
	 * Build the organisation contact sync job with its run.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return OrganizationContactSyncJob The job.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function contactSyncJob(ContainerInterface $container): OrganizationContactSyncJob {
		$timeFactory = $container->get('OCP\AppFramework\Utility\ITimeFactory');
		$sync        = new OrganizationContactSyncRun(
			orgSyncService: $container->get(OrganizationSyncServiceInterface::class),
			contactSync: $container->get(StackiqContactSyncServiceInterface::class),
			settingsService: $container->get(SettingsServiceInterface::class),
			cronjobSettings: $container->get(CronjobSettingsInterface::class),
			appManager: $container->get(IAppManager::class),
			logger: $container->get(LoggerInterface::class),
			links: new ContactsUidLink(profiles: $container->get('OCA\Stackiq\Service\Organisation\OrganisationProfileWriter'))
		);
		return new OrganizationContactSyncJob(timeFactory: $timeFactory, sync: $sync);
	}//end contactSyncJob()

	/**
	 * Build the contract status job.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ContractStatusJob The job.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function contractStatusJob(ContainerInterface $container): ContractStatusJob {
		return new ContractStatusJob(
			timeFactory: $container->get('OCP\AppFramework\Utility\ITimeFactory'),
			statusService: $container->get(ContractStatusServiceInterface::class),
			appManager: $container->get(IAppManager::class),
			logger: $container->get(LoggerInterface::class)
		);
	}//end contractStatusJob()
}//end class
