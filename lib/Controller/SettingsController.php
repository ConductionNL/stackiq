<?php

/**
 * OpenCatalogi Settings Controller
 *
 * This file contains the controller class for handling settings in the OpenCatalogi application.
 *
 * @category Controller
 * @package  OCA\OpenCatalogi\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git_id>
 *
 * @link https://www.OpenCatalogi.nl
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

namespace OCA\Stackiq\Controller;

use DateTimeImmutable;
use OCA\Stackiq\Service\ArchiMate\LastRoundTripCheck;
use OCA\Stackiq\Service\ArchiMateRoundTripService;
use OCA\Stackiq\Service\StandardsOverdueRecord;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Service\ConfigurationService;
use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Kernel\Contracts\ArchiMateImportControlInterface;
use OCA\Stackiq\Kernel\Contracts\ArchiMateImportServiceInterface;
use OCA\Stackiq\Kernel\Contracts\ArchiMateServiceInterface;
use OCA\Stackiq\Kernel\Contracts\CmdbImportProfileInterface;
use OCA\Stackiq\Kernel\Contracts\ConnectionReportServiceInterface;
use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\EmailSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\EolSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\ModuleComplianceServiceInterface;
use OCA\Stackiq\Kernel\Contracts\OrganisationReportAccessInterface;
use OCA\Stackiq\Kernel\Contracts\OrganizationSyncServiceInterface;
use OCA\Stackiq\Kernel\Contracts\ProgressTrackerInterface;
use OCA\Stackiq\Kernel\Contracts\RoleGroupSettingsInterface;
use OCA\Stackiq\Kernel\Contracts\SettingsServiceInterface;
use OCA\Stackiq\Service\HelperFactory;
use OCA\Stackiq\Service\SyncAccessPolicy;
use OCP\App\IAppManager;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\AppFramework\Http\Response;
use OCP\AppFramework\Http\StreamResponse;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Controller for handling settings-related operations in the OpenCatalogi.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 * @SuppressWarnings(PHPMD.ExcessivePublicCount)
 * @SuppressWarnings(PHPMD.TooManyMethods)
 * @SuppressWarnings(PHPMD.TooManyPublicMethods)
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity)
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.LongVariable)
 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-3
 */
class SettingsController extends Controller {

	/**
	 * The longest loader reason the CMDB mapping endpoint answers, in characters.
	 *
	 * @var int
	 */
	private const REASON_MAX_LENGTH = 500;

	/**
	 * OpenRegister's single-page catch-all route, which serves its migration-pack editor.
	 *
	 * @var string
	 */
	private const OPENREGISTER_PAGE_ROUTE = 'openregister.dashboard.catchAll';

	/**
	 * The OpenRegister object service.
	 *
	 * @var ObjectServiceInterface|null The OpenRegister object service.
	 */
	private $objectService;

	/**
	 * SettingsController constructor.
	 *
	 * @param string $appName The name of the app.
	 * @param IRequest $request The request object.
	 * @param IAppConfig $config The app configuration.
	 * @param ContainerInterface $container The container.
	 * @param IAppManager $appManager The app manager.
	 * @param IGroupManager $groupManager The group manager.
	 * @param IUserSession $userSession The user session.
	 * @param SettingsServiceInterface $settingsService The settings service.
	 * @param CronjobSettingsInterface $cronjobSettings The cronjob configuration.
	 * @param OrganizationSyncServiceInterface $orgSyncSvc The organization sync service.
	 * @param ArchiMateServiceInterface $archiMateService The ArchiMate import/export service.
	 * @param RoleGroupSettingsInterface $roleGroupSettings The role group lists.
	 * @param ProgressTrackerInterface $progressTracker The progress tracking service.
	 * @param ArchiMateImportControlInterface $archiMateImportControl Clears, stops and cancels the ArchiMate import status.
	 * @param EolSyncServiceInterface $eolSyncService The EOL feed sync orchestration service.
	 * @param EmailSettingsInterface $emailSettings The stored e-mail settings and templates.
	 * @param LoggerInterface $logger The logger instance.
	 * @param ConnectionReportServiceInterface|null $connectionReports Asks integriq to look again after an email settings save.
	 * @param CmdbImportProfileInterface|null $cmdbImportProfile The CMDB import profile and packs; null builds the shipped one.
	 * @param IL10N|null $l10n Translations of the CMDB mapping messages.
	 * @param IURLGenerator|null $urlGenerator Builds the link to a CMDB mapping pack's editor in OpenRegister.
	 * @param OrganisationReportAccessInterface|null $organisationAccess Who may export which organisation; resolved from the container when not given.
	 *
	 * @SuppressWarnings(PHPMD.ExcessiveParameterList)
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 * @spec openspec/specs/cmdb-export-import/spec.md#requirement-the-admin-settings-shall-show-the-mapping-the-import-uses-req-cmdb-020
	 */
	public function __construct(
		$appName,
		IRequest $request,
		private readonly IAppConfig $config,
		private readonly ContainerInterface $container,
		private readonly IAppManager $appManager,
		private readonly IGroupManager $groupManager,
		private readonly IUserSession $userSession,
		private readonly SettingsServiceInterface $settingsService,
		private readonly CronjobSettingsInterface $cronjobSettings,
		private readonly OrganizationSyncServiceInterface $orgSyncSvc,
		private readonly ArchiMateServiceInterface $archiMateService,
		private readonly RoleGroupSettingsInterface $roleGroupSettings,
		private readonly ProgressTrackerInterface $progressTracker,
		private readonly ArchiMateImportControlInterface $archiMateImportControl,
		private readonly EolSyncServiceInterface $eolSyncService,
		private readonly EmailSettingsInterface $emailSettings,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReportServiceInterface $connectionReports = null,
		private readonly ?CmdbImportProfileInterface $cmdbImportProfile = null,
		private readonly ?IL10N $l10n = null,
		private readonly ?IURLGenerator $urlGenerator = null,
		private readonly ?OrganisationReportAccessInterface $organisationAccess = null,
	) {
		parent::__construct(appName: $appName, request: $request);

	}//end __construct()

	/**
	 * Attempts to retrieve the OpenRegister service from the container.
	 *
	 * @return ObjectServiceInterface|null The OpenRegister service if available, null otherwise.
	 * @throws RuntimeException If the service is not available.
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getObjectService(): ?ObjectServiceInterface {
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			$this->objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
			return $this->objectService;
		}

		throw new RuntimeException('OpenRegister service is not available.');
	}//end getObjectService()

	/**
	 * Attempts to retrieve the Configuration service from the container.
	 *
	 * @return ConfigurationService|null The Configuration service if available, null otherwise.
	 * @throws RuntimeException If the service is not available.
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getConfigurationService(): ?ConfigurationService {
		// Check if the 'openregister' app is installed.
		if (in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps()) === true) {
			// Retrieve the ConfigurationService from the container.
			$configurationService = $this->container->get('OCA\OpenRegister\Service\ConfigurationService');
			return $configurationService;
		}

		// Throw an exception if the service is not available.
		throw new RuntimeException('Configuration service is not available.');
	}//end getConfigurationService()

	/**
	 * Return request params with known credential fields redacted.
	 *
	 * Prevents SMTP passwords, API keys and similar secrets from appearing
	 * in application logs when an error occurs during a settings-update request.
	 *
	 * @return array<string,mixed> Sanitised copy of the request parameters.
	 */
	private function getRedactedParams(): array {
		$sensitiveKeys = [
			'smtpPassword',
			'sendgridApiKey',
			'mailgunApiKey',
			'postmarkApiKey',
			'sesSecretKey',
			'mailjetSecretKey',
			'apiKey',
			'password',
			'secret',
		];

		$params = $this->request->getParams();
		foreach ($sensitiveKeys as $key) {
			if (isset($params[$key]) === true) {
				$params[$key] = '***';
			}
		}

		return $params;
	}//end getRedactedParams()

	/**
	 * Build the 500 response for a failed config READ, or for a config call
	 * that logs no request params.
	 *
	 * Centralises the error-log emission + the
	 * `{success: false, message: "Failed to <op>: <exception>"}` shape that
	 * the per-section get/update endpoints repeat. Extracted from
	 * `updateGeneralConfig()`, `getSyncConfig()`, `updateSyncConfig()`, and
	 * `getGeneralConfig()` as part of task 3.X.
	 *
	 * A read failure logs no request params — the read endpoints take none.
	 *
	 * @param string $operationLabel "get sync config" / "get general config" / …
	 * @param \Exception $exception The caught exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function buildConfigReadErrorResponse(string $operationLabel, \Exception $exception): JSONResponse {
		return $this->buildConfigErrorResponse(
			operationLabel: $operationLabel,
			exception: $exception,
			context: ['exception' => $exception->getMessage()]
		);
	}//end buildConfigReadErrorResponse()

	/**
	 * Build the 500 response for a failed config WRITE, attaching the redacted
	 * request params to the log payload so a rejected update can be diagnosed.
	 *
	 * @param string $operationLabel "update sync config" / "update general config" / …
	 * @param \Exception $exception The caught exception.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function buildConfigWriteErrorResponse(string $operationLabel, \Exception $exception): JSONResponse {
		return $this->buildConfigErrorResponse(
			operationLabel: $operationLabel,
			exception: $exception,
			context: [
				'exception' => $exception->getMessage(),
				'requestData' => $this->getRedactedParams(),
			]
		);
	}//end buildConfigWriteErrorResponse()

	/**
	 * The refusal for a caller who is not an administrator: 401 for an
	 * anonymous caller, 403 for a signed-in non-admin; null for an admin.
	 *
	 * @return JSONResponse|null The refusal, or null when the caller is an admin.
	 */
	private function adminRefusal(): ?JSONResponse {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->groupManager->isAdmin($currentUser->getUID()) === false) {
			return new JSONResponse(['message' => 'Admin privileges required'], Http::STATUS_FORBIDDEN);
		}

		return null;
	}//end adminRefusal()

	/**
	 * The response to a user-group update: the service's outcome, message and groups.
	 *
	 * @param array<string, mixed> $result The service result.
	 *
	 * @return JSONResponse
	 */
	private function groupsUpdateResponse(array $result): JSONResponse {
		return new JSONResponse(
			[
				'success' => $result['success'],
				'message' => $result['message'],
				'groups' => $result['groups'] ?? null,
			]
		);
	}//end groupsUpdateResponse()

	/**
	 * The group names of an admin's request, or the refusal for a caller who may not send them.
	 *
	 * @return JSONResponse|array The refusal, or the submitted group names.
	 */
	private function adminGroupsInput(): JSONResponse|array {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$groups = $this->request->getParams()['groups'] ?? [];
		if (is_array($groups) === true) {
			return $groups;
		}

		return new JSONResponse(['success' => false, 'message' => 'groups must be a list of group names'], Http::STATUS_BAD_REQUEST);
	}//end adminGroupsInput()

	/**
	 * The refusal for an anonymous caller: 401; null for a signed-in caller.
	 *
	 * @return JSONResponse|null The refusal, or null when someone is signed in.
	 */
	private function anonymousRefusal(): ?JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return null;
	}//end anonymousRefusal()

	/**
	 * Run one per-section config call, answering an exception with the shared 500 body.
	 *
	 * @param string   $operationLabel "get AMEF config" / "update email config" / …
	 * @param \Closure $call           Builds the success response.
	 *
	 * @return JSONResponse
	 */
	private function configCall(string $operationLabel, \Closure $call): JSONResponse {
		try {
			return $call();
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: $operationLabel, exception: $e);
		}
	}//end configCall()

	/**
	 * Log the failure and build the shared 500 config-error response body.
	 *
	 * @param string $operationLabel "update sync config" / "get general config" / …
	 * @param \Exception $exception The caught exception.
	 * @param array<string, mixed> $context The log context payload.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function buildConfigErrorResponse(
		string $operationLabel,
		\Exception $exception,
		array $context,
	): JSONResponse {
		$this->logger->error('Failed to ' . $operationLabel, $context);

		return new JSONResponse(
			[
				'success' => false,
				'message' => 'Failed to ' . $operationLabel . ': ' . $exception->getMessage(),
			],
			500
		);
	}//end buildConfigErrorResponse()

	/**
	 * Retrieve the current settings.
	 *
	 * @return JSONResponse JSON response containing the current settings.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function index(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			return new JSONResponse($this->settingsPayload());
		} catch (\Exception $e) {
			$this->logger->error('Failed to retrieve settings', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end index()

	/**
	 * All settings plus whether OpenRegister is installed and whether the caller is an administrator.
	 *
	 * @return array The settings payload
	 */
	private function settingsPayload(): array {
		$isAdmin = $this->groupManager->isAdmin($this->userSession->getUser()->getUID());

		// Delegate all business logic to service.
		$data = $this->settingsService->getAllSettings();
		$data['openRegisters'] = in_array(needle: 'openregister', haystack: $this->appManager->getInstalledApps());
		$data['isAdmin'] = $isAdmin;

		return $data;
	}//end settingsPayload()

	/**
	 * Write the app-configuration settings block read back by index().
	 *
	 * This is the canonical AppHost write verb for `/api/settings`
	 * (`PUT /api/settings` → `settings#update`). It persists exactly the three
	 * sections `index()` surfaces through `SettingsService::getAllSettings()`:
	 *
	 * - `configuration` / `selectedRegister` → `SettingsService::updateSettings`
	 * - `userGroups.{generic,organizationAdmin,superUser}` → validated via
	 *   `validateGroups`, then persisted through the matching setter
	 * - `emailSettings` → `SettingsService::updateEmailSettings`
	 *
	 * It deliberately does NOT absorb the controller's other configuration
	 * surfaces (general/sync/archimate/email/amef/voorzieningen/user-groups/
	 * cronjob/eol-sync config, email templates, ArchiMate import-export,
	 * progress and statistics). Those are separate endpoints on their own URLs
	 * and keep their own handlers — this method is not a catch-all.
	 *
	 * Admin-only: no NoAdminRequired tag is declared, so Nextcloud's security
	 * middleware requires an administrator — the same posture as `create()`.
	 * Net privilege change is zero.
	 *
	 * @return JSONResponse JSON response containing the updated settings.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md#requirement-settingscontroller-settings-crud-endpoints-req-decomp-013
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function update(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = [];

			$this->updateConfigSettings(data: $data, result: $result);

			$groupError = $this->updateUserGroupSettings(data: $data, result: $result);
			if ($groupError !== null) {
				return $groupError;
			}

			$this->applyEmailSettingsUpdate(data: $data, result: $result);

			return new JSONResponse(['success' => true, 'data' => $result, 'message' => 'Settings updated successfully']);
		} catch (\Exception $e) {
			$this->logger->error('Failed to update settings', ['exception' => $e->getMessage(), 'requestData' => $this->getRedactedParams()]);
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}//end try

	}//end update()

	/**
	 * Handle the post request to update settings.
	 *
	 * Legacy alias for `update()`, kept so `POST /api/settings` keeps behaving
	 * exactly as before. The auth attributes are repeated here on purpose:
	 * Nextcloud's middleware only evaluates the attributes of the method the
	 * router actually dispatched, so delegation does not inherit them.
	 *
	 * @return JSONResponse JSON response containing the updated settings.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md#requirement-settingscontroller-settings-crud-endpoints-req-decomp-013
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function create(): JSONResponse {
		return $this->update();
	}//end create()

	/**
	 * Update schema/register configuration settings from request data.
	 *
	 * @param array<string,mixed> $data The raw request params.
	 * @param array<string,mixed> $result The result accumulator (passed by reference).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function updateConfigSettings(array $data, array &$result): void {
		if (isset($data['configuration']) === false && isset($data['selectedRegister']) === false) {
			return;
		}

		$configData = array_filter(
			$data,
			static fn ($key) => in_array(needle: $key, haystack: ['userGroups', 'emailSettings']) === false,
			ARRAY_FILTER_USE_KEY
		);

		if (empty($configData) === false) {
			$result['configuration'] = $this->settingsService->updateSettings($configData);
		}

	}//end updateConfigSettings()

	/**
	 * Update user group settings from request data.
	 *
	 * @param array<string,mixed> $data The raw request params.
	 * @param array<string,mixed> $result The result accumulator (passed by reference).
	 *
	 * @return JSONResponse|null Validation error response, or null when successful.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function updateUserGroupSettings(array $data, array &$result): ?JSONResponse {
		if (isset($data['userGroups']) === false) {
			return null;
		}

		$userGroups = $data['userGroups'];

		$groupConfigs = [
			'generic' => ['setter' => 'setGenericUserGroups', 'label' => 'generic'],
			'organizationAdmin' => ['setter' => 'setOrganizationAdminGroups', 'label' => 'organization admin'],
			'superUser' => ['setter' => 'setSuperUserGroups', 'label' => 'super user'],
		];

		foreach ($groupConfigs as $key => $cfg) {
			if (isset($userGroups[$key]) === false) {
				continue;
			}

			$validation = $this->roleGroupSettings->validateGroups($userGroups[$key]);
			if (empty($validation['invalid']) === false) {
				return new JSONResponse(
					['error' => 'Invalid ' . $cfg['label'] . ' group names provided', 'validation' => $validation],
					400
				);
			}

			$this->roleGroupSettings->{$cfg['setter']}($validation['valid']);
			$result['userGroups'][$key] = $validation['valid'];
		}

		return null;
	}//end updateUserGroupSettings()

	/**
	 * Apply email-settings update from request data into the result accumulator.
	 *
	 * @param array<string,mixed> $data The raw request params.
	 * @param array<string,mixed> $result The result accumulator (passed by reference).
	 *
	 * After the write it asks integriq to resolve the email connection again
	 * (adopt-connection-registry). That never throws, does nothing without
	 * integriq, and never changes the response.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	private function applyEmailSettingsUpdate(array $data, array &$result): void {
		if (isset($data['emailSettings']) === false) {
			return;
		}

		$result['emailSettings'] = $this->emailSettings->updateEmailSettings($data['emailSettings']);
		$this->connectionReports?->emailSettingsSaved();

	}//end applyEmailSettingsUpdate()

	/**
	 * Get general configuration settings
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse General configuration
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getGeneralConfig(): JSONResponse {
		try {
			$config = [
				'catalogLocation' => $this->settingsService->getCatalogLocation(),
			];

			return new JSONResponse(
				[
					'success' => true,
					'config' => $config,
				]
			);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get general config', exception: $e);
		}//end try
	}//end getGeneralConfig()

	/**
	 * Update general configuration settings
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateGeneralConfig(): JSONResponse {
		try {
			$data = $this->request->getParams();

			if (isset($data['catalogLocation']) === true && is_string($data['catalogLocation']) === false) {
				return new JSONResponse(
					data: ['success' => false, 'message' => 'catalogLocation must be a string'],
					statusCode: Http::STATUS_BAD_REQUEST
				);
			}

			if (isset($data['catalogLocation']) === true) {
				$this->settingsService->setCatalogLocation($data['catalogLocation']);
			}

			return new JSONResponse(
				[
					'success' => true,
					'message' => 'General configuration updated successfully',
					'config' => [
						'catalogLocation' => $this->settingsService->getCatalogLocation(),
					],
				]
			);
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'update general config', exception: $e);
		}//end try
	}//end updateGeneralConfig()

	/**
	 * Get organization synchronization configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Sync configuration
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getSyncConfig(): JSONResponse {
		try {
			$config = [
				'syncTimeWindow' => $this->config->getValueString($this->appName, 'syncTimeWindow', '10'),
			];

			return new JSONResponse(
				[
					'success' => true,
					'config' => $config,
				]
			);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get sync config', exception: $e);
		}//end try
	}//end getSyncConfig()

	/**
	 * Update organization synchronization configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateSyncConfig(): JSONResponse {
		try {
			$data = $this->request->getParams();

			if (isset($data['syncTimeWindow']) === true && is_numeric($data['syncTimeWindow']) === false) {
				return new JSONResponse(
					data: ['success' => false, 'message' => 'syncTimeWindow must be a number'],
					statusCode: Http::STATUS_BAD_REQUEST
				);
			}

			if (isset($data['syncTimeWindow']) === true) {
				$this->config->setValueString($this->appName, 'syncTimeWindow', (string)$data['syncTimeWindow']);
			}

			return new JSONResponse(
				[
					'success' => true,
					'message' => 'Sync configuration updated successfully',
					'config' => [
						'syncTimeWindow' => $this->config->getValueString($this->appName, 'syncTimeWindow', '10'),
					],
				]
			);
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'update sync config', exception: $e);
		}//end try
	}//end updateSyncConfig()

	/**
	 * Load the settings from the publication_register.json file.
	 *
	 * @return JSONResponse JSON response containing the settings.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function load(): JSONResponse {
		try {
			$result = $this->settingsService->loadSettings();
			return new JSONResponse($result);
		} catch (\Exception $e) {
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}

	}//end load()

	/**
	 * Initialize the Stackiq settings
	 *
	 * @return JSONResponse JSON response containing the initialization results
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function initialize(): JSONResponse {
		try {
			$result = $this->settingsService->initialize();
			return new JSONResponse($result);
		} catch (\Exception $e) {
			$this->logger->error('Failed to initialize settings', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end initialize()

	/**
	 * Get configuration status
	 *
	 * @return JSONResponse JSON response containing the configuration status
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function status(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->logger->debug('SettingsController: Getting configuration status');

			$responseData = $this->configurationStatusPayload();

			return new JSONResponse($responseData);
		} catch (\Exception $e) {
			$this->logger->error(
				'SettingsController: Failed to get configuration status',
				[
					'exception_message' => $e->getMessage(),
					'exception' => $e,
				]
			);
			return new JSONResponse(
				[
					'error' => $e->getMessage(),
					'timestamp' => time(),
				],
				500
			);
		}//end try
	}//end status()

	/**
	 * Compile the configuration status response body and log its headline flags.
	 *
	 * @return array<string, mixed> The status, version info, timestamp and auto-config flag.
	 */
	private function configurationStatusPayload(): array {
		$status = $this->settingsService->getConfigurationStatus();
		$isFullyConfigured = $this->settingsService->isFullyConfigured();
		$versionInfo = $this->settingsService->getVersionInfo();

		$this->logConfigurationStatus(isFullyConfigured: $isFullyConfigured, versionInfo: $versionInfo);

		return [
			'status' => $status,
			'fullyConfigured' => $isFullyConfigured,
			'versionInfo' => $versionInfo,
			'timestamp' => time(),
			'autoConfigCompleted' => $this->config->getValueString('stackiq', 'auto_config_completed', 'false') === 'true',
		];
	}//end configurationStatusPayload()

	/**
	 * Log the headline flags of a compiled configuration status.
	 *
	 * @param bool                 $isFullyConfigured Whether every register is configured.
	 * @param array<string, mixed> $versionInfo       The version info from the settings service.
	 *
	 * @return void
	 */
	private function logConfigurationStatus(bool $isFullyConfigured, array $versionInfo): void {
		$this->logger->info(
			'SettingsController: Configuration status compiled',
			[
				'fullyConfigured' => $isFullyConfigured,
				'needsUpdate' => $versionInfo['needsUpdate'] ?? null,
				'versionsMatch' => $versionInfo['versionsMatch'] ?? null,
			]
		);
	}//end logConfigurationStatus()

	/**
	 * Auto-configure settings
	 *
	 * @return JSONResponse JSON response containing the auto-configuration results
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function autoConfigure(): JSONResponse {
		try {
			$configuration = $this->settingsService->autoConfigure();
			if (empty($configuration) === false) {
				$result = $this->settingsService->updateSettings($configuration);
				return new JSONResponse(
					[
						'success' => true,
						'configuration' => $result,
					]
				);
			}

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'No matching registers or schemas found for auto-configuration',
				]
			);
		} catch (\Exception $e) {
			$this->logger->error('Failed to auto-configure settings', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}//end try
	}//end autoConfigure()

	/**
	 * Get object counts statistics for all configured registers
	 *
	 * @return JSONResponse JSON response containing object counts statistics
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function stats(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$statistics = $this->settingsService->getObjectCountsStatistics();
			return new JSONResponse(
				[
					'success' => true,
					'statistics' => $statistics,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get object counts statistics', ['exception' => $e->getMessage()]);
			return new JSONResponse(
				[
					'success' => false,
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end stats()

	/**
	 * Get debug information for settings (admin-only)
	 *
	 * @return JSONResponse JSON response containing debug information
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function debug(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		if ($this->groupManager->isAdmin($this->userSession->getUser()->getUID()) === false) {
			return new JSONResponse(['message' => 'Admin privileges required'], Http::STATUS_FORBIDDEN);
		}

		try {
			$debugInfo = $this->settingsService->getDebugInfo();
			return new JSONResponse($debugInfo);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get debug information', ['exception' => $e->getMessage()]);
			return new JSONResponse(['error' => $e->getMessage()], 500);
		}
	}//end debug()

	/**
	 * Send a test email
	 *
	 * @return JSONResponse
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function sendTestEmail(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$email = $data['email'] ?? '';
			$emailSettings = $data['emailSettings'] ?? [];

			// Delegate all business logic (including validation) to service.
			$result = $this->settingsService->sendTestEmail(email: $email, emailSettings: $emailSettings);

			return new JSONResponse(
				[
					'success' => $result['success'],
					'message' => $result['message'],
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'Stackiq: Failed to send test email in controller',
				[
					'exception_class' => get_class($e),
					'exception_message' => $e->getMessage(),
					'requestData' => $this->getRedactedParams(),
				]
			);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Failed to send test email: ' . $e->getMessage(),
				],
				500
			);
		}//end try
	}//end sendTestEmail()

	/**
	 * Get organization synchronization status with processing predictions
	 *
	 * @param int $minutesBack Number of minutes to look back for prediction (default: 10)
	 *
	 * @return JSONResponse JSON response containing sync status information
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt Takes no object reference. The only parameter is a
	 *      typed `int $minutesBack` time window, and
	 *      OrganizationSyncService::getSyncStatusWithErrorHandling() accepts no
	 *      object id either — it reports aggregate sync timing, not a record.
	 *      There is nothing for a caller to substitute.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function getSyncStatus(int $minutesBack = 10): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$status = $this->orgSyncSvc->getSyncStatusWithErrorHandling($minutesBack);
		return new JSONResponse($status);
	}//end getSyncStatus()

	/**
	 * Perform manual organization synchronization
	 *
	 * @param int $minutesBack Number of minutes to look back for changes (default: 0 for full sync)
	 *
	 * @return JSONResponse JSON response containing sync results
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function performSync(int $minutesBack = 0): JSONResponse {
		try {
			// For full sync (minutesBack = 0), use optimized batch processing to handle large datasets.
			if ($minutesBack === 0) {
				$result = $this->orgSyncSvc->performOptimizedManualSync(
					maxRounds: 15,
					// Up to 15 rounds of processing.
					batchSize: 75
					// 75 items per batch for good performance.
				);

				return new JSONResponse(
					[
						'success' => true,
						'results' => $result,
						'message' => 'Optimized synchronization completed successfully',
						'isOptimized' => true,
					]
				);
			}//end if

			// For incremental sync, use the original method.
			$result = $this->orgSyncSvc->performManualSync($minutesBack);

			$statusCode = 500;
			if ($result['success'] === true) {
				$statusCode = 200;
			}

			return new JSONResponse($result, $statusCode);
		} catch (\Exception $e) {
			$this->logger->error('Manual sync failed', ['minutesBack' => $minutesBack, 'exception' => $e->getMessage()]);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Synchronization failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end performSync()

	/**
	 * Heartbeat endpoint to keep connections alive during long-running operations
	 *
	 * This endpoint prevents 504 gateway timeouts by responding to periodic
	 * keep-alive requests sent during lengthy operations like sync or export.
	 *
	 * @return JSONResponse JSON response confirming heartbeat received
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt An availability probe that touches no storage. The
	 *      body reads one `timestamp` request param, logs it at debug level and
	 *      echoes it back; there is no mapper, service or object lookup on the
	 *      path at all, so there is no direct object reference to substitute.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function heartbeat(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$timestamp = $this->request->getParam('timestamp', time() * 1000);

			$this->logger->debug('Heartbeat received', ['timestamp' => $timestamp, 'server_time' => time() * 1000]);

			return new JSONResponse(
				[
					'success' => true,
					'message' => 'Heartbeat received',
					'timestamp' => $timestamp,
					'server_time' => time() * 1000,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'Heartbeat error: ' . $e->getMessage(),
				[
					'exception' => $e,
				]
			);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Heartbeat failed',
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end heartbeat()

	/**
	 * Get version information for the app and configuration.
	 *
	 * @return JSONResponse JSON response containing version information.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function getVersionInfo(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->logger->info('SettingsController: Getting version information');
			$data = $this->settingsService->getVersionInfo();

			$this->logger->info('SettingsController: Version info retrieved', ['version_info' => $data]);

			// Add timestamp for cache busting.
			$data['timestamp'] = time();

			return new JSONResponse($data);
		} catch (\Exception $e) {
			$this->logger->error('SettingsController: Failed to get version info', ['exception_message' => $e->getMessage(), 'exception' => $e]);
			return new JSONResponse(
				[
					'error' => $e->getMessage(),
					'timestamp' => time(),
				],
				500
			);
		}//end try
	}//end getVersionInfo()

	/**
	 * Reset auto-configuration to allow it to run again.
	 *
	 * @return JSONResponse JSON response containing reset results.
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function resetAutoConfig(): JSONResponse {
		try {
			$params = $this->request->getParams();
			$resetConfiguration = isset($params['resetConfiguration']) === true && $params['resetConfiguration'] === true;

			$result = $this->settingsService->resetAutoConfiguration($resetConfiguration);
			$statusCode = 400;
			if ($result['success'] === true) {
				$statusCode = 200;
			}

			return new JSONResponse($result, $statusCode);
		} catch (\Exception $e) {
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Reset failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end resetAutoConfig()

	/**
	 * Clear configuration cache to force reload of schema IDs and register IDs.
	 *
	 * @return JSONResponse JSON response containing cache clear results.
	 *
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function clearCache(): JSONResponse {
		try {
			$this->logger->info('SettingsController: Clearing configuration cache');

			$this->settingsService->clearConfigurationCache();

			return new JSONResponse(
				[
					'success' => true,
					'message' => 'Configuration cache cleared successfully',
				]
			);
		} catch (\Exception $e) {
			$this->logger->error('SettingsController: Cache clear failed', ['exception' => $e->getMessage()]);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Cache clear failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end clearCache()

	/**
	 * Manually trigger configuration import.
	 *
	 * @return JSONResponse JSON response containing import results.
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function manualImport(): JSONResponse {
		try {
			$params = $this->request->getParams();
			$forceImport = isset($params['force']) === true && $params['force'] === true;

			$this->logger->info('SettingsController: Starting manual import', ['force' => $forceImport]);

			$result = $this->settingsService->manualImport($forceImport);

			$this->logger->info(
				'SettingsController: Manual import completed',
				[
					'success' => $result['success'],
					'message' => $result['message'] ?? 'No message',
				]
			);

			// Add timestamp for cache busting.
			$result['timestamp'] = time();

			$importStatusCode = 400;
			if ($result['success'] === true) {
				$importStatusCode = 200;
			}

			return new JSONResponse($result, $importStatusCode);
		} catch (\Exception $e) {
			$this->logger->error('SettingsController: Manual import failed', ['exception_message' => $e->getMessage(), 'exception' => $e]);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Import failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
					'timestamp' => time(),
				],
				500
			);
		}//end try
	}//end manualImport()

	/**
	 * Force a complete configuration update regardless of version checks.
	 *
	 * @return JSONResponse JSON response containing force update results.
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function forceUpdate(): JSONResponse {
		try {
			$this->logger->info('SettingsController: Starting force update');

			$result = $this->settingsService->forceUpdate();

			$this->logger->info(
				'SettingsController: Force update completed',
				[
					'success' => $result['success'],
					'message' => $result['message'] ?? 'No message',
				]
			);

			// Add timestamp for cache busting.
			$result['timestamp'] = time();

			// Ensure result is JSON serializable by removing any potential circular references.
			$jsonResult = json_decode(json_encode($result), true);
			if (json_last_error() !== JSON_ERROR_NONE) {
				$this->logger->error(
					'SettingsController: JSON serialization error',
					[
						'json_error' => json_last_error_msg(),
						'result_keys' => array_keys($result),
					]
				);
				// Return a simplified response if serialization fails.
				return new JSONResponse(
					[
						'success' => $result['success'] ?? false,
						'message' => $result['message'] ?? 'Force update completed but response serialization failed',
						'timestamp' => time(),
					],
					200
				);
			}

			// Always return 200 since the operation completed, even if configuration needs attention.
			return new JSONResponse($jsonResult, 200);
		} catch (\Throwable $e) {
			$this->logger->error(
				'SettingsController: Force update failed',
				[
					'exception_message' => $e->getMessage(),
					'exception_class' => get_class($e),
					'exception_trace' => $e->getTraceAsString(),
				]
			);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Force update failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
					'timestamp' => time(),
				],
				500
			);
		}//end try
	}//end forceUpdate()

	/**
	 * Consolidated auto-configuration that handles everything
	 *
	 * This method delegates all business logic to the SettingsService
	 * and simply handles the HTTP request/response.
	 *
	 * @return JSONResponse JSON response containing consolidated results
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function consolidatedAutoConfigure(): JSONResponse {
		try {
			// Get force parameter from request.
			$force = $this->request->getParam('force', false);
			if (is_scalar($force) === false && $force !== null) {
				return new JSONResponse(['error' => 'force must be a boolean'], Http::STATUS_BAD_REQUEST);
			}

			$force = filter_var($force, FILTER_VALIDATE_BOOLEAN);

			// Delegate all business logic to the service.
			$results = $this->settingsService->performConsolidatedAutoConfiguration($force);

			// Determine HTTP status based on results.
			$httpStatus = 200;
			if ($results['success'] === false) {
				// Multi-status or Server Error.
				$httpStatus = 500;
				if (empty($results['errors']) === false) {
					$httpStatus = Http::STATUS_MULTI_STATUS;
				}
			}

			return new JSONResponse($results, $httpStatus);
		} catch (\Exception $e) {
			$this->logger->error(
				'SettingsController: Consolidated auto-configuration failed',
				[
					'exception_message' => $e->getMessage(),
					'exception' => $e,
				]
			);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Auto-configuration failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
					'timestamp' => time(),
				],
				500
			);
		}//end try
	}//end consolidatedAutoConfigure()

	/**
	 * Get current progress for an operation.
	 *
	 * @param string $operationId The operation ID to get progress for.
	 *
	 * @return JSONResponse The current progress data.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-001-progress-of-a-long-operation-shall-be-readable-from-any-request-and-only-by-users-allowed-to-read-it
	 */
	public function getProgress(string $operationId): JSONResponse {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$progress = $this->progressTracker->getProgress($operationId);

			// An operation the caller may not read answers like an unknown
			// one, so an operation id alone reveals nothing.
			if ($progress === null
				|| $this->mayReadProgress(progress: $progress, uid: $currentUser->getUID()) === false
			) {
				return new JSONResponse(
					[
						'success' => false,
						'message' => 'Operation not found',
						'error' => 'OPERATION_NOT_FOUND',
					],
					404
				);
			}

			return new JSONResponse(
				[
					'success' => true,
					'progress' => $progress,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get progress', ['operation_id' => $operationId, 'error' => $e->getMessage()]);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Failed to get progress: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end getProgress()

	/**
	 * Whether a user may read the progress of an operation.
	 *
	 * Progress lives in a store every request reads (the distributed cache, or
	 * the app config without a shared cache), so any request can load an
	 * operation by its id. Its owner and Nextcloud admins may read it, and an
	 * organisation sync also whoever SyncAccessPolicy lets see the sync. Any
	 * other operation without an owner, such as one a background job started,
	 * is for admins only.
	 *
	 * @param array  $progress The stored progress snapshot.
	 * @param string $uid      The signed-in caller.
	 *
	 * @return bool True when the caller may read the operation.
	 *
	 * @spec openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-001-progress-of-a-long-operation-shall-be-readable-from-any-request-and-only-by-users-allowed-to-read-it
	 */
	private function mayReadProgress(array $progress, string $uid): bool {
		$ownerUid = $progress['owner_uid'] ?? null;
		if ($ownerUid !== null && $ownerUid === $uid) {
			return true;
		}

		if ($this->groupManager->isAdmin($uid) === true) {
			return true;
		}

		// The organisation sync runs from cron with no owner: whoever may see
		// the sync may follow it (operations-sync-status-and-progress D4).
		return ($progress['operation_type'] ?? null) === 'organisation_sync'
			&& (new SyncAccessPolicy(groupManager: $this->groupManager))->mayViewSync(uid: $uid) === true;
	}//end mayReadProgress()

	/**
	 * Stream progress updates using Server-Sent Events.
	 *
	 * @param string $operationId The operation ID to stream progress for.
	 *
	 * @return Response SSE stream response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function streamProgress(string $operationId): Response {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->streamRefusal(operationId: $operationId, user: $currentUser);
		if ($refusal !== null) {
			return $refusal;
		}

		// Stream Server-Sent Events.
		return new ProgressStreamResponse(
			operationId: $operationId,
			stream: new ProgressEventStream(progressTracker: $this->progressTracker, logger: $this->logger)
		);
	}//end streamProgress()

	/**
	 * The 404 for a caller who may not read the operation; null when the stream may open.
	 *
	 * Verifies the caller may read this operation before streaming. An
	 * unknown operation streams one error event and closes.
	 *
	 * @param string $operationId The operation ID.
	 * @param IUser $user The signed-in caller.
	 *
	 * @return JSONResponse|null
	 *
	 * @spec openspec/specs/sync-status-and-progress/spec.md#requirement-req-ssp-001-progress-of-a-long-operation-shall-be-readable-from-any-request-and-only-by-users-allowed-to-read-it
	 */
	private function streamRefusal(string $operationId, IUser $user): ?JSONResponse {
		$progress = $this->progressTracker->getProgress($operationId);
		if ($progress !== null
			&& $this->mayReadProgress(progress: $progress, uid: $user->getUID()) === false
		) {
			return new JSONResponse(['message' => 'Operation not found', 'error' => 'OPERATION_NOT_FOUND'], 404);
		}

		return null;
	}//end streamRefusal()

	/**
	 * Import ArchiMate file.
	 *
	 * Only accepts multipart file uploads — the `file_path` JSON body parameter is
	 * rejected to prevent local filesystem read (path traversal / SSRF).
	 * The `ini_set('memory_limit')` call has been removed; configure PHP memory via
	 * php.ini / pool config instead.
	 *
	 * @return JSONResponse Result of the import operation with progress tracking.
	 *
	 * @NoCSRFRequired
	 *
	 * @SuppressWarnings(PHPMD.Superglobals)
	 * @spec                                 openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function importArchiMate(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$rawInput = file_get_contents('php://input');
			$data = json_decode($rawInput, true);

			if ($data !== null && isset($data['file_path']) === true) {
				return new JSONResponse(
					[
						'success' => false,
						'message' => 'The file_path parameter is not accepted. Please upload a file via multipart/form-data.',
						'error' => 'FILE_PATH_NOT_ALLOWED',
					],
					400
				);
			}

			$options = $this->parseArchiMateFileUpload();
			if ($options === null) {
				$contentType = $this->request->getHeader('Content-Type');
				$isMultipart = strpos(haystack: $contentType, needle: 'multipart/form-data') !== false;
				return new JSONResponse(
					[
						'success' => false,
						'message' => 'No ArchiMate file uploaded or file path provided',
						'error' => 'NO_FILE_UPLOADED_OR_PATH',
						'debug' => [
							'contentType' => $contentType,
							'isMultipart' => $isMultipart,
							'filesKeys' => array_keys($_FILES),
						],
					],
					400
				);
			}

			$result = $this->resolveArchiMateMethod(options: $options);

			return new JSONResponse($result);
		} catch (\Exception $e) {
			$this->logger->error('ArchiMate import failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
			$statusCode = $this->getHttpStatusForException(e: $e);
			return new JSONResponse(['success' => false, 'message' => 'Import failed: ' . $e->getMessage(), 'error' => $e->getMessage()], $statusCode);
		}//end try
	}//end importArchiMate()

	/**
	 * Check what an uploaded exchange file loses on its way through stackiq.
	 *
	 * Admins only, refused before the service runs. Accepts only a multipart
	 * upload: a `file_path` parameter is refused with 400. The mode is
	 * `before-import` (the default) or `against-imported`. The register is
	 * not written; the report is kept as the last check, with when it ran and
	 * the file's name, for the Data tab's round-trip line.
	 *
	 * @return JSONResponse The report, or the refusal.
	 *
	 * @spec openspec/changes/archive/2026-11-25-architecture-round-trip-check/specs/archimate-round-trip-check/spec.md#requirement-req-art-003-only-an-admin-shall-run-the-check-and-the-old-round-trip-endpoint-shall-be-removed
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/archimate-round-trip-check/spec.md#requirement-req-art-005-the-data-tab-shall-show-the-last-round-trip-check
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only, and adminRefusal() checks again.
	 */
	public function checkArchiMateRoundTrip(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		if ($this->request->getParam('file_path') !== null) {
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'The file_path parameter is not accepted. Please upload a file via multipart/form-data.',
					'error' => 'FILE_PATH_NOT_ALLOWED',
				],
				Http::STATUS_BAD_REQUEST
			);
		}

		$mode = (string) $this->request->getParam('mode', ArchiMateRoundTripService::MODE_BEFORE_IMPORT);
		if (in_array(needle: $mode, haystack: ArchiMateRoundTripService::MODES, strict: true) === false) {
			return new JSONResponse(['success' => false, 'message' => 'Unknown mode', 'error' => 'UNKNOWN_MODE'], Http::STATUS_BAD_REQUEST);
		}

		$options = $this->parseArchiMateFileUpload();
		if ($options === null) {
			return new JSONResponse(
				['success' => false, 'message' => 'No ArchiMate file uploaded', 'error' => 'NO_FILE_UPLOADED'],
				Http::STATUS_BAD_REQUEST
			);
		}

		try {
			$report = $this->archiMateService->checkRoundTrip(filePath: $options['filePath'], mode: $mode);
			$stored = (new LastRoundTripCheck(config: $this->config))->record(
				report: $report,
				fileName: (string) $options['fileName'],
				checkedAt: new DateTimeImmutable()
			);
			return new JSONResponse(['success' => true] + $stored);
		} catch (\Exception $e) {
			$this->logger->error('ArchiMate round-trip check failed', ['error' => $e->getMessage()]);
			return new JSONResponse(
				['success' => false, 'message' => 'Check failed: ' . $e->getMessage()],
				$this->getHttpStatusForException(e: $e)
			);
		}
	}//end checkArchiMateRoundTrip()

	/**
	 * Parse the uploaded ArchiMate file from the multipart request.
	 *
	 * Inspects both the NC request wrapper and $_FILES superglobal as a fallback.
	 * Returns null when no file was uploaded.
	 *
	 * @return array<string,mixed>|null Import options array, or null when no file present.
	 *
	 * @SuppressWarnings(PHPMD.Superglobals)
	 * @spec                                 openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function parseArchiMateFileUpload(): ?array {
		$uploadedFiles = $this->request->getUploadedFile('archiMateFile');
		$filesArray = $_FILES['archiMateFile'] ?? null;

		if (empty($uploadedFiles) === true && empty($filesArray) === true) {
			return null;
		}

		$fileData = $filesArray;
		if ($uploadedFiles !== null) {
			$fileData = $uploadedFiles;
		}

		return [
			'updateExisting' => $this->request->getParam('updateExisting', 'true') === 'true',
			'deleteOrphaned' => $this->request->getParam('deleteOrphaned', 'false') === 'true',
			'preserveIds' => $this->request->getParam('preserveIds', 'true') === 'true',
			'processingMode' => $this->request->getParam('processingMode', 'speed'),
			'filePath' => $fileData['tmp_name'],
			'fileName' => $fileData['name'],
			'fileSize' => $fileData['size'] ?? filesize($fileData['tmp_name']),
			'mimeType' => $fileData['type'] ?? 'text/xml',
			'operationId' => $this->request->getParam('operationId'),
		];

	}//end parseArchiMateFileUpload()

	/**
	 * Call the appropriate ArchiMate import service method (optimised when available).
	 *
	 * @param array<string,mixed> $options Import options.
	 *
	 * @return array<string,mixed> Import result.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function resolveArchiMateMethod(array $options): array {
		// No method_exists() probe: ArchiMateService declares
		// importArchiMateFileFromPathOptimized(), so only the request parameter
		// decides which path runs.
		$useOptimized = $this->request->getParam('useOptimized', 'true') === 'true';

		if ($useOptimized === true) {
			$this->logger->info('Using OPTIMIZED ArchiMate import method.');
			return $this->archiMateService->importArchiMateFileFromPathOptimized($options);
		}

		$this->logger->info('Using STANDARD ArchiMate import method.');
		return $this->archiMateService->importArchiMateFileFromPath($options);
	}//end resolveArchiMateMethod()

	/**
	 * Export to ArchiMate format - returns file directly for download.
	 *
	 * @return Response File download response or JSON error response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	public function exportArchiMate(): Response {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		// Same guard as the sibling exportOrgArchiMate(), which has carried it
		// all along. This endpoint exports the WHOLE register while the sibling
		// exports one organisation, so it was the broader of the two and the
		// only one unguarded. It passes no organisation, so only a Nextcloud
		// admin gets through: a member of an organisation admin group may
		// export their own organisation only, through the sibling route
		// (stackiq#1136). The `organization` body value is not a filter the
		// export applies, so it cannot scope this route.
		$permissionError = $this->verifyOrgExportPermission(currentUser: $currentUser);
		if ($permissionError !== null) {
			return $permissionError;
		}

		try {
			return $this->wholeRegisterExport();
		} catch (\Exception $e) {
			return $this->exportExceptionResponse(e: $e);
		}
	}//end exportArchiMate()

	/**
	 * Export the whole register for the requested organisation value, once the caller is allowed to.
	 *
	 * @return Response The export, or why it was refused or failed.
	 *
	 * @throws \Exception When the export service fails.
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function wholeRegisterExport(): Response {
		$organization = $this->requestedExportOrganization();
		if ($organization !== null && is_string($organization) === false) {
			return new JSONResponse(
				['success' => false, 'message' => 'organization must be a string', 'error' => 'INVALID_ORGANIZATION'],
				Http::STATUS_BAD_REQUEST
			);
		}

		$result = $this->archiMateService->exportToArchiMate($organization);
		if ($result['success'] === false) {
			return $this->exportFailureResponse(result: $result);
		}

		return $this->completedExportResponse(result: $result);
	}//end wholeRegisterExport()

	/**
	 * Log a failed ArchiMate export and answer it with the status the exception maps to.
	 *
	 * @param \Exception $e The failure.
	 *
	 * @return JSONResponse The failure answer.
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function exportExceptionResponse(\Exception $e): JSONResponse {
		$this->logger->error('ArchiMate export failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
		$body = ['success' => false, 'message' => 'Export failed: ' . $e->getMessage(), 'error' => $e->getMessage()];
		return new JSONResponse($body, $this->getHttpStatusForException(e: $e));
	}//end exportExceptionResponse()

	/**
	 * The organisation an export names: the JSON body value when the body parses, else the request parameter.
	 *
	 * @return mixed The raw value, null when none was given.
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function requestedExportOrganization(): mixed {
		$rawInput = file_get_contents('php://input');
		$data = json_decode($rawInput, true);

		$organization = $this->request->getParam('organization', null);
		if (json_last_error() === JSON_ERROR_NONE) {
			$organization = $data['organization'] ?? null;
		}

		return $organization;
	}//end requestedExportOrganization()

	/**
	 * The answer to an export the service reported as failed.
	 *
	 * @param array $result The service result, with `success` false and an `error`.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function exportFailureResponse(array $result): JSONResponse {
		$statusCode = $this->getHttpStatusForErrorMessage(message: $result['error'] ?? 'Export failed');
		return new JSONResponse(
			['success' => false, 'message' => $result['error'] ?? 'Export failed', 'error' => $result['error'] ?? 'EXPORT_FAILED'],
			$statusCode
		);
	}//end exportFailureResponse()

	/**
	 * Log a finished export and answer it as an XML download.
	 *
	 * @param array $result The service result, with the `xml`, `file_name` and `statistics`.
	 *
	 * @return Response
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function completedExportResponse(array $result): Response {
		$fileName = $result['file_name'] ?? 'archimate_export_' . date('Y-m-d_H-i-s') . '.xml';
		$xmlContent = $result['xml'] ?? '<?xml version="1.0" encoding="UTF-8"?><model></model>';

		$this->logger->info(
			'ArchiMate export completed',
			[
				'fileName' => $fileName,
				'size' => strlen($xmlContent),
				'objects_exported' => $result['statistics']['objects_exported'] ?? 0,
			]
		);

		return $this->buildXmlDownloadResponse(xmlContent: $xmlContent, fileName: $fileName);
	}//end completedExportResponse()

	/**
	 * Read a boolean export query flag; `1`, `true`, `yes` and `on` (any case) are truthy.
	 *
	 * @param string $name    The query parameter.
	 * @param bool   $default The value when the parameter is absent.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/org-archimate-export/spec.md
	 */
	private function exportFlag(string $name, bool $default): bool {
		$raw = $this->request->getParam($name);
		if ($raw === null) {
			return $default;
		}

		return filter_var($raw, FILTER_VALIDATE_BOOLEAN);
	}//end exportFlag()

	/**
	 * Export organization-specific ArchiMate file with enriched views.
	 *
	 * @param string $organizationUuid The organization UUID to export for.
	 *
	 * @return Response File download response or JSON error response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 */
	public function exportOrgArchiMate(string $organizationUuid): Response {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		// REQ-CER-003 (insight-exports-and-custom-reports): the same organisation
		// rule as the portfolio report, refused before any export work starts.
		$permissionError = $this->verifyOrgScope(currentUser: $currentUser, organizationUuid: $organizationUuid);
		if ($permissionError !== null) {
			return $permissionError;
		}

		try {
			$options = [
				'modules' => $this->exportFlag(name: 'modules', default: true),
				'deelnames' => $this->exportFlag(name: 'deelnames', default: false),
				'usage' => $this->exportFlag(name: 'usage', default: false),
				'connections' => $this->exportFlag(name: 'connections', default: false),
			];

			$result = $this->archiMateService->exportOrgArchiMate(organizationUuid: $organizationUuid, options: $options);

			if ($result['success'] === false) {
				$statusCode = 500;
				if (str_contains(haystack: ($result['error'] ?? ''), needle: 'not found') === true) {
					$statusCode = 404;
				}

				return new JSONResponse(
					['success' => false, 'message' => $result['error'] ?? 'Export failed', 'error' => $result['error'] ?? 'EXPORT_FAILED'],
					$statusCode
				);
			}

			$fileName = $result['file_name'] ?? 'archimate_org_export_' . date('Y-m-d_H-i-s') . '.xml';
			$xmlContent = $result['xml'] ?? '<?xml version="1.0" encoding="UTF-8"?><model></model>';

			$response = $this->buildXmlDownloadResponse(xmlContent: $xmlContent, fileName: $fileName);
			// Connections with an end outside the exported model were skipped (REQ-CDX-004).
			$response->addHeader('X-Stackiq-Connections-Skipped', (string)($result['connections_skipped'] ?? 0));

			return $response;
		} catch (\Exception $e) {
			$this->logger->error('Organization ArchiMate export failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
			$statusCode = $this->getHttpStatusForException(e: $e);
			return new JSONResponse(['success' => false, 'message' => 'Export failed: ' . $e->getMessage(), 'error' => $e->getMessage()], $statusCode);
		}//end try
	}//end exportOrgArchiMate()

	/**
	 * Whether the caller may export one organisation as ArchiMate.
	 *
	 * The detail page's Export as ArchiMate action asks this before it shows
	 * itself, so the action and the export answer from the same rule. No
	 * export work runs here.
	 *
	 * @param string $organizationUuid The organisation UUID.
	 *
	 * @return JSONResponse `{mayExport: bool}`, or 401 without a session.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @spec openspec/changes/archive/2026-11-25-insight-exports-and-custom-reports/specs/catalogue-exports-and-reports/spec.md#requirement-req-cer-003-a-member-of-an-organisation-must-be-able-to-export-that-organisation-as-archimate-from-its-detail-page-and-only-that-organisation
	 */
	public function orgExportAccess(string $organizationUuid): JSONResponse {
		$currentUser = $this->userSession->getUser();
		if ($currentUser === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$refusal = $this->verifyOrgScope(currentUser: $currentUser, organizationUuid: $organizationUuid);

		return new JSONResponse(['mayExport' => $refusal === null]);
	}//end orgExportAccess()

	/**
	 * Refuse the full ArchiMate export to anyone but a Nextcloud admin.
	 *
	 * @param \OCP\IUser $currentUser The authenticated caller.
	 *
	 * @return JSONResponse|null 403 for a non-admin, null when allowed.
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function verifyOrgExportPermission(\OCP\IUser $currentUser): ?JSONResponse {
		if ($this->groupManager->isAdmin($currentUser->getUID()) === true) {
			return null;
		}

		return new JSONResponse(['message' => 'Admin or organisation-admin privileges required'], Http::STATUS_FORBIDDEN);
	}//end verifyOrgExportPermission()

	/**
	 * Refuse an organisation export to a caller outside that organisation.
	 *
	 * A Nextcloud admin may export any organisation. Everyone else follows the
	 * rule the portfolio report uses: `admin` and `ambtenaar` may export any
	 * organisation, every other user only their own active organisation. Fails
	 * closed when the rule cannot be read.
	 *
	 * @param \OCP\IUser $currentUser      The authenticated caller.
	 * @param string      $organizationUuid The organisation to export.
	 *
	 * @return JSONResponse|null 403 when refused, null when allowed.
	 *
	 * @spec openspec/changes/archive/2026-11-25-insight-exports-and-custom-reports/specs/catalogue-exports-and-reports/spec.md#requirement-req-cer-003-a-member-of-an-organisation-must-be-able-to-export-that-organisation-as-archimate-from-its-detail-page-and-only-that-organisation
	 */
	private function verifyOrgScope(\OCP\IUser $currentUser, string $organizationUuid): ?JSONResponse {
		$forbidden = new JSONResponse(['message' => 'Not authorised for this organisation'], Http::STATUS_FORBIDDEN);
		if ($organizationUuid === '') {
			return $forbidden;
		}

		if ($this->groupManager->isAdmin($currentUser->getUID()) === true) {
			return null;
		}

		$access = $this->organisationAccess;
		if ($access === null) {
			try {
				$access = $this->container->get(OrganisationReportAccessInterface::class);
			} catch (\Throwable) {
				$access = null;
			}
		}

		if (($access instanceof OrganisationReportAccessInterface) === false
			|| $access->mayRead(user: $currentUser, organisationUuid: $organizationUuid) === false
		) {
			return $forbidden;
		}

		return null;
	}//end verifyOrgScope()

	/**
	 * Build an XML file download Response from content and filename.
	 *
	 * @param string $xmlContent The XML string to serve.
	 * @param string $fileName The attachment filename for the Content-Disposition header.
	 *
	 * @return Response The download response.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-3
	 */
	private function buildXmlDownloadResponse(string $xmlContent, string $fileName): Response {
		$response = new class($xmlContent) extends Response {
			/**
			 * XML content download response constructor.
			 *
			 * @param string $content The XML content to return.
			 */
			public function __construct(
				private string $content,
			) {
				parent::__construct();
			}//end __construct()

			/**
			 * Render the XML content for download.
			 *
			 * @return string
			 *
			 * @spec exclude framework passthrough — inline DataDownloadResponse subclass returning prebuilt content unchanged
			 */
			#[Override]
			public function render(): string {
				return $this->content;
			}//end render()
		};

		$response->setStatus(200);
		$response->addHeader('Content-Type', 'application/xml');
		$response->addHeader(
			'Content-Disposition',
			'attachment; filename="' . addslashes($fileName) . '"; filename*=UTF-8\'\'' . rawurlencode($fileName)
		);
		$response->addHeader('Content-Length', (string)strlen($xmlContent));
		$response->addHeader('Cache-Control', 'no-cache');

		return $response;
	}//end buildXmlDownloadResponse()

	/**
	 * Download ArchiMate file.
	 *
	 * @param string $fileName The filename to download.
	 *
	 * @return Response File download response.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @no-admin-idor-exempt The scope is in the RECEIVER, not in an argument.
	 *      `$fileName` is resolved against
	 *      `IRootFolder::getUserFolder($userSession->getUser()->getUID())`, so
	 *      it can only ever name a file in the caller's own home; and `..` and
	 *      `/` are rejected outright before that, so it cannot escape it. A
	 *      substituted filename reaches a different file only if the caller
	 *      already owns that file.
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 */
	public function downloadArchiMate(string $fileName): Response {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$file = $this->findDownloadFile(fileName: $fileName);
			if ($file instanceof JSONResponse) {
				return $file;
			}

			return $this->buildFileDownloadResponse(file: $file, fileName: $fileName);
		} catch (\Exception $e) {
			$this->logger->error('ArchiMate download failed', ['fileName' => $fileName, 'error' => $e->getMessage()]);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Download failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end downloadArchiMate()

	/**
	 * Find a download in the caller's own folder, or the refusal that answers it.
	 *
	 * @param string $fileName The requested file name.
	 *
	 * @return \OCP\Files\File|JSONResponse The file, or the refusal for an invalid name, a missing file or a folder.
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function findDownloadFile(string $fileName): \OCP\Files\File|JSONResponse {
		// Security: validate filename to prevent path traversal.
		if ($this->isTraversalFileName(fileName: $fileName) === true) {
			return $this->downloadRefusal(message: 'Invalid filename', code: 'INVALID_FILENAME', status: 400);
		}

		// Get user folder.
		$userSession = $this->container->get(\OCP\IUserSession::class);
		$rootFolder = $this->container->get(\OCP\Files\IRootFolder::class);
		$userFolder = $rootFolder->getUserFolder($userSession->getUser()->getUID());

		// Check if file exists.
		if ($userFolder->nodeExists($fileName) === false) {
			return $this->downloadRefusal(message: 'File not found', code: 'FILE_NOT_FOUND', status: 404);
		}

		$file = $userFolder->get($fileName);
		if (($file instanceof \OCP\Files\File) === false) {
			return $this->downloadRefusal(message: 'Invalid file type', code: 'INVALID_FILE_TYPE', status: 400);
		}

		return $file;
	}//end findDownloadFile()

	/**
	 * Whether a download file name could leave the user's folder (`..` or `/`).
	 *
	 * @param string $fileName The requested file name.
	 *
	 * @return bool
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function isTraversalFileName(string $fileName): bool {
		return strpos(haystack: $fileName, needle: '..') !== false
			|| strpos(haystack: $fileName, needle: '/') !== false;
	}//end isTraversalFileName()

	/**
	 * A refused ArchiMate download: the standard failure body with its code and status.
	 *
	 * @param string $message The message for the user.
	 * @param string $code    The machine-readable error code.
	 * @param int    $status  The HTTP status.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function downloadRefusal(string $message, string $code, int $status): JSONResponse {
		return new JSONResponse(['success' => false, 'message' => $message, 'error' => $code], $status);
	}//end downloadRefusal()

	/**
	 * Stream a stored file as an attachment, typed by its extension.
	 *
	 * @param \OCP\Files\File $file     The file in the user's folder.
	 * @param string           $fileName The name to offer for the download.
	 *
	 * @return StreamResponse
	 *
	 * @spec openspec/specs/settings-admin-controller/spec.md
	 */
	private function buildFileDownloadResponse(\OCP\Files\File $file, string $fileName): StreamResponse {
		// Determine content type based on file extension.
		$extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
		$contentType = match ($extension) {
			'xml', 'archimate' => 'application/xml',
			'json' => 'application/json',
			default => 'application/octet-stream'
		};

		$response = new StreamResponse($file->fopen('r'));
		$response->addHeader('Content-Type', $contentType);
		$response->addHeader(
			'Content-Disposition',
			'attachment; filename="' . addslashes($fileName) . '"; filename*=UTF-8\'\'' . rawurlencode($fileName)
		);
		$response->addHeader('Content-Length', (string)$file->getSize());

		return $response;
	}//end buildFileDownloadResponse()

	// ===.
	// EMAIL MANAGEMENT METHODS.
	// ===.

	/**
	 * Test email connection (separate from sending test email)
	 *
	 * Admin-only: the caller-supplied smtpHost/smtpPort reach a DSN in
	 * SettingsService::testEmailConnection(), and the server then opens an
	 * outbound TCP connection to whatever host and port were named. For a
	 * non-admin that is an SSRF and internal port-scan primitive, so the
	 * endpoint must not declare @NoAdminRequired. Its sibling sendTestEmail()
	 * already omits it, as does every other action on this controller.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Test connection result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function testEmailConnection(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$this->logger->info('Stackiq: Email connection test endpoint called');

		try {
			$data = $this->request->getParams();
			$emailSettings = $data['emailSettings'] ?? $data ?? [];

			$this->logger->info(
				'Stackiq: Email connection test request data',
				[
					'has_email_settings' => empty($emailSettings) === false,
					'transport_type' => $emailSettings['transportType'] ?? 'not specified',
				]
			);

			// Call the settings service to test the connection (without sending email).
			$result = $this->settingsService->testEmailConnection($emailSettings);

			$this->logger->info(
				'Stackiq: Email connection test result from service',
				[
					'success' => $result['success'],
					'message' => $result['message'] ?? 'no message',
				]
			);

			return new JSONResponse(
				[
					'success' => $result['success'],
					'message' => $result['message'],
					'details' => $result['details'] ?? null,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'Stackiq: Failed to test email connection',
				[
					'exception_class' => get_class($e),
					'exception_message' => $e->getMessage(),
					'requestData' => $this->getRedactedParams(),
				]
			);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Failed to test email connection: ' . $e->getMessage(),
				],
				500
			);
		}//end try
	}//end testEmailConnection()

	/**
	 * Get email settings
	 *
	 * Secret fields (passwords / API keys) are redacted in the response; only
	 * a boolean presence indicator is returned for each secret.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Current email settings (secrets redacted)
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getEmailSettings(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->redactedEmailSettingsResponse();
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get email settings', exception: $e);
		}//end try
	}//end getEmailSettings()

	/**
	 * The email settings with their secrets redacted, as the success response.
	 *
	 * Redaction lives in SettingsService so this route and /api/email/config share
	 * one secret list: they had drifted, and the other one was returning the
	 * secrets in the clear.
	 *
	 * @return JSONResponse The response.
	 */
	private function redactedEmailSettingsResponse(): JSONResponse {
		$emailSettings = $this->emailSettings->redactEmailSecrets(
			$this->emailSettings->getEmailSettings()
		);

		return new JSONResponse(
			[
				'success' => true,
				'emailSettings' => $emailSettings,
			]
		);
	}//end redactedEmailSettingsResponse()

	/**
	 * Update email settings
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 * @spec   openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateEmailSettings(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			return $this->savedEmailSettingsResponse();
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'update email settings', exception: $e);
		}//end try
	}//end updateEmailSettings()

	/**
	 * Save the posted email settings, tell integriq to look again, and answer with the saved settings.
	 *
	 * @return JSONResponse The response.
	 */
	private function savedEmailSettingsResponse(): JSONResponse {
		$data = $this->request->getParams();
		$emailSettings = $data['emailSettings'] ?? $data;

		$updatedSettings = $this->emailSettings->updateEmailSettings($emailSettings);
		$this->connectionReports?->emailSettingsSaved();

		return new JSONResponse(
			[
				'success' => true,
				'message' => 'Email settings updated successfully',
				'emailSettings' => $updatedSettings,
			]
		);
	}//end savedEmailSettingsResponse()

	// ===.
	// EMAIL TEMPLATE METHODS.
	// ===.

	/**
	 * Get all email templates.
	 *
	 * @return JSONResponse List of available templates.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 */
	public function getEmailTemplates(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			// Delegate all business logic to service.
			$templates = $this->emailSettings->getAllEmailTemplates();

			return new JSONResponse(['success' => true, 'templates' => $templates]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get email templates', exception: $e);
		}//end try
	}//end getEmailTemplates()

	/**
	 * Get specific email template.
	 *
	 * @param string $templateName Template name.
	 *
	 * @return JSONResponse Template content.
	 *
	 * Admin-only, to match the write it pairs with. It reads admin-authored
	 * mail templates out of app configuration, and no frontend code calls this
	 * route at all — the settings UI reads templates from the bulk settings
	 * payload instead (verified with a positive control on a route that IS
	 * called). Leaving it open bought nothing and exposed admin content.
	 *
	 * @NoCSRFRequired
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getEmailTemplate(string $templateName): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$template = $this->emailSettings->getEmailTemplate($templateName);

			return new JSONResponse(['success' => true, 'template' => $template, 'templateName' => $templateName]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: "get email template {$templateName}", exception: $e);
		}//end try
	}//end getEmailTemplate()

	/**
	 * Update email template.
	 *
	 * @param string $templateName Template name.
	 *
	 * @return JSONResponse Update result.
	 *
	 * Admin-only: this writes app configuration —
	 * setValueString($appName, "email_template_{$templateName}", $content) —
	 * and the stored HTML is rendered into real outbound mail. It was the only
	 * write on this controller declaring @NoAdminRequired, so any authenticated
	 * user could rewrite the templates every recipient receives, and mint
	 * unbounded `email_template_*` config rows besides. Its sibling
	 * updateEmailSettings() already omits the annotation.
	 *
	 * @NoCSRFRequired
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 */
	public function updateEmailTemplate(string $templateName): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$data = $this->request->getParams();
			$templateContent = $data['template'] ?? $data['content'] ?? '';

			if (empty($templateContent) === true) {
				return new JSONResponse(
					[
						'success' => false,
						'message' => 'Template content is required',
					],
					400
				);
			}

			$success = $this->emailSettings->updateEmailTemplate(templateName: $templateName, templateContent: $templateContent);

			$updateMsg = "Failed to update template {$templateName}";
			if ($success === true) {
				$updateMsg = "Template {$templateName} updated successfully";
			}

			return new JSONResponse(['success' => $success, 'message' => $updateMsg]);
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: "update email template {$templateName}", exception: $e);
		}//end try
	}//end updateEmailTemplate()

	/**
	 * Get default email template.
	 *
	 * @param string $templateName Template name.
	 *
	 * @return JSONResponse Default template content.
	 *
	 * Admin-only, for the same reason as getEmailTemplate(): it belongs to the
	 * admin mail-template surface and has no non-admin consumer.
	 *
	 * @NoCSRFRequired
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getEmailTemplateDefault(string $templateName): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$defaultTemplate = $this->emailSettings->getDefaultEmailTemplate($templateName);

			return new JSONResponse(['success' => true, 'template' => $defaultTemplate, 'templateName' => $templateName]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: "get default email template {$templateName}", exception: $e);
		}//end try
	}//end getEmailTemplateDefault()

	/**
	 * Get email template variables.
	 *
	 * @param string $templateName Template name.
	 *
	 * @return JSONResponse Available variables for template.
	 *
	 * Admin-only, for the same reason as getEmailTemplate(): it belongs to the
	 * admin mail-template surface and has no non-admin consumer.
	 *
	 * @NoCSRFRequired
	 * @spec            openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getEmailTemplateVariables(string $templateName): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$variables = $this->emailSettings->getEmailTemplateVariables($templateName);

			return new JSONResponse(['success' => true, 'variables' => $variables, 'templateName' => $templateName]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: "get email template variables for {$templateName}", exception: $e);
		}//end try
	}//end getEmailTemplateVariables()

	// ===.
	// USER GROUPS MANAGEMENT METHODS.
	// ===.

	/**
	 * Get generic user groups
	 *
	 * Admin-only: the body rejects a non-admin with 403, so the endpoint
	 * must not declare @NoAdminRequired. Its sibling setGenericUserGroups()
	 * already omits it.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Generic user groups
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getGenericUserGroups(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$groups = $this->roleGroupSettings->getGenericUserGroups();

			return new JSONResponse(['success' => true, 'groups' => $groups]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get generic user groups', exception: $e);
		}
	}//end getGenericUserGroups()

	/**
	 * Set generic user groups
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function setGenericUserGroups(): JSONResponse {
		$groups = $this->adminGroupsInput();
		if ($groups instanceof JSONResponse) {
			return $groups;
		}

		try {
			// Delegate all business logic (including validation) to service.
			return $this->groupsUpdateResponse(result: $this->roleGroupSettings->updateGenericUserGroups($groups));
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'set generic user groups', exception: $e);
		}
	}//end setGenericUserGroups()

	/**
	 * Get organization admin groups
	 *
	 * Admin-only: the body rejects a non-admin with 403, so the endpoint
	 * must not declare @NoAdminRequired. Its sibling
	 * setOrganizationAdminGroups() already omits it.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Organization admin groups
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getOrganizationAdminGroups(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$groups = $this->roleGroupSettings->getOrganizationAdminGroups();

			return new JSONResponse(['success' => true, 'groups' => $groups]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get organization admin groups', exception: $e);
		}
	}//end getOrganizationAdminGroups()

	/**
	 * Set organization admin groups
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function setOrganizationAdminGroups(): JSONResponse {
		$groups = $this->adminGroupsInput();
		if ($groups instanceof JSONResponse) {
			return $groups;
		}

		try {
			// Delegate all business logic (including validation) to service.
			return $this->groupsUpdateResponse(result: $this->roleGroupSettings->updateOrganizationAdminGroups($groups));
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'set organization admin groups', exception: $e);
		}
	}//end setOrganizationAdminGroups()

	/**
	 * Get super user groups
	 *
	 * Admin-only: the body rejects a non-admin with 403, so the endpoint
	 * must not declare @NoAdminRequired. Its sibling setSuperUserGroups()
	 * already omits it.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Super user groups
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getSuperUserGroups(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$groups = $this->roleGroupSettings->getSuperUserGroups();

			return new JSONResponse(['success' => true, 'groups' => $groups]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get super user groups', exception: $e);
		}
	}//end getSuperUserGroups()

	/**
	 * Set super user groups
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function setSuperUserGroups(): JSONResponse {
		$groups = $this->adminGroupsInput();
		if ($groups instanceof JSONResponse) {
			return $groups;
		}

		try {
			// Delegate all business logic (including validation) to service.
			return $this->groupsUpdateResponse(result: $this->roleGroupSettings->updateSuperUserGroups($groups));
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'set super user groups', exception: $e);
		}
	}//end setSuperUserGroups()

	/**
	 * Get all user groups
	 *
	 * Admin-only: the body rejects a non-admin with 403, and the payload is
	 * the full group list of the instance — an enumeration surface. The
	 * endpoint must not declare @NoAdminRequired.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse All user groups
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getAllGroups(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$allGroups = $this->roleGroupSettings->getAllGroups();

			return new JSONResponse(['success' => true, 'groups' => $allGroups]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get all groups', exception: $e);
		}//end try
	}//end getAllGroups()

	// ===.
	// ARCHIMATE STATUS MANAGEMENT METHODS.
	// ===.

	/**
	 * Clear ArchiMate import status
	 *
	 * Admin-only: the body rejects a non-admin with 403, and importArchiMate()
	 * — the operation whose status this clears — is already admin-only.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Clear result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function clearArchiMateImportStatus(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$result = $this->archiMateImportControl->clearArchiMateImportStatus();

			return new JSONResponse(['success' => true, 'message' => 'ArchiMate import status cleared successfully', 'details' => $result]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'clear ArchiMate import status', exception: $e);
		}//end try
	}//end clearArchiMateImportStatus()

	/**
	 * Force kill running ArchiMate import process and clear status.
	 *
	 * @return JSONResponse Kill result.
	 *
	 * @deprecated Use cancelArchiMateImport() instead.
	 *
	 * Admin-only: the body rejects a non-admin with 403, and importArchiMate()
	 * — the process this kills — is already admin-only.
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function killArchiMateImport(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$result = $this->archiMateImportControl->killArchiMateImport();

			return new JSONResponse(['success' => true, 'message' => 'ArchiMate import termination completed', 'details' => $result]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'kill ArchiMate import process', exception: $e);
		}//end try
	}//end killArchiMateImport()

	/**
	 * Cancel a running ArchiMate import
	 * This combines force clearing and process killing for complete cancellation
	 *
	 * Admin-only: the body rejects a non-admin with 403, and importArchiMate()
	 * — the process this cancels — is already admin-only.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Cancellation result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function cancelArchiMateImport(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		$operationId = $this->request->getParam('operationId');
		if ($operationId !== null
			&& (is_string($operationId) === false
			|| preg_match(ArchiMateImportServiceInterface::OPERATION_ID_PATTERN, $operationId) !== 1)
		) {
			return new JSONResponse(['success' => false, 'message' => 'Invalid operation id'], Http::STATUS_BAD_REQUEST);
		}

		try {
			$result = $this->archiMateImportControl->cancelArchiMateImport(operationId: $operationId);
			$message = 'ArchiMate import cancellation failed';
			if ($result['cancelled'] === true) {
				$message = 'ArchiMate import cancellation succeeded';
			}

			return new JSONResponse(['success' => $result['cancelled'], 'message' => $message, 'details' => $result]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'cancel ArchiMate import', exception: $e);
		}//end try
	}//end cancelArchiMateImport()

	/**
	 * Clear ArchiMate export status
	 *
	 * Admin-only: the body rejects a non-admin with 403.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Clear result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function clearArchiMateExportStatus(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$this->archiMateImportControl->clearArchiMateExportStatus();

			return new JSONResponse(['success' => true, 'message' => 'ArchiMate export status cleared successfully']);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'clear ArchiMate export status', exception: $e);
		}//end try
	}//end clearArchiMateExportStatus()

	/**
	 * Get ArchiMate settings and status (without object counts for performance)
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse ArchiMate settings and status
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getArchiMateSettings(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$archimateStatus = $this->settingsService->getArchiMateStatus();

			return new JSONResponse(['success' => true, 'archimate' => $archimateStatus, 'timestamp' => time()]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get ArchiMate settings', exception: $e);
		}//end try
	}//end getArchiMateSettings()

	/**
	 * Get object counts for all registers (separate endpoint for performance)
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Object counts for all registers
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getObjectCounts(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$objectCounts = $this->settingsService->getObjectCountsStatistics();

			return new JSONResponse(['success' => true, 'objectCounts' => $objectCounts]);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get object counts', exception: $e);
		}//end try
	}//end getObjectCounts()

	// ===.
	// FOCUSED ENDPOINT CONTROLLER METHODS FOR PERFORMANCE OPTIMIZATION.
	// ===.

	/**
	 * Get ArchiMate configuration only
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse ArchiMate configuration
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getArchiMateConfig(): JSONResponse {
		return $this->anonymousRefusal() ?? $this->configCall(
			operationLabel: 'get ArchiMate config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->getArchiMateConfig())
		);
	}//end getArchiMateConfig()

	/**
	 * Update ArchiMate configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateArchiMateConfig(): JSONResponse {
		return $this->configCall(
			operationLabel: 'update ArchiMate config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->updateArchiMateConfig($this->request->getParams()))
		);
	}//end updateArchiMateConfig()

	/**
	 * Get email configuration only
	 *
	 * Admin-only, and the secrets are redacted before they leave the process.
	 *
	 * This endpoint used to be @NoAdminRequired and returned getEmailSettings() verbatim,
	 * so ANY authenticated user could read the SMTP password and the SendGrid / Mailgun /
	 * Postmark / SES / Mailjet API keys in plaintext. Its sibling getEmailSettings()
	 * (/api/settings/email) had always done both checks correctly — this one was added
	 * later and inherited neither. The redaction is now in SettingsService so the two
	 * cannot drift apart again.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Email configuration (secrets redacted)
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getEmailConfig(): JSONResponse {
		return $this->adminRefusal() ?? $this->configCall(
			operationLabel: 'get email config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->getEmailConfigFocused())
		);
	}//end getEmailConfig()

	/**
	 * Update email configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateEmailConfig(): JSONResponse {
		return $this->configCall(
			operationLabel: 'update email config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->updateEmailConfig($this->request->getParams()))
		);
	}//end updateEmailConfig()

	/**
	 * Get AMEF configuration only
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse AMEF configuration
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getAmefConfig(): JSONResponse {
		return $this->anonymousRefusal() ?? $this->configCall(
			operationLabel: 'get AMEF config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->getAmefConfigFocused())
		);
	}//end getAmefConfig()

	/**
	 * Update AMEF configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateAmefConfig(): JSONResponse {
		return $this->configCall(
			operationLabel: 'update AMEF config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->updateAmefConfig($this->request->getParams()))
		);
	}//end updateAmefConfig()

	/**
	 * Get Voorzieningen configuration only
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Voorzieningen configuration
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getVoorzieningenConfig(): JSONResponse {
		return $this->anonymousRefusal() ?? $this->configCall(
			operationLabel: 'get Voorzieningen config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->getVoorzieningenConfigFocused())
		);
	}//end getVoorzieningenConfig()

	/**
	 * Update Voorzieningen configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateVoorzieningenConfig(): JSONResponse {
		return $this->configCall(
			operationLabel: 'update Voorzieningen config',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->updateVoorzieningenConfig($this->request->getParams()))
		);
	}//end updateVoorzieningenConfig()

	/**
	 * Get object counts only (lightweight)
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Object counts
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getObjectsCounts(): JSONResponse {
		return $this->anonymousRefusal() ?? $this->configCall(
			operationLabel: 'get object counts',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->getObjectsCounts())
		);
	}//end getObjectsCounts()

	/**
	 * Get object statistics (full statistics with configuration)
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Object statistics
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getObjectsStatistics(): JSONResponse {
		return $this->anonymousRefusal() ?? $this->configCall(
			operationLabel: 'get object statistics',
			call: fn (): JSONResponse => new JSONResponse($this->settingsService->getObjectsStatistics())
		);
	}//end getObjectsStatistics()

	/**
	 * Get user groups configuration only
	 *
	 * This endpoint returns the union of getGenericUserGroups(),
	 * getOrganizationAdminGroups(), getSuperUserGroups() and getAllGroups().
	 * Each of those is exposed on its own route behind an explicit
	 * `isAdmin() === false -> 403` guard, so this aggregate MUST carry the
	 * same guard: without it any authenticated user reads through it the
	 * data the four dedicated routes refuse them, and the guards on those
	 * routes protect nothing.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse User groups configuration
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getUserGroupsConfig(): JSONResponse {
		return $this->adminRefusal() ?? $this->configCall(
			operationLabel: 'get user groups config',
			call: fn (): JSONResponse => new JSONResponse($this->roleGroupSettings->getUserGroupsConfig())
		);
	}//end getUserGroupsConfig()

	/**
	 * Update user groups configuration
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateUserGroupsConfig(): JSONResponse {
		return $this->adminRefusal() ?? $this->configCall(
			operationLabel: 'update user groups config',
			call: fn (): JSONResponse => new JSONResponse($this->roleGroupSettings->updateUserGroupsConfig($this->request->getParams()))
		);
	}//end updateUserGroupsConfig()

	/**
	 * Determine appropriate HTTP status code for an exception.
	 *
	 * @param \Exception $e The exception to classify.
	 *
	 * @return int HTTP status code (400, 404, 422, or 500).
	 *
	 * @SuppressWarnings(PHPMD.ShortVariable)
	 */
	private function getHttpStatusForException(\Exception $e): int {
		// Check exception type first.
		if ($e instanceof \InvalidArgumentException) {
			// Bad Request for invalid arguments/configuration.
			return 400;
		}

		// Fallback to message-based classification.
		$message = $e->getMessage();
		return $this->getHttpStatusForErrorMessage(message: $message);
	}//end getHttpStatusForException()

	/**
	 * The phrases that give an error message its HTTP status, tried in order.
	 *
	 * Configuration errors are 400, not found 404, validation errors 422.
	 *
	 * @var array<int, array<int, string>>
	 */
	private const ERROR_STATUS_PHRASES = [
		400 => ['not configured', 'missing configuration', 'invalid configuration'],
		404 => ['file not found', 'not found', 'missing file'],
		422 => ['validation', 'invalid xml', 'parsing error', 'malformed', 'could not be parsed'],
	];

	/**
	 * Determine appropriate HTTP status code for an error message.
	 *
	 * @param string $message The error message to classify.
	 *
	 * @return int HTTP status code (400, 404, 422, or 500).
	 */
	private function getHttpStatusForErrorMessage(string $message): int {
		$message = strtolower($message);

		foreach (self::ERROR_STATUS_PHRASES as $status => $phrases) {
			foreach ($phrases as $phrase) {
				if (str_contains(haystack: $message, needle: $phrase) === true) {
					return $status;
				}
			}
		}

		// Default to 500 Internal Server Error for unknown issues.
		return 500;
	}//end getHttpStatusForErrorMessage()

	/**
	 * Sync OpenRegister organisations to voorzieningen register
	 *
	 * Admin-only: this triggers a register-wide write sync with a
	 * caller-chosen batch size, so the endpoint must not carry the
	 * no-admin-required annotation. Its siblings performSync(),
	 * bulkSyncStandards() and triggerEolSync() already omit it — the
	 * annotation's absence IS the check on this controller, which is why none
	 * of them carries an in-body one.
	 *
	 * The annotation is deliberately NOT spelled out above. Nextcloud's own
	 * ControllerMethodReflector matches `^\h+\*\h+@([A-Z]\w+)` against the raw
	 * docblock, so writing "must not declare @NoAdminRequired" at the start of
	 * a comment line RE-DECLARES it — the sentence explaining the removal
	 * undoes the removal, in the framework and not merely in a linter. Gate-7
	 * caught it here; nothing else would have.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The sync results
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function syncOrganisations(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$this->logger->info('SettingsController: Starting organisation sync via API');

			// Get request parameters.
			$requestBody = $this->request->getParams();
			$options = [
				'batch_size' => (int)($requestBody['batch_size'] ?? 500),
				'dry_run' => filter_var($requestBody['dry_run'] ?? false, FILTER_VALIDATE_BOOLEAN),
			];

			$this->logger->debug('SettingsController: Sync options.', $options);

			// Call the settings service method.
			$result = $this->settingsService->syncOrganisationsToVoorzieningenOptimized($options);

			$statusCode = 500;
			if ($result['success'] === true) {
				$statusCode = 200;
			}

			$this->logger->info(
				'SettingsController: Organisation sync completed',
				[
					'success' => $result['success'],
					'message' => $result['message'] ?? 'No message',
				]
			);

			return new JSONResponse($result, $statusCode);
		} catch (\Exception $e) {
			$this->logger->error('SettingsController: Organisation sync failed', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Organisation sync failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				500
			);
		}//end try
	}//end syncOrganisations()

	/**
	 * Bulk sync module standards from all compliance objects.
	 *
	 * @return JSONResponse Response containing sync results.
	 *
	 * @NoCSRFRequired
	 * @spec           openspec/specs/settings-admin-controller/spec.md
	 * @spec           openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function bulkSyncStandards(): JSONResponse {
		$refusal = $this->adminRefusal();
		if ($refusal !== null) {
			return $refusal;
		}

		try {
			$this->logger->info('SettingsController: Starting bulk sync of module standards.');

			// Get the ModuleComplianceService from the container.
			$moduleComplianceService = $this->container->get(ModuleComplianceServiceInterface::class);

			// Perform the bulk sync.
			$results = $moduleComplianceService->bulkSyncModuleStandards();

			// The bulk update card's overdue count follows the run (board SkSettingsData).
			(new StandardsOverdueRecord(config: $this->config))->recordRun(results: $results, checkedAt: new DateTimeImmutable());

			$this->logger->info('SettingsController: Bulk sync completed successfully', ['results' => $results]);

			return new JSONResponse(
				[
					'success' => true,
					'message' => 'Bulk sync completed successfully',
					'data' => $results,
				]
			);
		} catch (\Exception $e) {
			$this->logger->error(
				'SettingsController: Bulk sync failed',
				[
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
					'trace' => $e->getTraceAsString(),
				]
			);

			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Bulk sync failed: ' . $e->getMessage(),
					'error' => $e->getMessage(),
				],
				$this->getHttpStatusForException(e: $e)
			);
		}//end try
	}//end bulkSyncStandards()

	// ===.
	// CRONJOB CONFIGURATION ENDPOINTS (deprecated — sync now uses _rbac: false).
	// ===.

	/**
	 * Get cronjob configuration
	 *
	 * @deprecated Cronjob context is no longer needed. Will be removed in a future version.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Cronjob configurations
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getCronjobConfig(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		try {
			$config = $this->cronjobSettings->getCronjobConfig();
			return new JSONResponse($config);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get cronjob config', exception: $e);
		}
	}//end getCronjobConfig()

	/**
	 * Update cronjob configuration
	 *
	 * @deprecated Cronjob context is no longer needed. Will be removed in a future version.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse Update result
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateCronjobConfig(): JSONResponse {
		try {
			$data = $this->request->getParams();
			$result = $this->cronjobSettings->updateCronjobConfig($data);
			$statusCode = 400;
			if ($result['success'] === true) {
				$statusCode = 200;
			}

			return new JSONResponse($result, $statusCode);
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'update cronjob config', exception: $e);
		}//end try
	}//end updateCronjobConfig()

	/**
	 * Get available users for cronjob configuration
	 *
	 * @deprecated Cronjob context is no longer needed. Will be removed in a future version.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse List of available users
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getCronjobUsers(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			[
				'success' => false,
				'message' => 'This endpoint is deprecated and has been removed. Cronjob user context is no longer required.',
			],
			Http::STATUS_GONE
		);
	}//end getCronjobUsers()

	/**
	 * Get available organisations for cronjob configuration
	 *
	 * @deprecated Removed — cronjob context is no longer needed.
	 *
	 * @NoAdminRequired
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse 410 Gone
	 * @spec   openspec/specs/settings-admin-controller/spec.md
	 */
	public function getCronjobOrganisations(): JSONResponse {
		if ($this->userSession->getUser() === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		return new JSONResponse(
			[
				'success' => false,
				'message' => 'This endpoint is deprecated and has been removed. Cronjob organisation context is no longer required.',
			],
			Http::STATUS_GONE
		);
	}//end getCronjobOrganisations()

	// ===.
	// EOL SYNC ENDPOINTS (eol-feed-integration).
	// ===.

	/**
	 * Get the EOL sync configuration (enabled toggle, register/schema
	 * slugs, sync interval).
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The current EOL sync configuration.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-products-are-mapped-to-endoflife-date-via-per-module-config
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getEolSyncConfig(): JSONResponse {
		try {
			return new JSONResponse(
				[
					'success' => true,
					'config' => $this->eolSyncService->getConfig(),
				]
			);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get EOL sync config', exception: $e);
		}
	}//end getEolSyncConfig()

	/**
	 * Update the EOL sync configuration.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The updated EOL sync configuration.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-products-are-mapped-to-endoflife-date-via-per-module-config
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function updateEolSyncConfig(): JSONResponse {
		try {
			$data = $this->request->getParams();
			return new JSONResponse($this->eolSyncService->updateConfig($data));
		} catch (\Exception $e) {
			return $this->buildConfigWriteErrorResponse(operationLabel: 'update EOL sync config', exception: $e);
		}
	}//end updateEolSyncConfig()

	/**
	 * Trigger an EOL sync run immediately, outside the scheduled interval.
	 * Runs the identical logic the scheduled `EolSyncJob` invokes, so the
	 * two trigger paths can never drift.
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The resulting sync status.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-eol-sync-runs-on-a-schedule-with-a-manual-trigger
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function triggerEolSync(): JSONResponse {
		try {
			return new JSONResponse(
				[
					'success' => true,
					'status' => $this->eolSyncService->run(),
				]
			);
		} catch (\Exception $e) {
			$this->logger->error('Failed to trigger EOL sync', ['exception' => $e->getMessage()]);
			return new JSONResponse(
				[
					'success' => false,
					'message' => 'Failed to trigger EOL sync: ' . $e->getMessage(),
				],
				500
			);
		}
	}//end triggerEolSync()

	/**
	 * Get the last-recorded EOL sync status — distinguishes "not configured"
	 * from "configured but nothing matched yet" from "ran, N matched, M
	 * skipped" (design.md Decision 6).
	 *
	 * @NoCSRFRequired
	 *
	 * @return JSONResponse The current EOL sync status.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-the-feature-degrades-gracefully-when-the-feed-is-unavailable
	 *
	 * @auth admin-only no access attribute: Nextcloud's default lets administrators only.
	 */
	public function getEolSyncStatus(): JSONResponse {
		try {
			return new JSONResponse(
				[
					'success' => true,
					'status' => $this->eolSyncService->getStatus(),
				]
			);
		} catch (\Exception $e) {
			return $this->buildConfigReadErrorResponse(operationLabel: 'get EOL sync status', exception: $e);
		}
	}//end getEolSyncStatus()

	/**
	 * The column mapping the CMDB import uses, read-only, with where each pack is edited.
	 *
	 * Loads the import profile and its packs through the loader the import
	 * uses (CmdbImportProfile), so the answer is what the next import runs:
	 * each sheet pack from OpenRegister's migration-pack store when it holds
	 * it, otherwise the shipped file. Success is the flat
	 * `{profile, packs, openRegisterPacks}`; every pack carries its source and
	 * versions and an `editUrl`, the absolute link to its editor in
	 * OpenRegister, or null when it is not stored there. A failure uses the
	 * import's error envelope, so the section shows it like an import error,
	 * with the loader's reason in `details.reason` because the admin who
	 * edited a pack needs to know which pack and why; a pack stored in
	 * OpenRegister is also named in `details.pack` and `details.packId`, with
	 * `details.editUrl` linking to its editor so the admin can correct it. That reason is the
	 * loader's message cut to its first line and REASON_MAX_LENGTH characters:
	 * the file or the OpenRegister pack and its id, the broken rule and the
	 * configuration value it refused, never a workbook cell or a person.
	 *
	 * @return JSONResponse `{profile, packs, openRegisterPacks}` (200), 503 MAPPING_UNAVAILABLE, or 500 IMPORT_FAILED.
	 *
	 * @auth admin-only the import's configuration; the import writes with RBAC and multitenancy off, so its view keeps that posture.
	 *
	 * @spec openspec/specs/cmdb-export-import/spec.md#requirement-the-admin-settings-shall-show-the-mapping-the-import-uses-req-cmdb-020
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-3
	 */
	public function getCmdbImportMapping(): JSONResponse {
		$profile = ($this->cmdbImportProfile ?? (new HelperFactory())->cmdbImportProfile(container: $this->container));

		try {
			$overview = $profile->mappingOverview();
		} catch (CmdbImportException $e) {
			$this->logger->info('SettingsController: CMDB import mapping unavailable', ['error' => $e->getErrorCode(), 'reason' => $e->getMessage()]);
			$details = array_merge($e->getDetails(), ['reason' => self::boundedReason(message: $e->getMessage())]);
			if (is_int($details['packId'] ?? null) === true) {
				$details['editUrl'] = $this->packEditUrl(packId: $details['packId']);
			}

			return new JSONResponse(
				[
					'success' => false,
					'error' => $e->getErrorCode(),
					'message' => (
						$this->l10n?->t('The import mapping cannot be shown: OpenRegister is missing, or a mapping pack is invalid or unavailable.')
						?? 'The import mapping cannot be shown: OpenRegister is missing, or a mapping pack is invalid or unavailable.'
					),
					'details' => (object)$details,
				],
				$e->getHttpStatus()
			);
		} catch (\Throwable $e) {
			$this->logger->error('SettingsController: CMDB import mapping failed', ['exception' => $e]);
			return new JSONResponse(
				[
					'success' => false,
					'error' => 'IMPORT_FAILED',
					'message' => (
						$this->l10n?->t('The import mapping could not be read. The details are in the Nextcloud log.')
						?? 'The import mapping could not be read. The details are in the Nextcloud log.'
					),
					'details' => (object)[],
				],
				Http::STATUS_INTERNAL_SERVER_ERROR
			);
		}//end try

		foreach ($overview['packs'] as $index => $pack) {
			$overview['packs'][$index]['editUrl'] = $this->packEditUrl(packId: ($pack['packId'] ?? null));
		}

		return new JSONResponse($overview, Http::STATUS_OK);
	}//end getCmdbImportMapping()

	/**
	 * The absolute link to a migration pack's editor in OpenRegister.
	 *
	 * Built from OpenRegister's catch-all page route, so an instance that
	 * needs `/index.php` in its URLs gets it.
	 *
	 * @param int|null $packId The OpenRegister row id, or null for a pack that is not stored there.
	 *
	 * @return string|null Null when the pack is not stored in OpenRegister or the link cannot be built.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-3
	 */
	private function packEditUrl(?int $packId): ?string {
		if ($packId === null || $this->urlGenerator === null) {
			return null;
		}

		return $this->openRegisterPageLink(path: 'migration-packs/' . $packId);
	}//end packEditUrl()

	/**
	 * The absolute link to a path under OpenRegister's catch-all page route, checked to end in that path.
	 *
	 * @param string $path The path below the route.
	 *
	 * @return string|null Null when the link cannot be built.
	 */
	private function openRegisterPageLink(string $path): ?string {
		$url = $this->openRegisterPageUrl(path: $path);

		// Nextcloud's router answers an unknown route with an empty path, which would link to the instance's front page.
		if ($url === null || str_ends_with($url, '/' . $path) === false) {
			return null;
		}

		return $url;
	}//end openRegisterPageLink()

	/**
	 * The absolute URL of a path under OpenRegister's catch-all page route.
	 *
	 * @param string $path The path below the route.
	 *
	 * @return string|null Null when the route cannot be generated.
	 */
	private function openRegisterPageUrl(string $path): ?string {
		try {
			return $this->urlGenerator->linkToRouteAbsolute(self::OPENREGISTER_PAGE_ROUTE, ['path' => $path]);
		} catch (\Throwable $e) {
			$this->logger->info('SettingsController: no link to the OpenRegister pack editor', ['exception' => get_class($e)]);
			return null;
		}
	}//end openRegisterPageUrl()

	/**
	 * A loader message as the mapping endpoint answers it: its first line, at most REASON_MAX_LENGTH characters.
	 *
	 * @param string $message The CmdbImportException message.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/cmdb-export-import/spec.md#requirement-the-admin-settings-shall-show-the-mapping-the-import-uses-req-cmdb-020
	 */
	private static function boundedReason(string $message): string {
		$firstLine = strtok($message, "\r\n");
		if ($firstLine === false) {
			return '';
		}

		return mb_substr($firstLine, 0, self::REASON_MAX_LENGTH);
	}//end boundedReason()
}//end class
