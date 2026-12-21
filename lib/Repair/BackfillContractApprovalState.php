<?php

/**
 * Repair step that backfills the contract approval-projection default.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * For every existing `contract` object in the `voorzieningen` register that
 * does not yet carry an `approvalState`, this step writes `approvalState =
 * none` so the projection field is present and queryable. It is idempotent
 * (contracts already carrying any `approvalState` are skipped) and fail-safe:
 * it reads real OpenRegister objects (setRegister -> setSchema -> findAll) and
 * never deletes or rewrites any other field. Existing `Actief` contracts are
 * grandfathered — no retroactive decision is raised and `status` is never
 * touched (the `In onderhandeling -> Actief` transition is reserved for an
 * approved decidesk outcome only).
 *
 * All OCP service calls use POSITIONAL arguments (named args are FATAL on
 * `occ upgrade`); OpenRegister ObjectService calls use the app's established
 * named-argument convention as in MigrateContactsToNc.
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Kernel\Contracts\ContractApprovalServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Idempotent, fail-safe backfill of contract.approvalState = none.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */
class BackfillContractApprovalState implements IRepairStep {
	/**
	 * Constructor.
	 *
	 * @param IAppManager $appManager The app manager.
	 * @param RegisterConfigReaderInterface $settingsService The settings service (register/schema id resolution).
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Returns the name of this repair step.
	 *
	 * @return string The repair step name.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	#[Override]
	public function getName(): string {
		return 'Backfill contract approvalState=none for existing contracts';
	}//end getName()

	/**
	 * Run the backfill.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	#[Override]
	public function run(IOutput $output): void {
		$output->startProgress(1);

		$source = $this->contractSource(output: $output);
		if ($source === null) {
			$this->finish(output: $output);
			return;
		}

		[$objectService, $registerId, $schemaId] = $source;

		// System path (decision 409): a repair step, run by occ, that returns no contract field.
		try {
			$contracts = $objectService->setRegister($registerId)
				->setSchema($schemaId)
				->findAll(config: [], _rbac: false, _multitenancy: false);
		} catch (\Throwable $e) {
			$output->warning(sprintf('Could not read contract objects: %s', $e->getMessage()));
			$this->logger->error('[BackfillContractApprovalState] Failed to read contracts', ['error' => $e->getMessage()]);
			$this->finish(output: $output);
			return;
		}

		$backfilled = 0;
		foreach ($contracts as $contract) {
			if ($this->backfillContract(objectService: $objectService, contract: $contract) === true) {
				$backfilled++;
			}
		}

		$output->info(sprintf('Contract approvalState backfill: %d contract(s) defaulted to none', $backfilled));
		$this->finish(output: $output);
	}//end run()

	/**
	 * The ObjectService and contract register/schema to backfill with, or
	 * null (with the reason on the output) when OpenRegister, the contract
	 * register/schema or the service is missing.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return array{0: object, 1: int, 2: mixed}|null [ObjectService, registerId, schemaId], or null to skip.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	private function contractSource(IOutput $output): ?array {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$output->info('OpenRegister not installed — skipping contract approvalState backfill');
			return null;
		}

		$registerId = $this->settingsService->getVoorzieningenRegisterId();
		$schemaId = $this->settingsService->getSchemaIdForObjectType('catalogContract');
		if ($registerId === null || $schemaId === null) {
			$output->info('Contract register/schema not configured — skipping approvalState backfill');
			return null;
		}

		$objectService = $this->settingsService->getObjectService();
		if ($objectService === null) {
			$output->warning('OpenRegister ObjectService unavailable — skipping approvalState backfill');
			return null;
		}

		return [$objectService, $registerId, $schemaId];
	}//end contractSource()

	/**
	 * Gives one contract approvalState 'none' when it has none. Idempotent:
	 * any existing approvalState (incl. 'none') is left alone. Status is
	 * intentionally never touched — existing Actief contracts are
	 * grandfathered, no retroactive decision is raised.
	 *
	 * @param object $objectService The OpenRegister ObjectService.
	 * @param object $contract      The contract object entity.
	 *
	 * @return bool Whether the contract was saved with the default.
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	private function backfillContract(object $objectService, object $contract): bool {
		$data = $contract->getObject();
		if (trim((string)($data['approvalState'] ?? '')) !== '') {
			return false;
		}

		$data['approvalState'] = ContractApprovalServiceInterface::APPROVAL_NONE;
		try {
			$objectService->saveObject(
				object: $data,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(
						register: $contract->getRegister(),
						schema: $contract->getSchema()
					),
					uuid: $contract->getUuid()
				)
			);
		} catch (\Throwable $e) {
			$this->logger->error(
				'[BackfillContractApprovalState] Failed to backfill a contract',
				['uuid' => $contract->getUuid(), 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end backfillContract()

	/**
	 * Closes the single progress step.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/contract-decision-delegation/spec.md
	 */
	private function finish(IOutput $output): void {
		$output->advance(1);
		$output->finishProgress();
	}//end finish()
}//end class
