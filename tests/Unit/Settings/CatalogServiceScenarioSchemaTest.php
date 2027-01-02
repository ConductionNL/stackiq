<?php

/**
 * The catalogue service schema as the app imports it from the register.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/catalogue-services/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts what a service must carry, which the save refusal and the required
 * mark on the form both read from the schema.
 */
class CatalogServiceScenarioSchemaTest extends TestCase {

	/**
	 * The merged catalogue service schema.
	 *
	 * @return array<string, mixed>
	 */
	private function service(): array {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json'), true);

		return $register['components']['schemas']['catalogService'];
	}//end service()

	/**
	 * A service must name its provider, on the schema and on the property itself.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/catalogue-services/spec.md#scenario-a-service-without-a-provider-is-refused
	 */
	public function testAServiceWithoutAProviderIsRefusedBecauseTheProviderIsRequired(): void {
		$service = $this->service();

		$this->assertContains('provider', $service['required']);
		$this->assertTrue($service['properties']['provider']['required']);
		$this->assertSame('#/components/schemas/organization', $service['properties']['provider']['$ref']);
	}//end testAServiceWithoutAProviderIsRefusedBecauseTheProviderIsRequired()

	/**
	 * A service carries one or more types, the hosting and application management ones among them, and covers applications.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/catalogue-services/spec.md#scenario-a-supplier-registers-hosting-and-support
	 */
	public function testAServiceCarriesSeveralTypesAndTheApplicationsItCovers(): void {
		$properties = $this->service()['properties'];

		$this->assertSame('array', $properties['type']['type']);
		$this->assertTrue($properties['type']['required']);
		$this->assertContains('Technical management', $properties['type']['items']['enum']);
		$this->assertContains('Application management', $properties['type']['items']['enum']);

		$this->assertSame('array', $properties['modules']['type']);
		$this->assertSame('#/components/schemas/module', $properties['modules']['items']['$ref']);
		$this->assertSame(['provider' => '@object.provider'], $properties['modules']['x-relation-filter']);
	}//end testAServiceCarriesSeveralTypesAndTheApplicationsItCovers()
}//end class
