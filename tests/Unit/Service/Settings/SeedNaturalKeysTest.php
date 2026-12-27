<?php

/**
 * SeedNaturalKeysTest
 *
 * A shipped seed whose natural key a stored object of another slug holds is
 * left out of the import (bio-measures-shipped-and-not-met task 2).
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Service\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-30-bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\Settings\SeedNaturalKeys;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Seeds keyed on a natural key.
 */
class SeedNaturalKeysTest extends TestCase {

	/**
	 * A shipped measure seed.
	 *
	 * @param string $code The measure code.
	 *
	 * @return array<string, mixed>
	 */
	private static function seed(string $code): array {
		return [
			'@self' => [
				'register' => 'stackiq',
				'schema'   => 'bioMeasure',
				'slug'     => 'bio2-' . str_replace(search: '.', replace: '-', subject: $code),
				'version'  => '1.0.0',
			],
			'code'  => $code,
			'name'  => $code,
		];
	}//end seed()

	/**
	 * A reader whose object service returns the given stored rows.
	 *
	 * @param array<int, mixed>|null $stored The stored rows, or null for no OpenRegister.
	 * @param \Throwable|null        $fails  What the search throws, if anything.
	 *
	 * @return RegisterConfigReaderInterface
	 */
	private function reader(?array $stored, ?\Throwable $fails=null): RegisterConfigReaderInterface {
		$reader = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$reader->method('getRegisterIdForObjectType')->willReturn(7);
		$reader->method('getSchemaIdForObjectType')->willReturn(42);
		if ($stored === null && $fails === null) {
			$reader->method('getObjectService')->willReturn(null);
			return $reader;
		}

		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		if ($fails !== null) {
			$objects->method('searchObjects')->willThrowException(exception: $fails);
		} else {
			$objects->expects($this->once())->method('searchObjects')
				->with($this->callback(callback: static fn (array $q): bool => $q['@self'] === ['register' => 7, 'schema' => 42]))
				->willReturn($stored);
		}

		$reader->method('getObjectService')->willReturn($objects);
		return $reader;
	}//end reader()

	/**
	 * The configuration filtered against a reader.
	 *
	 * @param array<string, mixed>          $config The configuration.
	 * @param RegisterConfigReaderInterface $reader The reader.
	 *
	 * @return array<string, mixed>
	 */
	private function filtered(array $config, RegisterConfigReaderInterface $reader): array {
		$filter = new SeedNaturalKeys(logger: $this->createMock(originalClassName: LoggerInterface::class));
		return $filter->withoutHeldSeeds(config: $config, reader: $reader);
	}//end filtered()

	/**
	 * The configuration with these objects.
	 *
	 * @param list<array<string, mixed>> $objects The listed objects.
	 *
	 * @return array<string, mixed>
	 */
	private static function config(array $objects): array {
		return ['info' => ['version' => '1'], 'components' => ['schemas' => ['bioMeasure' => []], 'objects' => $objects]];
	}//end config()

	/**
	 * An administrator's hand-entered measure keeps its code: the seed with that code is left out, the others ship.
	 *
	 * @return void
	 */
	public function testASeedWhoseCodeIsHeldUnderAnotherSlugIsLeftOut(): void {
		$organisation = ['@self' => ['register' => 'stackiq', 'schema' => 'organization', 'slug' => 'x'], 'code' => '5.01.01'];
		$config       = self::config(objects: [self::seed(code: '5.01.01'), self::seed(code: '5.01.02'), $organisation]);
		$stored       = [['code' => ' 5.01.01 ', '@self' => ['slug' => 'informatiebeveiligingsbeleid']]];

		$result = $this->filtered(config: $config, reader: $this->reader(stored: $stored));

		$this->assertSame(expected: [self::seed(code: '5.01.02'), $organisation], actual: $result['components']['objects']);
		$this->assertSame(expected: $config['components']['schemas'], actual: $result['components']['schemas']);
	}//end testASeedWhoseCodeIsHeldUnderAnotherSlugIsLeftOut()

	/**
	 * A seed stored before under its own slug stays listed, so OpenRegister keeps it up to date.
	 *
	 * @return void
	 */
	public function testAStoredSeedStaysListed(): void {
		$config = self::config(objects: [self::seed(code: '5.01.01')]);
		$stored = new class implements \JsonSerializable {
			/**
			 * The stored row.
			 *
			 * @return array<string, mixed>
			 */
			public function jsonSerialize(): array {
				return ['code' => '5.01.01', '@self' => ['slug' => 'bio2-5-01-01']];
			}//end jsonSerialize()
		};

		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $this->reader(stored: [$stored])));
	}//end testAStoredSeedStaysListed()

	/**
	 * Nothing stored, no OpenRegister, or a failing read: every seed ships as before.
	 *
	 * @return void
	 */
	public function testWithoutHeldKeysEverySeedShips(): void {
		$config = self::config(objects: [self::seed(code: '5.01.01'), self::seed(code: '5.01.02')]);

		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $this->reader(stored: [])));
		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $this->reader(stored: null)));
		$failing = $this->reader(stored: null, fails: new \RuntimeException(message: 'down'));
		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $failing));
	}//end testWithoutHeldKeysEverySeedShips()

	/**
	 * A configuration without listed objects is returned untouched, without a read.
	 *
	 * @return void
	 */
	public function testNoObjectsNoRead(): void {
		$reader = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$reader->expects($this->never())->method('getObjectService');

		$this->assertSame(expected: ['components' => []], actual: $this->filtered(config: ['components' => []], reader: $reader));
	}//end testNoObjectsNoRead()

	/**
	 * Seeds without the key and objects of other schemas always pass.
	 *
	 * @return void
	 */
	public function testDropHeldOnlyTouchesKeyedSeedsOfItsSchema(): void {
		$noCode = ['@self' => ['schema' => 'bioMeasure', 'slug' => 'n'], 'name' => 'n'];
		$other  = ['@self' => ['schema' => 'standard', 'slug' => 's'], 'code' => '5.01.01'];

		$this->assertSame(
			expected: [$noCode, $other],
			actual: SeedNaturalKeys::dropHeld(
				objects: [$noCode, $other, self::seed(code: '5.01.01')],
				held: ['bioMeasure' => ['5.01.01' => 'hand']]
			)
		);
	}//end testDropHeldOnlyTouchesKeyedSeedsOfItsSchema()

	/**
	 * A count instead of rows, or rows that are neither arrays nor entities,
	 * hold no key: every seed ships.
	 *
	 * @return void
	 */
	public function testACountOrScalarRowsHoldNoKey(): void {
		$config = self::config(objects: [self::seed(code: '5.01.01')]);

		$reader = $this->createMock(originalClassName: RegisterConfigReaderInterface::class);
		$reader->method('getRegisterIdForObjectType')->willReturn(7);
		$reader->method('getSchemaIdForObjectType')->willReturn(42);
		$objects = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$objects->expects($this->once())->method('searchObjects')->willReturn(3);
		$reader->method('getObjectService')->willReturn($objects);

		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $reader));

		$scalarRows = $this->reader(stored: ['5.01.01', 42, null]);
		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $scalarRows));
	}//end testACountOrScalarRowsHoldNoKey()

	/**
	 * Two stored rows with one code: the first one read holds it, so a seed stored under its own slug stays listed.
	 *
	 * @return void
	 */
	public function testTheFirstRowReadHoldsTheCode(): void {
		$config = self::config(objects: [self::seed(code: '5.01.01')]);
		$stored = [
			['code' => '5.01.01', '@self' => ['slug' => 'bio2-5-01-01']],
			['code' => '5.01.01', '@self' => ['slug' => 'hand']],
		];

		$this->assertSame(expected: $config, actual: $this->filtered(config: $config, reader: $this->reader(stored: $stored)));
	}//end testTheFirstRowReadHoldsTheCode()
}//end class
