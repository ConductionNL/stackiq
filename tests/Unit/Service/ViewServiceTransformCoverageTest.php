<?php

/**
 * Coverage tests for the ViewService view transform.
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

use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCA\Stackiq\Service\ViewService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICache;
use OCP\ICacheFactory;
use OCP\IUserSession;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Stored relationship properties win, and an unparseable colour gives no colour.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @covers \OCA\Stackiq\Service\ViewService
 */
class ViewServiceTransformCoverageTest extends TestCase {

	/**
	 * Transform one view through the private transform.
	 *
	 * @param array $view The view.
	 *
	 * @return array The transformed view.
	 */
	private function transform(array $view): array {
		$cacheFactory = $this->createMock(ICacheFactory::class);
		$cacheFactory->method('createDistributed')->willReturn($this->createMock(ICache::class));

		$service = new ViewService(
			config: $this->createMock(IAppConfig::class),
			appManager: $this->createMock(IAppManager::class),
			container: $this->createMock(ContainerInterface::class),
			logger: $this->createMock(LoggerInterface::class),
			settingsService: $this->createMock(RegisterConfigReaderInterface::class),
			userSession: $this->createMock(IUserSession::class),
			cacheFactory: $cacheFactory
		);

		$method = new ReflectionMethod(ViewService::class, 'transformView');
		$method->setAccessible(true);
		return $method->invoke($service, $view);
	}//end transform()

	/**
	 * A relationship's own properties replace the label-derived ones, and a
	 * colour that is not rgb() is not parsed.
	 *
	 * @return void
	 */
	public function testStoredPropertiesWinAndUnknownColourIsNull(): void {
		$stored = [['propertyDefinitionRef' => 'propid-1', 'value' => 'kept']];
		$view = $this->transform(
			[
				'xml' => [
					'viewNodes' => [['viewNodeId' => 'n', 'color' => '#ff0000', 'borderColor' => 'rgb(1,2,3)']],
					'viewRelationships' => [['viewRelationshipId' => 'r', 'label' => 'L', 'properties' => $stored]],
				],
			]
		);

		$this->assertSame($stored, $view['viewRelationships'][0]['properties']);
		$this->assertSame('r', $view['viewRelationships'][0]['identifier']);
		$this->assertSame([], $view['viewRelationships'][0]['bendpoints']);
		$this->assertSame(
			['fillColor' => null, 'lineColor' => ['r' => 1, 'g' => 2, 'b' => 3, 'a' => 100], 'font' => null],
			$view['viewNodes'][0]['style']
		);
	}//end testStoredPropertiesWinAndUnknownColourIsNull()
}//end class
