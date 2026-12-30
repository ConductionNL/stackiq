<?php

/**
 * What comparable organisations use per reference component.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * @version GIT: <git_id>
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeImmutable;
use Exception;
use OCA\Stackiq\Kernel\Contracts\PeerUsageServiceInterface;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Settings\UsageSource;
use OCP\App\IAppManager;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Counts, per reference component, the applications that comparable
 * organisations use: the same organisation type and the same inhabitants
 * band, or the same type when the organisation has no inhabitants value.
 *
 * The counts are computed over every usage with the service identity, so the
 * caller's own read rules do not shrink them, and the caller must already be
 * allowed to read the organisation's report (OrganisationReportRequest). The
 * answer never carries another organisation's id or name, and a count below
 * {@see self::MIN_COUNT} is answered as null with `fewerThan`.
 *
 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-shows-what-comparable-organisations-use-req-gpl-002
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) Orchestrates one peer usage read across the register services.
 */
class PeerUsageService implements PeerUsageServiceInterface {

	/**
	 * The smallest count shown; anything below reads "fewer than 3".
	 */
	public const MIN_COUNT = 3;

	/**
	 * The lower bounds of the inhabitants bands; a band runs to the next bound.
	 */
	public const BANDS = [0, 30000, 60000, 100000, 250000];

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReaderInterface $settingsService The voorzieningen register and schemas.
	 * @param IAppManager                   $appManager      Tells whether OpenRegister is installed.
	 * @param ContainerInterface            $container       Resolves OpenRegister's ObjectService.
	 * @param LoggerInterface               $logger          Logs failed lookups.
	 * @param PortfolioReportDerivation     $relations       Normalises results and relation ids.
	 * @param OrganisationProfileReader     $profiles        Joins each shared organisation's profile on.
	 *
	 * @return void
	 */
	public function __construct(
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly IAppManager $appManager,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
		private readonly PortfolioReportDerivation $relations,
		private readonly OrganisationProfileReader $profiles,
	) {
	}//end __construct()

	/**
	 * The band an inhabitants value falls in, or null without a value.
	 *
	 * @param mixed $inhabitants The inhabitants value.
	 *
	 * @return array{min: int, max: int|null}|null
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-shows-what-comparable-organisations-use-req-gpl-002
	 */
	public static function band(mixed $inhabitants): ?array {
		if (is_int($inhabitants) === false && (is_string($inhabitants) === false || ctype_digit($inhabitants) === false)) {
			return null;
		}

		$value = (int)$inhabitants;
		$band = null;
		foreach (self::BANDS as $index => $min) {
			if ($value >= $min) {
				$band = ['min' => $min, 'max' => (self::BANDS[$index + 1] ?? null)];
			}
		}

		return $band;
	}//end band()

	/**
	 * The type and inhabitant band of the organisation asked about, by which peers are compared.
	 *
	 * @param array<string, mixed> $source           The configured registers and schemas.
	 * @param string               $organisationUuid The organisation.
	 *
	 * @return array{type: string, band: array{min: int, max: int|null}|null} The organisation's type and band.
	 */
	private function ownComparable(array $source, string $organisationUuid): array {
		$own = $this->profiles->join(organisations: $this->lookup(query: [
			'@self' => ['register' => $source['organisationRegister'], 'schema' => $source['organisation']],
			'id' => $organisationUuid,
			'_limit' => 1,
		]));

		return ['type' => (string)($own[0]['type'] ?? ''), 'band' => self::band(inhabitants: ($own[0]['inhabitants'] ?? null))];
	}//end ownComparable()

	/**
	 * The peer applications per reference component for one organisation.
	 *
	 * @param string $organisationUuid The organisation the caller may read.
	 *
	 * @return array<string, mixed> `{organisation, generatedAt, comparable, components, truncated}`.
	 *
	 * @throws Exception When OpenRegister or the voorzieningen configuration is missing.
	 *
	 * @spec openspec/changes/archive/2026-11-24-gemma-plate-views-peers-and-definitions/specs/gemma-plate/spec.md#requirement-the-plate-shows-what-comparable-organisations-use-req-gpl-002
	 */
	#[Override]
	public function build(string $organisationUuid): array {
		$source = $this->source();
		$own = $this->ownComparable(source: $source, organisationUuid: $organisationUuid);
		$peerIds = $this->comparableOrganisations(source: $source, ownId: $organisationUuid, type: $own['type'], band: $own['band']);
		$usages = $this->peerUsages(source: $source, peerIds: $peerIds);
		$modules = $this->modules(source: $source, usages: $usages['usages']);

		return [
			'organisation' => $organisationUuid,
			'generatedAt' => (new DateTimeImmutable())->format(DATE_ATOM),
			'comparable' => ($own + ['organisations' => count($peerIds)]),
			'components' => $this->components(usages: $usages['usages'], modules: $modules),
			'truncated' => $usages['truncated'],
		];
	}//end build()

	/**
	 * The register and the usage, module and organisation schemas.
	 *
	 * Usages and modules live in the catalogue register. The organisations live
	 * in the register their schema lives in: the catalogue register while they
	 * are local, the register serving OpenRegister's shared organisation once
	 * they resolve to it.
	 *
	 * @return array{register: int, usage: int, module: int, organisationRegister: int, organisation: int}
	 *
	 * @throws Exception When OpenRegister or the configuration is missing.
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 * @SuppressWarnings(PHPMD.StaticAccess) UsageSource is a pure settings reader.
	 */
	private function source(): array {
		$source = UsageSource::fromConfig(appManager: $this->appManager, config: $this->settingsService) + [
			'organisationRegister' => (int)($this->settingsService->getRegisterIdForObjectType('organization') ?? 0),
			'organisation' => (int)($this->settingsService->getSchemaIdForObjectType('organization') ?? 0),
		];
		if (in_array(0, $source, true) === true) {
			throw new Exception(UsageSource::NOT_CONFIGURED);
		}

		return $source;
	}//end source()

	/**
	 * The ids of the comparable organisations, never the organisation itself.
	 *
	 * Without a type nothing is comparable. With a band only organisations in
	 * the same band count; one without an inhabitants value is then left out.
	 *
	 * @param array<string, int>              $source The register and schemas.
	 * @param string                          $ownId  The organisation.
	 * @param string                          $type   Its type.
	 * @param array{min: int, max: int|null}|null $band Its band.
	 *
	 * @return array<int, string>
	 */
	private function comparableOrganisations(array $source, string $ownId, string $type, ?array $band): array {
		if ($type === '') {
			return [];
		}

		$ids = [];
		$organisations = $this->profiles->join(organisations: $this->lookup(query: [
			'@self' => ['register' => $source['organisationRegister'], 'schema' => $source['organisation']],
			'type' => $type,
			'_limit' => PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING,
		]));
		foreach ($organisations as $organisation) {
			$id = $this->comparableId(organisation: $organisation, ownId: $ownId, type: $type, band: $band);
			if ($id !== null) {
				$ids[] = $id;
			}
		}

		return array_values(array_unique($ids));
	}//end comparableOrganisations()

	/**
	 * The id of an organisation when it is comparable, else null.
	 *
	 * @param array<string, mixed>                $organisation The organisation.
	 * @param string                              $ownId        The organisation asking.
	 * @param string                              $type         Its type.
	 * @param array{min: int, max: int|null}|null $band         Its band.
	 *
	 * @return string|null The id, or null when it has none, is the asker, has another type or another band.
	 */
	private function comparableId(array $organisation, string $ownId, string $type, ?array $band): ?string {
		$id = $this->peerId(organisation: $organisation, ownId: $ownId, type: $type);
		if ($id === null) {
			return null;
		}

		if (self::inBand(organisation: $organisation, band: $band) === false) {
			return null;
		}

		return $id;
	}//end comparableId()

	/**
	 * Whether an organisation is in the band; every organisation is when there is no band.
	 *
	 * @param array<string, mixed>                $organisation The organisation.
	 * @param array{min: int, max: int|null}|null $band         The band.
	 *
	 * @return bool True when it is in the band or there is none.
	 */
	private static function inBand(array $organisation, ?array $band): bool {
		if ($band === null) {
			return true;
		}

		return self::band(inhabitants: ($organisation['inhabitants'] ?? null)) === $band;
	}//end inBand()

	/**
	 * The id of an organisation of the given type that is not the asker, else null.
	 *
	 * @param array<string, mixed> $organisation The organisation.
	 * @param string               $ownId        The organisation asking.
	 * @param string               $type         Its type.
	 *
	 * @return string|null The id, or null when it has none, is the asker or has another type.
	 */
	private function peerId(array $organisation, string $ownId, string $type): ?string {
		$id = $this->relations->resolveRelationId(value: ($organisation['id'] ?? ($organisation['@self']['id'] ?? null)));
		if ($id === '' || $id === $ownId) {
			return null;
		}

		if ((string) ($organisation['type'] ?? '') !== $type) {
			return null;
		}

		return $id;
	}//end peerId()

	/**
	 * The usages of the comparable organisations, bounded like the coverage report.
	 *
	 * @param array<string, int> $source  The register and schemas.
	 * @param array<int, string> $peerIds The comparable organisations.
	 *
	 * @return array{usages: array<int, array<string, mixed>>, truncated: bool}
	 */
	private function peerUsages(array $source, array $peerIds): array {
		if ($peerIds === []) {
			return ['usages' => [], 'truncated' => false];
		}

		$result = $this->search(query: [
			'@self' => ['register' => $source['register'], 'schema' => $source['usage']],
			'consumer' => $peerIds,
			'_limit' => PortfolioReportService::DEFAULT_PAGE_SIZE_CEILING,
		]);
		$usages = $this->relations->normalizeResults(results: ($result['results'] ?? []));
		$total = (int)($result['total'] ?? count($usages));

		return ['usages' => $usages, 'truncated' => $total > count($usages)];
	}//end peerUsages()

	/**
	 * The modules the usages point at, by id.
	 *
	 * @param array<string, int>                 $source The register and schemas.
	 * @param array<int, array<string, mixed>>   $usages The usages.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function modules(array $source, array $usages): array {
		$ids = $this->moduleIds(usages: $usages);
		if ($ids === []) {
			return [];
		}

		$byId  = [];
		$self  = ['register' => $source['register'], 'schema' => $source['module']];
		$query = ['@self' => $self, 'id' => $ids, '_limit' => count($ids)];
		foreach ($this->lookup(query: $query) as $module) {
			$byId[$this->relations->resolveRelationId(value: ($module['id'] ?? ($module['@self']['id'] ?? null)))] = $module;
		}

		return $byId;
	}//end modules()

	/**
	 * The distinct module ids the usages refer to.
	 *
	 * @param array $usages The usages
	 *
	 * @return array<int, string> The module ids
	 */
	private function moduleIds(array $usages): array {
		return array_values(array_unique(array_filter(array_map(
			fn (array $usage): string => $this->relations->resolveRelationId(value: ($usage['module'] ?? null)),
			$usages
		))));
	}//end moduleIds()

	/**
	 * Per reference component, the applications with the number of distinct organisations using them.
	 *
	 * @param array<int, array<string, mixed>>    $usages  The comparable organisations' usages.
	 * @param array<string, array<string, mixed>> $modules The modules by id.
	 *
	 * @return array<int, array{referenceComponent: string, applications: array<int, array<string, mixed>>}>
	 */
	private function components(array $usages, array $modules): array {
		$rows = [];
		foreach ($this->usersByComponent(usages: $usages, modules: $modules) as $componentId => $byModule) {
			$rows[] = ['referenceComponent' => (string)$componentId, 'applications' => $this->applications(byModule: $byModule, modules: $modules)];
		}

		return $rows;
	}//end components()

	/**
	 * The ids of the reference components a module realises.
	 *
	 * @param array<string, mixed> $module The module.
	 *
	 * @return array<int, string> The component ids, without empty ones.
	 */
	private function referenceComponentIds(array $module): array {
		$ids = array_map(
			fn (mixed $component): string => $this->relations->resolveRelationId(value: $component),
			(array)($module['referenceComponents'] ?? [])
		);

		return array_values(array_filter($ids, static fn (string $id): bool => $id !== ''));
	}//end referenceComponentIds()

	/**
	 * The organisations using each module, per reference component of the module.
	 *
	 * @param array<int, array<string, mixed>>    $usages  The comparable organisations' usages.
	 * @param array<string, array<string, mixed>> $modules The modules by id.
	 *
	 * @return array<string, array<string, array<string, true>>> Component id => module id => consumer id => true.
	 */
	private function usersByComponent(array $usages, array $modules): array {
		$users = [];
		foreach ($usages as $usage) {
			$pair = $this->moduleAndConsumer(usage: $usage, modules: $modules);
			if ($pair === null) {
				continue;
			}

			foreach ($this->referenceComponentIds(module: $modules[$pair['moduleId']]) as $componentId) {
				$users[$componentId][$pair['moduleId']][$pair['consumer']] = true;
			}
		}

		return $users;
	}//end usersByComponent()

	/**
	 * The module and the consumer a usage names, when both are there and the module is a known one.
	 *
	 * @param array<string, mixed>                $usage   The usage.
	 * @param array<string, array<string, mixed>> $modules The modules by id.
	 *
	 * @return array{moduleId: string, consumer: string}|null The ids, or null when the usage is not countable.
	 */
	private function moduleAndConsumer(array $usage, array $modules): ?array {
		$moduleId = $this->relations->resolveRelationId(value: ($usage['module'] ?? null));
		$consumer = $this->relations->resolveRelationId(value: ($usage['consumer'] ?? null));
		if ($moduleId === '' || $consumer === '' || isset($modules[$moduleId]) === false) {
			return null;
		}

		return ['moduleId' => $moduleId, 'consumer' => $consumer];
	}//end moduleAndConsumer()

	/**
	 * The applications of one component, most used first, counts below the minimum withheld.
	 *
	 * @param array<string, array<string, true>>  $byModule The organisations per module.
	 * @param array<string, array<string, mixed>> $modules  The modules by id.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function applications(array $byModule, array $modules): array {
		uasort($byModule, static fn (array $a, array $b): int => (count($b) <=> count($a)));
		$applications = [];
		foreach ($byModule as $moduleId => $organisations) {
			$application = ['moduleId' => (string)$moduleId, 'moduleName' => (string)($modules[$moduleId]['name'] ?? ''), 'count' => count($organisations)];
			if ($application['count'] < self::MIN_COUNT) {
				$application['count'] = null;
				$application['fewerThan'] = self::MIN_COUNT;
			}

			$applications[] = $application;
		}

		return $applications;
	}//end applications()

	/**
	 * Search with the service identity.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return array<string, mixed>
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
	 */
	private function search(array $query): array {
		return (new SearchSelection())->paginatedUnscoped(service: $this->container->get('OCA\OpenRegister\Service\ObjectService'), query: $query);
	}//end search()

	/**
	 * Search and normalise, answering nothing on failure.
	 *
	 * @param array<string, mixed> $query The query.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function lookup(array $query): array {
		try {
			return $this->relations->normalizeResults(results: ($this->search(query: $query)['results'] ?? []));
		} catch (Throwable $e) {
			$this->logger->warning('PeerUsageService: lookup failed', ['error' => $e->getMessage()]);
			return [];
		}
	}//end lookup()
}//end class
