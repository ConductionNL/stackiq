<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * Which usage the view enrichment reads, per flag: owned gebruik for
 * include_gebruik, shared gebruik for include_deelnames_gebruik, and owned
 * winning over shared for the same element.
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md
 */

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\ViewElementSources;
use OCA\Stackiq\Service\ViewEnricher;
use OCA\Stackiq\Service\ViewGebruikLoader;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

class ViewEnricherUsageFlagsTest extends TestCase {
	private ViewGebruikLoader&MockObject $loader;
	private ViewElementSources&MockObject $sources;
	private ViewEnricher $enricher;

	protected function setUp(): void {
		$this->enricher = new ViewEnricher(
			$this->createMock(LoggerInterface::class),
			$this->createMock(RegisterConfigReaderInterface::class),
			$this->createMock(ViewOpenRegisterAccess::class),
		);

		// The enricher builds its loaders lazily; seed them so the test can
		// see which reads each flag asks for.
		$this->loader = $this->createMock(ViewGebruikLoader::class);
		$this->sources = $this->createMock(ViewElementSources::class);
		(new ReflectionProperty(ViewEnricher::class, 'gebruikLoader'))->setValue($this->enricher, $this->loader);
		(new ReflectionProperty(ViewEnricher::class, 'elementSources'))->setValue($this->enricher, $this->sources);
	}

	/**
	 * A view with two referentiecomponent nodes.
	 *
	 * @return array
	 */
	private static function view(): array {
		return [
			'id' => 'view-1',
			'viewNodes' => [
				['viewNodeId' => 'vn-1', 'modelNodeId' => 'el-1', 'name' => 'Zaakregistratie'],
				['viewNodeId' => 'vn-2', 'modelNodeId' => 'el-2', 'name' => 'Klantbeeld'],
			],
		];
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-deelnames-flag-is-not-set
	 */
	public function testWithoutTheDeelnamesFlagOnlyOwnedGebruikIsRead(): void {
		$this->loader->expects($this->once())->method('ownedData')
			->willReturn(['el-1' => [['id' => 'g-owned', '_type' => 'regular']]]);
		$this->loader->expects($this->never())->method('deelnamesData');

		$view = $this->enricher->enrichView(view: self::view(), options: ['include_gebruik' => true]);

		$this->assertSame([['id' => 'g-owned', '_type' => 'regular']], $view['viewNodes'][0]['usage']);
		$this->assertArrayNotHasKey('deelnamesGebruik', $view['viewNodes'][0]);
		$this->assertArrayNotHasKey('deelnamesGebruik', $view['viewNodes'][1]);
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-both-flags-disabled-returns-base-view-only
	 */
	public function testWithNeitherFlagNoUsageIsQueriedAndTheBaseViewComesBack(): void {
		$this->loader->expects($this->never())->method('ownedData');
		$this->loader->expects($this->never())->method('deelnamesData');
		$this->sources->expects($this->never())->method($this->anything());

		$view = $this->enricher->enrichView(view: self::view(), options: []);

		$this->assertSame(self::view(), $view);
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-deelnames-without-gebruik-flag-still-returns-deelnames
	 */
	public function testTheDeelnamesFlagAloneReturnsSharedGebruikAndNoOwned(): void {
		$shared = [['id' => 'g-shared', '_type' => 'deelnames', '_sourceOrganization' => 'Org B']];
		$this->loader->expects($this->never())->method('ownedData');
		$this->loader->expects($this->once())->method('deelnamesData')->willReturn(['el-2' => $shared]);

		$view = $this->enricher->enrichView(view: self::view(), options: ['include_deelnames_gebruik' => true]);

		$this->assertSame($shared, $view['viewNodes'][1]['deelnamesGebruik']);
		$this->assertSame([], $view['viewNodes'][0]['deelnamesGebruik']);
		$this->assertArrayNotHasKey('usage', $view['viewNodes'][0]);
		$this->assertArrayNotHasKey('usage', $view['viewNodes'][1]);
	}

	/**
	 * A failed deelnames read is flagged on the enriched view, so the page can tell the user.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md
	 */
	public function testAFailedDeelnamesReadIsFlaggedOnTheEnrichedView(): void {
		$this->loader->method('deelnamesData')->willReturn([]);
		$this->loader->method('deelnamesFailed')->willReturn(true);

		$view = $this->enricher->enrichView(view: self::view(), options: ['include_deelnames_gebruik' => true]);

		$this->assertTrue($view['deelnamesFailed']);
		$this->assertSame([], $view['viewNodes'][0]['deelnamesGebruik']);
	}

	/**
	 * A deelnames read that worked leaves the flag off the enriched view entirely.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md
	 */
	public function testAWorkingDeelnamesReadLeavesTheFlagOffTheEnrichedView(): void {
		$this->loader->method('deelnamesData')->willReturn([]);
		$this->loader->method('deelnamesFailed')->willReturn(false);

		$view = $this->enricher->enrichView(view: self::view(), options: ['include_deelnames_gebruik' => true]);

		$this->assertArrayNotHasKey('deelnamesFailed', $view);
	}

	/**
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-organization-appears-in-deelnemers-of-its-own-gebruiksobject
	 */
	public function testOwnedGebruikWinsOverTheSameEntryInDeelnames(): void {
		$owned = [['id' => 'g-1', '_type' => 'regular']];
		$this->loader->method('ownedData')->willReturn(['el-1' => $owned]);
		// The organisation also appears in the deelnemers of its own object.
		$this->loader->method('deelnamesData')->willReturn([
			'el-1' => [['id' => 'g-1', '_type' => 'deelnames']],
			'el-2' => [['id' => 'g-2', '_type' => 'deelnames']],
		]);

		$view = $this->enricher->enrichView(
			view: self::view(),
			options: ['include_gebruik' => true, 'include_deelnames_gebruik' => true]
		);

		$this->assertSame($owned, $view['viewNodes'][0]['usage'], 'classified as owned');
		$this->assertSame([], $view['viewNodes'][0]['deelnamesGebruik'], 'and not a second time as deelnames');
		$this->assertSame([['id' => 'g-2', '_type' => 'deelnames']], $view['viewNodes'][1]['deelnamesGebruik']);
	}

	/**
	 * The same module on two referentiecomponenten shows on both: owned on one, shared on the other.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-same-module-on-different-referentiecomponenten-is-not-deduplicated
	 */
	public function testTheSameModuleOnTwoComponentsIsNotDeduplicatedAcrossThem(): void {
		$this->loader->method('ownedData')->willReturn(['el-1' => [['id' => 'g-1', 'module' => 'Topdesk', '_type' => 'regular']]]);
		$this->loader->method('deelnamesData')->willReturn(['el-2' => [['id' => 'g-2', 'module' => 'Topdesk', '_type' => 'deelnames']]]);

		$view = $this->enricher->enrichView(
			view: self::view(),
			options: ['include_gebruik' => true, 'include_deelnames_gebruik' => true]
		);

		$this->assertSame('Topdesk', $view['viewNodes'][0]['usage'][0]['module']);
		$this->assertSame('regular', $view['viewNodes'][0]['usage'][0]['_type']);
		$this->assertSame('Topdesk', $view['viewNodes'][1]['deelnamesGebruik'][0]['module']);
		$this->assertSame('deelnames', $view['viewNodes'][1]['deelnamesGebruik'][0]['_type']);
	}

	/**
	 * Owned and shared gebruik are both on the view: five owned, three shared, the shared marked deelnames.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-organization-has-both-owned-and-shared-gebruik
	 */
	public function testOwnedAndSharedGebruikAreBothIncludedAndTheSharedAreMarkedDeelnames(): void {
		$owned = static fn (string $id): array => ['id' => $id, '_type' => 'regular'];
		$shared = static fn (string $id): array => ['id' => $id, '_type' => 'deelnames', '_sourceOrganization' => 'Org B'];
		$this->loader->method('ownedData')->willReturn(
			['el-1' => [$owned('o1'), $owned('o2'), $owned('o3'), $owned('o4'), $owned('o5')]]
		);
		$this->loader->method('deelnamesData')->willReturn(
			['el-2' => [$shared('s1'), $shared('s2'), $shared('s3')]]
		);

		$view = $this->enricher->enrichView(
			view: self::view(),
			options: ['include_gebruik' => true, 'include_deelnames_gebruik' => true]
		);

		$ownedIds = array_merge(array_column($view['viewNodes'][0]['usage'], 'id'), array_column($view['viewNodes'][1]['usage'], 'id'));
		$sharedRows = array_merge($view['viewNodes'][0]['deelnamesGebruik'], $view['viewNodes'][1]['deelnamesGebruik']);
		$this->assertSame(['o1', 'o2', 'o3', 'o4', 'o5'], $ownedIds);
		$this->assertSame(['s1', 's2', 's3'], array_column($sharedRows, 'id'));
		$this->assertSame(['deelnames'], array_values(array_unique(array_column($sharedRows, '_type'))));
	}

	/**
	 * An organisation with no gebruik of its own gets its two shared gebruiksobjecten, with no error and no owned read.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-organization-has-only-deelnames-gebruik
	 */
	public function testAnOrganisationWithOnlySharedGebruikGetsBothSharedObjects(): void {
		$this->loader->expects($this->never())->method('ownedData');
		$this->loader->method('deelnamesData')->willReturn(
			['el-1' => [['id' => 's1', '_type' => 'deelnames']], 'el-2' => [['id' => 's2', '_type' => 'deelnames']]]
		);

		$view = $this->enricher->enrichView(view: self::view(), options: ['include_deelnames_gebruik' => true]);

		$sharedRows = array_merge($view['viewNodes'][0]['deelnamesGebruik'], $view['viewNodes'][1]['deelnamesGebruik']);
		$this->assertSame(['s1', 's2'], array_column($sharedRows, 'id'));
		$this->assertArrayNotHasKey('usage', $view['viewNodes'][0]);
	}
}
