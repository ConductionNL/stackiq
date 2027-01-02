<?php

/**
 * Portfolio Rationalization Report Service.
 *
 * Composes a per-organisation portfolio rationalization report: Gartner TIME
 * quadrant counts on `gebruik`, end-of-support exposure (reusing the
 * `application-lifecycle-tracking` derivation), cloud-transition share (from
 * the existing `cloudServiceModel` field — no new deployment-model
 * field), and an annualised-cost overlay per quadrant (reusing the
 * `contract-administration` cost derivation). Every figure is computed at
 * query time and never persisted. Every query issued is bounded (explicit
 * `_limit` or `searchObjectsPaginated`), and results are scoped to the
 * caller-authorised organisation by the controller before this service is
 * invoked. Pure derivation rules (phase/EOL/cost/relation-id) live in
 * {@see PortfolioReportDerivation}.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Exception;
use OCA\Stackiq\Kernel\Contracts\PortfolioReportServiceInterface;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Server-side aggregation for the portfolio rationalization report.
 *
 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md
 */
class PortfolioReportService implements PortfolioReportServiceInterface {
	/**
	 * The four Gartner TIME quadrant values, matching the gebruik schema's
	 * `timeClassification` enum.
	 */
	public const QUADRANT_TOLERATE = 'Tolerate';
	public const QUADRANT_INVEST = 'Invest';
	public const QUADRANT_MIGRATE = 'Migrate';
	public const QUADRANT_ELIMINATE = 'Eliminate';

	/**
	 * The bucket for gebruiken with no `timeClassification` value set.
	 */
	public const QUADRANT_UNCLASSIFIED = 'Unclassified';

	/**
	 * Rendered quadrant order — Unclassified last, so the four TIME
	 * quadrants read in the canonical Tolerate/Invest/Migrate/Eliminate
	 * order and unclassified entries stay visible rather than omitted.
	 */
	public const QUADRANTS = [
		self::QUADRANT_TOLERATE,
		self::QUADRANT_INVEST,
		self::QUADRANT_MIGRATE,
		self::QUADRANT_ELIMINATE,
		self::QUADRANT_UNCLASSIFIED,
	];

	/**
	 * Default report page-size ceiling, mirrored from
	 * `InitializeSettings::run()`'s seeded `portfolio_report_page_size_ceiling`.
	 */
	public const DEFAULT_PAGE_SIZE_CEILING = 500;


	/**
	 * Per-row figures, quadrant totals, overlap and CSV rendering; built on first use.
	 *
	 * @var PortfolioReportFigures|null
	 */
	private ?PortfolioReportFigures $figures = null;

	/**
	 * OpenRegister reads, configuration and the relation cache; built on first use.
	 *
	 * @var PortfolioReportSource|null
	 */
	private ?PortfolioReportSource $source = null;

	/**
	 * Constructor.
	 *
	 * @param CatalogueLocator $catalogue Resolves register/schema ids.
	 * @param IAppManager $appManager The application manager.
	 * @param ContainerInterface $container The DI container (lazy OR lookup).
	 * @param LoggerInterface $logger Logger.
	 * @param IAppConfig $config App configuration (page-size ceiling).
	 * @param PortfolioReportDerivation $derivation Pure phase/EOL/cost/relation-id derivation helpers.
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
	 * Build the portfolio rationalization report for one organisation.
	 *
	 * Every OpenRegister query issued here carries an explicit `_limit`
	 * (`bound-unbounded-searchobjects-scans`). The caller (controller) MUST
	 * have already authorised the requesting user for `$organisationUuid`
	 * before invoking this method — this service does not itself gate
	 * access.
	 *
	 * @param string $organisationUuid The `afnemer` organisation UUID to report on.
	 *
	 * @return array<string,mixed> The report payload.
	 *
	 * @throws Exception When OpenRegister or the voorzieningen configuration is unavailable.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	#[Override]
	public function buildReport(string $organisationUuid): array {
		$this->source()->resetCache();
		$rows = $this->buildRows(organisationUuid: $organisationUuid);

		return [
			'organisation' => $organisationUuid,
			'generatedAt' => $rows['generatedAt'],
			'pageSizeCeiling' => $rows['ceiling'],
			'totalGebruiken' => $rows['total'],
			'includedGebruiken' => count($rows['rows']),
			'truncated' => $rows['truncated'],
		] + $this->reportFigures(rows: $rows['rows']) + ['rows' => $rows['rows']];
	}//end buildReport()

	/**
	 * The report's figures over its rows: per quadrant, as an ordered list, and the overlap.
	 *
	 * @param array<int, array<string, mixed>> $rows The report rows.
	 *
	 * @return array<string, mixed> quadrants, quadrantSummary, overlap and overlapGroups.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	private function reportFigures(array $rows): array {
		$quadrants = $this->figures()->aggregateQuadrants(rows: $rows);

		return [
			'quadrants' => $quadrants,
			'quadrantSummary' => $this->figures()->quadrantSummary(quadrants: $quadrants),
			'overlap' => count(array_filter($rows, static fn (array $row): bool => ($row['overlapsWith'] ?? []) !== [])),
			'overlapGroups' => (new PortfolioOverlapGroups())->groupsOf(rows: $rows),
		];
	}//end reportFigures()


	/**
	 * Build the CSV export of the same bounded, organisation-scoped row set
	 * the JSON report uses — never a separate unbounded/unscoped data path.
	 *
	 * @param string $organisationUuid The `afnemer` organisation UUID to export.
	 *
	 * @return string The CSV document (header + one data row per gebruik).
	 *
	 * @throws Exception When OpenRegister or the voorzieningen configuration is unavailable.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-csv-export-of-the-portfolio-report
	 */
	#[Override]
	public function buildCsv(string $organisationUuid): string {
		$this->source()->resetCache();
		$built = $this->buildRows(organisationUuid: $organisationUuid);

		return $this->figures()->csv(rows: $built['rows'], organisationUuid: $organisationUuid);
	}//end buildCsv()

	/**
	 * Fetch the organisation's gebruiken (bounded), resolve their
	 * moduleVersie/module/contract context, and build one report row per
	 * gebruik.
	 *
	 * @param string $organisationUuid The `afnemer` organisation UUID.
	 *
	 * @return array{rows: array<int,array<string,mixed>>, total: int, ceiling: int, truncated: bool, generatedAt: string}
	 *
	 * @throws Exception When OpenRegister or configuration resolution fails.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-report-aggregation-queries-are-bounded
	 */
	private function buildRows(string $organisationUuid): array {
		$run = $this->startRun(organisationUuid: $organisationUuid);

		$gebruikResult = $run->objectService->searchObjectsPaginated(query: $this->gebruikQuery(run: $run), _rbac: false, _multitenancy: false);
		$usages = $this->derivation->normalizeResults(results: $gebruikResult['results'] ?? []);
		$total = (int)($gebruikResult['total'] ?? count($usages));

		$run->contractsByGebruik = $this->source()->contractsFor(gebruikIds: $this->collectGebruikIds(usages: $usages), run: $run);

		$rows = $this->figures()->withOverlap(
			rows: $this->buildRowsFor(usages: $usages, run: $run),
			usages: $usages,
			componentNames: $this->componentNames(usages: $usages)
		);

		return [
			'rows' => $rows,
			'total' => $total,
			'ceiling' => $run->ceiling,
			'truncated' => $total > count($usages),
			'generatedAt' => $run->now->format(DATE_ATOM),
		];
	}//end buildRows()

	/**
	 * Resolve what one report build needs, in the order it was always resolved:
	 * the ObjectService, the register configuration, the ceiling, the moment.
	 *
	 * @param string $organisationUuid The `afnemer` organisation UUID.
	 *
	 * @return PortfolioReportRun The run.
	 *
	 * @throws Exception When OpenRegister or configuration resolution fails.
	 */
	private function startRun(string $organisationUuid): PortfolioReportRun {
		$run = new PortfolioReportRun();
		$run->organisationUuid = $organisationUuid;
		$run->objectService    = $this->source()->objectService();
		$run->cfg     = $this->source()->registerConfig();
		$run->ceiling = $this->source()->pageSizeCeiling();

		return $run;
	}//end startRun()

	/**
	 * The bounded gebruik query for the run's organisation.
	 *
	 * @param PortfolioReportRun $run The report run.
	 *
	 * @return array<string,mixed> The query.
	 */
	private function gebruikQuery(PortfolioReportRun $run): array {
		return [
			'@self' => [
				'register' => $run->cfg['registerId'],
				'schema' => $run->cfg['gebruikSchema'],
			],
			'consumer' => $run->organisationUuid,
			'_limit' => $run->ceiling,
		];
	}//end gebruikQuery()

	/**
	 * The resolvable uuids of a set of gebruiken, in order.
	 *
	 * @param array<int,array<string,mixed>> $usages The gebruik data bags.
	 *
	 * @return array<int,string> The uuids.
	 */
	private function collectGebruikIds(array $usages): array {
		$gebruikIds = [];
		foreach ($usages as $usage) {
			$id = $this->gebruikIdOf(usage: $usage);
			if ($id !== '') {
				$gebruikIds[] = $id;
			}
		}

		return $gebruikIds;
	}//end collectGebruikIds()

	/**
	 * The uuid of one gebruik, from its `id` or its `@self.id`.
	 *
	 * @param array<string,mixed> $usage The gebruik data bag.
	 *
	 * @return string The uuid, or '' when unresolved.
	 */
	private function gebruikIdOf(array $usage): string {
		return $this->derivation->resolveRelationId(value: $usage['id'] ?? ($usage['@self']['id'] ?? null));
	}//end gebruikIdOf()

	/**
	 * One report row per gebruik, in order.
	 *
	 * @param array<int,array<string,mixed>> $usages The gebruik data bags.
	 * @param PortfolioReportRun             $run    The report run.
	 *
	 * @return array<int,array<string,mixed>> The rows.
	 */
	private function buildRowsFor(array $usages, PortfolioReportRun $run): array {
		$rows = [];
		foreach ($usages as $usage) {
			$rows[] = $this->buildRow(usage: $usage, run: $run);
		}

		return $rows;
	}//end buildRowsFor()

	/**
	 * Build one report row for a single gebruik.
	 *
	 * The module is fetched before the moduleVersie, as it always was.
	 *
	 * @param array<string,mixed> $usage The gebruik data bag.
	 * @param PortfolioReportRun  $run   The report run.
	 *
	 * @return array<string,mixed> The row.
	 *
	 * @spec openspec/changes/portfolio-rationalization-time/specs/portfolio-rationalization-time/spec.md#requirement-portfolio-rationalization-report-aggregates-per-organisation
	 */
	private function buildRow(array $usage, PortfolioReportRun $run): array {
		$gebruikId = $this->gebruikIdOf(usage: $usage);
		$module = $this->moduleFields(usage: $usage, run: $run);
		$versionId = $this->derivation->resolveRelationId(value: $usage['moduleVersion'] ?? null);
		$moduleVersion = $this->source()->relation(id: $versionId, schemaId: $run->cfg['moduleVersieSchema']);
		$classification = $this->normalizeClassification(value: $usage['timeClassification'] ?? null);

		return $this->scoresFor(usage: $usage, classification: $classification)
			+ ['uuid' => $gebruikId]
			+ $module
			+ $this->classificationFields(usage: $usage, classification: $classification)
			+ ['lifecyclePhase' => $this->derivation->deriveLifecyclePhase(usage: $usage, now: $run->now)]
			+ $this->figures()->eolFields(moduleVersion: $moduleVersion, now: $run->now)
			+ ['hostingModel' => $this->figures()->hostingModelOf(usage: $usage)]
			+ $this->figures()->costFields(contracts: $run->contractsByGebruik[$gebruikId] ?? []);
	}//end buildRow()

	/**
	 * The module id and display name of a gebruik, fetching the module.
	 *
	 * @param array<string,mixed> $usage The gebruik data bag.
	 * @param PortfolioReportRun  $run   The report run.
	 *
	 * @return array{moduleId: string, moduleName: mixed}
	 */
	private function moduleFields(array $usage, PortfolioReportRun $run): array {
		$moduleId = $this->derivation->resolveRelationId(value: $usage['module'] ?? null);
		$module = $this->source()->relation(id: $moduleId, schemaId: $run->cfg['moduleSchema']);

		return [
			'moduleId' => $moduleId,
			'moduleName' => $module['name'] ?? $module['title'] ?? $moduleId,
		];
	}//end moduleFields()

	/**
	 * The value-assessment scores and suggestion of a gebruik.
	 *
	 * @param array<string,mixed> $usage          The gebruik data bag.
	 * @param string|null         $classification The normalized recorded classification.
	 *
	 * @return array<string,mixed> The score fields.
	 */
	private function scoresFor(array $usage, ?string $classification): array {
		return $this->derivation->valueAssessment(
			usage: $usage,
			classification: $classification,
			storedSuggestion: $this->normalizeClassification(value: $usage['suggestedTimeClassification'] ?? null)
		);
	}//end scoresFor()

	/**
	 * The TIME classification fields of a gebruik.
	 *
	 * @param array<string,mixed> $usage          The gebruik data bag.
	 * @param string|null         $classification The normalized recorded classification.
	 *
	 * @return array<string,mixed> The classification fields.
	 */
	private function classificationFields(array $usage, ?string $classification): array {
		return [
			'timeClassification' => $classification,
			'quadrant' => $classification ?? self::QUADRANT_UNCLASSIFIED,
			'timeRationale' => $usage['timeRationale'] ?? null,
			'timeReviewDate' => $usage['timeReviewDate'] ?? null,
		];
	}//end classificationFields()

	/**
	 * Normalize a raw `timeClassification` value to one of the four
	 * canonical quadrant values, or null when absent/invalid.
	 *
	 * @param mixed $value The raw stored value.
	 *
	 * @return string|null The normalized classification, or null.
	 */
	private function normalizeClassification(mixed $value): ?string {
		$valid = [
			self::QUADRANT_TOLERATE,
			self::QUADRANT_INVEST,
			self::QUADRANT_MIGRATE,
			self::QUADRANT_ELIMINATE,
		];

		if (is_string($value) === true && in_array($value, $valid, true) === true) {
			return $value;
		}

		return null;
	}//end normalizeClassification()

	/**
	 * The names of the reference components the usages name, read once per
	 * component through the relation cache.
	 *
	 * @param array<int,array<string,mixed>> $usages The usages.
	 *
	 * @return array<string,string> Names by component id; an unresolved component keeps its id.
	 *
	 * @spec openspec/specs/reference-component-coverage/spec.md#requirement-req-rcc-004-the-portfolio-rationalization-report-shall-show-overlapping-applications
	 */
	private function componentNames(array $usages): array {
		$names = [];
		foreach ($usages as $usage) {
			foreach ($this->figures()->componentIds(usage: $usage) as $componentId) {
				if (isset($names[$componentId]) === true) {
					continue;
				}

				$component = $this->source()->relation(id: $componentId, schemaId: null);
				$names[$componentId] = (string)($component['name'] ?? $component['title'] ?? $componentId);
			}
		}

		return $names;
	}//end componentNames()

	/**
	 * The data source, built on first use.
	 *
	 * @return PortfolioReportSource
	 */
	private function source(): PortfolioReportSource {
		if ($this->source === null) {
			$this->source = new PortfolioReportSource(
				catalogue: $this->catalogue,
				appManager: $this->appManager,
				container: $this->container,
				logger: $this->logger,
				config: $this->config,
				derivation: $this->derivation
			);
		}

		return $this->source;
	}//end source()

	/**
	 * The figures helper, built on first use.
	 *
	 * @return PortfolioReportFigures
	 */
	private function figures(): PortfolioReportFigures {
		if ($this->figures === null) {
			$this->figures = new PortfolioReportFigures(derivation: $this->derivation);
		}

		return $this->figures;
	}//end figures()
}//end class
