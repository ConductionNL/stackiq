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
	 */
	public function __construct(
		private readonly CatalogueLocator $catalogue,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly PortfolioReportDerivation $relations,
		private readonly LicensePostureFigures $figures,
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

		$usages  = $this->read(register: $config['register'], schema: $config['usage'], filters: $filters);
		$modules = $this->read(register: $config['register'], schema: $config['module'], filters: []);

		$posture = $this->figures->portfolio(modules: $modules, usages: $usages);
		if ($posture['byLicense'] === []) {
			$posture['byLicense'] = new stdClass();
		}

		return $posture;
	}//end portfolio()

	/**
	 * The register and the usage and module schema ids, checked to be usable.
	 *
	 * @return array{register: int, usage: int, module: int} The ids.
	 *
	 * @throws Exception When OpenRegister or the register configuration is unavailable.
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

		return $ids;
	}//end config()

	/**
	 * One bounded read of a schema with the caller's rights.
	 *
	 * @param int $register The register id.
	 * @param int $schema The schema id.
	 * @param array<string, string> $filters The property filters.
	 *
	 * @return array<int, array<string, mixed>> The data bags.
	 */
	private function read(int $register, int $schema, array $filters): array {
		$objectService = $this->container->get('OCA\OpenRegister\Service\ObjectService');
		$result        = $objectService->searchObjectsPaginated(
			query: ([
				'@self' => ['register' => $register, 'schema' => $schema],
				'_limit' => PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING,
			] + $filters),
			_rbac: true,
			_multitenancy: true
		);

		return $this->relations->normalizeResults(results: ($result['results'] ?? []));
	}//end read()
}//end class
