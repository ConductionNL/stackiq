<?php

/**
 * A migrated instance's register import leaves the shipped organisations out.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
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

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;

/**
 * SettingsService::withoutRetiredOrganisationSeeds().
 */
class SettingsServiceRetiredOrganisationSeedsTest extends TestCase {

	/**
	 * Only the organisation seeds go; the schema and every other seed stay.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-the-import-leaves-the-shipped-organisations-out
	 */
	public function testOnlyTheOrganisationSeedsAreLeftOut(): void {
		$settings = [
			'components' => [
				'schemas' => ['organization' => ['title' => 'Organisation'], 'module' => []],
				'objects' => [
					['@self' => ['schema' => 'organization', 'slug' => 'vng'], 'naam' => 'VNG'],
					['@self' => ['schema' => 'module', 'slug' => 'zaaksysteem'], 'naam' => 'Zaaksysteem'],
					['@self' => ['schema' => 'organization', 'slug' => 'conduction'], 'naam' => 'Conduction'],
				],
			],
		];

		$result = SettingsService::withoutRetiredOrganisationSeeds(settings: $settings);

		$this->assertSame(
			[['@self' => ['schema' => 'module', 'slug' => 'zaaksysteem'], 'naam' => 'Zaaksysteem']],
			$result['components']['objects']
		);
		$this->assertSame($settings['components']['schemas'], $result['components']['schemas']);

	}//end testOnlyTheOrganisationSeedsAreLeftOut()

	/**
	 * A register without objects passes through untouched.
	 *
	 * @return void
	 */
	public function testARegisterWithoutObjectsIsUnchanged(): void {
		$settings = ['components' => ['schemas' => ['organization' => []]]];

		$this->assertSame($settings, SettingsService::withoutRetiredOrganisationSeeds(settings: $settings));

	}//end testARegisterWithoutObjectsIsUnchanged()

	/**
	 * On the shipped register: the five shipped organisations go, nothing else.
	 *
	 * @return void
	 */
	public function testTheShippedRegisterLosesExactlyItsFiveOrganisations(): void {
		$register = json_decode(
			(string)file_get_contents(__DIR__.'/../../../lib/Settings/softwarecatalogus_register.json'),
			true
		);
		$before = count($register['components']['objects']);

		$result = SettingsService::withoutRetiredOrganisationSeeds(settings: $register);

		$this->assertCount($before - 5, $result['components']['objects']);
		foreach ($result['components']['objects'] as $object) {
			$this->assertNotSame('organization', ($object['@self']['schema'] ?? null));
		}

		$this->assertArrayHasKey('organization', $result['components']['schemas']);

	}//end testTheShippedRegisterLosesExactlyItsFiveOrganisations()
}//end class
