<?php

/**
 * Tests for the shape-tolerant helpers of FacetService that the facet suites
 * leave open: a single filter value, objects without jsonSerialize, linked
 * module and supplier reads that fail or answer in count shape, relation
 * endpoints that are not identifiers, and objects without an identifier.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/gemma-faceted-search/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\ViewQueryBuilder;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the helper behaviour behind the facet counts.
 */
#[CoversClass(\OCA\Stackiq\Service\FacetService::class)]
#[UsesClass(\OCA\Stackiq\Service\SearchSelection::class)]
final class FacetServiceHelpersTest extends TestCase {

	/**
	 * Every warning as [message, error].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $warnings = [];

	/**
	 * Build the service with the given catalogue configuration.
	 *
	 * @param array<string, string> $config The voorzieningen configuration.
	 *
	 * @return FacetService
	 */
	private function service(array $config = ['register' => '10', 'module_schema' => '20', 'organisatie_schema' => '30']): FacetService {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getVoorzieningenConfig')->willReturn($config);

		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('warning')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->warnings[] = [$message, $context['error'] ?? null];
			}
		);

		return new FacetService(
			container: $this->createMock(ContainerInterface::class),
			catalogue: $catalogue,
			archiMateService: $this->createMock(ArchiMateService::class),
			queryBuilder: new ViewQueryBuilder(),
			userSession: $this->createMock(IUserSession::class),
			logger: $logger,
			cacheFactory: $cacheFactory
		);
	}//end service()

	/**
	 * Call a private method of the service.
	 *
	 * @param FacetService $service The service.
	 * @param string       $method  The method name.
	 * @param array        $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(FacetService $service, string $method, array $args): mixed {
		$reflection = new \ReflectionMethod(FacetService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * An object service whose searchObjects answers with the given value, or throws it.
	 *
	 * @param mixed $answer The result, or an exception to throw.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(mixed $answer): ObjectServiceInterface {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$stub = $objectService->method('searchObjects');
		if ($answer instanceof \Exception) {
			$stub->willThrowException($answer);
		} else {
			$stub->willReturn($answer);
		}

		return $objectService;
	}//end objectService()

	/**
	 * A single filter value is wrapped, trimmed, and blank or non-string values dropped.
	 *
	 * @return void
	 */
	public function testASingleFilterValueIsWrappedAndCleaned(): void {
		$normalized = $this->call(
			$this->service(),
			'normalizeFilters',
			['filters' => ['referenceComponent' => '  Zaakregistratiecomponent ', 'standard' => ['', 7, ' ']]]
		);

		$this->assertSame(['referenceComponent' => ['Zaakregistratiecomponent']], $normalized);
	}//end testASingleFilterValueIsWrappedAndCleaned()

	/**
	 * An object with getObject but no jsonSerialize is read through getObject; any other object is cast.
	 *
	 * @return void
	 */
	public function testObjectsWithoutJsonSerializeAreNormalised(): void {
		$service = $this->service();
		$entity = new class {
			/**
			 * The object payload.
			 *
			 * @return array
			 */
			public function getObject(): array {
				return ['id' => 'e1', 'name' => 'Entity'];
			}
		};
		$plain = new \stdClass();
		$plain->id = 'p1';

		$this->assertSame(['id' => 'e1', 'name' => 'Entity'], $this->call($service, 'normalizeObject', ['object' => $entity]));
		$this->assertSame(['id' => 'p1'], $this->call($service, 'normalizeObject', ['object' => $plain]));
	}//end testObjectsWithoutJsonSerializeAreNormalised()

	/**
	 * asArray keeps an array, reads a JsonSerializable entity through jsonSerialize,
	 * and turns anything else (a scalar serialisation, a plain object) into an empty array.
	 *
	 * @return void
	 */
	public function testAsArrayReadsEntitiesAndDropsEverythingElse(): void {
		$service = $this->service();
		$entity  = new class implements \JsonSerializable {
			/**
			 * The serialised entity.
			 *
			 * @return array
			 */
			public function jsonSerialize(): array {
				return ['id' => 'el-1', 'name' => 'Zaaksysteem'];
			}
		};
		$scalar  = new class implements \JsonSerializable {
			/**
			 * A serialisation that is not an array.
			 *
			 * @return string
			 */
			public function jsonSerialize(): string {
				return 'el-2';
			}
		};

		$this->assertSame(['id' => 'a'], $this->call($service, 'asArray', ['object' => ['id' => 'a']]));
		$this->assertSame(['id' => 'el-1', 'name' => 'Zaaksysteem'], $this->call($service, 'asArray', ['object' => $entity]));
		$this->assertSame([], $this->call($service, 'asArray', ['object' => $scalar]));
		$this->assertSame([], $this->call($service, 'asArray', ['object' => new \stdClass()]));
	}//end testAsArrayReadsEntitiesAndDropsEverythingElse()

	/**
	 * Without a configured module schema the linked modules are not read at all.
	 *
	 * @return void
	 */
	public function testLinkedModulesNeedAConfiguredSchema(): void {
		$objectService = $this->createMock(ObjectServiceInterface::class);
		$objectService->expects($this->never())->method('searchObjects');

		$modules = $this->call(
			$this->service(config: ['register' => '10']),
			'fetchModulesByIdentifiers',
			['objectService' => $objectService, 'identifiers' => ['m1']]
		);

		$this->assertSame([], $modules);
	}//end testLinkedModulesNeedAConfiguredSchema()

	/**
	 * A failing linked-module read is logged and resolves nothing.
	 *
	 * @return void
	 */
	public function testAFailingLinkedModuleReadIsLoggedAndEmpty(): void {
		$modules = $this->call(
			$this->service(),
			'fetchModulesByIdentifiers',
			['objectService' => $this->objectService(new \RuntimeException('search broke')), 'identifiers' => ['m1']]
		);

		$this->assertSame([], $modules);
		$this->assertSame([['FacetService: failed to batch-resolve linked modules', 'search broke']], $this->warnings);
	}//end testAFailingLinkedModuleReadIsLoggedAndEmpty()

	/**
	 * A count-shaped linked-module answer resolves nothing; a list is keyed by identifier.
	 *
	 * @return void
	 */
	public function testLinkedModulesAreKeyedByIdentifierAndACountIsIgnored(): void {
		$service = $this->service();

		$this->assertSame(
			[],
			$this->call($service, 'fetchModulesByIdentifiers', ['objectService' => $this->objectService(3), 'identifiers' => ['m1']])
		);
		$this->assertSame(
			['m1' => ['id' => 'm1', 'name' => 'Module']],
			$this->call(
				$service,
				'fetchModulesByIdentifiers',
				['objectService' => $this->objectService([['id' => 'm1', 'name' => 'Module']]), 'identifiers' => ['m1']]
			)
		);
		$this->assertSame([], $this->warnings);
	}//end testLinkedModulesAreKeyedByIdentifierAndACountIsIgnored()

	/**
	 * Relations whose endpoints are not identifiers are skipped.
	 *
	 * @return void
	 */
	public function testRelationsWithoutIdentifierEndpointsAreSkipped(): void {
		$endpoints = $this->call(
			$this->service(),
			'collectRelationEndpoints',
			[
				'relations' => [
					['source' => 'rc-1', 'target' => 'as-1'],
					['source' => 'rc-1', 'target' => ['id' => 'as-2']],
					['source' => null, 'target' => 'rc-1'],
					['source' => 'as-3', 'target' => 'rc-1'],
				],
				'refCompIds' => ['rc-1'],
			]
		);

		$this->assertSame(['rc-1' => ['as-1', 'as-3']], $endpoints);
	}//end testRelationsWithoutIdentifierEndpointsAreSkipped()

	/**
	 * Only resolved Applicatieservice endpoints are named; a component without any is left out.
	 *
	 * @return void
	 */
	public function testOnlyApplicatieserviceEndpointsAreNamed(): void {
		$names = $this->call(
			$this->service(),
			'mapEndpointsToApplicatieserviceNames',
			[
				'otherEpsByRefComp' => ['rc-1' => ['as-1', 'missing', 'proc-1', 'as-1'], 'rc-2' => ['proc-1']],
				'elementsById' => [
					'as-1' => ['gemmaType' => 'Applicatieservice', 'name' => ' Zaken API '],
					'proc-1' => ['gemmaType' => 'Bedrijfsproces', 'name' => 'Proces'],
				],
			]
		);

		$this->assertSame(['rc-1' => ['Zaken API']], $names);
	}//end testOnlyApplicatieserviceEndpointsAreNamed()

	/**
	 * A failing organisation read is logged and every supplier keeps its id as label.
	 *
	 * @return void
	 */
	public function testAFailingSupplierReadLabelsByIdAndLogs(): void {
		$names = $this->call(
			$this->service(),
			'organisationNames',
			['objectService' => $this->objectService(new \RuntimeException('org read broke')), 'identifiers' => ['o1', 'o2']]
		);

		$this->assertSame(['o1' => 'o1', 'o2' => 'o2'], $names);
		$this->assertSame([['FacetService: failed to read supplier names', 'org read broke']], $this->warnings);
	}//end testAFailingSupplierReadLabelsByIdAndLogs()

	/**
	 * A count-shaped organisation answer labels by id; a list renames only the requested ids.
	 *
	 * @return void
	 */
	public function testSupplierNamesComeFromTheReadOrFallBackToTheId(): void {
		$service = $this->service();

		$this->assertSame(
			['o1' => 'o1'],
			$this->call($service, 'organisationNames', ['objectService' => $this->objectService(2), 'identifiers' => ['o1']])
		);
		$this->assertSame(
			['o1' => 'Acme', 'o2' => 'o2'],
			$this->call(
				$service,
				'organisationNames',
				[
					'objectService' => $this->objectService([['id' => 'o1', 'name' => 'Acme'], ['id' => 'o9', 'name' => 'Other'], ['id' => 'o2', 'name' => ' ']]),
					'identifiers' => ['o1', 'o2'],
				]
			)
		);
	}//end testSupplierNamesComeFromTheReadOrFallBackToTheId()

	/**
	 * A relation field holding one identifier, a scalar or mixed entries is read tolerantly.
	 *
	 * @return void
	 */
	public function testRelatedIdentifiersAcceptEveryShape(): void {
		$service = $this->service();

		$this->assertSame(['m1'], $this->call($service, 'extractRelatedIdentifiers', ['object' => ['modules' => 'm1'], 'field' => 'modules']));
		$this->assertSame([], $this->call($service, 'extractRelatedIdentifiers', ['object' => ['modules' => 5], 'field' => 'modules']));
		$this->assertSame([], $this->call($service, 'extractRelatedIdentifiers', ['object' => [], 'field' => 'modules']));
		$this->assertSame(
			['a', '7', 'b', 'c'],
			$this->call(
				$service,
				'extractRelatedIdentifiers',
				['object' => ['modules' => ['a', ['id' => 7], ['identifier' => 'b'], ['@self' => ['id' => 'c']], ['name' => 'x'], 3.5]], 'field' => 'modules']
			)
		);
	}//end testRelatedIdentifiersAcceptEveryShape()

	/**
	 * Entries without an identifier between others leave no gaps: the answer is a list.
	 *
	 * @return void
	 */
	public function testRelatedIdentifiersAreAList(): void {
		$related = $this->call(
			service: $this->service(),
			method: 'extractRelatedIdentifiers',
			args: ['object' => ['modules' => [['name' => 'x'], 'a', 3.5, ['id' => 'b']]], 'field' => 'modules']
		);

		$this->assertSame(expected: [0 => 'a', 1 => 'b'], actual: $related);
	}//end testRelatedIdentifiersAreAList()

	/**
	 * Related names take plain strings as they are and the first name-like key of an entry.
	 *
	 * @return void
	 */
	public function testRelatedNamesTakeStringsAndNameLikeKeys(): void {
		$names = $this->call(
			$this->service(),
			'extractRelatedNames',
			['object' => ['standards' => ['StUF', ['title' => 'ZGW'], ['id' => 'nl-api'], ['identifier' => 'x', 'id' => 4], 9]], 'field' => 'standards']
		);

		$this->assertSame(['StUF', 'ZGW', 'nl-api'], $names);
	}//end testRelatedNamesTakeStringsAndNameLikeKeys()

	/**
	 * An object without any identifier gets a stable content hash as identifier.
	 *
	 * @return void
	 */
	public function testAnObjectWithoutIdentifierIsIdentifiedByItsContent(): void {
		$service = $this->service();
		$object = ['name' => 'Nameless'];

		$this->assertSame(md5(json_encode($object)), $this->call($service, 'objectIdentifier', ['object' => $object]));
		$this->assertSame('u1', $this->call($service, 'objectIdentifier', ['object' => ['uuid' => 'u1']]));
	}//end testAnObjectWithoutIdentifierIsIdentifiedByItsContent()
}//end class
