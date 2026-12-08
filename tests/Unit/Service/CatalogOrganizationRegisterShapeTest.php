<?php

/**
 * Register-shape tests for the organisation profile on the shared organisation.
 *
 * The `catalogOrganization` schema carries what the catalogue records about an
 * organisation beyond its identity; the identity facet is OpenRegister's
 * `nc-organisation` projection, referenced and never copied. The test merges
 * the shipped register the way the app does (monolith plus every
 * register.d fragment, through SettingsService::deepMergeConfig()), so a later
 * fragment that adds an `organization` property without adding it to the
 * profile fails here.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-sit-on-a-profile-of-the-shared-organisation-req-sso-102
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Organisation\OrganisationProfileReader;
use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Validates the catalogOrganization profile schema in the merged register.
 */
class CatalogOrganizationRegisterShapeTest extends TestCase {

	/**
	 * The properties OpenRegister's organisation projection carries.
	 *
	 * Mirrors OrganisationObjectSourceProvider::PROJECTED in OpenRegister.
	 *
	 * @var array<int,string>
	 */
	private const IDENTITY_FACET = [
		'name',
		'description',
		'summary',
		'oin',
		'tooi',
		'rsin',
		'kvk',
		'pki',
		'image',
		'type',
		'registrationStatus',
	];

	/**
	 * The merged register configuration, loaded once in setUp().
	 *
	 * @var array<string,mixed>
	 */
	private array $register;

	/**
	 * Merge the monolith with every register.d fragment, as the app does.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$dir     = __DIR__ . '/../../../lib/Settings';
		$decoded = json_decode((string)file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$this->assertIsArray(actual: $decoded, message: 'register file must be valid JSON');

		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$merge->setAccessible(true);

		$fragments = glob($dir . '/register.d/*.json');
		sort($fragments);
		foreach ($fragments as $fragment) {
			$overlay = json_decode((string)file_get_contents($fragment), true);
			$this->assertIsArray(actual: $overlay, message: basename($fragment) . ' must be valid JSON');
			$decoded = $merge->invoke(null, $decoded, $overlay);
		}

		$this->register = $decoded;
	}//end setUp()

	/**
	 * A schema from the merged register.
	 *
	 * @param string $slug The schema key.
	 *
	 * @return array<string,mixed> The schema.
	 */
	private function schema(string $slug): array {
		$schemas = $this->register['components']['schemas'];
		$this->assertArrayHasKey(key: $slug, array: $schemas, message: "schema $slug must exist");
		return $schemas[$slug];
	}//end schema()

	/**
	 * The profile is a schema of the stackiq register.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-sit-on-a-profile-of-the-shared-organisation-req-sso-102
	 */
	public function testTheProfileIsInTheStackiqRegister(): void {
		$register = $this->register['components']['registers']['stackiq'];
		$this->assertContains(needle: 'catalogOrganization', haystack: $register['schemas']);
		$this->assertContains(needle: 'organization', haystack: $register['schemas'], message: 'the local schema stays until 4.4 runs');
		$this->assertSame(
			expected: ['magicMapping' => true, 'autoCreateTable' => true],
			actual: $register['configuration']['schemas']['catalogOrganization']
		);
	}//end testTheProfileIsInTheStackiqRegister()

	/**
	 * Every organization property outside the identity facet is on the profile, and none inside it.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-the-profile-carries-what-the-projection-lacks
	 */
	public function testTheProfileCarriesWhatTheProjectionLacks(): void {
		$local   = array_keys($this->schema(slug: 'organization')['properties']);
		$profile = $this->schema(slug: 'catalogOrganization')['properties'];

		$own = array_values(array_diff($local, self::IDENTITY_FACET));
		$this->assertNotEmpty(actual: $own);
		foreach ($own as $property) {
			$this->assertArrayHasKey(key: $property, array: $profile, message: "profile must carry $property");
		}

		foreach (self::IDENTITY_FACET as $property) {
			$this->assertArrayNotHasKey(key: $property, array: $profile, message: "$property is the shared organisation's");
		}

		$this->assertSame(
			expected: [],
			actual: array_values(array_diff(array_keys($profile), $own, ['organization'])),
			message: 'the profile adds nothing but the organization reference'
		);
	}//end testTheProfileCarriesWhatTheProjectionLacks()

	/**
	 * The identity is referenced through nc-organisation, and required.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-the-identity-is-referenced-not-copied
	 */
	public function testTheIdentityIsReferencedNotCopied(): void {
		$profile = $this->schema(slug: 'catalogOrganization');
		$this->assertContains(needle: 'organization', haystack: $profile['required']);
		$this->assertSame(expected: 'nc-organisation', actual: $profile['properties']['organization']['$ref']);
		$this->assertSame(expected: 'organization', actual: $profile['configuration']['objectNameField']);

		foreach (['deelnames', 'participants'] as $property) {
			$this->assertSame(expected: 'nc-organisation', actual: $profile['properties'][$property]['$ref']);
			$this->assertSame(expected: 'nc-organisation', actual: $profile['properties'][$property]['items']['$ref']);
		}

		$this->assertStringNotContainsString(
			needle: '#/components/schemas/organization',
			haystack: (string)json_encode($profile),
			message: 'the profile must not point at the local schema it replaces'
		);
	}//end testTheIdentityIsReferencedNotCopied()

	/**
	 * Read grants match only on fields the profile carries, and keep the publication gate.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#scenario-an-unpublished-profile-is-not-public
	 */
	public function testReadGrantsMatchOnlyFieldsTheProfileCarries(): void {
		$profile = $this->schema(slug: 'catalogOrganization');
		$fields  = array_keys($profile['properties']);
		$gate    = null;
		$scoped  = [];

		foreach ($profile['authorization']['read'] as $rule) {
			$this->assertIsArray(actual: $rule, message: 'no bare read grant on the profile');
			foreach (array_keys($rule['match'] ?? []) as $field) {
				if ($field === '_organisation') {
					$scoped[] = $rule['group'];
					continue;
				}

				$this->assertContains(needle: $field, haystack: $fields, message: "read rule matches $field, which the profile lacks");
			}

			if ($rule['group'] === 'public' && isset($rule['match']['publicationDate']) === true) {
				$gate = $rule['match']['publicationDate'];
			}
		}

		$this->assertSame(expected: ['$lte' => '$now'], actual: $gate);
		$this->assertContains(needle: 'gebruik-beheerder', haystack: $scoped);
		$this->assertContains(needle: 'aanbod-beheerder', haystack: $scoped);
		$this->assertNotContains(needle: 'public', haystack: $profile['authorization']['create']);
	}//end testReadGrantsMatchOnlyFieldsTheProfileCarries()

	/**
	 * Every dependent-values rule names a property of its own schema. OpenRegister's import
	 * rejects a schema whose rule names one it does not declare
	 * (`dependent-values-unknown-property`), which left a fresh install without the profile:
	 * `samenwerkingtype` was controlled by `type`, and `type` is on the shared organisation.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-sit-on-a-profile-of-the-shared-organisation-req-sso-102
	 */
	public function testDependentValuesNameAPropertyOfTheSameSchema(): void {
		foreach ($this->register['components']['schemas'] as $slug => $schema) {
			$properties = ($schema['properties'] ?? []);
			foreach ($properties as $name => $property) {
				$controlledBy = ($property['x-openregister-dependent-values']['controlledBy'] ?? null);
				if ($controlledBy === null) {
					continue;
				}

				$this->assertArrayHasKey(
					key: $controlledBy,
					array: $properties,
					message: "$slug.$name is controlled by $controlledBy, which $slug does not declare"
				);
			}
		}
	}//end testDependentValuesNameAPropertyOfTheSameSchema()

	/**
	 * The local schema's public rules per party read on the profile through registeredBy, and the publication
	 * listener publishes exactly those parties.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function testThePublicPartiesAreThoseOfTheLocalSchema(): void {
		$parties = [];
		foreach ($this->schema(slug: 'catalogOrganization')['authorization']['read'] as $rule) {
			if ($rule['group'] === 'public' && ($rule['match']['status'] ?? null) === 'Active') {
				$parties[] = $rule['match']['registeredBy'];
				$this->assertTrue(condition: $rule['crossOrganisation']);
			}
		}

		$local = [];
		foreach ($this->schema(slug: 'organization')['authorization']['read'] as $rule) {
			if (is_array($rule) === true && $rule['group'] === 'public' && ($rule['match']['status'] ?? null) === 'Active') {
				$local[] = ($rule['match']['registeredBy'] ?? $rule['match']['type']);
			}
		}

		$this->assertSame(expected: $local, actual: $parties);
		$this->assertSame(expected: OrganisationProfileReader::PUBLIC_ACTIVE_PARTIES, actual: $parties);
	}//end testThePublicPartiesAreThoseOfTheLocalSchema()

	/**
	 * The local organization schema is untouched by the profile.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/stackiq-uses-the-shared-organisation/specs/shared-organisation/spec.md#requirement-the-catalogues-own-facts-sit-on-a-profile-of-the-shared-organisation-req-sso-102
	 */
	public function testTheLocalSchemaKeepsItsIdentityFacet(): void {
		$local = $this->schema(slug: 'organization');
		$this->assertSame(expected: ['type'], actual: $local['required']);
		$this->assertArrayHasKey(key: 'name', array: $local['properties']);
		$this->assertArrayNotHasKey(key: 'organization', array: $local['properties']);
	}//end testTheLocalSchemaKeepsItsIdentityFacet()
}//end class
