<?php

/**
 * Unit tests for ContractRecordStore::load.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ContractRecordStore;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Loading a contract fails closed: no register, no schema or a failed read gives no contract.
 *
 * @spec openspec/specs/contract-decision-delegation/spec.md
 */
final class ContractRecordStoreTest extends TestCase {

	/**
	 * The store over an object service and a register/schema lookup.
	 *
	 * @param ObjectServiceInterface $objects  The object service.
	 * @param int|null               $register The contract register id.
	 * @param int|null               $schema   The contract schema id.
	 * @param LoggerInterface|null   $logger   The logger.
	 *
	 * @return ContractRecordStore
	 */
	private function store(
		ObjectServiceInterface $objects,
		?int $register,
		?int $schema,
		?LoggerInterface $logger = null
	): ContractRecordStore {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(ObjectServiceInterface::class)->willReturn($objects);

		$settings = $this->createMock(ObjectTypeLocatorInterface::class);
		$settings->method('getRegisterIdForObjectType')->with('catalogContract')->willReturn($register);
		$settings->method('getSchemaIdForObjectType')->with('catalogContract')->willReturn($schema);

		return new ContractRecordStore(
			container: $container,
			settingsService: $settings,
			logger: ($logger ?? $this->createMock(LoggerInterface::class))
		);
	}//end store()

	/**
	 * Without the contract register or schema nothing is read.
	 *
	 * @return void
	 */
	public function testNoRegisterOrSchemaLoadsNothing(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('find');

		$this->assertNull($this->store(objects: $objects, register: null, schema: 4)->load(contractUuid: 'c-1'));
		$this->assertNull($this->store(objects: $objects, register: 3, schema: null)->load(contractUuid: 'c-1'));
	}//end testNoRegisterOrSchemaLoadsNothing()

	/**
	 * A failed read is logged at debug level and gives no contract.
	 *
	 * @return void
	 */
	public function testFailedReadGivesNoContract(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('find')->willThrowException(new RuntimeException('gone'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug')->with(
			'ContractApprovalService: contract lookup failed',
			['contractUuid' => 'c-1', 'error' => 'gone']
		);

		$this->assertNull($this->store(objects: $objects, register: 3, schema: 4, logger: $logger)->load(contractUuid: 'c-1'));
	}//end testFailedReadGivesNoContract()
}//end class
