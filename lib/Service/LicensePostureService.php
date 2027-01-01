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
	 * Constructor.
	 *
	 * @param CatalogueLocator $catalogue Resolves the register and schema ids.
	 * @param IAppManager $appManager Checks OpenRegister is installed.
	 * @param ContainerInterface $container Lazy OpenRegister lookup.
	 * @param PortfolioReportDerivation $relations Normalises search results.
	 * @param LicensePostureFigures $figures Counts the deployments.
	 * @param LicensePostureVendors $vendors The per-vendor rollup.
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly PortfolioReportDerivation $relations,
		private readonly LicensePostureFigures $figures,
		private readonly LicensePostureVendors $vendors,
	) {
	}//end __construct()

	/**
	 * The portfolio posture of the usages the caller may read.
	 *
	 * @param string|null $organisationUuid Only the usages this organisation consumes, or null for all.
	 *
	 * @return array<string,mixed> The counts, the open share and the licence mix.
	 *
	 * @throws Exception When OpenRegister or the register configuration is unavailable.
	 *
	 * @spec openspec/changes/license-posture-endpoint/specs/software-license-posture/spec.md#requirement-the-portfolio-licence-posture-is-one-backend-answer
	 */
	#[Override]
	public function portfolio(?string $organisationUuid): array {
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

		$read = ['modules' => $modules, 'usages' => $usages, 'organisation' => $organisationUuid];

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
		$vendors   = $this->vendors->vendors(catalogue: $catalogue, contracts: $this->contracts(config: $config));
		$rollups   = ['vendors' => $this->named(vendors: $vendors, config: $config)];
		if ($read['organisation'] !== null) {
			$report                  = $this->figures->organisation(organisation: $read['organisation'], catalogue: $catalogue);
			$rollups['organisation'] = $report + ['closedModules' => self::modulesNamed(ids: $report['closedContributors'], modules: $read['modules'])];
		}

		return $rollups;
	}//end rollups()

	/**
	 * The vendors, each with its organisation's display name: `name`, else `title`, else its id.
	 *
	 * @param array<int, array<string, mixed>> $vendors The vendor rows.
	 * @param array{register: int, organisation: int} $config The register and the organisation schema id.
	 *
	 * @return array<int, array<string, mixed>> The rows with `vendorName`.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	private function named(array $vendors, array $config): array {
		$names = [];
		if ($vendors !== [] && $config['organisation'] !== 0) {
			foreach ($this->read(source: ['register' => $config['register'], 'schema' => $config['organisation']], filters: []) as $organisation) {
				$name = ($organisation['name'] ?? $organisation['title'] ?? null);
				if (is_string($name) === true && $name !== '' && isset($organisation['id']) === true) {
					$names[(string)$organisation['id']] = $name;
				}
			}
		}

		foreach ($vendors as $index => $vendor) {
			$vendors[$index]['vendorName'] = ($names[(string)$vendor['vendorId']] ?? (string)$vendor['vendorId']);
		}

		return $vendors;
	}//end named()

	/**
	 * The modules with these ids as `{id, name}`, the name being the module's `name`, else its `title`, else its id.
	 *
	 * @param array<int, string>               $ids     The module ids.
	 * @param array<int, array<string, mixed>> $modules The modules read.
	 *
	 * @return array<int, array{id: string, name: string}> One entry per id, in the same order.
	 *
	 * @spec openspec/changes/declarative-pages-g3-1-license-posture/specs/software-license-posture/spec.md
	 */
	private static function modulesNamed(array $ids, array $modules): array {
		$names = [];
		foreach ($modules as $module) {
			$name = ($module['name'] ?? $module['title'] ?? null);
			if (is_string($name) === true && $name !== '' && isset($module['id']) === true) {
				$names[(string)$module['id']] = $name;
			}
		}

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

		// The contract and organisation schemas are optional: without them the vendors carry
		// no annualised cost, and their id as their name.
		return $ids + [
			'contract' => (int)($config['contract_schema'] ?? 0),
			'organisation' => (int)($config['organisatie_schema'] ?? 0),
		];
	}//end config()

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
