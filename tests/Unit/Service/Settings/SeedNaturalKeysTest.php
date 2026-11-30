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
 * @spec openspec/changes/bio-measures-shipped-and-not-met/specs/bio-compliance-assessment/spec.md#requirement-the-bio-20-measures-ship-with-the-app-and-show-their-level-req-bio-010
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Settings;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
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
			'@self' => ['register' => 'stackiq', 'schema' => 'bioMeasure', 'slug' => 'bio2-' . str_replace('.', '-', $code), 'version' => '1.0.0'],
			'code'  => $code,
			'name'  => $code,
		];
	}//end seed()

	/**
	 * The filter over a locator whose object service returns the given stored rows.
	 *
	 * @param array<int, mixed>|null $stored The stored rows, or null for no OpenRegister.
	 * @param \Throwable|null        $fails  What the search throws, if anything.
	 *
	 * @return SeedNaturalKeys
	 */
	private function filter(?array $stored, ?\Throwable $fails=null): SeedNaturalKeys {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->method('getRegisterIdForObjectType')->willReturn(7);
		$catalogue->method('getSchemaIdForObjectType')->willReturn(42);
		if ($stored === null && $fails === null) {
			$catalogue->method('getObjectService')->willReturn(null);
		} else {
			$objects = $this->createMock(ObjectServiceInterface::class);
			if ($fails !== null) {
				$objects->method('searchObjects')->willThrowException($fails);
			} else {
				$objects->expects($this->once())->method('searchObjects')
					->with($this->callback(static fn (array $q): bool => $q['@self'] === ['register' => 7, 'schema' => 42]))
					->willReturn($stored);
			}

			$catalogue->method('getObjectService')->willReturn($objects);
		}

		return new SeedNaturalKeys(catalogue: $catalogue, logger: $this->createMock(LoggerInterface::class));
	}//end filter()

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
		$config       = self::config([self::seed('5.01.01'), self::seed('5.01.02'), $organisation]);

		$result = $this->filter([['code' => ' 5.01.01 ', '@self' => ['slug' => 'informatiebeveiligingsbeleid']]])->withoutHeldSeeds(config: $config);

		$this->assertSame([self::seed('5.01.02'), $organisation], $result['components']['objects']);
		$this->assertSame($config['components']['schemas'], $result['components']['schemas']);
	}//end testASeedWhoseCodeIsHeldUnderAnotherSlugIsLeftOut()

	/**
	 * A seed stored before under its own slug stays listed, so OpenRegister keeps it up to date.
	 *
	 * @return void
	 */
	public function testAStoredSeedStaysListed(): void {
		$config = self::config([self::seed('5.01.01')]);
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

		$this->assertSame($config, $this->filter([$stored])->withoutHeldSeeds(config: $config));
	}//end testAStoredSeedStaysListed()

	/**
	 * Nothing stored, no OpenRegister, or a failing read: every seed ships as before.
	 *
	 * @return void
	 */
	public function testWithoutHeldKeysEverySeedShips(): void {
		$config = self::config([self::seed('5.01.01'), self::seed('5.01.02')]);

		$this->assertSame($config, $this->filter([])->withoutHeldSeeds(config: $config));
		$this->assertSame($config, $this->filter(null)->withoutHeldSeeds(config: $config));
		$this->assertSame($config, $this->filter(null, new \RuntimeException('down'))->withoutHeldSeeds(config: $config));
	}//end testWithoutHeldKeysEverySeedShips()

	/**
	 * A configuration without listed objects is returned untouched, without a read.
	 *
	 * @return void
	 */
	public function testNoObjectsNoRead(): void {
		$catalogue = $this->createMock(CatalogueLocator::class);
		$catalogue->expects($this->never())->method('getObjectService');
		$filter = new SeedNaturalKeys(catalogue: $catalogue, logger: $this->createMock(LoggerInterface::class));

		$this->assertSame(['components' => []], $filter->withoutHeldSeeds(config: ['components' => []]));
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
			[$noCode, $other],
			SeedNaturalKeys::dropHeld(objects: [$noCode, $other, self::seed('5.01.01')], schema: 'bioMeasure', key: 'code', held: ['5.01.01' => 'hand'])
		);
	}//end testDropHeldOnlyTouchesKeyedSeedsOfItsSchema()
}//end class
