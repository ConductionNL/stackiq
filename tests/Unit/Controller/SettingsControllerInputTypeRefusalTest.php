<?php

/**
 * Input type refusals of the SettingsController write endpoints.
 *
 * An administrator who sends a value of the wrong type gets a 400 with a
 * plain message, and nothing is written: catalogLocation must be a string,
 * syncTimeWindow a number, and the three role group lists an array.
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

use OCA\Stackiq\Controller\SettingsController;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\EolSyncService;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\ArchiMateImportControl;
use OCA\Stackiq\Service\Settings\CronjobSettings;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\NullLogger;

/**
 * Wrong-typed input is refused before any write.
 */
#[CoversClass(SettingsController::class)]
class SettingsControllerInputTypeRefusalTest extends TestCase {

	/**
	 * Each action, the bad parameters and the message it answers with.
	 *
	 * @return array<string, array{string, array<string, mixed>, string}>
	 */
	public static function refusals(): array {
		return [
			'catalogLocation not a string' => ['updateGeneralConfig', ['catalogLocation' => ['x']], 'catalogLocation must be a string'],
			'syncTimeWindow not a number' => ['updateSyncConfig', ['syncTimeWindow' => 'ten'], 'syncTimeWindow must be a number'],
			'generic groups not a list' => ['setGenericUserGroups', ['groups' => 'admin'], 'groups must be a list of group names'],
			'organisation admin groups not a list' => ['setOrganizationAdminGroups', ['groups' => 'admin'], 'groups must be a list of group names'],
			'super user groups not a list' => ['setSuperUserGroups', ['groups' => 7], 'groups must be a list of group names'],
		];
	}

	/**
	 * A wrong-typed value gets a 400 and reaches no setting writer.
	 *
	 * @param string               $action  Controller action.
	 * @param array<string, mixed> $params  Request parameters.
	 * @param string               $message Expected message.
	 *
	 * @return void
	 */
	#[DataProvider('refusals')]
	public function testWrongTypeIsRefusedWithoutWriting(string $action, array $params, string $message): void {
		$settings   = $this->createMock(SettingsService::class);
		$roleGroups = $this->createMock(RoleGroupSettings::class);
		$cronjobs   = $this->createMock(CronjobSettings::class);
		$appConfig  = $this->createMock(IAppConfig::class);
		$settings->expects($this->never())->method('setCatalogLocation');
		$roleGroups->expects($this->never())->method('updateGenericUserGroups');
		$roleGroups->expects($this->never())->method('updateOrganizationAdminGroups');
		$roleGroups->expects($this->never())->method('updateSuperUserGroups');
		$appConfig->expects($this->never())->method('setValueString');

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('admin');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$groups = $this->createMock(IGroupManager::class);
		$groups->method('isAdmin')->willReturn(true);
		$request = $this->createMock(IRequest::class);
		$request->method('getParams')->willReturn($params);

		$controller = new SettingsController(
			'stackiq',
			$request,
			$appConfig,
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppManager::class),
			$groups,
			$session,
			$settings,
			$cronjobs,
			$this->createMock(OrganizationSyncService::class),
			$this->createMock(ArchiMateService::class),
			$roleGroups,
			$this->createMock(ProgressTracker::class),
			$this->createMock(ArchiMateImportControl::class),
			$this->createMock(EolSyncService::class),
			$this->createMock(EmailSettings::class),
			new NullLogger()
		);

		$response = $controller->$action();

		$this->assertSame(400, $response->getStatus());
		$this->assertSame(['success' => false, 'message' => $message], $response->getData());
	}
}
