<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction b.v. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/BuildsArchiMateImportService.php';

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Tests\Unit\Support\BuildsArchiMateImportService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Which model an exchange file is, and whether that model was imported
 * before: the identifier is read from the root, a model element or the
 * archimate:model element (a generated one otherwise), and the existence
 * check only searches when the AMEF register and model schema are configured.
 *
 * @spec openspec/specs/archimate-import/spec.md
 */
#[CoversClass(\OCA\Stackiq\Service\ArchiMateImportService::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefConfigReader::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\AmefRegisterId::class)]
#[UsesClass(\OCA\Stackiq\Service\ArchiMate\ObjectServiceLookup::class)]
final class ArchiMateImportModelLookupTest extends TestCase {
	use BuildsArchiMateImportService;

	/**
	 * The AMEF config of the builder, restored after each test.
	 *
	 * @var array<string, string>
	 */
	private array $originalConfig = [];

	/**
	 * Keep the builder's AMEF config.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->originalConfig = self::$amefConfig;
	}

	/**
	 * Restore the builder's AMEF config.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		self::$amefConfig = $this->originalConfig;
	}

	/**
	 * Invoke a private method of the import service.
	 *
	 * @param ArchiMateImportService $service The service.
	 * @param string                 $method  The method.
	 * @param array<string, mixed>   $args    Named arguments.
	 *
	 * @return mixed
	 */
	private function call(ArchiMateImportService $service, string $method, array $args): mixed {
		return (new ReflectionMethod($service, $method))->invokeArgs($service, $args);
	}

	/**
	 * Parsed exchange files and the identifier each names.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: string}>
	 */
	public static function identifiedFiles(): array {
		return [
			'root attributes win'       => [
				['_attributes' => ['identifier' => 'id-root'], 'model' => ['_attributes' => ['identifier' => 'id-model']]],
				'id-root',
			],
			'a model element'           => [
				['model' => ['_attributes' => ['identifier' => 'id-model']], 'archimate:model' => ['_attributes' => ['identifier' => 'id-tool']]],
				'id-model',
			],
			'the archimate:model element' => [
				['model' => ['name' => 'no identifier'], 'archimate:model' => ['_attributes' => ['identifier' => 'id-tool']]],
				'id-tool',
			],
		];
	}

	/**
	 * The identifier is read from the first place that has one.
	 *
	 * @param array<string, mixed> $xmlData  The parsed file.
	 * @param string               $expected The identifier.
	 *
	 * @return void
	 */
	#[DataProvider('identifiedFiles')]
	public function testTheModelIdentifierIsReadFromTheFirstPlaceThatHasOne(array $xmlData, string $expected): void {
		$service = $this->importService(objectService: $this->createMock(ObjectServiceInterface::class));

		$this->assertSame($expected, $this->call($service, 'extractModelIdentifier', ['xmlData' => $xmlData]));
	}

	/**
	 * A file without an identifier gets a generated one, different per call.
	 *
	 * @return void
	 */
	public function testAFileWithoutAnIdentifierGetsAGeneratedOne(): void {
		$service = $this->importService(objectService: $this->createMock(ObjectServiceInterface::class));
		$xmlData = ['model' => 'text', 'archimate:model' => ['_attributes' => []]];

		$first  = $this->call($service, 'extractModelIdentifier', ['xmlData' => $xmlData]);
		$second = $this->call($service, 'extractModelIdentifier', ['xmlData' => $xmlData]);

		$this->assertMatchesRegularExpression('/^model-[0-9a-f]+-\d+$/', $first);
		$this->assertNotSame($first, $second);
	}

	/**
	 * A model is found by its identifier within the AMEF register and model
	 * schema, asking for one result.
	 *
	 * @return void
	 */
	public function testAnImportedModelIsFoundByItsIdentifier(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjects')->with(
			[
				'@self'        => ['register' => 7, 'schema' => 10],
				'archimate_id' => 'id-model',
				'_limit'       => 1,
			]
		)->willReturn([['id' => 'object-1']]);

		$this->assertTrue($this->call($this->importService(objectService: $objects), 'checkIfModelExists', ['modelIdentifier' => 'id-model']));
	}

	/**
	 * No match means a new model.
	 *
	 * @return void
	 */
	public function testAnUnknownModelIsNew(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjects')->willReturn([]);

		$this->assertFalse($this->call($this->importService(objectService: $objects), 'checkIfModelExists', ['modelIdentifier' => 'id-new']));
	}

	/**
	 * A failing search counts as a new model, so the import does not stop.
	 *
	 * @return void
	 */
	public function testAFailingSearchCountsAsNew(): void {
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->method('searchObjects')->willThrowException(new \RuntimeException('database gone'));

		$this->assertFalse($this->call($this->importService(objectService: $objects), 'checkIfModelExists', ['modelIdentifier' => 'id-model']));
	}

	/**
	 * AMEF configs without a register or without a model schema.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function unconfiguredKeys(): array {
		return [
			'no register'     => ['register'],
			'no model schema' => ['model_schema'],
		];
	}

	/**
	 * Without the AMEF register or the model schema nothing is searched: a
	 * search without a schema would match any object carrying the identifier.
	 *
	 * @param string $missing The config key left out.
	 *
	 * @return void
	 */
	#[DataProvider('unconfiguredKeys')]
	public function testWithoutRegisterOrModelSchemaNothingIsSearched(string $missing): void {
		unset(self::$amefConfig[$missing]);
		$objects = $this->createMock(ObjectServiceInterface::class);
		$objects->expects($this->never())->method('searchObjects');

		$this->assertFalse($this->call($this->importService(objectService: $objects), 'checkIfModelExists', ['modelIdentifier' => 'id-model']));
	}
}
