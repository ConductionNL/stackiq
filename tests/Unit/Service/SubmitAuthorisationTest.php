<?php

/**
 * Tests for SubmitAuthorisation.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SubmitAuthorisation;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use TypeError;

/**
 * One submit request starts empty, carries what it is given, and refuses a value of the wrong type.
 *
 * @spec openspec/changes/archive/2026-11-28-contract-approval-ownership-guard/specs/contract-decision-delegation/spec.md
 */
#[CoversClass(SubmitAuthorisation::class)]
class SubmitAuthorisationTest extends TestCase {
	/**
	 * A new request has no contract, no groups and no active organisation.
	 *
	 * @return void
	 */
	public function testANewRequestIsEmpty(): void {
		$request = new SubmitAuthorisation();

		$this->assertSame(expected: '', actual: $request->contractUuid);
		$this->assertSame(expected: [], actual: $request->groupNames);
		$this->assertSame(expected: '', actual: $request->activeOrgUuid);
	}//end testANewRequestIsEmpty()

	/**
	 * The request carries the contract, the caller's groups and the active organisation it is given.
	 *
	 * @return void
	 */
	public function testTheRequestCarriesWhatItIsGiven(): void {
		$request = new SubmitAuthorisation();
		$request->contractUuid  = 'contract-1';
		$request->groupNames    = ['inkoop', 'admin'];
		$request->activeOrgUuid = 'org-1';

		$this->assertSame(expected: 'contract-1', actual: $request->contractUuid);
		$this->assertSame(expected: ['inkoop', 'admin'], actual: $request->groupNames);
		$this->assertSame(expected: 'org-1', actual: $request->activeOrgUuid);
	}//end testTheRequestCarriesWhatItIsGiven()

	/**
	 * A group list is refused as a contract uuid: the fields are typed.
	 *
	 * @return void
	 */
	public function testAFieldRefusesAValueOfTheWrongType(): void {
		$request = new SubmitAuthorisation();

		$this->expectException(exception: TypeError::class);
		$request->contractUuid = ['contract-1'];
	}//end testAFieldRefusesAValueOfTheWrongType()
}//end class
