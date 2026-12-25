<?php

/**
 * EOL Sync Service.
 *
 * Orchestrates the `eol-feed-integration` matcher: resolves the configured
 * `eol_product`/`eol_cycle` register/schema (provisioned by the sibling
 * openconnector `endoflife-date-source` change), reads only via
 * OpenRegister's `ObjectService` — never HTTP — finds every catalog module
 * with an `eolProductSlug` mapping, delegates the actual matching/stamping
 * decision to `EolMatcherService`, and reports a status summary. Degrades
 * gracefully (no exception surfaced, no object modified) whenever the feed
 * is disabled or the configured register/schema cannot be resolved — the
 * same entry point serves both the scheduled background job and the manual
 * "sync now" admin endpoint, so the two trigger paths can never drift.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-eol-sync-runs-on-a-schedule-with-a-manual-trigger
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-the-feature-degrades-gracefully-when-the-feed-is-unavailable
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-softwarecatalog-performs-no-direct-http-to-the-eol-feed
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Kernel\Contracts\EolSyncServiceInterface;
use OCA\Stackiq\Service\Settings\EolSyncSettings;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Orchestrates config resolution, mapped-module discovery, and delegated
 * matching/stamping for the EOL feed integration.
 */
class EolSyncService implements EolSyncServiceInterface {

	/**
	 * The provenance source identifier stamped on every matched field.
	 *
	 * @var string
	 */
	private const SOURCE = 'endoflife.date';

	/**
	 * Saves a stamped version.
	 *
	 * @var EolVersionWriter
	 */
	private readonly EolVersionWriter $versionWriter;

	/**
	 * Constructor.
	 *
	 * @param SettingsService $settingsService The settings service (OpenRegister and register/schema resolution).
	 * @param EolSyncSettings $eolSyncSettings The persisted EOL sync configuration and run status.
	 * @param EolMatcherService $matcher The pure matching/stamping logic.
	 * @param ITimeFactory $timeFactory The time factory (sync-run timestamp).
	 * @param LoggerInterface $logger The logger.
	 * @param ConnectionReportService|null $connectionReports Tells integriq what a save or a run met.
	 * @param TechnologyComponentEolStamper|null $componentStamper Stamps a version's end of support on its technology components.
	 * @param EolVersionWriter|null $versionWriter Saves a stamped version; built from the logger when absent.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly EolSyncSettings $eolSyncSettings,
		private readonly EolMatcherService $matcher,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
		private readonly ?ConnectionReportService $connectionReports = null,
		private readonly ?TechnologyComponentEolStamper $componentStamper = null,
		?EolVersionWriter $versionWriter = null,
	) {
		$this->versionWriter = ($versionWriter ?? new EolVersionWriter(logger: $logger));
	}//end __construct()

	/**
	 * Get the current EOL sync configuration.
	 *
	 * @return array The configuration (see `EolSyncSettings::getEolSyncConfig()`).
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-products-are-mapped-to-endoflife-date-via-per-module-config
	 */
	#[Override]
	public function getConfig(): array {
		return $this->eolSyncSettings->getEolSyncConfig();
	}//end getConfig()

	/**
	 * Update the EOL sync configuration.
	 *
	 * @param array $data The submitted configuration fields.
	 *
	 * The save asks integriq to resolve the end-of-life feed connection again
	 * (adopt-connection-registry).
	 *
	 * @return array The persisted configuration result.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-products-are-mapped-to-endoflife-date-via-per-module-config
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	#[Override]
	public function updateConfig(array $data): array {
		$result = $this->eolSyncSettings->updateEolSyncConfig($data);
		$this->connectionReports?->eolSyncConfigSaved();

		return $result;
	}//end updateConfig()

	/**
	 * Get the last-recorded sync status.
	 *
	 * @return array The status (see `EolSyncSettings::getEolSyncStatus()`).
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-the-feature-degrades-gracefully-when-the-feed-is-unavailable
	 */
	#[Override]
	public function getStatus(): array {
		return $this->eolSyncSettings->getEolSyncStatus();
	}//end getStatus()

	/**
	 * Run the EOL sync: resolve config and the EOL register/schema, find
	 * every mapped module, match and stamp its versions, and record the
	 * outcome. Invoked identically by the scheduled background job and the
	 * manual "sync now" admin endpoint.
	 *
	 * Never throws to the caller — every failure mode (feature disabled,
	 * OpenRegister absent, register/schema not resolvable) degrades to a
	 * recorded "unavailable" status instead, per the graceful-degradation
	 * requirement.
	 *
	 * @return array{available: bool, reason: string|null, matched: int, skipped: int, lastRunAt: string|null}
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-eol-sync-runs-on-a-schedule-with-a-manual-trigger
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-the-feature-degrades-gracefully-when-the-feed-is-unavailable
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-softwarecatalog-performs-no-direct-http-to-the-eol-feed
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) Complexity 13 (threshold 10). The spec
	 * requires this method to never throw: feature disabled, OpenRegister absent, register or
	 * schema unresolvable, and per-module match failures each have to degrade to a recorded
	 * "unavailable"/skipped outcome rather than propagate. Each of those is one flat guard.
	 *
	 * @SuppressWarnings(PHPMD.NPathComplexity) NPath 896 (threshold 200) — the combinatorial
	 * product of those independent graceful-degradation guards, not nested logic.
	 */
	#[Override]
	public function run(): array {
		$config = $this->eolSyncSettings->getEolSyncConfig();

		$prepared = $this->prepareRun(config: $config);
		if (isset($prepared['reason']) === true) {
			return $this->degrade(reason: $prepared['reason']);
		}

		$scope = $prepared['scope'];

		$mappedModules = $this->findMappedModules(
			objectService: $scope['objectService'],
			moduleRegisterId: $scope['moduleRegisterId'],
			moduleSchemaId: $prepared['moduleSchemaId']
		);

		$scope['fetchedAt'] = $this->timeFactory->getDateTime()->format(\DateTimeInterface::ATOM);

		$totals = $this->stampMappedModules(modules: $mappedModules, scope: $scope);

		$status = [
			'available' => true,
			'reason' => null,
			'matched' => $totals['stamped'],
			'skipped' => $totals['skipped'],
			'lastRunAt' => $scope['fetchedAt'],
		];
		$this->recordStatus(status: $status);

		return $status;
	}//end run()

	/**
	 * Run every graceful-degradation guard and resolve what a run needs.
	 *
	 * @param array<string,mixed> $config The EOL sync configuration.
	 *
	 * @return array<string,mixed> Either ['reason' => string] or ['scope' => array, 'moduleSchemaId' => mixed].
	 */
	private function prepareRun(array $config): array {
		$reason = $this->unavailableReason(config: $config);
		if ($reason !== null) {
			return ['reason' => $reason];
		}

		$scope = $this->moduleScope();
		if ($scope === null) {
			return ['reason' => 'module-schema-not-configured'];
		}

		if ($this->resolveEolContext(objectService: $scope['objectService'], config: $config) === false) {
			return ['reason' => 'eol-register-or-schema-not-found'];
		}

		$scope['config'] = $config;
		return ['moduleSchemaId' => $scope['moduleSchemaId'], 'scope' => $scope];
	}//end prepareRun()

	/**
	 * The object service and the module register and schema ids a run needs.
	 *
	 * @return array<string,mixed>|null The object service and ids, or null when one id is not configured.
	 */
	private function moduleScope(): ?array {
		$objectService = $this->settingsService->getObjectService();
		$registerId    = $this->settingsService->getRegisterIdForObjectType('module');
		$schemaId      = $this->settingsService->getSchemaIdForObjectType('module');
		$versionId     = $this->settingsService->getSchemaIdForObjectType('moduleVersion');

		if ($registerId === null || $schemaId === null || $versionId === null) {
			return null;
		}

		return [
			'objectService'    => $objectService,
			'moduleRegisterId' => $registerId,
			'moduleSchemaId'   => $schemaId,
			'versionSchemaId'  => $versionId,
		];
	}//end moduleScope()

	/**
	 * The reason the feed cannot run (disabled, OpenRegister or its object service absent), or null.
	 *
	 * @param array<string,mixed> $config The EOL sync configuration.
	 *
	 * @return string|null The degrade reason, or null when a run may proceed.
	 */
	private function unavailableReason(array $config): ?string {
		if ($config['enabled'] !== true) {
			return 'disabled';
		}

		if ($this->settingsService->isOpenRegisterInstalled() === false) {
			return 'openregister-not-installed';
		}

		if ($this->objectServiceMissing() === true) {
			return 'object-service-unavailable';
		}

		return null;
	}//end unavailableReason()

	/**
	 * Whether OpenRegister's object service is absent or fails to load.
	 *
	 * @return bool True when there is no object service to run against.
	 */
	private function objectServiceMissing(): bool {
		try {
			return $this->settingsService->getObjectService() === null;
		} catch (\Throwable $e) {
			$this->logger->info('[EolSyncService] OpenRegister ObjectService unavailable — degrading to manual-only', ['error' => $e->getMessage()]);
			return true;
		}
	}//end objectServiceMissing()

	/**
	 * Stamp every mapped module that has a product slug and a uuid.
	 *
	 * @param array<int,array<string,mixed>> $modules The modules mapped to an endoflife.date product.
	 * @param array<string,mixed>            $scope   The run scope (see stampModule).
	 *
	 * @return array{stamped: int, skipped: int} The summed counts.
	 */
	private function stampMappedModules(array $modules, array $scope): array {
		$totals = ['stamped' => 0, 'skipped' => 0];

		foreach ($modules as $module) {
			$slug       = trim((string)($module['eolProductSlug'] ?? ''));
			$moduleUuid = (string)($module['id'] ?? '');
			if ($slug === '' || $moduleUuid === '') {
				continue;
			}

			$counts = $this->stampModule(scope: $scope, target: ['productSlug' => $slug, 'moduleUuid' => $moduleUuid]);
			$totals['stamped'] += $counts['stamped'];
			$totals['skipped'] += $counts['skipped'];
		}

		return $totals;
	}//end stampMappedModules()

	/**
	 * Stamp the versions of one mapped module with their end-of-life dates.
	 *
	 * @param array<string,mixed>                           $scope  The object service, config, register and schema ids, and the fetch time.
	 * @param array{productSlug: string, moduleUuid: string} $target The module's endoflife.date product and its uuid.
	 *
	 * @return array{stamped: int, skipped: int} How many versions were stamped and how many skipped.
	 */
	private function stampModule(array $scope, array $target): array {
		$cycles = $this->fetchCycles(
			parts: ['objectService' => $scope['objectService'], 'config' => $scope['config'], 'productSlug' => $target['productSlug']]
		);

		$moduleVersions = $this->fetchModuleVersions(parts: [
			'objectService'    => $scope['objectService'],
			'moduleRegisterId' => $scope['moduleRegisterId'],
			'versionSchemaId'  => $scope['versionSchemaId'],
			'moduleUuid'       => $target['moduleUuid'],
		]);

		$result = $this->matcher->matchModuleVersions(moduleVersions: $moduleVersions, cycles: $cycles, source: self::SOURCE, fetchedAt: $scope['fetchedAt']);
		$this->saveStampedVersions(scope: $scope, stampedVersions: $result['stamped']);

		return ['stamped' => count($result['stamped']), 'skipped' => count($result['skipped'])];

	}//end stampModule()

	/**
	 * Save every stamped module version.
	 *
	 * @param array<string,mixed>            $scope           The object service and the register and schema ids.
	 * @param array<int,array<string,mixed>> $stampedVersions The versions the matcher stamped.
	 *
	 * @return void
	 */
	private function saveStampedVersions(array $scope, array $stampedVersions): void {
		foreach ($stampedVersions as $stampedVersion) {
			$this->saveStampedVersion(
				objectService: $scope['objectService'],
				moduleRegisterId: $scope['moduleRegisterId'],
				versionSchemaId: $scope['versionSchemaId'],
				stampedVersion: $stampedVersion
			);
		}
	}//end saveStampedVersions()

	/**
	 * Resolve the configured EOL register + `eol_product`/`eol_cycle` schemas
	 * on the given `ObjectService` context. Returns false (never throws)
	 * when the register or either schema cannot be found.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array $config The EOL sync configuration.
	 *
	 * @return bool True when the register/schemas resolved successfully.
	 */
	private function resolveEolContext(ObjectServiceInterface $objectService, array $config): bool {
		try {
			$objectService->setRegister($config['register']);
			$objectService->setSchema($config['productSchema']);
			$objectService->setSchema($config['cycleSchema']);
		} catch (\Throwable $e) {
			$this->logger->info(
				'[EolSyncService] EOL register/schema not resolvable — degrading to manual-only',
				(array_intersect_key($config, array_flip(['register', 'productSchema', 'cycleSchema'])) + ['error' => $e->getMessage()])
			);
			return false;
		}

		return true;
	}//end resolveEolContext()

	/**
	 * Find every module with a non-empty `eolProductSlug` mapping.
	 *
	 * Modules without the mapping are never read individually again after
	 * this listing pass — the per-module `eol_cycle` read and `moduleVersie`
	 * write only happen for mapped modules (design.md non-functional
	 * performance note).
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param int $moduleRegisterId The module register id.
	 * @param int $moduleSchemaId The module schema id.
	 *
	 * @return array The mapped module rows (normalised arrays).
	 */
	private function findMappedModules(ObjectServiceInterface $objectService, int $moduleRegisterId, int $moduleSchemaId): array {
		$query = [
			'@self' => [
				'schema' => $moduleSchemaId,
				'register' => $moduleRegisterId,
			],
			'_limit' => 1000,
		];

		$modules = $objectService->searchObjects(query: $query, _rbac: false, _multitenancy: false);
		if (is_array($modules) === false) {
			return [];
		}

		$mapped = [];
		foreach ($modules as $module) {
			$data = $this->normalizeRow(row: $module);
			if (trim((string)($data['eolProductSlug'] ?? '')) !== '') {
				$mapped[] = $data;
			}
		}

		return $mapped;
	}//end findMappedModules()

	/**
	 * Fetch the `eol_cycle` rows for one product slug, scoped to the
	 * configured EOL register/schema. Defensively re-filters on `product`
	 * in PHP in case the underlying query filter is looser than an exact
	 * match — matching must never cross into another product's cycles
	 * (design.md Decision 2 mitigation).
	 *
	 * @param array $parts Keyed by objectService, config, productSlug: The OpenRegister object service; The EOL sync configuration; The
	 *                     mapped module's `eolProductSlug`.
	 *
	 * @return array The matching `eol_cycle` rows (normalised arrays).
	 */
	private function fetchCycles(array $parts): array {
		try {
			$parts['objectService']->setRegister($parts['config']['register']);
			$parts['objectService']->setSchema($parts['config']['cycleSchema']);
			$rows = $parts['objectService']->findAll(
				config: [
					'filters' => ['product' => $parts['productSlug']],
					'limit' => 500,
				],
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[EolSyncService] Failed to read eol_cycle rows for product — module skipped this run',
				['product' => $parts['productSlug'], 'error' => $e->getMessage()]
			);
			return [];
		}

		// No `is_array($rows)` guard: `ObjectServiceInterface::findAll()` declares
		// `array`, and the only non-array outcome — a throw — is already handled
		// above. The check could never be true.
		$cycles = [];
		foreach ($rows as $row) {
			$data = $this->normalizeRow(row: $row);
			if ((string)($data['product'] ?? '') === $parts['productSlug']) {
				$cycles[] = $data;
			}
		}

		return $cycles;
	}//end fetchCycles()

	/**
	 * Fetch the `moduleVersie` rows belonging to one module.
	 *
	 * @param array $parts Keyed by objectService, moduleRegisterId, versionSchemaId, moduleUuid: The OpenRegister object service; The
	 *                     (stackiq) module register id; The moduleVersie schema id; The owning module's uuid.
	 *
	 * @return array The module's `moduleVersie` rows (normalised arrays).
	 */
	private function fetchModuleVersions(array $parts): array {
		$query = [
			'@self' => [
				'schema' => $parts['versionSchemaId'],
				'register' => $parts['moduleRegisterId'],
			],
			'module' => $parts['moduleUuid'],
			'_limit' => 200,
		];

		try {
			$rows = $parts['objectService']->searchObjects(query: $query, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[EolSyncService] Failed to read moduleVersie rows for module — module skipped this run',
				['module' => $parts['moduleUuid'], 'error' => $e->getMessage()]
			);
			return [];
		}

		if (is_array($rows) === false) {
			return [];
		}

		return array_map(fn ($row) => $this->normalizeRow(row: $row), $rows);
	}//end fetchModuleVersions()

	/**
	 * Save a stamped `moduleVersie` — PUT-semantic: the complete object
	 * (every original field plus the stamp) is passed through, and the
	 * existing uuid is supplied so this is an update, never a duplicate
	 * create.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param int $moduleRegisterId The module register id.
	 * @param int $versionSchemaId The moduleVersie schema id.
	 * @param array $stampedVersion The complete stamped `moduleVersie` object.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
	 * @spec openspec/changes/archive/2026-11-24-operations-technology-components/specs/technology-components/spec.md#requirement-req-tco-004-the-end-of-life-sync-shall-stamp-a-components-end-of-support-from-the-software-version-it-is
	 */
	private function saveStampedVersion(
		ObjectServiceInterface $objectService,
		int $moduleRegisterId,
		int $versionSchemaId,
		array $stampedVersion,
	): void {
		$saved = $this->versionWriter->save(
			objectService: $objectService,
			moduleRegisterId: $moduleRegisterId,
			versionSchemaId: $versionSchemaId,
			stampedVersion: $stampedVersion
		);
		if ($saved === false) {
			return;
		}

		// Operations-technology-components REQ-TCO-004: the components that are this version get its date.
		$this->componentStamper?->stamp(objectService: $objectService, stampedVersion: $stampedVersion);
	}//end saveStampedVersion()

	/**
	 * Normalise an OpenRegister search/list result row to a plain array,
	 * regardless of whether the caller returned a rendered array or an
	 * entity object (mirrors the defensive shape-handling already used by
	 * `OrganizationContactSyncJob::refreshOne()`).
	 *
	 * @param mixed $row The raw row.
	 *
	 * @return array The normalised row, always carrying an `id` key when resolvable.
	 */
	private function normalizeRow(mixed $row): array {
		if (is_array($row) === true) {
			return $row;
		}

		if (is_object($row) === true && method_exists($row, 'getObject') === true) {
			$data = (array)$row->getObject();
			if (method_exists($row, 'getUuid') === true && empty($data['id']) === true) {
				$data['id'] = (string)$row->getUuid();
			}

			return $data;
		}

		return (array)$row;
	}//end normalizeRow()

	/**
	 * Record and return a graceful "unavailable" status.
	 *
	 * @param string $reason The unavailability reason code.
	 *
	 * @return array{available: bool, reason: string|null, matched: int, skipped: int, lastRunAt: string|null}
	 */
	private function degrade(string $reason): array {
		$status = [
			'available' => false,
			'reason' => $reason,
			'matched' => 0,
			'skipped' => 0,
			'lastRunAt' => $this->timeFactory->getDateTime()->format(\DateTimeInterface::ATOM),
		];
		$this->recordStatus(status: $status);

		return $status;
	}//end degrade()

	/**
	 * Record a run's status, and tell integriq what the run met.
	 *
	 * @param array{available: bool, reason: string|null, matched: int, skipped: int, lastRunAt: string|null} $status The run status.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	private function recordStatus(array $status): void {
		$this->eolSyncSettings->setEolSyncStatus($status);
		$this->connectionReports?->eolSyncRan(runStatus: $status);
	}//end recordStatus()
}//end class
