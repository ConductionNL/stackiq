<?php

/**
 * Unit tests for OrganisationProfileReader.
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
use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * A reader of the shared organisation gets each organisation's catalogue facts from its profile.
 *
 * Schema ids: the shared organisation 30, the profile 40, a local organisation
 * schema 20. The catalogue register is 2.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Organisation
 *
 *
 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
#[CoversClass(\OCA\Stackiq\Service\Organisation\OrganisationProfileReader::class)]
#[UsesClass(\OCA\Stackiq\Service\Organisation\OrganisationProfileOverlay::class)]
#[UsesClass(\OCA\Stackiq\Service\Organisation\OrganisationProfilePlan::class)]
class OrganisationProfileReaderTest extends TestCase {

	/**
	 * The object service.
	 *
	 * @var ObjectServiceInterface&MockObject
	 */
	private ObjectServiceInterface&MockObject $objects;

	/**
	 * The logger.
	 *
	 * @var LoggerInterface&MockObject
	 */
	private LoggerInterface&MockObject $logger;

	/**
	 * The mocks every test shares.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$this->logger  = $this->createMock(originalClassName: LoggerInterface::class);
	}//end setUp()

	/**
	 * The reader, with organisations resolving to the given schema.
	 *
	 * @param int      $organisationSchema The schema the organisation lookup resolves to.
	 * @param int|null $register           The catalogue register.
	 * @param bool     $withProfileSchema  Whether the profile schema is imported.
	 *
	 * @return OrganisationProfileReader
	 */
	private function reader(int $organisationSchema = 30, ?int $register = 2, bool $withProfileSchema = true): OrganisationProfileReader {
		$config = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$config->method('getSchemaIdForObjectType')->with('organization')->willReturn($organisationSchema);
		$config->method('getVoorzieningenRegisterId')->willReturn($register);
		$config->method('getObjectService')->willReturn($this->objects);

		$ids       = ['nc-organisation' => 30];
		if ($withProfileSchema === true) {
			$ids['catalogOrganization'] = 40;
		}

		$mapper    = new class($ids) {

			/**
			 * @param array<string, int> $ids Schema ids by slug.
			 */
			public function __construct(private array $ids) {
			}

			/**
			 * @param string $slug The schema slug.
			 *
			 * @return object The schema.
			 */
			public function find(string $slug): object {
				if (isset($this->ids[$slug]) === false) {
					throw new RuntimeException('schema not found');
				}

				$id = $this->ids[$slug];
				return new class($id) {

					/**
					 * @param int $id The schema id.
					 */
					public function __construct(private int $id) {
					}

					/**
					 * @return int The schema id.
					 */
					public function getId(): int {
						return $this->id;
					}
				};
			}
		};
		$container = $this->createMock(originalClassName: ContainerInterface::class);
		$container->method('get')->with('OCA\OpenRegister\Db\SchemaMapper')->willReturn($mapper);

		return new OrganisationProfileReader(registerConfig: $config, container: $container, logger: $this->logger);
	}//end reader()

	/**
	 * The profiles are read from the catalogue register for the organisations' uuids and joined on.
	 *
	 * @return void
	 */
	public function testTheProfilesCatalogueFactsAreJoinedOn(): void {
		$profile = new class {

			/**
			 * @return array<string, mixed> The profile as OpenRegister serialises it.
			 */
			public function jsonSerialize(): array {
				return ['@self' => ['id' => 'p-1'], 'organization' => 'org-1', 'status' => 'Actief', 'name' => 'Not the name'];
			}
		};
		$this->objects->expects($this->once())->method('searchObjects')->willReturnCallback(
			function (array $query = [], bool $_rbac = true, bool $_multitenancy = true) use ($profile): array {
				$this->assertSame(expected: ['register' => 2, 'schema' => 40], actual: $query['@self']);
				$this->assertSame(expected: ['org-1', 'org-2'], actual: $query['organization']);
				$this->assertSame(expected: [false, false], actual: [$_rbac, $_multitenancy]);
				return [$profile];
			}
		);

		$joined = $this->reader()->join(
			[
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A'],
				['@self' => ['id' => 'org-2'], 'name' => 'Gemeente B'],
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A'],
			]
		);

		$this->assertSame(
			expected: [
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A', 'status' => 'Actief'],
				['@self' => ['id' => 'org-2'], 'name' => 'Gemeente B'],
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A', 'status' => 'Actief'],
			],
			actual: $joined
		);
	}//end testTheProfilesCatalogueFactsAreJoinedOn()

	/**
	 * One organisation reads the same way.
	 *
	 * @return void
	 */
	public function testOneOrganisationIsJoined(): void {
		$this->objects->method('searchObjects')->willReturn([['organization' => 'org-1', 'website' => 'https://a.nl']]);

		$this->assertSame(
			expected: ['id' => 'org-1', 'name' => 'A', 'website' => 'https://a.nl'],
			actual: $this->reader()->joinOne(['id' => 'org-1', 'name' => 'A'])
		);
	}//end testOneOrganisationIsJoined()

	/**
	 * While organisations are this app's own, the facts are on them: nothing is read.
	 *
	 * @return void
	 */
	public function testALocalOrganisationIsReturnedAsItIs(): void {
		$this->objects->expects($this->never())->method('searchObjects');

		$reader = $this->reader(organisationSchema: 20);

		$this->assertNull(actual: $reader->profileTarget());
		$this->assertSame(expected: [['id' => 'org-1', 'status' => 'Concept']], actual: $reader->join([['id' => 'org-1', 'status' => 'Concept']]));
	}//end testALocalOrganisationIsReturnedAsItIs()

	/**
	 * Without the profile schema or a catalogue register there is nothing to read.
	 *
	 * @return void
	 */
	public function testWithoutAProfileSchemaOrRegisterNothingIsRead(): void {
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertNull(actual: $this->reader(withProfileSchema: false)->profileTarget());
		$this->assertNull(actual: $this->reader(register: null)->profileTarget());
		$this->assertSame(expected: [['id' => 'org-1']], actual: $this->reader(register: null)->join([['id' => 'org-1']]));
	}//end testWithoutAProfileSchemaOrRegisterNothingIsRead()

	/**
	 * Organisations without a uuid, or none at all, need no lookup.
	 *
	 * @return void
	 */
	public function testOrganisationsWithoutAUuidNeedNoLookup(): void {
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertSame(expected: [], actual: $this->reader()->join([]));
		$this->assertSame(expected: [['name' => 'No id']], actual: $this->reader()->join([['name' => 'No id']]));
	}//end testOrganisationsWithoutAUuidNeedNoLookup()

	/**
	 * A failed profile read is logged and the organisations still come back.
	 *
	 * @return void
	 */
	public function testAFailedReadReturnsTheOrganisations(): void {
		$this->objects->method('searchObjects')->willThrowException(new RuntimeException('down'));
		$this->logger->expects($this->once())->method('warning')->with(
			'Organisation profiles could not be read',
			['error' => 'down']
		);

		$this->assertSame(expected: [['id' => 'org-1']], actual: $this->reader()->join([['id' => 'org-1']]));
	}//end testAFailedReadReturnsTheOrganisations()

	/**
	 * One organisation's profile is found by its uuid; another organisation's is not taken for it.
	 *
	 * @return void
	 */
	public function testTheProfileOfOneOrganisation(): void {
		$this->objects->method('searchObjects')->willReturn(
			[
				['@self' => ['id' => 'p-2'], 'organization' => 'org-2'],
				['@self' => ['id' => 'p-1'], 'organization' => 'org-1', 'status' => 'Actief'],
			]
		);

		$this->assertSame(
			expected: ['@self' => ['id' => 'p-1'], 'organization' => 'org-1', 'status' => 'Actief'],
			actual: $this->reader()->profileOf(organisationUuid: 'org-1')
		);
		$this->assertNull(actual: $this->reader()->profileOf(organisationUuid: 'org-3'));
		$this->assertNull(actual: $this->reader()->profileOf(organisationUuid: ''));
		$this->assertNull(actual: $this->reader(organisationSchema: 20)->profileOf(organisationUuid: 'org-1'));
	}//end testTheProfileOfOneOrganisation()

	/**
	 * A count instead of a list reads as no profiles.
	 *
	 * @return void
	 */
	public function testACountReadsAsNoProfiles(): void {
		$this->objects->method('searchObjects')->willReturn(3);

		$this->assertSame(expected: [['id' => 'org-1']], actual: $this->reader()->join([['id' => 'org-1']]));
	}//end testACountReadsAsNoProfiles()

	/**
	 * Only profiles whose publication date has come and whose depublication date has not publish their organisation.
	 *
	 * @return void
	 */
	public function testPublishedOrganisationsFollowTheProfilesPublicationDates(): void {
		$this->objects->expects($this->exactly(count: 2))->method('searchObjects')->willReturnCallback(
			function (array $query = [], bool $_rbac = true, bool $_multitenancy = true): array {
				$this->assertSame(expected: ['register' => 2, 'schema' => 40], actual: $query['@self']);
				$this->assertSame(expected: [false, false], actual: [$_rbac, $_multitenancy]);
				return [
					['organization' => 'org-live', 'publicationDate' => '2026-01-01T00:00:00+00:00'],
					['organization' => 'org-later', 'publicationDate' => '2027-01-01T00:00:00+00:00'],
					['organization' => 'org-never'],
					['organization' => 'org-gone', 'publicationDate' => '2026-01-01T00:00:00+00:00', 'depublicationDate' => '2026-06-01T00:00:00+00:00'],
					['organization' => 'org-ending', 'publicationDate' => '2026-01-01T00:00:00+00:00', 'depublicationDate' => '2027-06-01T00:00:00+00:00'],
				];
			}
		);

		$now = '2026-12-06T12:00:00+00:00';
		$this->assertSame(expected: ['org-live', 'org-ending'], actual: $this->reader()->publishedOrganisations(candidates: null, now: $now));
		$published = $this->reader()->publishedOrganisations(candidates: ['org-live', 'org-ending', 'org-gone'], now: $now);
		$this->assertSame(expected: ['org-live', 'org-ending'], actual: $published);
	}//end testPublishedOrganisationsFollowTheProfilesPublicationDates()

	/**
	 * A date that is not a readable date publishes nothing: as publication date, or as the moment asked about.
	 *
	 * @return void
	 */
	public function testAnUnreadableDateIsNotPublished(): void {
		$this->assertFalse(OrganisationProfileReader::isPublished(profile: ['publicationDate' => 'not a date'], now: '2026-06-01T00:00:00+00:00'));
		$this->assertFalse(OrganisationProfileReader::isPublished(profile: ['publicationDate' => '2026-01-01T00:00:00+00:00'], now: 'not a date'));
		$this->assertTrue(OrganisationProfileReader::isPublished(profile: ['publicationDate' => '2026-01-01T00:00:00+00:00', 'depublicationDate' => 'not a date'], now: '2026-06-01T00:00:00+00:00'));
	}//end testAnUnreadableDateIsNotPublished()

	/**
	 * An active profile registered by a supplier, a municipality or a collaboration publishes its organisation
	 * without a publication date, as the profile's public read rules do; any other party or status does not.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function testActiveProfilesOfAPublicPartyPublishTheirOrganisation(): void {
		$this->objects->method('searchObjects')->willReturn(
			[
				['organization' => 'org-sup', 'registeredBy' => 'Supplier', 'status' => 'Active'],
				['organization' => 'org-gem', 'registeredBy' => 'Municipality', 'status' => 'Active'],
				['organization' => 'org-sam', 'registeredBy' => 'Collaboration', 'status' => 'Active'],
				['organization' => 'org-com', 'registeredBy' => 'Community', 'status' => 'Active'],
				['organization' => 'org-draft', 'registeredBy' => 'Municipality', 'status' => 'Draft'],
				['organization' => 'org-off', 'registeredBy' => 'Supplier', 'status' => 'Inactive'],
				['organization' => 'org-none', 'status' => 'Active'],
			]
		);

		$published = $this->reader()->publishedOrganisations(candidates: null, now: '2026-12-06T12:00:00+00:00');
		$this->assertSame(expected: ['org-sup', 'org-gem', 'org-sam'], actual: $published);
	}//end testActiveProfilesOfAPublicPartyPublishTheirOrganisation()

	/**
	 * A listing asks for every profile; a detail read asks for the candidates only; local organisations publish nothing.
	 *
	 * @return void
	 */
	public function testThePublicationQuestionReadsTheRightProfiles(): void {
		$asked = [];
		$this->objects->method('searchObjects')->willReturnCallback(
			function (array $query = []) use (&$asked): array {
				$asked[] = ($query['organization'] ?? null);
				return [];
			}
		);

		$this->reader()->publishedOrganisations(candidates: null, now: '2026-12-06T12:00:00+00:00');
		$this->reader()->publishedOrganisations(candidates: ['org-1'], now: '2026-12-06T12:00:00+00:00');
		$this->assertSame(expected: [null, ['org-1']], actual: $asked);

		$this->assertSame(expected: [], actual: $this->reader()->publishedOrganisations(candidates: [], now: '2026-12-06T12:00:00+00:00'));
		$local = $this->reader(organisationSchema: 99)->publishedOrganisations(candidates: null, now: '2026-12-06T12:00:00+00:00');
		$this->assertSame(expected: [], actual: $local);
		$this->assertCount(expectedCount: 2, haystack: $asked);
	}//end testThePublicationQuestionReadsTheRightProfiles()
	/**
	 * An object's data without its id: the uuid is lent for the join and taken off again.
	 *
	 * @return void
	 */
	public function testAnObjectsDataIsJoinedByItsUuid(): void {
		$this->objects->method('searchObjects')->willReturnCallback(
			function (array $query = []): array {
				$this->assertSame(expected: ['org-1'], actual: $query['organization']);
				return [['organization' => 'org-1', 'status' => 'Actief', 'contactpersonen' => ['c-1']]];
			}
		);

		$this->assertSame(
			expected: ['name' => 'A', 'contactpersonen' => ['c-1'], 'status' => 'Actief'],
			actual: $this->reader()->joinObject(uuid: 'org-1', data: ['name' => 'A'])
		);
	}//end testAnObjectsDataIsJoinedByItsUuid()

	/**
	 * Data that carries an id keeps it; without a uuid nothing is read.
	 *
	 * @return void
	 */
	public function testAnObjectsOwnIdStaysAndNoUuidReadsNothing(): void {
		$this->objects->expects($this->once())->method('searchObjects')->willReturn([['organization' => 'org-1', 'status' => 'Actief']]);

		$reader = $this->reader();
		$this->assertSame(
			expected: ['id' => 'org-1', 'name' => 'A', 'status' => 'Actief'],
			actual: $reader->joinObject(uuid: 'org-1', data: ['id' => 'org-1', 'name' => 'A'])
		);
		$this->assertSame(expected: ['name' => 'A'], actual: $reader->joinObject(uuid: '', data: ['name' => 'A']));
	}//end testAnObjectsOwnIdStaysAndNoUuidReadsNothing()
}//end class
