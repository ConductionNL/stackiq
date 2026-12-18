<?php

/**
 * ContractApprovalService: a concluded decidesk outcome is matched to a
 * contract only when the decision id the contract stored is the one the
 * outcome carries (the IDOR guard), by uuid first and contract number second.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ContractApprovalService;
use OCA\Stackiq\Service\SearchBounds;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\EventDispatcher\IEventDispatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Stackiq\Service\ContractRecordStore;

/**
 * Matching a decision outcome to its contract.
 */
#[CoversClass(ContractApprovalService::class)]
#[UsesClass(SearchBounds::class)]
#[UsesClass(ContractRecordStore::class)]
final class ContractApprovalOutcomeMatchTest extends TestCase {

	/**
	 * Contracts by uuid: their data.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $contracts = [];

	/**
	 * Whether the contract lookup throws.
	 *
	 * @var bool
	 */
	private bool $lookupFails = false;

	/**
	 * The searches sent.
	 *
	 * @var list<array<string, mixed>>
	 */
	private array $searches = [];

	/**
	 * Logged warnings and errors.
	 *
	 * @var list<string>
	 */
	private array $logged = [];

	/**
	 * Build the service.
	 *
	 * @param bool $openRegister Whether OpenRegister's object service is there.
	 * @param bool $configured   Whether the contract register and schema are configured.
	 *
	 * @return ContractApprovalService
	 */
	private function service(bool $openRegister = true, bool $configured = true): ContractApprovalService {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('find')->willReturnCallback(
			function (int|string $id): ?ObjectEntityInterface {
				if ($this->lookupFails === true) {
					throw new \RuntimeException('not found');
				}

				return isset($this->contracts[$id]) === true ? $this->entity((string) $id) : null;
			}
		);
		$objects->method('searchObjects')->willReturnCallback(
			function (array $query): array {
				$this->searches[] = $query;
				$found = [];
				foreach ($this->contracts as $uuid => $data) {
					if (($data['approvalDecisionId'] ?? null) === $query['approvalDecisionId']) {
						$found[] = $this->entity($uuid);
					}
				}

				return $found;
			}
		);

		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			static function (string $id) use ($objects, $openRegister): object {
				if ($openRegister === false) {
					throw new \RuntimeException('OpenRegister is not enabled');
				}

				return $objects;
			}
		);

		$locator = $this->createMock(ObjectTypeLocatorInterface::class);
		$locator->method('getRegisterIdForObjectType')->willReturn(1);
		$locator->method('getSchemaIdForObjectType')->willReturn($configured === true ? 7 : null);

		$logger = $this->createMock(LoggerInterface::class);
		foreach (['warning', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string $message): void {
					$this->logged[] = $message;
				}
			);
		}

		return new ContractApprovalService($container, $locator, $this->createMock(IEventDispatcher::class), $logger);
	}

	/**
	 * A contract entity.
	 *
	 * @param string $uuid The uuid.
	 *
	 * @return ObjectEntityInterface
	 */
	private function entity(string $uuid): ObjectEntityInterface {
		$entity = $this->createMock(ObjectEntityInterface::class);
		$entity->method('getUuid')->willReturn($uuid);
		$entity->method('getObject')->willReturn($this->contracts[$uuid]);
		return $entity;
	}

	/**
	 * Only the decision id the contract stored matches it.
	 *
	 * @return void
	 */
	public function testOnlyTheStoredDecisionIdMatchesTheContract(): void {
		$this->contracts = [
			'contract-1' => ['contractNumber' => 'C-1', 'approvalDecisionId' => 'decision-1'],
			'contract-2' => ['contractNumber' => 'C-2'],
		];
		$service = $this->service();

		$this->assertTrue($service->isDecisionForContract('contract-1', 'decision-1'));
		$this->assertFalse($service->isDecisionForContract('contract-1', 'decision-2'));
		$this->assertFalse($service->isDecisionForContract('contract-1', 'decision-10'));
		$this->assertFalse($service->isDecisionForContract('contract-2', 'decision-1'), 'A contract that stored no decision matches none.');
		$this->assertFalse($service->isDecisionForContract('contract-gone', 'decision-1'));
	}

	/**
	 * Without OpenRegister, without the contract schema, or when the lookup
	 * fails, nothing matches.
	 *
	 * @return void
	 */
	public function testNothingMatchesWhenTheContractCannotBeRead(): void {
		$this->contracts = ['contract-1' => ['approvalDecisionId' => 'decision-1']];

		$this->assertFalse($this->service(openRegister: false)->isDecisionForContract('contract-1', 'decision-1'));
		$this->assertFalse($this->service(configured: false)->isDecisionForContract('contract-1', 'decision-1'));
		$this->lookupFails = true;
		$this->assertFalse($this->service()->isDecisionForContract('contract-1', 'decision-1'));
	}

	/**
	 * The carried uuid wins when its contract stored the decision, without a search.
	 *
	 * @return void
	 */
	public function testTheOutcomeResolvesByUuidFirst(): void {
		$this->contracts = ['contract-1' => ['contractNumber' => 'C-1', 'approvalDecisionId' => 'decision-1']];

		$this->assertSame('contract-1', $this->service()->resolveContractForOutcome('contract-1', 'C-1', 'decision-1'));
		$this->assertSame([], $this->searches);
	}

	/**
	 * A spoofed uuid falls back to the contract number among the contracts
	 * that stored this decision; a number no such contract has matches nothing.
	 *
	 * @return void
	 */
	public function testTheOutcomeFallsBackToTheNumberAmongContractsWithThisDecision(): void {
		$this->contracts = [
			'contract-1' => ['contractNumber' => 'C-1', 'approvalDecisionId' => 'decision-1'],
			'contract-9' => ['contractNumber' => 'C-9', 'approvalDecisionId' => 'decision-9'],
		];
		$service = $this->service();

		$this->assertSame('contract-1', $service->resolveContractForOutcome('contract-9', 'C-1', 'decision-1'));
		$this->assertSame('decision-1', $this->searches[0]['approvalDecisionId']);
		$this->assertSame(7, $this->searches[0]['schema']);

		$this->assertNull($service->resolveContractForOutcome('contract-9', 'C-9', 'decision-1'));
		$this->assertSame(['ContractApprovalService: concluded outcome did not match any contract (decision/contract mismatch)'], $this->logged);
	}
}
