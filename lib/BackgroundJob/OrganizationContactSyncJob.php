<?php

/**
 * Organization Contact Synchronization Background Job
 *
 * This file contains the background job class for synchronizing organizations and contact persons
 * between Stackiq objects and OpenRegister entities.
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: 1.0.0
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Kernel\OrganizationContactSyncSchedule;
use OCA\Stackiq\Service\Contactpersoon\ContactsUidLink;
use OCA\Stackiq\Service\Contactpersoon\SystemContactWrites;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\TimedJob;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Background job for comprehensive organization and contact person synchronization
 *
 * This job runs every 5 minutes to ensure data consistency between Stackiq objects
 * and OpenRegister entities using full sync (all organizations). All business logic is
 * delegated to the OrganizationSyncService.
 *
 * All sync operations use _rbac: false and _multitenancy: false since this is a
 * system-level background job that needs unrestricted access to all objects.
 *
 * @category BackgroundJob
 * @package  OCA\Stackiq\BackgroundJob
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: 1.0.0
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
class OrganizationContactSyncJob extends TimedJob {

	/**
	 * The id this job's switch is stored under in `cronjob_config`.
	 *
	 * @var string
	 */
	public const JOB_ID = OrganizationContactSyncSchedule::JOB_ID;

	/**
	 * How often the job runs, in seconds; the cronjob settings show the same value.
	 *
	 * @var integer
	 */
	public const INTERVAL_SECONDS = OrganizationContactSyncSchedule::INTERVAL_SECONDS;

	/**
	 * The sync and contactsUid link refresh one run performs.
	 *
	 * @var OrganizationContactSyncRun
	 */
	private readonly OrganizationContactSyncRun $sync;

	/**
	 * Constructor for OrganizationContactSyncJob
	 *
	 * @param ITimeFactory $timeFactory The time factory for job scheduling
	 * @param OrganizationSyncServiceInterface $orgSyncService The sync service
	 * @param StackiqContactSyncServiceInterface $contactSync The Nextcloud-Contacts bridge
	 * @param RegisterConfigReaderInterface $settingsService The settings service (register/schema id resolution)
	 * @param CronjobSettingsInterface $cronjobSettings The cronjob settings (whether this job is switched on)
	 * @param IAppManager $appManager The Nextcloud app manager
	 * @param LoggerInterface $logger The logger
	 * @param OrganisationProfileWriter|null $profiles Where an organisation's contactsUid lives once organisations
	 *                                                 resolve to the shared organisation; null keeps it on the organisation.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function __construct(
		ITimeFactory $timeFactory,
		OrganizationSyncServiceInterface $orgSyncService,
		StackiqContactSyncServiceInterface $contactSync,
		RegisterConfigReaderInterface $settingsService,
		CronjobSettingsInterface $cronjobSettings,
		IAppManager $appManager,
		LoggerInterface $logger,
		?OrganisationProfileWriter $profiles = null,
	) {
		parent::__construct(time: $timeFactory);
		$this->setInterval(seconds: self::INTERVAL_SECONDS);
		$this->sync = new OrganizationContactSyncRun(
			orgSyncService: $orgSyncService,
			contactSync: $contactSync,
			settingsService: $settingsService,
			cronjobSettings: $cronjobSettings,
			appManager: $appManager,
			logger: $logger,
			links: new ContactsUidLink(profiles: $profiles)
		);
	}//end __construct()

	/**
	 * Runs the background job
	 *
	 * Delegates organisation/contact synchronisation to the
	 * OrganizationSyncService, then keeps every catalog relationship record's
	 * `contactsUid` link to the Nextcloud addressbook fresh via
	 * StackiqContactSyncService. Per cross-app interface contract #2,
	 * identity lives in Nextcloud Contacts — this job refreshes the link, it
	 * does NOT mirror identity into OpenRegister.
	 *
	 * No user context is needed since all ObjectService calls use _rbac: false.
	 *
	 * @param mixed $argument Job arguments (not used)
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 * @spec                                          openspec/specs/softwarecatalog-contacts-to-nc/spec.md
	 */
	#[Override]
	protected function run($argument): void {
		(new SystemContactWrites())->run(fn () => $this->sync->run());
	}//end run()
}//end class
