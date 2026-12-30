<?php

/**
 * Coverage tests for ArchiMateImportService branches the other suites leave out.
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
use OCA\OpenRegister\Db\Organisation;
use OCA\OpenRegister\Service\ObjectService;
use OCA\OpenRegister\Service\OrganisationService;
use OCA\Stackiq\Service\ArchiMate\ArchiMateImportScope;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\DB\IResult;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * Tests the import's guard branches, parsing helpers and statistics.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateImportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefConfigReader::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefRegisterId::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ArchiMateImportScope::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\CamelCaseNames::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\GemmaObjectReader::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\GemmaStandardLinker::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ObjectServiceLookup::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttribute::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\XmlAttributeRun::class)]
class ArchiMateImportServiceCoverageTest extends TestCase {

	/**
	 * The golden test model.
	 */
	private const FIXTURE = __DIR__ . '/../../data/archimate_golden.xml';

	/**
	 * The import service, with AMEF register 7 and schemas 10 to 15.
	 *
	 * @param bool                        $installed     Whether OpenRegister is installed.
	 * @param ObjectServiceInterface|null $objectService The object service.
	 * @param ProgressTracker|null        $tracker       The progress tracker.
	 * @param IDBConnection|null          $database      The database connection.
	 * @param LoggerInterface|null        $logger        The logger.
	 *
	 * @return ArchiMateImportService
	 */
	private function service(
		bool $installed = true,
		?ObjectServiceInterface $objectService = null,
		?ProgressTracker $tracker = null,
		?IDBConnection $database = null,
		?LoggerInterface $logger = null
	): ArchiMateImportService {
		$amef = [
			'register' => '7',
			'model_schema' => '10',
			'element_schema' => '11',
			'relation_schema' => '12',
			'view_schema' => '13',
			'organization_schema' => '14',
			'property_definition_schema' => '15',
		];
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $key === 'amef_config' ? (string) json_encode($amef) : $default
		);

		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('importer');
		$userSession = $this->createMock(IUserSession::class);
		$userSession->method('getUser')->willReturn($user);

		$appManager = $this->createMock(IAppManager::class);
		$appManager->method('isInstalled')->willReturn($installed);

		$objectService ??= $this->createMock(ObjectServiceInterface::class);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturnCallback(
			fn (string $id): ?ObjectServiceInterface => $id === ObjectService::class ? $objectService : null
		);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('getSchemaIdForObjectType')->willReturnCallback(
			fn (string $type): ?int => ['model' => 10, 'element' => 11, 'relationship' => 12, 'view' => 13, 'organization' => 14, 'property_definition' => 15][$type] ?? null
		);

		$organisation = new Organisation();
		$organisation->setUuid('org-default');
		$organisations = $this->createMock(OrganisationService::class);
		$organisations->method('ensureDefaultOrganisation')->willReturn($organisation);

		if ($database === null) {
			$result = $this->createMock(IResult::class);
			$result->method('fetch')->willReturn(false);
			$database = $this->createMock(IDBConnection::class);
			$database->method('executeQuery')->willReturn($result);
		}

		return new ArchiMateImportService(
			config: $config,
			userSession: $userSession,
			appManager: $appManager,
			container: $container,
			logger: ($logger ?? new NullLogger()),
			settingsService: $settings,
			organisationService: $organisations,
			dbConnection: $database,
			progressTracker: ($tracker ?? $this->createMock(ProgressTracker::class))
		);
	}//end service()

	/**
	 * Call a private method.
	 *
	 * @param ArchiMateImportService $service The service.
	 * @param string                 $method  The method.
	 * @param array                  $args    The arguments.
	 *
	 * @return mixed
	 */
	private function call(ArchiMateImportService $service, string $method, array $args): mixed {
		$reflection = new ReflectionMethod(ArchiMateImportService::class, $method);
		$reflection->setAccessible(true);
		return $reflection->invokeArgs($service, $args);
	}//end call()

	/**
	 * Set a private property.
	 *
	 * @param ArchiMateImportService $service The service.
	 * @param string                 $name    The property.
	 * @param mixed                  $value   The value.
	 *
	 * @return void
	 */
	private function set(ArchiMateImportService $service, string $name, mixed $value): void {
		(new ReflectionProperty(ArchiMateImportService::class, $name))->setValue($service, $value);
	}//end set()

	/**
	 * A cancel requested before conversion finishes cancels the operation and saves nothing.
	 *
	 * @return void
	 */
	public function testOptimizedImportCancelledDuringConversion(): void {
		$tracker = $this->createMock(ProgressTracker::class);
		$tracker->method('startOperation')->willReturn('archimate_import_abc12345');
		$tracker->method('isCancelRequested')->willReturn(true);
		$tracker->expects($this->once())->method('cancelOperation');

		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('saveObjects');

		$result = $this->service(objectService: $objects, tracker: $tracker)->importArchiMateFileFromPathOptimized(
			['file_path' => self::FIXTURE, 'operationId' => 'archimate_import_abc12345']
		);

		$this->assertSame(
			[
				'success' => false,
				'cancelled' => true,
				'message' => 'Import cancelled',
				'counts' => ['saved' => 0, 'updated' => 0, 'unchanged' => 0, 'invalid' => 0],
				'objects_saved' => 0,
			],
			$result
		);
	}//end testOptimizedImportCancelledDuringConversion()

	/**
	 * The classic import reports a throughput when objects were created.
	 *
	 * @return void
	 */
	public function testClassicImportReportsThroughputForCreatedObjects(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willReturn([]);
		$objects->method('saveObjects')->willReturnCallback(
			function (array $objects): array {
				$saved = [];
				foreach ($objects as $object) {
					$saved[] = new class ($object) implements \JsonSerializable {
						/**
						 * Constructor.
						 *
						 * @param array $object The saved object.
						 */
						public function __construct(private array $object) {
						}//end __construct()

						/**
						 * The saved object's UUID.
						 *
						 * @return string
						 */
						public function getUuid(): string {
							return (string) ($this->object['@self']['id'] ?? '');
						}//end getUuid()

						/**
						 * The saved object as an array.
						 *
						 * @return array
						 */
						public function jsonSerialize(): array {
							return $this->object;
						}//end jsonSerialize()
					};
				}

				return ['saved' => $saved, 'updated' => [], 'unchanged' => [], 'invalid' => []];
			}
		);

		$result = $this->service(objectService: $objects)->importArchiMateFileFromPath(['file_path' => self::FIXTURE]);

		$this->assertTrue($result['success']);
		$this->assertGreaterThan(0, $result['statistics']['omschrijving']['total_objects_created']);
		$this->assertGreaterThan(0, $result['performance_metrics']['items_per_second']);

		$counts = $result['statistics']['omschrijving'];
		$this->assertSame(
			($counts['total_objects_created'] + $counts['total_objects_updated']),
			$result['performance_metrics']['dataset_size']
		);
		$this->assertSame($counts['total_objects_created'], $result['omschrijving']['total_objects_created']);
		$this->assertSame(basename(self::FIXTURE), $result['file_info']['name']);
		$this->assertSame(filesize(self::FIXTURE), $result['file_info']['size']);
		$this->assertSame(['start_mb', 'end_mb', 'peak_mb', 'total_used_mb'], array_keys($result['memory_usage']));
	}//end testClassicImportReportsThroughputForCreatedObjects()

	/**
	 * A file that exists but cannot be read refuses.
	 *
	 * @return void
	 */
	public function testParsingAnUnreadableFileRefuses(): void {
		$path = tempnam(sys_get_temp_dir(), 'stackiq-unreadable-');
		chmod($path, 0000);
		if (is_readable($path) === true) {
			unlink($path);
			$this->markTestSkipped('Running as root: every file is readable.');
		}

		set_error_handler(static fn (): bool => true);
		try {
			$this->call($this->service(), 'parseArchiMateXml', ['filePath' => $path]);
			$this->fail('An unreadable file must refuse.');
		} catch (RuntimeException $e) {
			$this->assertSame('Failed to read file: ' . $path, $e->getMessage());
		} finally {
			restore_error_handler();
			chmod($path, 0600);
			unlink($path);
		}
	}//end testParsingAnUnreadableFileRefuses()

	/**
	 * Without OpenRegister a model is assumed new, and saving refuses.
	 *
	 * @return void
	 */
	public function testWithoutObjectServiceModelIsNewAndSavingRefuses(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('ObjectService not available, assuming new model');
		$service = $this->service(installed: false, logger: $logger);

		$this->assertFalse($this->call($service, 'checkIfModelExists', ['modelIdentifier' => 'id-m']));

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage('ObjectService not available');
		$this->call($service, 'saveObjectsToDatabase', ['objects' => [['section' => 'element']]]);
	}//end testWithoutObjectServiceModelIsNewAndSavingRefuses()

	/**
	 * A section that is not an array extracts nothing; views that are not arrays or lack an id are skipped.
	 *
	 * @return void
	 */
	public function testMalformedSectionsAndViewsAreSkipped(): void {
		$service = $this->service();
		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => ['view' => 13]]);
		$scope = new ArchiMateImportScope(modelIdentifier: 'id-m', propDefMap: []);

		$this->assertSame([], $this->call($service, 'extractSectionDataWithProperties', ['sectionData' => 'text', 'scope' => $scope]));
		$this->assertSame([], $this->call($service, 'bulkTransformViews', ['viewItems' => ['text', ['documentation' => 'no id']], 'scope' => $scope]));
	}//end testMalformedSectionsAndViewsAreSkipped()

	/**
	 * Without a model schema the model object cannot be built.
	 *
	 * @return void
	 */
	public function testModelObjectWithoutModelSchemaRefuses(): void {
		$service = $this->service();
		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => []]);

		$this->expectException(RuntimeException::class);
		$this->expectExceptionMessage("Schema ID for 'model' not found.");
		$this->call($service, 'createModelObject', ['metadata' => [], 'modelIdentifier' => 'id-m']);
	}//end testModelObjectWithoutModelSchemaRefuses()

	/**
	 * A legacy _slug becomes the object id and is removed from the data.
	 *
	 * @return void
	 */
	public function testLegacySlugBecomesTheObjectId(): void {
		$service = $this->service();
		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => ['element' => 11]]);

		$object = $this->call($service, 'createSectionObject', ['section' => 'element', 'data' => ['identifier' => 'id-x', '_slug' => 'legacy-slug']]);

		$this->assertSame('legacy-slug', $object['@self']['id']);
		$this->assertArrayNotHasKey('_slug', $object);

		$object = $this->call($service, 'createSectionObject', ['section' => 'element', 'data' => ['identifier' => 'id-y', 'Object ID' => 'given-id']]);
		$this->assertSame('given-id', $object['@self']['id']);
	}//end testLegacySlugBecomesTheObjectId()

	/**
	 * An objectId wins over a legacy _slug, which then stays in the data; an item that declares no id
	 * takes its identifier as id and the identifier without "id-" as slug; @self names the register and schema.
	 *
	 * @return void
	 */
	public function testSectionObjectIdentityAndSelfBlock(): void {
		$service = $this->service();
		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => ['element' => 11]]);

		$object = $this->call(
			$service,
			'createSectionObject',
			['section' => 'element', 'data' => ['identifier' => 'id-a', 'objectId' => 'own-id', '_slug' => 'legacy']]
		);
		$this->assertSame('own-id', $object['@self']['id']);
		$this->assertSame('id-a', $object['@self']['slug']);
		$this->assertSame('legacy', $object['_slug']);

		$object = $this->call($service, 'createSectionObject', ['section' => 'element', 'data' => ['identifier' => 'id-b']]);
		$this->assertSame('id-b', $object['@self']['id']);
		$this->assertSame('b', $object['@self']['slug']);
		$this->assertSame(7, $object['@self']['register']);
		$this->assertSame(11, $object['@self']['schema']);
		$this->assertSame(
			['register', 'schema', 'id', 'slug', 'owner', 'organisation', 'published'],
			array_keys($object['@self'])
		);
		$this->assertSame('id-b', $object['identifier']);
	}//end testSectionObjectIdentityAndSelfBlock()

	/**
	 * Without an element schema the StandaardVersie fix stops with a warning, and a database failure is logged.
	 *
	 * @return void
	 */
	public function testStandaardVersieFixStopsWithoutSchemaAndLogsDatabaseFailures(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('fixStandaardVersieUuids: Element schema ID not found in config');
		$logger->expects($this->once())->method('error')->with(
			'fixStandaardVersieUuids: Error fixing UUIDs',
			$this->callback(fn (array $context): bool => $context['error'] === 'db down' && is_string($context['trace']))
		);

		$database = $this->createMock(IDBConnection::class);
		$database->expects($this->once())->method('executeQuery')
			->with("SELECT _uuid, identifier FROM oc_openregister_table_7_11 WHERE gemma_type = 'Standaard' AND identifier IS NOT NULL")
			->willThrowException(new RuntimeException('db down'));

		$service = $this->service(database: $database, logger: $logger);

		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => []]);
		$this->call($service, 'fixStandaardVersieUuids', ['registerId' => 7]);

		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => ['element' => 11]]);
		$this->call($service, 'fixStandaardVersieUuids', ['registerId' => 7]);
	}//end testStandaardVersieFixStopsWithoutSchemaAndLogsDatabaseFailures()

	/**
	 * Property definitions without a string name are left out of the mapping.
	 *
	 * @return void
	 */
	public function testPropertyNameMappingSkipsNonStringNames(): void {
		$this->assertSame(
			['Naam' => 'naam'],
			$this->service()->getPropertyNameMapping(['p1' => 'Naam', 'p2' => []])
		);
	}//end testPropertyNameMappingSkipsNonStringNames()

	/**
	 * Without a save result the statistics are zero; invalid objects become an error per section.
	 *
	 * @return void
	 */
	public function testStatisticsFromSaveResult(): void {
		$service = $this->service();
		$empty = $this->call($service, 'buildStatisticsFromSaveResult', []);
		$this->assertSame(0, $empty['omschrijving']['total_objects_created']);
		$this->assertSame([], $empty['elements']['errors']);

		$this->set($service, 'cachedConfig', ['registerId' => 7, 'schemaIds' => ['element' => 11, 'view' => 13]]);
		$this->set($service, 'lastSaveResult', ['countsBySchema' => [13 => ['saved' => 2, 'updated' => 1, 'unchanged' => 0, 'invalid' => 3]]]);
		$stats = $this->call($service, 'buildStatisticsFromSaveResult', []);

		$this->assertSame(['created' => 2, 'updated' => 1, 'unchanged' => 0, 'errors' => ['3 validation error(s)']], $stats['views']);
		$this->assertSame(1, $stats['omschrijving']['total_errors']);
	}//end testStatisticsFromSaveResult()

	/**
	 * An unknown pattern type yields no identifier.
	 *
	 * @return void
	 */
	public function testUnknownPatternTypeYieldsNull(): void {
		$this->assertNull(
			$this->call($this->service(), 'extractIdentifierByPattern', ['item' => ['name' => ['lang' => 'nl']], 'pattern' => ['path' => ['name'], 'type' => 'unknown']])
		);
	}//end testUnknownPatternTypeYieldsNull()

	/**
	 * A pattern whose path is missing, ends on a non-string, or holds no identifierRef yields no identifier; a found one is returned.
	 *
	 * @return void
	 */
	public function testPatternsFollowTheirPathAndYieldNullWhenItIsMissing(): void {
		$service = $this->service();
		$item    = [
			'a' => ['b' => 'id-direct'],
			'w' => ['_value' => 'id-wrapped'],
			'r' => [['_attributes' => ['other' => 'x']], ['_attributes' => ['identifierRef' => 'id-ref']]],
			'n' => 5,
		];

		$this->assertSame('id-direct', $this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['a', 'b'], 'type' => 'direct']]));
		$this->assertNull($this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['a', 'missing'], 'type' => 'direct']]));
		$this->assertNull($this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['n'], 'type' => 'direct']]));
		$this->assertSame('id-wrapped', $this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['w'], 'type' => 'value']]));
		$this->assertNull($this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['x', 'w'], 'type' => 'value']]));
		$this->assertSame('id-ref', $this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['r'], 'type' => 'array_search']]));
		$this->assertNull($this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['n'], 'type' => 'array_search']]));
		$this->assertNull($this->call($service, 'extractIdentifierByPattern', ['item' => $item, 'pattern' => ['path' => ['q'], 'type' => 'array_search']]));
	}//end testPatternsFollowTheirPathAndYieldNullWhenItIsMissing()

	/**
	 * Element properties keep the property mapping and drop nested arrays.
	 *
	 * @return void
	 */
	public function testElementPropertiesKeepMappingAndDropNestedArrays(): void {
		$properties = $this->call(
			$this->service(),
			'extractElementProperties',
			['element' => ['identifier' => 'id-1', 'tags' => ['a', 'b'], 'nested' => [['x' => 1]], '_propertyMapping' => ['Naam' => 'naam']]]
		);

		$this->assertSame(
			['identifier' => 'id-1', 'tags' => ['a', 'b'], '_propertyMapping' => ['Naam' => 'naam']],
			$properties
		);
	}//end testElementPropertiesKeepMappingAndDropNestedArrays()

	/**
	 * A translucent line colour becomes rgba, and a font without size gets 12.
	 *
	 * @return void
	 */
	public function testNodeStyleTranslucentLineAndDefaultFontSize(): void {
		$node = ['font' => ['style' => 'normal']];
		$style = [
			'lineColor' => ['_attributes' => ['r' => '1', 'g' => '2', 'b' => '3', 'a' => '50']],
			'font' => ['_attributes' => ['name' => 'Arial']],
		];
		$method = new ReflectionMethod(ArchiMateImportService::class, 'applyNodeStyle');
		$method->setAccessible(true);
		$method->invokeArgs($this->service(), [&$node, $style]);

		$this->assertSame('rgba(1, 2, 3, 0.5)', $node['borderColor']);
		$this->assertSame(12, $node['font']['size']);
		$this->assertSame('Arial', $node['font']['name']);
	}//end testNodeStyleTranslucentLineAndDefaultFontSize()

	/**
	 * A fill colour with a missing channel takes 255, an opaque line colour stays rgb, and the
	 * font gets its size and colour; a font element with neither leaves the node's font alone.
	 *
	 * @return void
	 */
	public function testNodeStyleFillOpaqueLineAndFontColour(): void {
		$node  = ['font' => ['name' => 'Kept', 'weight' => 'bold']];
		$style = [
			'fillColor' => ['_attributes' => ['r' => '10', 'g' => '20']],
			'lineColor' => ['_attributes' => ['r' => '4', 'g' => '5', 'b' => '6', 'a' => '100']],
			'font' => ['_attributes' => ['size' => '9'], 'color' => ['_attributes' => ['r' => '7', 'b' => '8']]],
		];
		$method = new ReflectionMethod(ArchiMateImportService::class, 'applyNodeStyle');
		$method->setAccessible(true);
		$method->invokeArgs($this->service(), [&$node, $style]);

		$this->assertSame(expected: 'rgb(10, 20, 255)', actual: $node['color']);
		$this->assertSame(expected: 'rgb(4, 5, 6)', actual: $node['borderColor']);
		$this->assertSame(
			expected: ['name' => 'Segoe UI, Arial', 'weight' => 'bold', 'size' => 9, 'style' => 'normal', 'color' => 'rgb(7, 0, 8)'],
			actual: $node['font']
		);

		$bare = ['font' => ['name' => 'Kept']];
		$method->invokeArgs($this->service(), [&$bare, ['font' => ['other' => 'x']]]);
		$this->assertSame(expected: ['font' => ['name' => 'Kept']], actual: $bare);
	}//end testNodeStyleFillOpaqueLineAndFontColour()

	/**
	 * Small helpers: namespaced node types, text values, xsi types and relationship ends from attributes.
	 *
	 * @return void
	 */
	public function testAttributeAndTextHelpers(): void {
		$service = $this->service();

		$this->assertSame('businessservice', $this->call($service, 'extractNodeType', ['node' => ['_attributes' => ['xsi:type' => 'archimate:BusinessService']]]));
		$this->assertSame('tekst', $this->call($service, 'textValue', ['value' => ['_value' => 'tekst']]));
		$this->assertSame('plain', $this->call($service, 'textValue', ['value' => 'plain']));

		$object = [];
		$item = ['_attributes' => ['xsi:type' => 'Serving', 'source' => 'id-a', 'target' => 'id-b']];
		foreach (['copyXsiType', 'copyRelationshipEnds'] as $name) {
			$method = new ReflectionMethod(ArchiMateImportService::class, $name);
			$method->setAccessible(true);
			$method->invokeArgs($service, [&$object, $item]);
		}

		$this->assertSame(['type' => 'Serving', 'source' => 'id-a', 'target' => 'id-b'], $object);
	}//end testAttributeAndTextHelpers()

	/**
	 * Section data without a known item key is one item, and non-array items are left out of the lookups.
	 *
	 * @return void
	 */
	public function testItemsFallbackAndLookupsSkipNonArrays(): void {
		$service = $this->service();

		$this->assertSame([['foo' => 'bar']], $this->call($service, 'findItemsSimplified', ['sectionData' => ['foo' => 'bar'], 'sectionType' => 'element']));

		$item = ['_attributes' => ['identifier' => 'id-1']];
		$lookups = $this->call($service, 'buildAllLookupsSimultaneously', ['xmlData' => ['elements' => ['element' => ['text', $item]]]]);

		$this->assertSame(['id-1' => $item], $lookups['elements']);
	}//end testItemsFallbackAndLookupsSkipNonArrays()

	/**
	 * A model that names its sections the way another export does is normalised all the same, and the root metadata is kept.
	 *
	 * @return void
	 */
	public function testSectionsUnderAlternativeNamesAreNormalised(): void {
		$service = $this->service();

		$normalized = $this->call(
			$service,
			'normalizeArchiMateData',
			[
				'data' => [
					'_attributes' => ['identifier' => 'id-model'],
					'name' => 'Model',
					'organisation' => ['item' => ['label' => 'Map']],
					'diagrams' => ['view' => ['_attributes' => ['identifier' => 'id-view']]],
					'propertydefinitions' => ['propertyDefinition' => ['_attributes' => ['identifier' => 'propid-1'], 'name' => 'Status']],
				],
				'modelIdentifier' => 'id-model',
			]
		);

		$this->assertSame('Model', $normalized['model_metadata']['name']);
		$this->assertSame(['org-model'], array_keys($normalized['organizations']));
		$this->assertSame(['item' => ['label' => 'Map']], $normalized['organizations']['org-model']['xml']);
		$this->assertArrayHasKey('id-view', $normalized['views']);
		$this->assertNotEmpty($normalized['property_definitions']);
	}//end testSectionsUnderAlternativeNamesAreNormalised()
}//end class
