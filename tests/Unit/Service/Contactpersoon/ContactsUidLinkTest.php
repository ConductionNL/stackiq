<?php

/**
 * Unit tests for ContactsUidLink.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Contactpersoon
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Contactpersoon;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Contactpersoon\ContactsUidLink;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A record's contactsUid link is on the record, or on its organisation profile.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Contactpersoon
 *
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
#[CoversClass(\OCA\Stackiq\Service\Contactpersoon\ContactsUidLink::class)]
class ContactsUidLinkTest extends TestCase {

	private const ON_RECORD = ['register' => 2, 'schema' => 9, 'onProfile' => false];

	private const ON_PROFILE = ['register' => 7, 'schema' => 30, 'onProfile' => true];

	/**
	 * On the profile, the link is read from it and written to it.
	 *
	 * @return void
	 */
	public function testOnTheProfileTheLinkIsReadAndWrittenThere(): void {
		$profiles = $this->createMock(originalClassName: OrganisationProfileWriter::class);
		$profiles->method('isOnProfile')->willReturn(true);
		$profiles->method('read')->with('org-1', ['id' => 'org-1'])->willReturn(['id' => 'org-1', 'contactsUid' => 'old']);
		$profiles->expects($this->once())->method('save')->with('org-1', ['contactsUid' => 'new']);
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObject');

		$link = new ContactsUidLink(profiles: $profiles);

		self::assertTrue(condition: $link->organisationsOnProfile());
		self::assertSame(
			expected: ['id' => 'org-1', 'contactsUid' => 'old'],
			actual: $link->read(data: ['id' => 'org-1'], uuid: 'org-1', target: self::ON_PROFILE)
		);
		$link->save(objectService: $objects, data: ['contactsUid' => 'new'], uuid: 'org-1', target: self::ON_PROFILE);
	}//end testOnTheProfileTheLinkIsReadAndWrittenThere()

	/**
	 * On the record, it is saved as a system write into its own register and schema.
	 *
	 * @return void
	 */
	public function testOnTheRecordItIsSavedAsASystemWrite(): void {
		$profiles = $this->createMock(originalClassName: OrganisationProfileWriter::class);
		$profiles->expects($this->never())->method('read');
		$profiles->expects($this->never())->method('save');
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options, bool $_rbac = true, bool $_multitenancy = true): ObjectEntity {
				self::assertSame(expected: ['contactsUid' => 'new'], actual: $object);
				self::assertSame(
					expected: [2, 9, 'p-1', false, false],
					actual: [$options->target->register, $options->target->schema, $options->uuid, $_rbac, $_multitenancy]
				);
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		$link = new ContactsUidLink(profiles: $profiles);

		self::assertSame(expected: ['a' => 1], actual: $link->read(data: ['a' => 1], uuid: 'p-1', target: self::ON_RECORD));
		$link->save(objectService: $objects, data: ['contactsUid' => 'new'], uuid: 'p-1', target: self::ON_RECORD);
	}//end testOnTheRecordItIsSavedAsASystemWrite()

	/**
	 * Without profiles, or without a uuid, the record is saved itself, without a uuid when it has none.
	 *
	 * @return void
	 */
	public function testWithoutProfilesOrAUuidTheRecordIsSavedItself(): void {
		$uuids = [];
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->exactly(count: 2))->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options) use (&$uuids): ObjectEntity {
				self::assertSame(expected: 7, actual: $options->target->register);
				$uuids[] = $options->uuid;
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		$link = new ContactsUidLink();
		self::assertFalse(condition: $link->organisationsOnProfile());
		self::assertSame(expected: ['a' => 1], actual: $link->read(data: ['a' => 1], uuid: 'org-1', target: self::ON_PROFILE));
		$link->save(objectService: $objects, data: [], uuid: 'org-1', target: self::ON_PROFILE);

		$profiles = $this->createMock(originalClassName: OrganisationProfileWriter::class);
		$profiles->expects($this->never())->method('save');
		(new ContactsUidLink(profiles: $profiles))->save(objectService: $objects, data: [], uuid: '', target: self::ON_PROFILE);

		self::assertSame(expected: ['org-1', null], actual: $uuids);
	}//end testWithoutProfilesOrAUuidTheRecordIsSavedItself()
}//end class
