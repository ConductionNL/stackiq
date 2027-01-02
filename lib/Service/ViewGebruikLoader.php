<?php

/**
 * View Gebruik Loader for Stackiq
 *
 * Reads the gebruik (usage) an organisation owns, and the gebruik of the
 * applications it takes part in (deelnames), indexed by elementRef for the
 * view enrichment. Moved out of ViewService.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Closure;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use Psr\Log\LoggerInterface;

/**
 * Loads gebruik data for the view enrichment.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
class ViewGebruikLoader {

	/** @var boolean Whether the last deelnames read failed, so the view can tell the user. */
	private bool $deelnamesFailed = false;

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface               $logger              The logger.
	 * @param RegisterConfigReaderInterface $settingsService     Settings service for the register configuration.
	 * @param ViewModuleExpander            $expander            Adds the modules to the gebruik.
	 * @param ViewOpenRegisterAccess        $access              Gives OpenRegister's object service and the current organisation.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly ViewModuleExpander $expander,
		private readonly ViewOpenRegisterAccess $access,
	) {
	}//end __construct()

	/**
	 * Get regular owned gebruik data for enrichment based on elementRef linkage.
	 *
	 * Retrieves only organisation-owned gebruik via standard RBAC filtering.
	 * Deelnames gebruik is retrieved separately via getDeelnamesGebruikData().
	 *
	 * The register/schema and organisation scope are resolved from settings and
	 * the current session, so this needs no caller-supplied query options.
	 *
	 * @return array Gebruik data indexed by elementRef.
	 *
	 * @spec openspec/changes/deelnames-gebruik/tasks.md#task-2
	 */
	public function ownedData(): array {
		$this->logger->debug(message: 'Getting regular gebruik data for view enrichment');

		try {
			return $this->loadOwnedGebruik();
		} catch (\Exception $e) {
			$this->logger->error(message: 'Failed to get gebruik data', context: ['error' => $e->getMessage()]);
			return [];
		}//end try
	}//end ownedData()

	/**
	 * Load the gebruik owned by the current organisation, with its modules linked.
	 *
	 * @return array Gebruik data indexed by elementRef.
	 */
	private function loadOwnedGebruik(): array {
		$objectService = $this->access->objectService();
		if ($objectService === null) {
			return [];
		}

		$currentOrg = $this->access->currentOrganisation();

		// Use voorzieningen config for the correct gebruik register and schema.
		$target = $this->gebruikTarget(missingConfigWarning: 'Voorzieningen register or gebruik schema not configured');
		if ($target === null) {
			return [];
		}

		$query = $this->ownedGebruikQuery(target: $target, currentOrg: $currentOrg);
		$allGebruik = $this->expander->extendGebruikWithModules(allGebruik: $this->searchOwnedGebruik(objectService: $objectService, query: $query));
		$this->logOwnedGebruikTotal(allGebruik: $allGebruik, currentOrg: $currentOrg);
		return $allGebruik;
	}//end loadOwnedGebruik()

	/**
	 * The register and gebruik schema of the voorzieningen config, or null when either is missing.
	 *
	 * @param string $missingConfigWarning The warning logged when the config is incomplete.
	 *
	 * @return array|null The register and schema, or null.
	 */
	private function gebruikTarget(string $missingConfigWarning): ?array {
		$voorzConfig = $this->settingsService->getVoorzieningenConfig();
		$registerId = $voorzConfig['register'] ?? null;
		$gebruikSchemaId = $voorzConfig['gebruik_schema'] ?? null;

		if ($registerId === null || $gebruikSchemaId === null) {
			$this->logger->warning(message: $missingConfigWarning);
			return null;
		}

		return [
			'register' => $registerId,
			'schema' => $gebruikSchemaId,
		];
	}//end gebruikTarget()

	/**
	 * The query for the gebruik the current organisation owns.
	 *
	 * @param array $target The register and gebruik schema.
	 * @param string|null $currentOrg The current organisation uuid.
	 *
	 * @return array The query.
	 */
	private function ownedGebruikQuery(array $target, ?string $currentOrg): array {
		$query = [
			'@self' => $target,
			'_limit' => 500,
		];

		// Filter by organisation so only owned gebruik is returned.
		if ($currentOrg !== null) {
			$query['@self']['organisation'] = $currentOrg;
		}

		return $query;
	}//end ownedGebruikQuery()

	/**
	 * Search the owned gebruik; a failed search is logged and yields none.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array $query The owned gebruik query.
	 *
	 * @return array Gebruik data indexed by elementRef.
	 */
	private function searchOwnedGebruik(ObjectServiceInterface $objectService, array $query): array {
		return $this->guardedRead(
			read: fn (): array => $this->readOwnedGebruik(objectService: $objectService, query: $query),
			log: ['message' => 'Failed to get regular gebruik', 'schemaId' => $query['@self']['schema']]
		);
	}//end searchOwnedGebruik()

	/**
	 * Run a gebruik read; a failed read is logged and yields none.
	 *
	 * @param Closure $read     The read: fn (): array.
	 * @param array   $log      The `message` logged for a failed read and the `schemaId` it searched.
	 * @param Closure|null $onFailure Called when the read failed.
	 *
	 * @return array The read's result, or an empty array when it failed.
	 */
	private function guardedRead(Closure $read, array $log, ?Closure $onFailure=null): array {
		try {
			return $read();
		} catch (\Exception $e) {
			$this->logger->warning(message: $log['message'], context: ['schema_id' => $log['schemaId'], 'error' => $e->getMessage()]);
			if ($onFailure !== null) {
				$onFailure();
			}

			return [];
		}
	}//end guardedRead()

	/**
	 * Read the owned gebruik and group it by elementRef.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array $query The owned gebruik query.
	 *
	 * @return array Gebruik data indexed by elementRef.
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the pure query guard every search in lib/ shares.
	 */
	private function readOwnedGebruik(ObjectServiceInterface $objectService, array $query): array {
		$allGebruik = [];
		$gebruikItems = $objectService->searchObjects(SearchBounds::bounded(query: $query));
		$this->processGebruikItems(
			gebruikItems: $gebruikItems,
			allGebruik: $allGebruik,
			currentOrg: $query['@self']['organisation'] ?? '',
			type: 'regular'
		);

		$this->logOwnedGebruikRead(query: $query, gebruikItems: $gebruikItems);
		return $allGebruik;
	}//end readOwnedGebruik()

	/**
	 * Log how much owned gebruik one search returned.
	 *
	 * @param array $query The owned gebruik query.
	 * @param array $gebruikItems The gebruik it returned.
	 *
	 * @return void
	 */
	private function logOwnedGebruikRead(array $query, array $gebruikItems): void {
		$this->logger->debug(
			message: 'Retrieved regular gebruik from voorzieningen register',
			context: [
				'schema_id' => $query['@self']['schema'],
				'gebruik_count' => count(value: $gebruikItems),
				'organisation' => $query['@self']['organisation'] ?? null,
			]
		);
	}//end logOwnedGebruikRead()

	/**
	 * Log how many elementRefs carry owned gebruik.
	 *
	 * @param array $allGebruik Gebruik data indexed by elementRef.
	 * @param string|null $currentOrg The current organisation uuid.
	 *
	 * @return void
	 */
	private function logOwnedGebruikTotal(array $allGebruik, ?string $currentOrg): void {
		$this->logger->debug(
			message: 'Total regular gebruik retrieved',
			context: [
				'total_element_refs' => count(value: $allGebruik),
				'current_org' => $currentOrg,
			]
		);
	}//end logOwnedGebruikTotal()

	/**
	 * Process gebruik items, group them by elementRef, and attach type metadata.
	 *
	 * For deelnames type, also attaches source organisation metadata from the afnemer field
	 * so the UI can display which organisation owns the shared gebruik.
	 *
	 * @param array $gebruikItems Array of gebruik objects from ObjectService.
	 * @param array $allGebruik Result array indexed by elementRef (passed by reference).
	 * @param string $currentOrg Current organisation UUID.
	 * @param string $type Either 'regular' (owned) or 'deelnames' (shared via deelnemers).
	 *
	 * @return void
	 *
	 * @spec openspec/changes/deelnames-gebruik/tasks.md#task-3
	 * @spec openspec/changes/archive/2026-11-28-architecture-shared-usage-on-views/specs/shared-usage-on-views/spec.md#requirement-req-suv-001-the-gemma-view-page-must-let-a-user-show-own-and-shared-applications-on-the-view
	 */
	private function processGebruikItems(array $gebruikItems, array &$allGebruik, string $currentOrg, string $type): void {
		foreach ($gebruikItems as $item) {
			$usage = $this->usageArray(item: $item);
			if ($usage === null) {
				continue;
			}

			// Group by elementRef for quick lookup.
			$elementRef = $usage['elementRef'] ?? $usage['componentRef'] ?? $usage['moduleRef'] ?? null;
			if ($elementRef === null) {
				continue;
			}

			if (isset($allGebruik[$elementRef]) === false) {
				$allGebruik[$elementRef] = [];
			}

			$usage['_type']              = $type;
			$usage['_processed_for_org'] = $currentOrg;
			$allGebruik[$elementRef][] = $this->withSourceOrganisation(usage: $usage, type: $type);
		}//end foreach
	}//end processGebruikItems()

	/**
	 * A usage row as its serialised array, or null when it is neither an array nor serialisable.
	 *
	 * OpenRegister main answers searchObjects() with ObjectEntity rows: each is read as its
	 * serialised array, @self included.
	 *
	 * @param mixed $item The row.
	 *
	 * @return array<string, mixed>|null The usage.
	 */
	private function usageArray(mixed $item): ?array {
		$usage = $item;
		if (is_object($item) === true && method_exists($item, 'jsonSerialize') === true) {
			$usage = $item->jsonSerialize();
		}

		if (is_array($usage) === false) {
			return null;
		}

		return $usage;
	}//end usageArray()

	/**
	 * Attach the source organisation of a shared (deelnames) usage so the UI can attribute it.
	 *
	 * @param array<string, mixed> $usage The usage.
	 * @param string               $type  Either 'regular' or 'deelnames'.
	 *
	 * @return array<string, mixed> The usage, with the source organisation for deelnames.
	 */
	private function withSourceOrganisation(array $usage, string $type): array {
		if ($type !== 'deelnames') {
			return $usage;
		}

		$consumer = $usage['consumer'] ?? [];
		$usage['_sourceOrganizationId'] = $consumer['@self']['id'] ?? ($consumer['id'] ?? ($usage['@self']['organisation'] ?? null));
		$usage['_sourceOrganization']   = $consumer['name'] ?? null;

		return $usage;
	}//end withSourceOrganisation()


	/**
	 * Whether the last deelnamesData() call could not read the deelnames.
	 *
	 * @return bool True when the deelnames query failed and the data is missing.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md
	 */
	public function deelnamesFailed(): bool {
		return $this->deelnamesFailed;
	}//end deelnamesFailed()

	/**
	 * Get deelnames gebruik data for enrichment.
	 *
	 * Queries gebruiksobjecten where the current organisation appears in the deelnemers field.
	 * RBAC and multitenancy are both disabled so objects owned by other organisations are visible.
	 * Source organisation metadata is attached to each result via processGebruikItems().
	 *
	 * @return array Deelnames gebruik data indexed by elementRef.
	 *
	 * @spec openspec/changes/deelnames-gebruik/tasks.md#task-2
	 */
	public function deelnamesData(): array {
		$this->logger->debug(message: 'Getting deelnames gebruik data for view enrichment');
		$this->deelnamesFailed = false;

		try {
			return $this->loadDeelnamesGebruik();
		} catch (\Exception $e) {
			$this->logger->error(message: 'Failed to get deelnames gebruik data', context: ['error' => $e->getMessage()]);
			$this->deelnamesFailed = true;
			return [];
		}//end try
	}//end deelnamesData()

	/**
	 * Load the gebruik the current organisation takes part in, with its modules linked.
	 *
	 * @return array Deelnames gebruik data indexed by elementRef.
	 */
	private function loadDeelnamesGebruik(): array {
		$objectService = $this->access->objectService();
		if ($objectService === null) {
			return [];
		}

		$query = $this->deelnamesGebruikQuery();
		if ($query === null) {
			return [];
		}

		$found = $this->searchDeelnamesGebruik(objectService: $objectService, query: $query);
		$allDeelnames = $this->expander->extendGebruikWithModules(allGebruik: $found);
		$this->logDeelnamesGebruikTotal(allDeelnames: $allDeelnames);
		return $allDeelnames;
	}//end loadDeelnamesGebruik()

	/**
	 * The query for the gebruik in which the current organisation appears as a deelnemer.
	 *
	 * @return array|null The query, or null without an organisation or a configured register and schema.
	 */
	private function deelnamesGebruikQuery(): ?array {
		$currentOrg = $this->access->currentOrganisation();
		if ($currentOrg === null) {
			return null;
		}

		// Use voorzieningen config for the correct gebruik register and schema.
		$target = $this->gebruikTarget(missingConfigWarning: 'Voorzieningen register or gebruik schema not configured for deelnames');
		if ($target === null) {
			return null;
		}

		// Match objects where this org appears as a deelnemer.
		return ['@self' => $target, 'participants' => $currentOrg, '_limit' => 500];
	}//end deelnamesGebruikQuery()

	/**
	 * Search the deelnames gebruik; a failed search is logged and yields none.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array $query The deelnames gebruik query.
	 *
	 * @return array Deelnames gebruik data indexed by elementRef.
	 */
	private function searchDeelnamesGebruik(ObjectServiceInterface $objectService, array $query): array {
		return $this->guardedRead(
			read: fn (): array => $this->readDeelnamesGebruik(objectService: $objectService, query: $query),
			log: ['message' => 'Failed to get deelnames gebruik data; view will render without deelnames', 'schemaId' => $query['@self']['schema']],
			onFailure: function (): void {
				$this->deelnamesFailed = true;
			}
		);
	}//end searchDeelnamesGebruik()

	/**
	 * Read the deelnames gebruik of other organisations and group it by elementRef.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array $query The deelnames gebruik query.
	 *
	 * @return array Deelnames gebruik data indexed by elementRef.
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the pure query guard every search in lib/ shares.
	 */
	private function readDeelnamesGebruik(ObjectServiceInterface $objectService, array $query): array {
		$allDeelnames = [];

		// Both _rbac and _multitenancy must be false to find objects owned by other organisations.
		$deelnamesItems = $objectService->searchObjects(SearchBounds::bounded(query: $query), _rbac: false, _multitenancy: false);
		$this->processGebruikItems(gebruikItems: $deelnamesItems, allGebruik: $allDeelnames, currentOrg: $query['participants'], type: 'deelnames');

		$this->logDeelnamesGebruikRead(query: $query, deelnamesItems: $deelnamesItems);
		return $allDeelnames;
	}//end readDeelnamesGebruik()

	/**
	 * Log how much deelnames gebruik one search returned.
	 *
	 * @param array $query The deelnames gebruik query.
	 * @param array $deelnamesItems The gebruik it returned.
	 *
	 * @return void
	 */
	private function logDeelnamesGebruikRead(array $query, array $deelnamesItems): void {
		$this->logger->debug(
			message: 'Retrieved deelnames gebruik data',
			context: [
				'schema_id' => $query['@self']['schema'],
				'deelnames_count' => count(value: $deelnamesItems),
				'organisation_in_deelnemers' => $query['participants'],
			]
		);
	}//end logDeelnamesGebruikRead()

	/**
	 * Log how many elementRefs carry deelnames gebruik.
	 *
	 * @param array $allDeelnames Deelnames gebruik data indexed by elementRef.
	 *
	 * @return void
	 */
	private function logDeelnamesGebruikTotal(array $allDeelnames): void {
		$this->logger->debug(message: 'Total deelnames gebruik retrieved', context: ['total_element_refs' => count(value: $allDeelnames)]);
	}//end logDeelnamesGebruikTotal()
}//end class
