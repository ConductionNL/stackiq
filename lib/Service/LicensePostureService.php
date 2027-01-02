<?php

/**
 * Licence posture of the portfolio, from one backend read.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Exception;
use OCA\Stackiq\Kernel\Contracts\LicensePostureServiceInterface;
use OCA\Stackiq\Service\LicensePosture\LicensePostureFigures;
use OCA\Stackiq\Service\LicensePosture\LicensePostureSaas;
use OCA\Stackiq\Service\LicensePosture\LicensePostureSeats;
use OCA\Stackiq\Service\LicensePosture\LicensePostureVendors;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use Override;
use Psr\Container\ContainerInterface;
use stdClass;

/**
 * Reads the usages and modules as the caller may read them and counts them by licence type.
 *
 * Both reads run with the caller's rights, so a schema the caller may not read
 * adds nothing and the answer never widens what they may read. Each read is
 * bounded by the page size ceiling of the portfolio report.
 *
 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
 */
class LicensePostureService implements LicensePostureServiceInterface {
	/**
	 * The SaaS scope that keeps only the subscriptions bought outside IT.
	 */
	public const OUTSIDE_IT = 'outside-it';

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator $catalogue Resolves the register and schema ids.
	 * @param IAppManager $appManager Checks OpenRegister is installed.
	 * @param ContainerInterface $container Lazy OpenRegister lookup.
	 * @param PortfolioReportDerivation $relations Normalises search results.
	 * @param LicensePostureFigures $figures Counts the deployments.
	 * @param LicensePostureVendors $vendors The per-vendor rollup.
	 * @param LicensePostureSaas $saas The SaaS subscription rows.
	 * @param LicensePostureSeats $seats The seat rows of the licence contracts.
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly PortfolioReportDerivation $relations,
		private readonly LicensePostureFigures $figures,
		private readonly LicensePostureVendors $vendors,
		private readonly LicensePostureSaas $saas,
		private readonly LicensePostureSeats $seats,
	) {
	}//end __construct()

	/**
	 * The portfolio posture of the usages the caller may read.
	 *
	 * @param string|null $organisationUuid Only the usages this organisation consumes, or null for all.
	 * @param string      $saasScope        `outside-it` keeps only the SaaS subscriptions bought outside IT in `saas`; anything else keeps all.
	 *
	 * @return array<string,mixed> The counts, the open share and the licence mix.
	 *
	 * @throws Exception When OpenRegister or the register configuration is unavailable.
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
	 */
	#[Override]
	public function portfolio(?string $organisationUuid, string $saasScope=''): array {
		$config  = $this->config();
		$filters = [];
		if ($organisationUuid !== null) {
			$filters = ['consumer' => $organisationUuid];
		}

		$usages  = $this->read(source: ['register' => $config['register'], 'schema' => $config['usage']], filters: $filters);
		$modules = $this->read(source: ['register' => $config['register'], 'schema' => $config['module']], filters: []);

		$posture = $this->figures->portfolio(modules: $modules, usages: $usages);
		if ($posture['byLicense'] === []) {
			$posture['byLicense'] = new stdClass();
		}

		$read = ['modules' => $modules, 'usages' => $usages, 'organisation' => $organisationUuid, 'saasScope' => $saasScope];

		return $posture + $this->rollups(read: $read, config: $config);
	}//end portfolio()

	/**
	 * The register and the usage and module schema ids, checked to be usable.
	 *
	 * @return array<string, int> The ids, the contract schema 0 when not configured.
	 *
	 * @throws Exception When OpenRegister or the register configuration is unavailable.
	 */
	/**
	 * The contract records the caller may read, none without a configured contract schema.
	 *
	 * @param array<string, int> $config The ids.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function contracts(array $config): array {
		if ($config['contract'] === 0) {
			return [];
		}

		return $this->read(source: ['register' => $config['register'], 'schema' => $config['contract']], filters: []);
	}//end contracts()

	/**
	 * The vendor rollup, and the organisation report when an organisation is asked for.
	 *
	 * @param array<string, mixed> $read   The modules and usages read, and the organisation asked for.
	 * @param array<string, int>   $config The ids.
	 *
	 * @return array<string, mixed>
	 */
	private function rollups(array $read, array $config): array {
		$catalogue = ['modules' => $read['modules'], 'usages' => $read['usages']];
		$contracts = $this->contracts(config: $config);
		$tables    = [
			'vendors' => $this->vendors->vendors(catalogue: $catalogue, contracts: $contracts),
			'saas'    => self::scoped(rows: $this->saas->rows(catalogue: $catalogue, contracts: $contracts), scope: (string)($read['saasScope'] ?? '')),
			'seats'   => $this->seats->rows(contracts: $contracts, usages: $read['usages']),
		];
		$names     = ['organisations' => $this->organisationNames(config: $config, tables: $tables), 'modules' => self::namesOf(records: $read['modules'])];

		return [
			'vendors' => self::vendorsNamed(vendors: $tables['vendors'], names: $names['organisations']),
			'saas'    => self::saasNamed(rows: $tables['saas'], names: $names),
			'seats'   => self::seatsNamed(rows: $tables['seats'], names: $names),
		] + $this->organisationReport(read: $read, names: $names['modules']);
	}//end rollups()

	/**
	 * The organisation's open-source-first report, when an organisation is asked for.
	 *
	 * @param array<string, mixed>  $read  The modules and usages read, and the organisation asked for.
	 * @param array<string, string> $names The module names by id.
	 *
	 * @return array<string, mixed> `organisation` with the report, or nothing.
	 */
	private function organisationReport(array $read, array $names): array {
		if ($read['organisation'] === null) {
			return [];
		}

		$catalogue = ['modules' => $read['modules'], 'usages' => $read['usages']];
		$report    = $this->figures->organisation(organisation: $read['organisation'], catalogue: $catalogue);

		return ['organisation' => $report + ['closedModules' => self::modulesNamed(ids: $report['closedContributors'], names: $names)]];
	}//end organisationReport()

	/**
	 * The SaaS rows, only those bought outside IT when the scope says so.
	 *
	 * @param array<int, array<string, mixed>> $rows  The SaaS rows.
	 * @param string                           $scope The SaaS scope asked for.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private static function scoped(array $rows, string $scope): array {
		if ($scope !== self::OUTSIDE_IT) {
			return $rows;
		}

		return array_values(array_filter($rows, static fn (array $row): bool => $row['boughtOutsideIt'] === true));
	}//end scoped()

	/**
	 * The organisation names, when a table has rows to name and the schema is configured.
	 *
	 * @param array<string, int>                              $config The ids.
	 * @param array<string, array<int, array<string, mixed>>> $tables The vendor, SaaS and seat rows.
	 *
	 * @return array<string, string>
	 */
	private function organisationNames(array $config, array $tables): array {
		if (array_filter($tables) === [] || $config['organisation'] === 0) {
			return [];
		}

		return self::namesOf(records: $this->read(source: ['register' => $config['register'], 'schema' => $config['organisation']], filters: []));
	}//end organisationNames()

	/**
	 * The display names of records by id: `name`, else `title`; records without either are left out.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 *
	 * @return array<string, string> The names by id.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	private static function namesOf(array $records): array {
		$names = [];
		foreach ($records as $record) {
			$name = ($record['name'] ?? $record['title'] ?? null);
			if (is_string($name) === true && $name !== '' && isset($record['id']) === true) {
				$names[(string)$record['id']] = $name;
			}
		}

		return $names;
	}//end namesOf()

	/**
	 * The vendors, each with its organisation's name as `vendorName`, else its id.
	 *
	 * @param array<int, array<string, mixed>> $vendors The vendor rows.
	 * @param array<string, string>            $names   The organisation names by id.
	 *
	 * @return array<int, array<string, mixed>> The rows with `vendorName`.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	private static function vendorsNamed(array $vendors, array $names): array {
		foreach ($vendors as $index => $vendor) {
			$vendors[$index]['vendorName'] = ($names[(string)$vendor['vendorId']] ?? (string)$vendor['vendorId']);
		}

		return $vendors;
	}//end vendorsNamed()

	/**
	 * The SaaS rows with the application, supplier and organisation names, each else its id.
	 *
	 * @param array<int, array<string, mixed>>                                          $rows  The SaaS rows.
	 * @param array{organisations: array<string, string>, modules: array<string, string>} $names The names by id.
	 *
	 * @return array<int, array<string, mixed>> The rows with `applicationName`, `supplierName` and `organisationName`.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	private static function saasNamed(array $rows, array $names): array {
		foreach ($rows as $index => $row) {
			$rows[$index]['applicationName']  = ($names['modules'][$row['moduleId']] ?? $row['moduleId']);
			$rows[$index]['supplierName']     = ($names['organisations'][$row['supplierId']] ?? $row['supplierId']);
			$rows[$index]['organisationName'] = ($names['organisations'][$row['consumerId']] ?? $row['consumerId']);
		}

		return $rows;
	}//end saasNamed()

	/**
	 * The seat rows with the application and organisation names, each else its id.
	 *
	 * @param array<int, array<string, mixed>>                                          $rows  The seat rows.
	 * @param array{organisations: array<string, string>, modules: array<string, string>} $names The names by id.
	 *
	 * @return array<int, array<string, mixed>> The rows with `applicationName` and `organisationName`.
	 *
	 * @spec openspec/specs/licence-seats/spec.md#requirement-req-lsc-003-the-license-posture-page-shall-list-every-counted-licence-contract-with-its-seat-state-over-use-first
	 */
	private static function seatsNamed(array $rows, array $names): array {
		foreach ($rows as $index => $row) {
			$rows[$index]['applicationName']  = ($names['modules'][$row['moduleId']] ?? $row['moduleId']);
			$rows[$index]['organisationName'] = ($names['organisations'][$row['consumerId']] ?? $row['consumerId']);
		}

		return $rows;
	}//end seatsNamed()

	/**
	 * The modules with these ids as `{id, name}`, the name being the module's `name`, else its `title`, else its id.
	 *
	 * @param array<int, string>               $ids     The module ids.
	 * @param array<string, string> $names The module names by id.
	 *
	 * @return array<int, array{id: string, name: string}> One entry per id, in the same order.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	private static function modulesNamed(array $ids, array $names): array {
		return array_map(static fn (string $id): array => ['id' => $id, 'name' => ($names[$id] ?? $id)], $ids);
	}//end modulesNamed()

	/**
	 * The schema ids of the catalogue configuration.
	 *
	 * @return array{register: int, usage: int, module: int, contract: int, organisation: int}
	 */
	private function config(): array {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			throw new Exception('OpenRegister app is not installed');
		}

		$config = $this->catalogue->getVoorzieningenConfig();
		$ids    = [
			'register' => (int)($config['register'] ?? 0),
			'usage' => (int)($config['gebruik_schema'] ?? 0),
			'module' => (int)($config['module_schema'] ?? 0),
		];
		if (in_array(0, $ids, true) === true) {
			throw new Exception('Voorzieningen configuration not found. Please configure the schemas in the admin panel.');
		}

		return $ids + $this->optionalIds(config: $config);
	}//end config()

	/**
	 * The contract and organisation schema ids, 0 when not configured: without them the vendors carry
	 * no annualised cost, and their id as their name.
	 *
	 * @param array<string, mixed> $config The catalogue configuration.
	 *
	 * @return array{contract: int, organisation: int}
	 */
	private function optionalIds(array $config): array {
		return [
			'contract' => (int)($config['contract_schema'] ?? 0),
			'organisation' => (int)($config['organisatie_schema'] ?? 0),
		];
	}//end optionalIds()

	/**
	 * One bounded read of a schema with the caller's rights.
	 *
	 * @param array{register: int, schema: int} $source The register and schema ids.
	 * @param array<string, string> $filters The property filters.
	 *
	 * @return array<int, array<string, mixed>> The data bags.
	 */
	private function read(array $source, array $filters): array {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$result        = $objectService->searchObjectsPaginated(
			query: ([
				'@self' => $source,
				'_limit' => PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING,
			] + $filters),
			_rbac: true,
			_multitenancy: true
		);

		return $this->relations->normalizeResults(results: ($result['results'] ?? []));
	}//end read()
}//end class
