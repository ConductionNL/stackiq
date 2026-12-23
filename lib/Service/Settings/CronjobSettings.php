<?php

/**
 * Cronjob Settings for Stackiq
 *
 * Moved out of SettingsService: the stored per-job cronjob configuration
 * (`cronjob_config`), the switch the organisation contact sync job reads,
 * and the deprecated per-job user/organisation context.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use OCA\OpenRegister\Kernel\Contracts\ListQuery;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\CronjobSettingsInterface;
use OCA\Stackiq\Kernel\OrganizationContactSyncSchedule;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads and writes the cronjob configuration.
 *
 * Not final, like the other settings handlers in this directory, so the
 * services that depend on it can be tested against a mock.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class CronjobSettings implements CronjobSettingsInterface {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig         $config     The app config holding `cronjob_config`.
	 * @param IAppManager        $appManager Tells whether OpenRegister is installed.
	 * @param ContainerInterface $container  Resolves OpenRegister's organisation mapper.
	 * @param LoggerInterface    $logger     The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Get all cronjob configurations.
	 *
	 * @deprecated Cronjob context is no longer needed since sync operations use _rbac: false.
	 *             Will be removed in a future version.
	 *
	 * @return array The cronjob configurations indexed by job name
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getCronjobConfig(): array {
		try {
			return ['success' => true, 'cronjobs' => $this->cronjobsWithStoredConfig(), 'timestamp' => time()];
		} catch (\Exception $e) {
			$this->logger->error('Failed to get cronjob config', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => 'Failed to get cronjob config: ' . $e->getMessage(), 'cronjobs' => []];
		}
	}//end getCronjobConfig()

	/**
	 * The available cronjobs, each merged with its stored user, organisation and enabled switch.
	 *
	 * @return array<string, array<string, mixed>> The cronjob configurations indexed by job name
	 */
	private function cronjobsWithStoredConfig(): array {
		$config = $this->storedCronjobConfig();

		// Merge stored config with defaults for each cronjob.
		$result = [];
		foreach ($this->getAvailableCronjobs() as $jobId => $jobMeta) {
			$result[$jobId] = ['id' => $jobId] + $this->cronjobMeta(jobMeta: $jobMeta) + $this->cronjobStored(stored: ($config[$jobId] ?? []));
		}

		return $result;
	}//end cronjobsWithStoredConfig()

	/**
	 * The name, description and interval of a cronjob.
	 *
	 * @param array $jobMeta The metadata of the cronjob.
	 *
	 * @return array<string, mixed>
	 */
	private function cronjobMeta(array $jobMeta): array {
		return [
			'name' => $jobMeta['name'],
			'description' => $jobMeta['description'],
			'interval' => $jobMeta['interval'],
		];
	}//end cronjobMeta()

	/**
	 * The user, organisation and enabled switch an admin stored for a cronjob.
	 *
	 * @param array $stored The stored configuration of the cronjob.
	 *
	 * @return array<string, mixed>
	 */
	private function cronjobStored(array $stored): array {
		return [
			'userId' => $stored['userId'] ?? null,
			'organisationUuid' => $stored['organisationUuid'] ?? null,
			'enabled' => $stored['enabled'] ?? true,
		];
	}//end cronjobStored()

	/**
	 * Whether an admin left a cronjob switched on in the cronjob settings.
	 *
	 * Reads the `enabled` flag `updateCronjobConfig()` stores under
	 * `cronjob_config`. A job that was never saved is on, as the settings
	 * screen shows it (`getCronjobConfig()` defaults `enabled` to true).
	 *
	 * @param string $jobId The cronjob identifier, e.g. `organization_contact_sync`.
	 *
	 * @return bool False only when the admin switched the job off.
	 *
	 * @spec openspec/changes/archive/2026-11-25-operations-sync-status-and-progress/tasks.md#task-3
	 */
	#[Override]
	public function isCronjobEnabled(string $jobId): bool {
		$config = json_decode($this->config->getValueString(AppIdentity::APP_ID, 'cronjob_config', '{}'), true);
		if (is_array($config) === false || is_array($config[$jobId] ?? null) === false) {
			return true;
		}

		$enabled = ($config[$jobId]['enabled'] ?? true);

		return in_array($enabled, [false, 0, '0', 'false'], true) === false;
	}//end isCronjobEnabled()

	/**
	 * Get list of available cronjobs with their metadata.
	 *
	 * @deprecated Cronjob context is no longer needed since sync operations use _rbac: false.
	 *
	 * @return array List of cronjob definitions
	 */
	private function getAvailableCronjobs(): array {
		return [
			'organization_contact_sync' => [
				'name' => 'Organization Contact Sync',
				'description' => 'Syncs organizations and contacts between Stackiq and OpenRegister.',
				'interval' => OrganizationContactSyncSchedule::INTERVAL_SECONDS,
				'class' => 'OCA\\Stackiq\\BackgroundJob\\OrganizationContactSyncJob',
			],
		];
	}//end getAvailableCronjobs()

	/**
	 * Update cronjob configuration.
	 *
	 * @param array $data The cronjob configuration data.
	 *
	 * @return array Result of the update operation.
	 *
	 * @deprecated Cronjob context is no longer needed since sync operations use _rbac: false.
	 *             Will be removed in a future version.
	 * @spec       openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateCronjobConfig(array $data): array {
		try {
			$jobId = $data['jobId'] ?? null;
			$error = $this->jobIdError(jobId: $jobId);
			if ($error !== null) {
				return ['success' => false, 'message' => $error];
			}

			// Update the config for this job.
			$config = array_replace($this->storedCronjobConfig(), [$jobId => $this->cronjobEntry(data: $data)]);
			$this->storeCronjobConfig(config: $config, jobId: $jobId);

			return ['success' => true, 'message' => 'Cronjob configuration updated successfully', 'config' => $config[$jobId]];
		} catch (\Exception $e) {
			$this->logger->error('Failed to update cronjob config', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => 'Failed to update cronjob config: ' . $e->getMessage()];
		}
	}//end updateCronjobConfig()

	/**
	 * Why a job id cannot be configured: it is missing or not an available cronjob.
	 *
	 * @param mixed $jobId The job id from the request.
	 *
	 * @return string|null The error message, or null when the job can be configured.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function jobIdError(mixed $jobId): ?string {
		if ($jobId === null) {
			return 'Job ID is required';
		}

		if (isset($this->getAvailableCronjobs()[$jobId]) === false) {
			return 'Unknown cronjob: ' . $jobId;
		}

		return null;
	}//end jobIdError()

	/**
	 * The stored configuration of one cronjob: its user, organisation and enabled switch.
	 *
	 * @param array $data The request data.
	 *
	 * @return array{userId: mixed, organisationUuid: mixed, enabled: mixed} The entry.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	private function cronjobEntry(array $data): array {
		return ['userId' => $data['userId'] ?? null, 'organisationUuid' => $data['organisationUuid'] ?? null, 'enabled' => $data['enabled'] ?? true];
	}//end cronjobEntry()

	/**
	 * The stored cronjob configuration, an empty array when none or unreadable.
	 *
	 * @return array The configuration per job id.
	 */
	private function storedCronjobConfig(): array {
		$configJson = $this->config->getValueString(AppIdentity::APP_ID, 'cronjob_config', '{}');
		$config = json_decode($configJson, true);

		if (is_array($config) === false) {
			return [];
		}

		return $config;
	}//end storedCronjobConfig()

	/**
	 * Saves the cronjob configuration and logs the update of one job.
	 *
	 * @param array  $config The configuration per job id.
	 * @param string|int $jobId The job that was updated.
	 *
	 * @return void
	 */
	private function storeCronjobConfig(array $config, string|int $jobId): void {
		$this->config->setValueString(
			AppIdentity::APP_ID,
			'cronjob_config',
			json_encode($config, JSON_PRETTY_PRINT)
		);

		$this->logger->info(
			'Cronjob configuration updated',
			[
				'jobId' => $jobId,
				'userId' => $config[$jobId]['userId'],
				'organisationUuid' => $config[$jobId]['organisationUuid'],
			]
		);
	}//end storeCronjobConfig()

	/**
	 * Get cronjob context for a specific job.
	 *
	 * @param string $jobId The cronjob identifier.
	 *
	 * @return array|null The context configuration or null if not configured.
	 *
	 * @deprecated Cronjob context is no longer needed since sync operations use _rbac: false.
	 *             Will be removed in a future version.
	 * @spec       openspec/specs/settings-service/spec.md
	 */
	public function getCronjobContext(string $jobId): ?array {
		try {
			$config = json_decode($this->config->getValueString(AppIdentity::APP_ID, 'cronjob_config', '{}'), true);

			if (is_array($config) === false || isset($config[$jobId]) === false) {
				return null;
			}

			return $this->completeCronjobContext(jobConfig: $config[$jobId]);
		} catch (\Exception $e) {
			$this->logger->error('Failed to get cronjob context', ['jobId' => $jobId, 'exception' => $e->getMessage()]);
			return null;
		}
	}//end getCronjobContext()

	/**
	 * The context of a cronjob, only when both its user and its organisation are configured.
	 *
	 * @param array $jobConfig The stored config of the job
	 *
	 * @return array|null The user, organisation and enabled flag, or null when either is missing
	 */
	private function completeCronjobContext(array $jobConfig): ?array {
		if (empty($jobConfig['userId']) === true || empty($jobConfig['organisationUuid']) === true) {
			return null;
		}

		return ['userId' => $jobConfig['userId'], 'organisationUuid' => $jobConfig['organisationUuid'], 'enabled' => $jobConfig['enabled'] ?? true];
	}//end completeCronjobContext()

	/**
	 * Get available organisations for cronjob configuration.
	 *
	 * @deprecated Cronjob context is no longer needed since sync operations use _rbac: false.
	 *             Will be removed in a future version.
	 *
	 * @return array List of organisations with uuid and name
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	public function getAvailableOrganisationsForCronjobs(): array {
		try {
			if (in_array('openregister', $this->appManager->getInstalledApps()) === false) {
				return ['success' => false, 'message' => 'OpenRegister is not installed', 'organisations' => []];
			}

			return ['success' => true, 'organisations' => $this->organisationSummaries()];
		} catch (\Exception $e) {
			$this->logger->error('Failed to get available organisations for cronjobs', ['exception' => $e->getMessage()]);
			return ['success' => false, 'message' => 'Failed to get available organisations: ' . $e->getMessage(), 'organisations' => []];
		}
	}//end getAvailableOrganisationsForCronjobs()

	/**
	 * Every organisation as uuid, name and description.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function organisationSummaries(): array {
		$organisationMapper = $this->container->get(\OCA\OpenRegister\Db\OrganisationMapper::class);

		// Get all organisations. The mapper applies no RBAC; an unbounded ListQuery
		// asks for every row (findAll() is paged and takes int limit/offset).
		// ListQuery lives in Kernel\Contracts since openregister 712e156d (was Db).
		$organisations = $organisationMapper->findList(
			query: new ListQuery(limit: ListQuery::UNBOUNDED)
		);

		$result = [];
		foreach ($organisations as $org) {
			$result[] = [
				'uuid' => $org->getUuid(),
				'name' => $org->getName(),
				'description' => $org->getDescription(),
			];
		}

		return $result;
	}//end organisationSummaries()
}//end class
