<?php

/**
 * Tests for CmdbPackLoadRun.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service\Cmdb
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use Error;
use OCA\Stackiq\Service\Cmdb\CmdbPackLoadRun;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use stdClass;

/**
 * One pack load keeps its validator and profile fixed, and starts with nothing loaded.
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */
#[CoversClass(CmdbPackLoadRun::class)]
class CmdbPackLoadRunTest extends TestCase {
	/**
	 * A new run holds the validator and profile it was given, no stored reader and no packs.
	 *
	 * @return void
	 */
	public function testANewRunHoldsItsInputsAndNothingLoaded(): void {
		$validator = new stdClass();
		$run       = new CmdbPackLoadRun(validator: $validator, profile: ['name' => 'Topdesk']);

		$this->assertSame(expected: $validator, actual: $run->validator);
		$this->assertSame(expected: ['name' => 'Topdesk'], actual: $run->profile);
		$this->assertNull(actual: $run->readStored);
		$this->assertSame(expected: [], actual: $run->packs);
		$this->assertSame(expected: [], actual: $run->sources);
		$this->assertSame(expected: [], actual: $run->origins);
	}//end testANewRunHoldsItsInputsAndNothingLoaded()

	/**
	 * The loaded packs, their sources and the stored-pack reader are filled in as the load goes.
	 *
	 * @return void
	 */
	public function testTheLoadFillsInPacksSourcesAndTheReader(): void {
		$run             = new CmdbPackLoadRun(validator: new stdClass(), profile: []);
		$stored          = ['gemma' => ['name' => 'gemma']];
		$run->readStored = static fn (string $name): ?array => $stored[$name] ?? null;
		$run->packs      = ['gemma' => ['name' => 'gemma']];
		$run->sources    = ['gemma' => ['path' => 'packs/gemma.json']];

		$this->assertSame(expected: ['name' => 'gemma'], actual: ($run->readStored)('gemma'));
		$this->assertNull(actual: ($run->readStored)('other'));
		$this->assertSame(expected: ['gemma'], actual: array_keys($run->packs));
		$this->assertSame(expected: 'packs/gemma.json', actual: $run->sources['gemma']['path']);
	}//end testTheLoadFillsInPacksSourcesAndTheReader()

	/**
	 * The profile cannot be swapped during a run.
	 *
	 * @return void
	 */
	public function testTheProfileIsFixedForTheRun(): void {
		$run = new CmdbPackLoadRun(validator: new stdClass(), profile: ['name' => 'Topdesk']);

		$this->expectException(exception: Error::class);
		$run->profile = [];
	}//end testTheProfileIsFixedForTheRun()
}//end class
