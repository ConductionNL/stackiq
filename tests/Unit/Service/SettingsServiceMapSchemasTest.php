<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://stackiq.app
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * How a register's schemas are mapped onto the app's configuration keys.
 */
final class SettingsServiceMapSchemasTest extends TestCase {

	/**
	 * Map the schemas of a register.
	 *
	 * @param array $register The target register.
	 *
	 * @return array<string, string>
	 */
	private function mapped(array $register): array {
		$service = new SettingsService(
			$this->createMock(CatalogueLocator::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IRequest::class),
			$this->createMock(RoleGroupSettings::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppManager::class),
			$this->createMock(LoggerInterface::class),
			$this->createMock(IGroupManager::class),
			$this->createMock(IL10N::class),
			$this->createMock(EmailSettings::class)
		);

		return (new \ReflectionMethod(SettingsService::class, 'mapVoorzieningenSchemas'))->invoke($service, $register);
	}//end mapped()

	/**
	 * Each known slug lands under its key, the register id leads, and unknown slugs are left out.
	 *
	 * @return void
	 */
	public function testKnownSlugsAreMappedAndUnknownOnesAreLeftOut(): void {
		$config = $this->mapped(
			[
				'id' => 7,
				'schemas' => [
					['slug' => 'organization', 'id' => 11],
					['slug' => 'contactPerson', 'id' => 12],
					['slug' => 'somethingElse', 'id' => 99],
				],
			]
		);

		$this->assertSame(['register' => '7', 'organisatie_schema' => '11', 'contactpersoon_schema' => '12'], $config);
	}//end testKnownSlugsAreMappedAndUnknownOnesAreLeftOut()

	/**
	 * A slug is tried as declared first, and in lower case when that has no key.
	 *
	 * @return void
	 */
	public function testASlugIsMatchedAsDeclaredThenInLowerCase(): void {
		$config = $this->mapped(['id' => 1, 'schemas' => [['slug' => 'SUITE', 'id' => 5], ['slug' => 'Usage', 'id' => 6]]]);

		$this->assertSame(['register' => '1', 'suite_schema' => '5', 'gebruik_schema' => '6'], $config);
	}//end testASlugIsMatchedAsDeclaredThenInLowerCase()

	/**
	 * A register without schemas maps to its id alone.
	 *
	 * @return void
	 */
	public function testARegisterWithoutSchemasMapsToItsIdAlone(): void {
		$this->assertSame(['register' => '3'], $this->mapped(['id' => 3]));
	}//end testARegisterWithoutSchemasMapsToItsIdAlone()
}//end class
