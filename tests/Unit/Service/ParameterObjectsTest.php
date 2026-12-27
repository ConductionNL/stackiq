<?php

/**
 * Tests for the small parameter objects the services and controllers pass around.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction B.V. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://www.conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Error;
use OCA\Stackiq\Controller\PreferenceTarget;
use OCA\Stackiq\Controller\PublicationAccessCheck;
use OCA\Stackiq\Repair\SchemaSlugRename;
use OCA\Stackiq\Service\ArchiMate\GemmaRelationshipEnds;
use OCA\Stackiq\Service\Cmdb\CmdbOwnerLookup;
use OCA\Stackiq\Service\ContactAccount;
use OCA\Stackiq\Service\ContractApprovalRequest;
use OCA\Stackiq\Service\CoverageIndex;
use OCA\Stackiq\Service\FullSyncRun;
use OCA\Stackiq\Service\NamedAddressBookSearch;
use OCA\Stackiq\Service\SubmitAuthorisation;
use PHPUnit\Framework\TestCase;

/**
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 *
 * @covers \OCA\Stackiq\Controller\PreferenceTarget
 * @covers \OCA\Stackiq\Controller\PublicationAccessCheck
 * @covers \OCA\Stackiq\Repair\SchemaSlugRename
 * @covers \OCA\Stackiq\Service\ArchiMate\GemmaRelationshipEnds
 * @covers \OCA\Stackiq\Service\Cmdb\CmdbOwnerLookup
 * @covers \OCA\Stackiq\Service\ContactAccount
 * @covers \OCA\Stackiq\Service\ContractApprovalRequest
 * @covers \OCA\Stackiq\Service\CoverageIndex
 * @covers \OCA\Stackiq\Service\FullSyncRun
 * @covers \OCA\Stackiq\Service\NamedAddressBookSearch
 * @covers \OCA\Stackiq\Service\SubmitAuthorisation
 *
 * @spec exclude Pure parameter objects: they carry values between classes and own no
 *  requirement of their own. The tests pin the defaults and the read-only fields the
 *  callers rely on.
 */
final class ParameterObjectsTest extends TestCase {

	/**
	 * Constructor values are kept and cannot be changed afterwards.
	 *
	 * @return void
	 */
	public function testConstructedValuesAreKeptAndReadOnly(): void {
		$target = new PreferenceTarget('alice', 'view');
		$this->assertSame('alice', $target->userId);
		$this->assertSame('view', $target->configKey);

		$lookup = new CmdbOwnerLookup('owner', ['a' => 'b']);
		$this->assertSame('owner', $lookup->column);
		$this->assertSame(['a' => 'b'], $lookup->identity);

		$coverage = new CoverageIndex(['app-1'], ['app-1' => ['x']]);
		$this->assertSame(['app-1'], $coverage->applications);
		$this->assertSame(['app-1' => ['x']], $coverage->fillableBy);

		$access = new PublicationAccessCheck('module', 'uuid-1');
		$this->assertSame('module', $access->objectType);
		$this->assertSame('uuid-1', $access->uuid);

		$this->expectException(Error::class);
		$target->userId = 'bob';

	}//end testConstructedValuesAreKeptAndReadOnly()

	/**
	 * A read-only field of the address book search cannot be reassigned.
	 *
	 * @return void
	 */
	public function testAddressBookSearchKeepsItsQueryReadOnly(): void {
		$search = new NamedAddressBookSearch('jan', 'contacts');
		$this->assertSame('jan', $search->query);
		$this->assertSame('contacts', $search->addressBookUri);
		$this->assertSame([], $search->properties);

		$this->expectException(Error::class);
		$search->query = 'piet';

	}//end testAddressBookSearchKeepsItsQueryReadOnly()

	/**
	 * Writable fields start with the defaults callers expect.
	 *
	 * @return void
	 */
	public function testWritableFieldsStartWithTheirDefaults(): void {
		$sync = new FullSyncRun();
		$this->assertSame(10, $sync->minutesBack);
		$this->assertSame('', $sync->register);
		$this->assertSame('', $sync->organizationSchema);
		$this->assertSame('', $sync->contactSchema);
		$this->assertSame([], $sync->stats);

		$submit = new SubmitAuthorisation();
		$this->assertSame('', $submit->contractUuid);
		$this->assertSame([], $submit->groupNames);
		$this->assertSame('', $submit->activeOrgUuid);

		$approval = new ContractApprovalRequest();
		$this->assertSame('', $approval->contractUuid);
		$this->assertSame([], $approval->data);
		$this->assertSame('', $approval->decisionType);

		$rename = new SchemaSlugRename();
		$this->assertSame('', $rename->from);
		$this->assertSame('', $rename->to);
		$this->assertSame('', $rename->with);
		$this->assertNull($rename->old);
		$this->assertNull($rename->new);

		$ends = new GemmaRelationshipEnds();
		$this->assertSame([], $ends->relationship);
		$this->assertSame(['', ''], $ends->ends);

		$account = new ContactAccount();
		$this->assertSame('', $account->email);
		$this->assertSame('', $account->username);
		$this->assertFalse($account->hasStoredUsername);

		$check = new PublicationAccessCheck('module', 'uuid-1');
		$this->assertNull($check->user);
		$this->assertSame([], $check->data);

	}//end testWritableFieldsStartWithTheirDefaults()

	/**
	 * Object-typed fields have no value until a caller sets one.
	 *
	 * @return void
	 */
	public function testObjectFieldsAreUnsetUntilAssigned(): void {
		$account = new ContactAccount();
		$person = new \stdClass();
		$account->contactPerson = $person;
		$this->assertSame($person, $account->contactPerson);

		$request = new ContractApprovalRequest();
		$this->expectException(Error::class);
		$request->contract;

	}//end testObjectFieldsAreUnsetUntilAssigned()
}//end class
