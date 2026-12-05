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
 * @covers \OCA\Stackiq\Service\Organisation\OrganisationProfileReader
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
 */
class OrganisationProfileReaderTest extends TestCase {

	private ObjectServiceInterface&MockObject $objects;

	private LoggerInterface&MockObject $logger;

	/**
	 * The mocks every test shares.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->objects = $this->createMock(ObjectServiceInterface::class);
		$this->logger  = $this->createMock(LoggerInterface::class);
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
		$config = $this->createMock(RegisterConfigReaderInterface::class);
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
		$container = $this->createMock(ContainerInterface::class);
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
				$this->assertSame(['register' => 2, 'schema' => 40], $query['@self']);
				$this->assertSame(['org-1', 'org-2'], $query['organization']);
				$this->assertSame([false, false], [$_rbac, $_multitenancy]);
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
			[
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A', 'status' => 'Actief'],
				['@self' => ['id' => 'org-2'], 'name' => 'Gemeente B'],
				['@self' => ['id' => 'org-1'], 'name' => 'Gemeente A', 'status' => 'Actief'],
			],
			$joined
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
			['id' => 'org-1', 'name' => 'A', 'website' => 'https://a.nl'],
			$this->reader()->joinOne(['id' => 'org-1', 'name' => 'A'])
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

		$this->assertNull($reader->profileTarget());
		$this->assertSame([['id' => 'org-1', 'status' => 'Concept']], $reader->join([['id' => 'org-1', 'status' => 'Concept']]));
	}//end testALocalOrganisationIsReturnedAsItIs()

	/**
	 * Without the profile schema or a catalogue register there is nothing to read.
	 *
	 * @return void
	 */
	public function testWithoutAProfileSchemaOrRegisterNothingIsRead(): void {
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertNull($this->reader(withProfileSchema: false)->profileTarget());
		$this->assertNull($this->reader(register: null)->profileTarget());
		$this->assertSame([['id' => 'org-1']], $this->reader(register: null)->join([['id' => 'org-1']]));
	}//end testWithoutAProfileSchemaOrRegisterNothingIsRead()

	/**
	 * Organisations without a uuid, or none at all, need no lookup.
	 *
	 * @return void
	 */
	public function testOrganisationsWithoutAUuidNeedNoLookup(): void {
		$this->objects->expects($this->never())->method('searchObjects');

		$this->assertSame([], $this->reader()->join([]));
		$this->assertSame([['name' => 'No id']], $this->reader()->join([['name' => 'No id']]));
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

		$this->assertSame([['id' => 'org-1']], $this->reader()->join([['id' => 'org-1']]));
	}//end testAFailedReadReturnsTheOrganisations()

	/**
	 * A count instead of a list reads as no profiles.
	 *
	 * @return void
	 */
	public function testACountReadsAsNoProfiles(): void {
		$this->objects->method('searchObjects')->willReturn(3);

		$this->assertSame([['id' => 'org-1']], $this->reader()->join([['id' => 'org-1']]));
	}//end testACountReadsAsNoProfiles()
}//end class
