<?php

/**
 * The metadata that rides along with one enriched view.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/view-enrichment-api/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\ViewResponseMeta;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Covers ViewResponseMeta::describe.
 */
#[CoversClass(\OCA\Stackiq\Service\ViewResponseMeta::class)]
final class ViewResponseMetaTest extends TestCase {

	/**
	 * A view of 500 stored nodes and 200 module overlay nodes reports 700, 500 and 200.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-large-view-includes-node-count-metadata
	 */
	public function testALargeViewCountsItsBaseAndOverlayNodes(): void {
		$nodes = array_merge(
			array_fill(0, 500, ['viewNodeId' => 'base']),
			array_fill(0, 200, ['viewNodeId' => 'module', '_isModuleExpansion' => true])
		);

		$meta = (new ViewResponseMeta(organisation: null, timestamp: 't'))->describe(view: ['viewNodes' => $nodes], processingTimeMs: 12);

		$this->assertSame(['totalNodes' => 700, 'baseNodes' => 500, 'overlayNodes' => 200, 'processingTimeMs' => 12], $meta['_meta']);
	}//end testALargeViewCountsItsBaseAndOverlayNodes()

	/**
	 * The response carries the server-side processing time in milliseconds, never negative.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-view-response-includes-timing-metadata
	 */
	public function testTheProcessingTimeIsReportedInMilliseconds(): void {
		$this->assertSame(37, (new ViewResponseMeta(organisation: null, timestamp: 't'))->describe(view: [], processingTimeMs: 37)['_meta']['processingTimeMs']);
		$this->assertSame(0, (new ViewResponseMeta(organisation: null, timestamp: 't'))->describe(view: [], processingTimeMs: -3)['_meta']['processingTimeMs']);
	}//end testTheProcessingTimeIsReportedInMilliseconds()

	/**
	 * `_enrichment` names the modules and deelnames added, the organisation and the time.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/view-enrichment-api/spec.md#scenario-response-includes-metadata-about-enrichment
	 */
	public function testTheEnrichmentBlockDescribesWhatWasAddedAndForWhom(): void {
		$view = [
			'viewNodes' => [
				['viewNodeId' => 'n1', 'deelnamesGebruik' => [['_type' => 'deelnames'], ['_type' => 'deelnames']]],
				['viewNodeId' => 'n2', 'deelnamesGebruik' => [['_type' => 'deelnames']]],
				['viewNodeId' => 'm1', '_isModuleExpansion' => true],
				['viewNodeId' => 'm2', '_isModuleExpansion' => true],
				['viewNodeId' => 'm3', '_isModuleExpansion' => true],
				['viewNodeId' => 'n3', 'deelnamesGebruik' => 'not a list'],
				'not a node',
			],
		];
		$organisation = ['uuid' => 'org-zeist', 'name' => 'Zeist'];

		$enrichment = (new ViewResponseMeta(organisation: $organisation, timestamp: '2026-12-24T07:00:00Z'))->describe(view: $view, processingTimeMs: 1)['_enrichment'];

		$this->assertSame(
			['modules_count' => 3, 'deelnames_count' => 3, 'organization' => $organisation, 'timestamp' => '2026-12-24T07:00:00Z'],
			$enrichment
		);
	}//end testTheEnrichmentBlockDescribesWhatWasAddedAndForWhom()

	/**
	 * A view without a node list counts zero everywhere instead of failing.
	 *
	 * @return void
	 */
	public function testAViewWithoutNodesCountsZero(): void {
		$meta = (new ViewResponseMeta(organisation: null, timestamp: 't'))->describe(view: ['viewNodes' => 'broken'], processingTimeMs: 0);

		$this->assertSame(['totalNodes' => 0, 'baseNodes' => 0, 'overlayNodes' => 0, 'processingTimeMs' => 0], $meta['_meta']);
		$this->assertSame(0, $meta['_enrichment']['deelnames_count']);
	}//end testAViewWithoutNodesCountsZero()
}//end class
