<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * The view enrichment drops a shared gebruik only when an owned one shows the
 * same application on the same referentiecomponent.
 *
 * @spec openspec/specs/deelnames-gebruik/spec.md
 */

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\ViewElementSources;
use OCA\Stackiq\Service\ViewEnricher;
use OCA\Stackiq\Service\ViewGebruikLoader;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionProperty;

#[CoversClass(\OCA\Stackiq\Service\ViewEnricher::class)]
#[UsesClass(\OCA\Stackiq\Service\SharedUsageFilter::class)]
class ViewEnricherSharedUsageDedupTest extends TestCase {

	/**
	 * An owned and a shared application on the same referentiecomponent both stay; the shared copy of the owned one goes.
	 *
	 * @spec openspec/specs/deelnames-gebruik/spec.md#scenario-different-modules-from-same-referentiecomponent-are-not-deduplicated
	 */
	public function testDifferentModulesOnTheSameComponentAreNotDeduplicated(): void {
		$enricher = new ViewEnricher(
			$this->createMock(LoggerInterface::class),
			$this->createMock(RegisterConfigReaderInterface::class),
			$this->createMock(ViewOpenRegisterAccess::class),
		);
		$loader = $this->createMock(ViewGebruikLoader::class);
		$loader->method('ownedData')->willReturn(['el-1' => [['id' => 'g-1', 'module' => 'Topdesk', '_type' => 'regular']]]);
		$loader->method('deelnamesData')->willReturn(['el-1' => [
			['id' => 'g-2', 'module' => 'ServiceNow', '_type' => 'deelnames'],
			['id' => 'g-3', 'module' => 'Topdesk', '_type' => 'deelnames'],
		]]);
		(new ReflectionProperty(ViewEnricher::class, 'gebruikLoader'))->setValue($enricher, $loader);
		(new ReflectionProperty(ViewEnricher::class, 'elementSources'))->setValue($enricher, $this->createMock(ViewElementSources::class));

		$view = $enricher->enrichView(
			view: ['id' => 'view-1', 'viewNodes' => [['viewNodeId' => 'vn-1', 'modelNodeId' => 'el-1', 'name' => 'Zaakregistratie']]],
			options: ['include_gebruik' => true, 'include_deelnames_gebruik' => true]
		);

		$this->assertSame(['Topdesk'], array_column($view['viewNodes'][0]['usage'], 'module'));
		$this->assertSame(['ServiceNow'], array_column($view['viewNodes'][0]['deelnamesGebruik'], 'module'), 'ServiceNow stays, the shared Topdesk goes');
	}
}
