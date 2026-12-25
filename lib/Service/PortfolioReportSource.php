<?php

/**
 * Portfolio Rationalization Report — OpenRegister reads and configuration.
 *
 * Extracted from `PortfolioReportService` to keep that class's method count,
 * class complexity and coupling under the project's PHPMD thresholds.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Reads what the portfolio report needs from OpenRegister and the app
 * configuration: the ObjectService, the register/schema ids, the page-size
 * ceiling, related objects (cached per report) and the owned contracts.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
 */
final class PortfolioReportSource {
	/**
	 * Contract query limit as a multiple of the gebruik page-size ceiling —
	 * an organisation's gebruiken may each carry more than one linked
	 * contract (renewals, multiple services), so the contract bound is
	 * generous relative to the gebruik bound while staying explicit.
	 */
	private const CONTRACT_LIMIT_MULTIPLIER = 5;

	/**
	 * Per-request cache of resolved moduleVersie/module objects, keyed
	 * `"{schemaId}:{uuid}"`, so the same relation is never fetched twice
	 * while building one report.
	 *
	 * @var array<string,array<string,mixed>|null>
	 */
	private array $relationCache = [];

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator          $catalogue  Resolves register/schema ids.
	 * @param IAppManager               $appManager The application manager.
	 * @param ContainerInterface        $container  The DI container (lazy OR lookup).
	 * @param LoggerInterface           $logger     Logger.
	 * @param IAppConfig                $config     App configuration (page-size ceiling).
	 * @param PortfolioReportDerivation $derivation Result normalisation and relation ids.
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly IAppConfig $config,
		private readonly PortfolioReportDerivation $derivation,
	) {
	}//end __construct()

	/**
	 * Forget the related objects read for an earlier report.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	public function resetCache(): void {
		$this->relationCache = [];
	}//end resetCache()

	/**
	 * Fetch contracts linked to a bounded set of gebruik ids, indexed by
	 * gebruik uuid.
	 *
	 * @param array<int,string>  $gebruikIds The gebruik uuids to fetch contracts for.
	 * @param PortfolioReportRun $run        The report run (register ids, ceiling).
	 *
	 * @return array<string,array<int,array<string,mixed>>> Gebruik uuid → contract rows.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	public function contractsFor(array $gebruikIds, PortfolioReportRun $run): array {
		if ($gebruikIds === [] || $run->cfg['contractSchema'] === null) {
			return [];
		}

		$objectService = $this->objectService();
		$query = $this->contractQuery(gebruikIds: $gebruikIds, run: $run);

		try {
			$result = $objectService->searchObjectsPaginated(query: $query, _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->warning('PortfolioReportService: contract fetch failed', ['error' => $e->getMessage()]);
			return [];
		}

		$contracts = $this->derivation->normalizeResults(results: $result['results'] ?? []);

		return $this->indexContractsByGebruik(contracts: $this->ownedContracts(contracts: $contracts, organisationUuid: $run->organisationUuid));
	}//end contractsFor()

	/**
	 * The contracts the reporting organisation owns.
	 *
	 * The search runs without RBAC, so it also finds a contract another
	 * organisation (a supplier) keeps on this organisation's usage. A contract
	 * is readable only by its owner (decision 409), so the report counts only
	 * the contracts whose owning organisation is the reporting one, and drops
	 * a contract whose owner it cannot read.
	 *
	 * @param array<int,array<string,mixed>> $contracts        The contract data bags.
	 * @param string                         $organisationUuid The reporting organisation.
	 *
	 * @return array<int,array<string,mixed>> The contracts it owns.
	 *
	 * @spec openspec/specs/vendor-visibility-rbac/spec.md#requirement-contracts-must-be-readable-only-by-the-owning-organisation-and-admins-req-006
	 */
	private function ownedContracts(array $contracts, string $organisationUuid): array {
		if ($organisationUuid === '') {
			return [];
		}

		return array_values(
			array_filter(
				$contracts,
				static function (array $contract) use ($organisationUuid): bool {
					$owner = ($contract['@self']['organisation'] ?? $contract['_organisation'] ?? '');
					return is_string($owner) === true && $owner === $organisationUuid;
				}
			)
		);
	}//end ownedContracts()

	/**
	 * The bounded contract query for a set of gebruik ids.
	 *
	 * @param array<int,string>  $gebruikIds The gebruik uuids.
	 * @param PortfolioReportRun $run        The report run.
	 *
	 * @return array<string,mixed> The query.
	 */
	private function contractQuery(array $gebruikIds, PortfolioReportRun $run): array {
		return [
			'@self' => [
				'register' => $run->cfg['registerId'],
				'schema' => $run->cfg['contractSchema'],
			],
			'usage' => $gebruikIds,
			'_limit' => min($run->ceiling * self::CONTRACT_LIMIT_MULTIPLIER, 5000),
		];
	}//end contractQuery()

	/**
	 * Index contracts by the gebruik they belong to, dropping unlinked ones.
	 *
	 * @param array<int,array<string,mixed>> $contracts The contract data bags.
	 *
	 * @return array<string,array<int,array<string,mixed>>> Gebruik uuid → contract rows.
	 */
	private function indexContractsByGebruik(array $contracts): array {
		$indexed = [];
		foreach ($contracts as $contract) {
			$gebruikId = $this->derivation->resolveRelationId(value: $contract['usage'] ?? null);
			if ($gebruikId === '') {
				continue;
			}

			$indexed[$gebruikId][] = $contract;
		}

		return $indexed;
	}//end indexContractsByGebruik()

	/**
	 * Fetch and cache a single related object (moduleVersie or module) by id.
	 *
	 * @param string   $id       The related object's uuid ('' resolves to null without a lookup).
	 * @param int|null $schemaId The related object's schema id (for a scoped lookup).
	 *
	 * @return array<string,mixed>|null The related object's data bag, or null when unresolved.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	public function relation(string $id, ?int $schemaId): ?array {
		if ($id === '') {
			return null;
		}

		$cacheKey = $schemaId . ':' . $id;
		if (array_key_exists($cacheKey, $this->relationCache) === false) {
			$this->relationCache[$cacheKey] = $this->loadRelation(id: $id);
		}

		return $this->relationCache[$cacheKey];
	}//end relation()

	/**
	 * Load a related object's data bag, or null when it cannot be found.
	 *
	 * @param string $id The related object's uuid.
	 *
	 * @return array<string,mixed>|null The data bag, or null.
	 */
	private function loadRelation(string $id): ?array {
		try {
			$objectService = $this->objectService();
			$entity = $objectService->find(id: $id, _rbac: false, _multitenancy: false);
			if ($entity !== null) {
				return $entity->getObject();
			}
		} catch (\Throwable $e) {
			$this->logger->debug('PortfolioReportService: relation fetch failed', ['id' => $id, 'error' => $e->getMessage()]);
		}

		return null;
	}//end loadRelation()

	/**
	 * Resolve the voorzieningen register + schema ids this service needs.
	 *
	 * @return array{registerId: int|null, gebruikSchema: int|null, contractSchema: int|null, moduleSchema: int|null, moduleVersieSchema: int|null}
	 *
	 * @throws Exception When the voorzieningen configuration is unavailable.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	public function registerConfig(): array {
		$config = $this->catalogue->getVoorzieningenConfig();

		$registerId = $config['register'] ?? null;
		if (empty($registerId) === true) {
			throw new Exception('Voorzieningen configuration not found. Please configure the schemas in the admin panel.');
		}

		return [
			'registerId' => (int)$registerId,
			'gebruikSchema' => self::schemaIdOrNull(value: $config['gebruik_schema'] ?? null),
			'contractSchema' => self::schemaIdOrNull(value: $config['contract_schema'] ?? null),
			'moduleSchema' => self::schemaIdOrNull(value: $config['module_schema'] ?? null),
			'moduleVersieSchema' => self::schemaIdOrNull(value: $config['moduleVersie_schema'] ?? null),
		];
	}//end registerConfig()

	/**
	 * A configured schema id as an int, or null when unset/empty.
	 *
	 * @param mixed $value The configured value.
	 *
	 * @return int|null The schema id, or null.
	 */
	private static function schemaIdOrNull(mixed $value): ?int {
		if (empty($value) === true) {
			return null;
		}

		return (int)$value;
	}//end schemaIdOrNull()

	/**
	 * Resolve the configured report page-size ceiling, falling back to
	 * {@see PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING} when unset or invalid.
	 *
	 * @return int The page-size ceiling (always >= 1).
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	public function pageSizeCeiling(): int {
		try {
			$value = $this->config->getValueInt(AppIdentity::APP_ID, 'portfolio_report_page_size_ceiling', PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING);
		} catch (\Throwable $e) {
			$value = PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING;
		}

		if ($value > 0) {
			return $value;
		}

		return PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING;
	}//end pageSizeCeiling()

	/**
	 * Lazily resolve the OpenRegister ObjectService.
	 *
	 * @return ObjectServiceInterface The service.
	 *
	 * @throws Exception When OpenRegister is not installed or unresolvable.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	public function objectService(): ObjectServiceInterface {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			throw new Exception('OpenRegister app is not installed');
		}

		try {
			return $this->container->get('OCA\OpenRegister\Service\ObjectService');
		} catch (\Throwable $e) {
			throw new Exception('Failed to get OpenRegister service: ' . $e->getMessage());
		}
	}//end objectService()
}//end class
