<?php

/**
 * Reading a contact person under access review from the shapes OpenRegister hands back.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-28-organisations-role-mapping-and-access-review/specs/role-mapping-and-access-review/spec.md#requirement-req-rma-003-a-functional-administrator-shall-review-the-access-of-their-organisations-people
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use OCA\Stackiq\Controller\ReviewedContactPerson;
use OCA\Stackiq\Service\RoleGroupMap;
use OCP\IUser;
use OCP\IUserManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Tests for ReviewedContactPerson.
 */
#[CoversClass(ReviewedContactPerson::class)]
class ReviewedContactPersonTest extends TestCase {

	/**
	 * An entity that only has getObject(), as some OpenRegister results do.
	 *
	 * @param mixed $data What getObject() returns.
	 *
	 * @return object
	 */
	private static function objectOnly(mixed $data): object {
		return new class($data) {
			/**
			 * Constructor.
			 *
			 * @param mixed $data The object data.
			 */
			public function __construct(private readonly mixed $data) {
			}//end __construct()

			/**
			 * The object data.
			 *
			 * @return mixed
			 */
			public function getObject(): mixed {
				return $this->data;
			}//end getObject()
		};
	}//end objectOnly()

	/**
	 * Something that is not an object, or has no getObject(), is no contact person.
	 *
	 * @return void
	 */
	public function testANonEntityIsNoContactPerson(): void {
		$this->assertNull(actual: ReviewedContactPerson::fromEntity(entity: ['id' => 'cp-1']));
		$this->assertNull(actual: ReviewedContactPerson::fromEntity(entity: new \stdClass()));
	}//end testANonEntityIsNoContactPerson()

	/**
	 * An entity whose object is not an array is no contact person.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutDataIsNoContactPerson(): void {
		$this->assertNull(actual: ReviewedContactPerson::fromEntity(entity: self::objectOnly(data: 'not an array')));
	}//end testAnEntityWithoutDataIsNoContactPerson()

	/**
	 * Without getUuid() the id comes from the data, and the organisation from an object by its uuid.
	 *
	 * @return void
	 */
	public function testTheIdFallsBackToTheDataAndTheOrganisationToItsUuid(): void {
		$person = ReviewedContactPerson::fromEntity(
			entity: self::objectOnly(data: ['id' => 'cp-7', 'organisation' => ['uuid' => ' org-1 ']])
		);

		$this->assertNotNull(actual: $person);
		$this->assertSame(expected: 'cp-7', actual: $person->id);
		$this->assertSame(expected: 'org-1', actual: $person->organisationUuid);
	}//end testTheIdFallsBackToTheDataAndTheOrganisationToItsUuid()

	/**
	 * The American spelling is read when the British one holds nothing.
	 *
	 * @return void
	 */
	public function testTheOrganizationSpellingIsReadToo(): void {
		$person = ReviewedContactPerson::fromEntity(
			entity: self::objectOnly(data: ['id' => 'cp-8', 'organisation' => '  ', 'organization' => ['id' => 'org-2']])
		);

		$this->assertSame(expected: 'org-2', actual: $person?->organisationUuid);
	}//end testTheOrganizationSpellingIsReadToo()

	/**
	 * A contact person without any organisation belongs to ''.
	 *
	 * @return void
	 */
	public function testNoOrganisationIsEmpty(): void {
		$person = ReviewedContactPerson::fromEntity(entity: self::objectOnly(data: ['id' => 'cp-9', 'organisation' => ['name' => 'x']]));

		$this->assertSame(expected: '', actual: $person?->organisationUuid);
	}//end testNoOrganisationIsEmpty()

	/**
	 * An entity with neither a uuid nor a data id is no contact person.
	 *
	 * @return void
	 */
	public function testAnEntityWithoutAnIdIsNoContactPerson(): void {
		$this->assertNull(actual: ReviewedContactPerson::fromEntity(entity: self::objectOnly(data: ['name' => 'Henk'])));
	}//end testAnEntityWithoutAnIdIsNoContactPerson()

	/**
	 * A username that is not a string means no account, so no lookup and no match.
	 *
	 * @return void
	 */
	public function testANonStringUsernameIsNoAccount(): void {
		$person = new ReviewedContactPerson(id: 'cp-1', organisationUuid: '', data: ['username' => ['henk']]);

		$users = $this->createMock(originalClassName: IUserManager::class);
		$users->expects($this->never())->method('get');
		$user = $this->createMock(originalClassName: IUser::class);
		$user->method('getUID')->willReturn('henk');

		$this->assertSame(expected: '', actual: $person->username());
		$this->assertNull(actual: $person->account(userManager: $users));
		$this->assertFalse(condition: $person->isAccountOf(user: $user));
	}//end testANonStringUsernameIsNoAccount()

	/**
	 * Roles that are not a list hold no role to withdraw.
	 *
	 * @return void
	 */
	public function testRolesThatAreNotAListHoldNothingToWithdraw(): void {
		$person = new ReviewedContactPerson(id: 'cp-1', organisationUuid: '', data: ['roles' => 'beheerder']);

		$map = $this->createMock(originalClassName: RoleGroupMap::class);
		$map->expects($this->never())->method('canonicalRole');

		$this->assertNull(actual: $person->rolesWithout(roleGroupMap: $map, role: 'beheerder'));
	}//end testRolesThatAreNotAListHoldNothingToWithdraw()

	/**
	 * Blank review fields read as never reviewed; filled ones are returned as stored.
	 *
	 * @return void
	 */
	public function testReviewFields(): void {
		$never = new ReviewedContactPerson(id: 'cp-1', organisationUuid: '', data: ['accessReviewedAt' => ' ', 'accessReviewedBy' => 3]);
		$this->assertNull(actual: $never->reviewedAt());
		$this->assertNull(actual: $never->reviewedBy());

		$done = new ReviewedContactPerson(
			id: 'cp-1',
			organisationUuid: '',
			data: ['accessReviewedAt' => '2026-12-01T10:00:00Z', 'accessReviewedBy' => 'fb']
		);
		$this->assertSame(expected: '2026-12-01T10:00:00Z', actual: $done->reviewedAt());
		$this->assertSame(expected: 'fb', actual: $done->reviewedBy());
	}//end testReviewFields()
}//end class
