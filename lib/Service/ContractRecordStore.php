<?php

/**
 * Contract record store.
 *
 * Reads, searches and saves the contract objects the approval delegation works on.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Persistence side of ContractApprovalService, moved out of it to keep its coupling down.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */
final class ContractRecordStore {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface         $container       The DI container (lazy OR lookup).
	 * @param ObjectTypeLocatorInterface $settingsService Resolves register/schema ids.
	 * @param LoggerInterface            $logger          The logger.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly ObjectTypeLocatorInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Find the uuid of a contract whose contractNumber and decision id match.
	 *
	 * @param string $externalReference The carried contractNummer.
	 * @param string $decisionId        The concluded decision id (IDOR guard).
	 *
	 * @return string|null The matched contract uuid, or null.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	public function findUuidByReference(string $externalReference, string $decisionId): ?string {
		if ($externalReference === '' || $decisionId === '') {
			return null;
		}

		$contracts = $this->searchContractsByDecision(decisionId: $decisionId);
		return $this->contractUuidWithNumber(contracts: $contracts, externalReference: $externalReference);
	}//end findUuidByReference()

	/**
	 * Search the contracts that carry a decision id.
	 *
	 * @param string $decisionId The concluded decision id.
	 *
	 * @return array|int The contracts, or [] when OpenRegister, the register or the schema is unavailable.
	 */
	private function searchContractsByDecision(string $decisionId): array|int {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return [];
		}

		$query = $this->contractDecisionQuery(decisionId: $decisionId);
		if ($query === null) {
			return [];
		}

		return $this->searchContracts(objectService: $objectService, query: $query);
	}//end searchContractsByDecision()

	/**
	 * Build the contract search for a decision id.
	 *
	 * @param string $decisionId The concluded decision id.
	 *
	 * @return array|null The query, or null when the contract register or schema is not configured.
	 */
	private function contractDecisionQuery(string $decisionId): ?array {
		$registerId = $this->settingsService->getRegisterIdForObjectType(objectType: 'catalogContract');
		$schemaId = $this->settingsService->getSchemaIdForObjectType(objectType: 'catalogContract');
		if ($registerId === null || $schemaId === null) {
			return null;
		}

		return [
			'register' => $registerId,
			'schema' => $schemaId,
			'approvalDecisionId' => $decisionId,
			'_limit' => 50,
		];
	}//end contractDecisionQuery()

	/**
	 * Run a contract search, logging a failure as an empty result.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param array                  $query         The contract search.
	 *
	 * @return array|int The contracts found, as the object service answers them.
	 * @SuppressWarnings(PHPMD.StaticAccess) SearchBounds::bounded() is the pure query guard every search in lib/ shares.
	 */
	private function searchContracts(ObjectServiceInterface $objectService, array $query): array|int {
		try {
			// System path (decision 409): a decision outcome from decidesk is matched to
			// its contract; no field of the contract goes back to a caller.
			return $objectService->searchObjects(query: SearchBounds::bounded(query: $query), _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$this->logger->error(
				'ContractApprovalService: failed to query contract by decision id',
				['error' => $e->getMessage()]
			);
			return [];
		}//end try
	}//end searchContracts()

	/**
	 * Find the uuid of the first contract whose contractNumber equals the external reference.
	 *
	 * @param array|int $contracts         The contracts of the decision.
	 * @param string    $externalReference The carried contractNummer.
	 *
	 * @return string|null The matched contract uuid, or null.
	 */
	private function contractUuidWithNumber(array|int $contracts, string $externalReference): ?string {
		foreach ($contracts as $contract) {
			$data = $contract->getObject();
			if ((string)($data['contractNumber'] ?? '') === $externalReference) {
				return $contract->getUuid();
			}
		}

		return null;
	}//end contractUuidWithNumber()

	/**
	 * Load a contract OR object by uuid.
	 *
	 * @param string $contractUuid The contract uuid.
	 *
	 * @return \OCA\OpenRegister\Contract\ObjectEntityInterface|null The object, or null.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	public function load(string $contractUuid) {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return null;
		}

		$registerId = $this->settingsService->getRegisterIdForObjectType(objectType: 'catalogContract');
		$schemaId = $this->settingsService->getSchemaIdForObjectType(objectType: 'catalogContract');
		if ($registerId === null || $schemaId === null) {
			return null;
		}

		// Decision 409: an unscoped read. The submit route reaches it only after
		// authorizeSubmit() found the caller an admin or of the owning organisation,
		// and the owner check itself reads nothing but `_organisation`; the outcome
		// path is a system path from decidesk.
		try {
			return $objectService->find(
				id: $contractUuid,
				options: new ObjectFindOptions(register: $registerId, schema: $schemaId),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->debug(
				'ContractApprovalService: contract lookup failed',
				['contractUuid' => $contractUuid, 'error' => $e->getMessage()]
			);
			return null;
		}//end try

	}//end load()

	/**
	 * Persist a mutated contract object back to the OR store.
	 *
	 * @param \OCA\OpenRegister\Contract\ObjectEntityInterface $contract The contract entity.
	 * @param array $data The mutated object data.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	public function persist($contract, array $data): void {
		$objectService = $this->getObjectService();
		if ($objectService === null) {
			return;
		}

		(new ObjectSaver())->save(
			objectService: $objectService,
			write: [
				'object' => $data,
				'register' => $contract->getRegister(),
				'schema' => $contract->getSchema(),
				'uuid' => $contract->getUuid(),
			]
		);

	}//end persist()

	/**
	 * Lazily resolve the OpenRegister ObjectService.
	 *
	 * @return ObjectServiceInterface|null The service, or null when OpenRegister is absent.
	 */
	private function getObjectService(): ?ObjectServiceInterface {
		try {
			// Ask for the CONTRACT and narrow on the CONTRACT (ADR-084). Asking
			// for the concrete class and gating on `instanceof ObjectService`
			// made this method return null for anything that satisfies the
			// published interface without being that exact class — which is
			// every double a leaf app can build, so the ownership check silently
			// fell through to its fail-closed arm and refused an owner.
			$service = $this->container->get(ObjectServiceInterface::class);
			if ($service instanceof ObjectServiceInterface) {
				return $service;
			}
		} catch (\Throwable $e) {
			$this->logger->debug('ContractApprovalService: ObjectService not resolvable', ['error' => $e->getMessage()]);
		}//end try

		return null;
	}//end getObjectService()
}//end class
