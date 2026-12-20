<?php

/**
 * Unit tests for OrganizationContactSyncRun: the switch, a failing link refresh
 * and a missing object service.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\BackgroundJob;

use OCA\Stackiq\BackgroundJob\OrganizationContactSyncRun;
use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\StackiqContactSyncServiceInterface;
use OCA\Stackiq\Kernel\OrganizationContactSyncSchedule;
use OCA\Stackiq\Service\Contactpersoon\ContactsUidLink;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The scheduled organisation and contact sync pass.
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 */
#[CoversClass(OrganizationContactSyncRun::class)]
#[UsesClass(ContactsUidLink::class)]
final class OrganizationContactSyncRunTest extends TestCase {

	/**
	 * The organisation sync double.
	 *
	 * @var OrganizationSyncServiceInterface&MockObject
	 */
	private OrganizationSyncServiceInterface&MockObject $orgSync;

	/**
	 * The contacts sync double.
	 *
	 * @var StackiqContactSyncServiceInterface&MockObject
	 */
	private StackiqContactSyncServiceInterface&MockObject $contacts;

	/**
	 * The register config double.
	 *
	 * @var RegisterConfigReaderInterface&MockObject
	 */
	private RegisterConfigReaderInterface&MockObject $settings;

	/**
	 * The cronjob settings double.
	 *
	 * @var CronjobSettingsInterface&MockObject
	 */
	private CronjobSettingsInterface&MockObject $cronjobs;

	/**
	 * The logger double.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * Set up the doubles.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->orgSync  = $this->createMock(OrganizationSyncServiceInterface::class);
		$this->contacts = $this->createMock(StackiqContactSyncServiceInterface::class);
		$this->settings = $this->createMock(RegisterConfigReaderInterface::class);
		$this->cronjobs = $this->createMock(CronjobSettingsInterface::class);
		$this->logger   = $this->createMock(LoggerInterface::class);
	}//end setUp()

	/**
	 * The run under test.
	 *
	 * @param array<int, string> $installedApps The installed apps.
	 *
	 * @return OrganizationContactSyncRun
	 */
	private function syncRun(array $installedApps = ['openregister', 'contacts']): OrganizationContactSyncRun {
		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('getInstalledApps')->willReturn($installedApps);

		return new OrganizationContactSyncRun(
			orgSyncService: $this->orgSync,
			contactSync: $this->contacts,
			settingsService: $this->settings,
			cronjobSettings: $this->cronjobs,
			appManager: $appManager,
			logger: $this->logger,
			links: new ContactsUidLink()
		);
	}//end syncRun()

	/**
	 * Without OpenRegister the run stops before it reads the switch.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterNothingRuns(): void {
		$this->cronjobs->expects($this->never())->method('isCronjobEnabled');
		$this->orgSync->expects($this->never())->method('performScheduledSync');
		$this->logger->expects($this->once())->method('info')
			->with('[OrganizationContactSyncJob] OpenRegister not installed, skipping sync');

		$this->syncRun(installedApps: ['contacts'])->run();
	}//end testWithoutOpenRegisterNothingRuns()

	/**
	 * A job switched off in the cronjob settings neither syncs nor refreshes links.
	 *
	 * @return void
	 */
	public function testSwitchedOffJobDoesNothing(): void {
		$this->cronjobs->expects($this->once())->method('isCronjobEnabled')
			->with(OrganizationContactSyncSchedule::JOB_ID)->willReturn(false);
		$this->orgSync->expects($this->never())->method('performScheduledSync');
		$this->contacts->expects($this->never())->method('isAvailable');
		$this->logger->expects($this->once())->method('info')
			->with('[OrganizationContactSyncJob] Switched off in the cronjob settings, skipping sync');

		$this->syncRun()->run();
	}//end testSwitchedOffJobDoesNothing()

	/**
	 * A link refresh that fails as a whole is logged and does not escape the cron pass.
	 *
	 * @return void
	 */
	public function testFailingLinkRefreshIsLoggedAndContained(): void {
		$this->cronjobs->method('isCronjobEnabled')->willReturn(true);
		$this->orgSync->expects($this->once())->method('performScheduledSync')->willReturn([]);
		$this->contacts->method('isAvailable')->willThrowException(new RuntimeException('dav down'));
		$this->logger->expects($this->once())->method('error')->with(
			'[OrganizationContactSyncJob] Fatal error during contactsUid link refresh — cron pass protected',
			$this->callback(static fn (array $context): bool => $context['error'] === 'dav down'
				&& isset($context['file'], $context['line']) === true)
		);

		$this->syncRun()->run();
	}//end testFailingLinkRefreshIsLoggedAndContained()

	/**
	 * Without an object service the refresh reads no schema and stops quietly.
	 *
	 * @return void
	 */
	public function testMissingObjectServiceSkipsTheRefresh(): void {
		$this->cronjobs->method('isCronjobEnabled')->willReturn(true);
		$this->contacts->method('isAvailable')->willReturn(true);
		$this->settings->method('getVoorzieningenRegisterId')->willReturn(5);
		$this->settings->expects($this->once())->method('getObjectService')->willReturn(null);
		$this->settings->expects($this->never())->method('getSchemaIdForObjectType');
		$this->logger->expects($this->never())->method('error');

		$this->syncRun()->run();
	}//end testMissingObjectServiceSkipsTheRefresh()
}//end class
