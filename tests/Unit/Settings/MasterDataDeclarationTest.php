<?php

/**
 * Tests that the vendor and product schemas declare their semantic types, dedup rules and quality rules.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/vendor-product-master-data/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The spec makes these declarations the app's whole contract: OpenRegister does the serialising,
 * de-duplicating and scoring from them, with no app code.
 */
class MasterDataDeclarationTest extends TestCase {

	private const VENDOR_ROLE = 'https://openregister.app/ns#Vendor';

	/**
	 * The shipped schemas, by key.
	 *
	 * @return array<string, array<string, mixed>> The schemas.
	 */
	private function schemas(): array {
		$register = json_decode(
			(string) file_get_contents(__DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json'),
			true
		);

		return $register['components']['schemas'];
	}

	/**
	 * The fields a rule list matches or scores on.
	 *
	 * @param array<int, array<string, mixed>> $rules The rules.
	 *
	 * @return array<int, string> The field names.
	 */
	private function fieldsOf(array $rules): array {
		return array_map(static fn (array $rule): string => $rule['field'], $rules);
	}

	/**
	 * Vendors serialise as schema.org Organization and advertise the vendor role.
	 *
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-vendor-objects-serialize-with-the-semantic-type
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-the-fleet-vendor-role-resolves-to-stackiq-when-installed
	 *
	 * @return void
	 */
	public function testTheVendorSchemaAdvertisesItsSemanticTypeAndRole(): void {
		$config = $this->schemas()['organization']['configuration'];

		$this->assertSame('https://schema.org/Organization', $config['jsonld']['type']);
		$this->assertContains(self::VENDOR_ROLE, $config['implements']);
		$this->assertContains('https://schema.org/Organization', $config['implements']);
	}

	/**
	 * Modules and suites serialise as schema.org SoftwareApplication.
	 *
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-product-objects-serialize-as-softwareapplication
	 *
	 * @return void
	 */
	public function testProductSchemasSerialiseAsSoftwareApplication(): void {
		$schemas = $this->schemas();

		$this->assertSame('https://schema.org/SoftwareApplication', $schemas['module']['configuration']['jsonld']['type']);
		$this->assertSame('https://schema.org/SoftwareApplication', $schemas['suite']['configuration']['jsonld']['type']);
	}

	/**
	 * The provider reference names the vendor role and still resolves to a local organization.
	 *
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-vendor-reference-declares-the-role-while-resolving-locally
	 *
	 * @return void
	 */
	public function testTheProviderReferenceNamesTheVendorRoleAndStaysLocal(): void {
		$schemas = $this->schemas();

		foreach (['module', 'catalogService', 'connection'] as $name) {
			$provider = $schemas[$name]['properties']['provider'];
			$this->assertSame(self::VENDOR_ROLE, $provider['referenceSemanticType'], $name);
			$this->assertStringEndsWith('/organization', $provider['$ref'], $name);
		}
	}

	/**
	 * Modules are matched as duplicates on name and supplier, declared on the schema.
	 *
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-duplicate-products-by-name-and-supplier-are-surfaced
	 *
	 * @return void
	 */
	public function testModulesAreDedupedOnNameAndSupplier(): void {
		$dedup = $this->schemas()['module']['configuration']['x-openregister-dedup'];

		$this->assertContains('name', $this->fieldsOf($dedup['matchRules']));
		$this->assertContains('provider', $this->fieldsOf($dedup['matchRules']));
		$this->assertGreaterThan(0, $dedup['threshold']);
		$this->assertLessThanOrEqual(1, $dedup['threshold']);
	}

	/**
	 * Vendors are scored on contact link, type and status, with the contact link weighing most.
	 *
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-a-vendor-missing-its-contact-link-scores-lower
	 *
	 * @return void
	 */
	public function testTheVendorQualityScoreWeighsTheContactLinkMost(): void {
		$quality = $this->schemas()['organization']['configuration']['x-openregister-quality'];
		$weights = array_column($quality['rules'], 'weight', 'field');

		$this->assertSame('qualityScore', $quality['field']);
		$this->assertSame(['contactsUid', 'type', 'status'], array_keys($weights));
		$this->assertGreaterThan(max($weights['type'], $weights['status']), $weights['contactsUid']);
	}

	/**
	 * Vendors that share a contact link are the same vendor.
	 *
	 * @spec openspec/specs/vendor-product-master-data/spec.md#scenario-the-same-vendor-from-two-peers-becomes-one-duplicate-candidate
	 *
	 * @return void
	 */
	public function testVendorsWithTheSameContactLinkMatchAsDuplicates(): void {
		$rules = $this->schemas()['organization']['configuration']['x-openregister-dedup']['matchRules'];

		$this->assertSame('contactsUid', $rules[0]['field']);
		$this->assertSame('exact', $rules[0]['method']);
		$this->assertGreaterThanOrEqual(0.7, $rules[0]['weight']);
	}
}
