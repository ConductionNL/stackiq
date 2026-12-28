<?php

/**
 * Unit tests for OrganisationProfileWriter.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Organisation
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Organisation;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A writer sends the catalogue facts of an organisation to its profile, never the identity.
 *
 * The profile lives in register 2, schema 40.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Organisation
 *
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
#[CoversClass(\OCA\Stackiq\Service\Organisation\OrganisationProfileWriter::class)]
#[UsesClass(\OCA\Stackiq\Service\Organisation\OrganisationProfileOverlay::class)]
#[UsesClass(\OCA\Stackiq\Service\Organisation\OrganisationProfilePlan::class)]
class OrganisationProfileWriterTest extends TestCase {

	/**
	 * The reader.
	 *
	 * @var OrganisationProfileReader&MockObject
	 */
	private OrganisationProfileReader&MockObject $reader;

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The writer under test.
	 *
	 * @var OrganisationProfileWriter
	 */
	private OrganisationProfileWriter $writer;

	/**
	 * A writer over a mocked reader and object service.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->reader  = $this->createMock(originalClassName: OrganisationProfileReader::class);
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$config        = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$config->method('getObjectService')->willReturn($this->objects);
		$this->writer = new OrganisationProfileWriter(reader: $this->reader, registerConfig: $config);
	}//end setUp()

	/**
	 * The catalogue facts land on the existing profile, its other values kept, the identity left out.
	 *
	 * @return void
	 */
	public function testTheCatalogueFactsLandOnTheExistingProfile(): void {
		$this->reader->method('profileTarget')->willReturn(['register' => 2, 'schema' => 40]);
		$this->reader->method('profileOf')->with('org-1')->willReturn(
			['@self' => ['id' => 'p-1'], 'organization' => 'org-1', 'status' => 'Concept', 'website' => 'https://a.nl']
		);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				self::assertSame(
					expected: ['organization' => 'org-1', 'status' => 'Actief', 'website' => 'https://a.nl', 'publicationDate' => '2026-12-05'],
					actual: $object
				);
				self::assertSame(expected: [2, 40, 'p-1'], actual: [$options->target->register, $options->target->schema, $options->uuid]);
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		$this->writer->save(
			organisationUuid: 'org-1',
			record: ['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A', 'status' => 'Actief', 'publicationDate' => '2026-12-05']
		);
	}//end testTheCatalogueFactsLandOnTheExistingProfile()

	/**
	 * An organisation without a profile gets a new one that references it.
	 *
	 * @return void
	 */
	public function testAnOrganisationWithoutAProfileGetsOne(): void {
		$this->reader->method('profileTarget')->willReturn(['register' => 2, 'schema' => 40]);
		$this->reader->method('profileOf')->willReturn(null);
		$this->objects->expects($this->once())->method('saveObject')->willReturnCallback(
			function (array $object, ObjectSaveOptions $options): ObjectEntity {
				self::assertSame(expected: ['publicationDate' => null, 'organization' => 'org-1'], actual: $object);
				self::assertNull(actual: $options->uuid);
				return $this->createMock(originalClassName: ObjectEntity::class);
			}
		);

		$this->writer->save(organisationUuid: 'org-1', record: ['name' => 'Gemeente A', 'publicationDate' => null]);
	}//end testAnOrganisationWithoutAProfileGetsOne()

	/**
	 * Without a profile target nothing is written and the caller hears why.
	 *
	 * @return void
	 */
	public function testWithoutAProfileTargetTheWriteIsRefused(): void {
		$this->reader->method('profileTarget')->willReturn(null);
		$this->objects->expects($this->never())->method('saveObject');

		self::assertFalse(condition: $this->writer->isOnProfile());
		$this->expectException(exception: RuntimeException::class);
		$this->writer->save(organisationUuid: 'org-1', record: ['status' => 'Actief']);
	}//end testWithoutAProfileTargetTheWriteIsRefused()

	/**
	 * Without OpenRegister's object service the write is refused.
	 *
	 * @return void
	 */
	public function testWithoutTheObjectServiceTheWriteIsRefused(): void {
		$config = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$config->method('getObjectService')->willReturn(null);
		$this->reader->method('profileTarget')->willReturn(['register' => 2, 'schema' => 40]);
		$writer = new OrganisationProfileWriter(reader: $this->reader, registerConfig: $config);

		self::assertTrue(condition: $writer->isOnProfile());
		$this->expectException(exception: RuntimeException::class);
		$writer->save(organisationUuid: 'org-1', record: ['status' => 'Actief']);
	}//end testWithoutTheObjectServiceTheWriteIsRefused()

	/**
	 * A read joins the profile on by the organisation's uuid and gives the record back with its own id.
	 *
	 * @return void
	 */
	public function testAReadJoinsTheProfileOnByUuid(): void {
		$this->reader->method('joinOne')->willReturnCallback(
			function (array $organisation): array {
				self::assertSame(expected: 'org-1', actual: $organisation['id']);
				return $organisation + ['status' => 'Actief'];
			}
		);

		self::assertSame(
			expected: ['name' => 'Gemeente A', 'status' => 'Actief'],
			actual: $this->writer->read(organisationUuid: 'org-1', record: ['name' => 'Gemeente A'])
		);
		self::assertSame(
			expected: ['status' => 'Actief', 'id' => 7],
			actual: $this->writer->read(organisationUuid: 'org-1', record: ['id' => 7])
		);
	}//end testAReadJoinsTheProfileOnByUuid()
}//end class
