<?php

/**
 * Stackiq LandscapeScenarioReader
 *
 * Reads a scenario and its changes not applied yet, with RBAC on, for the
 * landscape comparison.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-003-an-information-manager-shall-write-a-scenario-of-additions-phase-outs-and-replacements
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DomainException;
use Exception;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OutOfBoundsException;

/**
 * Reads the scenario a landscape comparison is made for, moved out of
 * LandscapeComparisonService to keep its coupling down.
 *
 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-003-an-information-manager-shall-write-a-scenario-of-additions-phase-outs-and-replacements
 */
final class LandscapeScenarioReader {

	/**
	 * Constructor.
	 *
	 * @param RegisterConfigReaderInterface $registers Hands out OpenRegister's object service.
	 * @param PortfolioReportDerivation     $relations Normalises results and relation ids.
	 */
	public function __construct(
		private readonly RegisterConfigReaderInterface $registers,
		private readonly PortfolioReportDerivation $relations,
	) {
	}//end __construct()

	/**
	 * The scenario, read with RBAC on, checked to be the organisation's.
	 *
	 * @param string $scenarioId       The scenario id.
	 * @param string $organisationUuid The organisation the comparison is for.
	 *
	 * @return array{id: string, name: string, status: string, targetDate: string, appliedAt: string|null}
	 *
	 * @throws OutOfBoundsException When the scenario does not exist or the caller may not read it.
	 * @throws DomainException      When the scenario belongs to another organisation.
	 *
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-003-an-information-manager-shall-write-a-scenario-of-additions-phase-outs-and-replacements
	 */
	public function scenario(string $scenarioId, string $organisationUuid): array {
		try {
			$entity = $this->objectService()->find(
				id: $scenarioId,
				options: new ObjectFindOptions(register: LandscapeComparisonService::REGISTER, schema: 'scenario'),
				_rbac: true,
				_multitenancy: true
			);
		} catch (\Throwable $e) {
			$entity = null;
		}

		if ($entity === null) {
			throw new OutOfBoundsException('Scenario not found');
		}

		$data = $entity->getObject();
		if ($this->relations->resolveRelationId(value: ($data['organisation'] ?? null)) !== $organisationUuid) {
			throw new DomainException('The scenario belongs to another organisation');
		}

		$appliedAt = (string)($data['appliedAt'] ?? '');
		if ($appliedAt === '') {
			$appliedAt = null;
		}

		return [
			'id' => (string)($entity->getUuid() ?? $scenarioId),
			'name' => (string)($data['name'] ?? ''),
			'status' => (string)($data['status'] ?? ''),
			'targetDate' => (string)($data['targetDate'] ?? ''),
			'appliedAt' => $appliedAt,
		];
	}//end scenario()

	/**
	 * The scenario's changes not applied yet, read with RBAC on and bounded.
	 *
	 * @param string $scenarioId The scenario id.
	 *
	 * @return array<int,array<string,mixed>>
	 *
	 * @spec openspec/specs/future-state-scenarios/spec.md#requirement-req-fss-003-an-information-manager-shall-write-a-scenario-of-additions-phase-outs-and-replacements
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchSelection is a stateless adapter between OpenRegister search signatures.
	 */
	public function openChanges(string $scenarioId): array {
		$found = $this->searchChanges(scenarioId: $scenarioId);
		if (is_array($found) === false) {
			return [];
		}

		$changes = $this->relations->normalizeResults(results: ($found['results'] ?? $found));

		return array_values(array_filter(
			$changes,
			fn (array $change): bool => $this->relations->resolveRelationId(value: ($change['appliedTo'] ?? null)) === ''
		));
	}//end openChanges()

	/**
	 * Search the change rows of one scenario.
	 *
	 * @param string $scenarioId The scenario id.
	 *
	 * @return mixed The raw search result.
	 */
	private function searchChanges(string $scenarioId): mixed {
		$objectService = $this->objectService();

		return $objectService->searchObjectsBySlug(
			...(new SearchSelection())->bySlug(service: $objectService, register: LandscapeComparisonService::REGISTER, schema: 'scenarioChange'),
			filters: ['scenario' => $scenarioId, '_limit' => LandscapeComparisonService::CHANGE_LIMIT],
			_rbac: true,
			_multitenancy: true
		);
	}//end searchChanges()

	/**
	 * OpenRegister's object service.
	 *
	 * @return ObjectServiceInterface
	 *
	 * @throws Exception When OpenRegister is not available.
	 */
	private function objectService(): ObjectServiceInterface {
		$objectService = $this->registers->getObjectService();
		if ($objectService === null) {
			throw new Exception('OpenRegister app is not installed');
		}

		return $objectService;
	}//end objectService()
}//end class
