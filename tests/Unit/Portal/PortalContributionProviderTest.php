<?php

/**
 * Unit tests for the Stackiq Portal Contribution Provider.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Portal
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/portal-contribution/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Portal;

use OCA\Stackiq\Portal\PortalContributionProvider;
use PHPUnit\Framework\TestCase;

/**
 * Tests the plain, dependency-free ADR-046 portal contribution provider.
 *
 * The provider is constructed directly (`new`, no container, no mocks): it has
 * no constructor dependencies by contract. A register-drift pin loads the real
 * register JSON and asserts every declared scopeField and projected field
 * actually exists on its schema, so a schema rename can never silently break the
 * portal scoping.
 */
class PortalContributionProviderTest extends TestCase {
	/**
	 * System under test.
	 *
	 * @var PortalContributionProvider
	 */
	private PortalContributionProvider $provider;

	/**
	 * The parsed register JSON schemas (keyed by slug), lazily loaded.
	 *
	 * @var array<string, array<string, mixed>>
	 */
	private array $schemas = [];

	/**
	 * Set up the provider and load the register schemas for the drift pin.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$this->provider = new PortalContributionProvider();

		$registerPath = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$this->assertFileExists($registerPath, 'register JSON must exist for the drift pin');
		$decoded = json_decode((string)file_get_contents($registerPath), true);
		$this->assertIsArray($decoded, 'register JSON must parse');

		$rawSchemas = ($decoded['components']['schemas'] ?? []);
		foreach ($rawSchemas as $key => $schema) {
			$slug = (string)($schema['slug'] ?? $key);
			$this->schemas[$slug] = $schema;
		}
	}

	/**
	 * The class instantiates with no dependencies (portaliq absent).
	 *
	 * @return void
	 */
	public function testConstructsStandalone(): void {
		$this->assertInstanceOf(PortalContributionProvider::class, new PortalContributionProvider());
	}

	/**
	 * getAudiences() (v2) and getAudience() (v1) agree on the primary audience.
	 *
	 * @return void
	 */
	public function testAudienceContract(): void {
		$this->assertSame(['vendor-org', 'participant-org', 'client'], $this->provider->getAudiences());
		$this->assertSame('vendor-org', $this->provider->getAudience());
		$this->assertContains($this->provider->getAudience(), $this->provider->getAudiences());
	}

	/**
	 * Any audience Stackiq does not serve yields null (fail-closed).
	 *
	 * @return void
	 */
	public function testUnknownAudienceReturnsNull(): void {
		$this->assertNull($this->provider->getContribution(['audience' => 'citizen']));
		$this->assertNull($this->provider->getContribution(['audience' => '']));
		$this->assertNull($this->provider->getContribution([]));
	}

	/**
	 * The vendor-org manifest declares the four expected read collections.
	 *
	 * @return void
	 */
	public function testVendorManifestShape(): void {
		$manifest = $this->provider->getContribution(['audience' => 'vendor-org']);
		$this->assertIsArray($manifest);
		$this->assertSame('Stackiq', $manifest['label']);

		$byId = $this->collectionsById($manifest);
		$this->assertSame(
			['vendorDiensten', 'vendorGebruik', 'vendorContracts', 'vendorCompliancy'],
			array_keys($byId)
		);

		$this->assertSame('catalogService', $byId['vendorDiensten']['schema']);
		$this->assertSame('provider', $byId['vendorDiensten']['scopeField']);
		$this->assertSame('organisationId', $byId['vendorDiensten']['scopeClaim']);
		$this->assertArrayNotHasKey('via', $byId['vendorDiensten']);

		$this->assertSame('provider', $byId['vendorGebruik']['scopeField']);

		// contract is reached one hop via dienst and gated at substantial trust.
		$this->assertSame('service', $byId['vendorContracts']['via']);
		$this->assertSame('provider', $byId['vendorContracts']['scopeField']);
		$this->assertSame('substantial', $byId['vendorContracts']['minTrust']);

		// compliancy is reached one hop via module.
		$this->assertSame('module', $byId['vendorCompliancy']['via']);
		$this->assertSame('provider', $byId['vendorCompliancy']['scopeField']);

		// The supplier answers a claimed usage from a vendorGebruik row; no create actions.
		$this->assertSame(expected: ['acceptClaimedUsage', 'declineClaimedUsage'], actual: $byId['vendorGebruik']['rowActions']);
		$actions = array_column($manifest['actions'], null, 'id');
		$this->assertSame(expected: ['acceptClaimedUsage', 'declineClaimedUsage'], actual: array_keys($actions));
		$this->assertSame(expected: '/apps/stackiq/api/portal/claimed-usage/accept', actual: $actions['acceptClaimedUsage']['endpoint']);
		$this->assertSame(expected: '/apps/stackiq/api/portal/claimed-usage/decline', actual: $actions['declineClaimedUsage']['endpoint']);
		foreach ($actions as $action) {
			$this->assertSame(expected: 'POST', actual: $action['method']);
			$this->assertSame(expected: 'usageId', actual: $action['rowField']);
			$this->assertSame(expected: 'endpoint-forward', actual: $action['type']);
		}

		$this->assertSame([], $manifest['notifications']);
	}

	/**
	 * The participant-org manifest declares the two expected read collections.
	 *
	 * @return void
	 */
	public function testParticipantManifestShape(): void {
		$manifest = $this->provider->getContribution(['audience' => 'participant-org']);
		$this->assertIsArray($manifest);
		$this->assertSame('Stackiq', $manifest['label']);

		$byId = $this->collectionsById($manifest);
		$this->assertSame(['participantGebruik', 'participantContracts'], array_keys($byId));

		$this->assertSame('usage', $byId['participantGebruik']['schema']);
		$this->assertSame('consumer', $byId['participantGebruik']['scopeField']);

		$this->assertSame('usage', $byId['participantContracts']['via']);
		$this->assertSame('consumer', $byId['participantContracts']['scopeField']);
		$this->assertSame('substantial', $byId['participantContracts']['minTrust']);

		$this->assertSame([], $manifest['actions']);
		$this->assertSame([], $manifest['notifications']);
	}

	/**
	 * Staff-only and counterparty columns are never projected (no data leak).
	 *
	 * @return void
	 */
	public function testExcludedFieldsAreNotProjected(): void {
		$vendor = $this->collectionsById($this->provider->getContribution(['audience' => 'vendor-org']));
		$participant = $this->collectionsById($this->provider->getContribution(['audience' => 'participant-org']));

		// Staff-only internal note never leaves either gebruik projection.
		$this->assertNotContains('internalAnnotation', $vendor['vendorGebruik']['fields']);
		$this->assertNotContains('internalAnnotation', $participant['participantGebruik']['fields']);

		// Internal contract remarks are always dropped.
		$this->assertNotContains('opmerkingen', $vendor['vendorContracts']['fields']);
		$this->assertNotContains('opmerkingen', $participant['participantContracts']['fields']);

		// Each side never sees the OTHER organisation's contactpersoon.
		$this->assertNotContains('contactPersonUser', $vendor['vendorContracts']['fields']);
		$this->assertNotContains('contactPersonProvider', $participant['participantContracts']['fields']);

		// kwetsbaarheid is excluded entirely (documented >1-hop / array exclusion).
		$allSchemas = array_merge(
			array_column($vendor, 'schema'),
			array_column($participant, 'schema')
		);
		$this->assertNotContains('vulnerability', $allSchemas);
	}

	/**
	 * Register-drift pin: every declared scope/projected field exists on the
	 * schema it is declared against, across BOTH audiences.
	 *
	 * - direct collections: scopeField MUST be a property of the collection schema;
	 * - via collections: the via property MUST be a property of the collection
	 *   schema, and scopeField MUST be a property of the schema the via property
	 *   references;
	 * - every projected field MUST be a property of the collection schema.
	 *
	 * @return void
	 */
	public function testScopeAndProjectedFieldsExistOnSchema(): void {
		$vendor = $this->provider->getContribution(['audience' => 'vendor-org']);
		$participant = $this->provider->getContribution(['audience' => 'participant-org']);

		$collections = array_merge($vendor['collections'], $participant['collections']);
		$this->assertNotEmpty($collections);

		foreach ($collections as $collection) {
			$schemaSlug = (string)$collection['schema'];
			$props = $this->propertiesOf($schemaSlug);
			$this->assertNotEmpty($props, "schema '$schemaSlug' must exist in the register");

			if (isset($collection['via']) === true) {
				$via = (string)$collection['via'];
				$this->assertContains(
					$via,
					$props,
					"via property '$via' must exist on schema '$schemaSlug'"
				);

				$targetSlug = $this->refTarget($schemaSlug, $via);
				$targetProps = $this->propertiesOf($targetSlug);
				$this->assertContains(
					(string)$collection['scopeField'],
					$targetProps,
					"scopeField '{$collection['scopeField']}' must exist on via-target schema '$targetSlug'"
				);
			} else {
				$this->assertContains(
					(string)$collection['scopeField'],
					$props,
					"scopeField '{$collection['scopeField']}' must exist on schema '$schemaSlug'"
				);
			}

			foreach (($collection['fields'] ?? []) as $field) {
				$this->assertContains(
					(string)$field,
					$props,
					"projected field '$field' must exist on schema '$schemaSlug'"
				);
			}
		}
	}

	/**
	 * The catalogue rename moved the `service` SCHEMA to `catalogService` but left
	 * `service` as a PROPERTY: the vendor contract collection still reaches its
	 * scope through the `service` property on `catalogContract`, and that
	 * property's `$ref` resolves to the renamed schema.
	 *
	 * @spec openspec/specs/software-catalog/spec.md#scenario-the-via-property-is-still-a-property
	 *
	 * @return void
	 */
	public function testTheViaPropertyIsStillAProperty(): void {
		$vendor = $this->provider->getContribution(['audience' => 'vendor-org']);
		$contracts = $this->collectionsById($vendor)['vendorContracts'];

		$this->assertSame('catalogContract', $contracts['schema']);
		$this->assertSame('service', $contracts['via']);
		$this->assertContains('service', $this->propertiesOf('catalogContract'));
		$this->assertSame('catalogService', $this->refTarget('catalogContract', 'service'));
		$this->assertNotEmpty($this->propertiesOf('catalogService'));
	}//end testTheViaPropertyIsStillAProperty()

	/**
	 * Index a manifest's collections by their id, preserving declared order.
	 *
	 * @param array<string, mixed> $manifest The provider manifest.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private function collectionsById(array $manifest): array {
		$byId = [];
		foreach ($manifest['collections'] as $collection) {
			$byId[(string)$collection['id']] = $collection;
		}

		return $byId;
	}

	/**
	 * Property names of a schema (by slug) in the register JSON.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<int, string>
	 */
	private function propertiesOf(string $slug): array {
		return array_keys(($this->schemas[$slug]['properties'] ?? []));
	}

	/**
	 * Resolve the schema slug that a relation property on $schemaSlug references.
	 *
	 * @param string $schemaSlug The schema owning the property.
	 * @param string $property The relation property to resolve.
	 *
	 * @return string The referenced schema slug (last path segment of its $ref).
	 */
	private function refTarget(string $schemaSlug, string $property): string {
		$ref = (string)($this->schemas[$schemaSlug]['properties'][$property]['$ref'] ?? '');
		$this->assertNotSame('', $ref, "via property '$property' on '$schemaSlug' must carry a \$ref");

		$segments = explode('/', $ref);
		return (string)end($segments);
	}

	/**
	 * REQ-PORT-005: both audiences declare the public software catalogue, and
	 * the methods it names exist and answer empty without OpenRegister.
	 *
	 * @return void
	 */
	public function testBothAudiencesDeclareThePublicSoftwareCatalogue(): void {
		foreach (['vendor-org', 'participant-org'] as $audience) {
			$lists = $this->provider->getContribution(['audience' => $audience])['publicRecords'];
			$this->assertSame('softwareCatalogue', $lists[0]['id']);
			$this->assertTrue(method_exists($this->provider, $lists[0]['listProvider']));
			$this->assertTrue(method_exists($this->provider, $lists[0]['recordProvider']));
		}

		$this->assertSame([], $this->provider->publicCatalogue());
		$this->assertNull($this->provider->publicCatalogueEntry('any'));
	}//end testBothAudiencesDeclareThePublicSoftwareCatalogue()

	/**
	 * The client's environment reads as a card of facts in Dutch (board
	 * conduction/PtOverview 'Je omgeving'): every card field is projected
	 * and labelled, and the enums read as words.
	 *
	 * @return void
	 */
	public function testClientEnvironmentReadsAsALabelledCard(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$environment = $manifest['collections'][0];
		$this->assertSame(expected: 'clientEnvironments', actual: $environment['id']);
		$this->assertSame(expected: 'card', actual: $environment['detail']['layout']);
		foreach ($environment['detail']['fields'] as $field) {
			$this->assertContains(needle: $field, haystack: $environment['fields'], message: $field . ' is on the card but not projected');
			$this->assertNotSame(expected: '', actual: ($environment['fieldConfigs'][$field]['label'] ?? ''), message: $field . ' has no label');
		}

		// Every projected field still needs the client's word (the card, a portal's own columns).
		foreach ($environment['fields'] as $field) {
			$this->assertNotSame(expected: '', actual: ($environment['fieldConfigs'][$field]['label'] ?? ''), message: $field . ' is projected without a label');
		}

		$this->assertSame(expected: 'Ook bereikbaar op', actual: $environment['fieldConfigs']['otherHosts']['label']);
		$this->assertSame(expected: 'Adres', actual: $environment['fieldConfigs']['host']['label']);
		$this->assertSame(expected: 'Actief', actual: $environment['fieldConfigs']['status']['valueLabels']['active']);
		$this->assertSame(expected: 'Eigen omgeving', actual: $environment['fieldConfigs']['kind']['valueLabels']['instance']);

		// The list declares five columns (board commonground/PtEnvironment), each projected and labelled.
		$columns = array_column($environment['columns'], 'field');
		$this->assertSame(expected: ['host', 'packageName', 'nextcloudVersion', 'usersTotal', 'status'], actual: $columns);
		foreach ($columns as $field) {
			$this->assertContains(needle: $field, haystack: $environment['fields'], message: $field . ' is a column but not projected');
			$this->assertNotSame(expected: '', actual: ($environment['fieldConfigs'][$field]['label'] ?? ''), message: $field . ' column has no label');
		}
	}//end testClientEnvironmentReadsAsALabelledCard()

	/**
	 * The client's environment asks the portal to mark each installed app
	 * against the app store (board conduction/PtHome 'Je omgeving': a state
	 * pill per app), on the projected apps list and Nextcloud version; the
	 * app line declares the use note and the state the card shows.
	 *
	 * @return void
	 */
	public function testClientEnvironmentMarksItsAppsAgainstTheAppStore(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$environment = $manifest['collections'][0];
		$this->assertSame(expected: ['field' => 'apps', 'platformField' => 'nextcloudVersion'], actual: $environment['appStore']);
		$this->assertContains(needle: 'apps', haystack: $environment['fields']);
		$this->assertContains(needle: 'nextcloudVersion', haystack: $environment['fields']);

		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/client-environment-installation.json';
		$schema = json_decode((string)file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
		$line = $schema['components']['schemas']['clientEnvironment']['properties']['apps']['items']['properties'];
		foreach (['appId', 'installedVersion', 'usage', 'state', 'plannedFor'] as $key) {
			$this->assertArrayHasKey(key: $key, array: $line, message: $key . ' is not declared on an app line');
		}

		$this->assertSame(expected: ['planned', 'trial'], actual: $line['state']['enum']);

		// The apps table reads the store's newest version, its state and the use.
		$columns = $environment['fieldConfigs']['apps']['columns'];
		$this->assertSame(
			expected: ['name', 'installedVersion', 'updateVersion', 'availableVersionState', 'enabled', 'usage', 'appId'],
			actual: array_column($columns, 'field')
		);
		// A current app has no release to update to and reads 'geen' (board
		// conduction/PtEnvironment 'Beschikbaar').
		$this->assertSame(expected: 'geen', actual: $columns[2]['emptyText']);
		// Each app ends on a Details link to its app store page.
		$this->assertSame(
			expected: ['field' => 'appId', 'label' => 'Actie', 'render' => 'link', 'href' => 'https://apps.nextcloud.com/apps/{value}', 'text' => 'Details'],
			actual: $columns[6]
		);
		$this->assertSame(expected: 'Update klaar', actual: $columns[3]['valueLabels']['update']);
		$this->assertArrayHasKey(key: 'enabled', array: $line, message: 'enabled is not declared on an app line');
	}//end testClientEnvironmentMarksItsAppsAgainstTheAppStore()

	/**
	 * Each app reads whether it is on in the environment, read-only, as a chip
	 * (board commonground/PtEnvironment 'Aan in je omgeving'; portaliq#5269).
	 *
	 * @spec openspec/changes/environment-app-on-mark/specs/portal-contribution/spec.md#requirement-each-app-of-a-client-environment-reads-whether-it-is-on
	 *
	 * @return void
	 */
	public function testClientEnvironmentMarksEachAppOnOrOff(): void {
		$manifest    = $this->provider->getContribution(['audience' => 'client']);
		$environment = $manifest['collections'][0];
		$columns     = array_column(array: $environment['fieldConfigs']['apps']['columns'], column_key: null, index_key: 'field');

		$this->assertSame(expected: 'chip', actual: $columns['enabled']['render']);
		$this->assertSame(expected: ['true' => 'Aan', 'false' => 'Uit'], actual: $columns['enabled']['valueLabels']);
		$this->assertSame(expected: ['true' => 'success', 'false' => 'neutral'], actual: $columns['enabled']['tones']);
	}//end testClientEnvironmentMarksEachAppOnOrOff()

	/**
	 * Planned maintenance labels every field and reads its impact, status and
	 * agreement as words (boards conduction/PtHome 'Volgende update',
	 * commonground/PtStart).
	 *
	 * @return void
	 */
	public function testClientMaintenanceReadsInWords(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$maintenance = array_values(
			array_filter($manifest['collections'], static fn (array $collection): bool => $collection['id'] === 'clientMaintenance')
		)[0];
		foreach ($maintenance['fields'] as $field) {
			$this->assertNotSame(expected: '', actual: ($maintenance['fieldConfigs'][$field]['label'] ?? ''), message: $field . ' has no label');
		}

		$this->assertSame(expected: 'Gepland', actual: $maintenance['fieldConfigs']['status']['valueLabels']['planned']);
		$this->assertSame(expected: ['no impact', 'degraded', 'unavailable'], actual: array_keys($maintenance['fieldConfigs']['impact']['valueLabels']));
		$this->assertSame(
			expected: ['not-asked', 'awaiting', 'agreed', 'move-requested'],
			actual: array_keys($maintenance['fieldConfigs']['agreement']['valueLabels'])
		);
	}//end testClientMaintenanceReadsInWords()

	/**
	 * A service check reads its service and state as words, so the portal's
	 * health tiles say 'Werkplek' and 'Werkt' (board commonground/PtStart).
	 *
	 * @return void
	 */
	public function testServiceChecksReadTheirServiceAndStateAsWords(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$checks = array_values(array_filter($manifest['collections'], static fn (array $collection): bool => $collection['id'] === 'clientEnvironmentChecks'))[0];
		foreach ($checks['fields'] as $field) {
			$this->assertNotSame(expected: '', actual: ($checks['fieldConfigs'][$field]['label'] ?? ''), message: $field . ' has no label');
		}

		$this->assertSame(
			expected: ['workplace', 'sign-in', 'mail', 'backup', 'test-environment', 'certificate'],
			actual: array_keys($checks['fieldConfigs']['service']['valueLabels'])
		);
		$this->assertSame(expected: 'Werkplek', actual: $checks['fieldConfigs']['service']['valueLabels']['workplace']);
		$this->assertSame(expected: 'Werkt niet', actual: $checks['fieldConfigs']['state']['valueLabels']['failed']);
	}//end testServiceChecksReadTheirServiceAndStateAsWords()

	/**
	 * The client audience reads its own environments and their rows, each scoped on
	 * `client` by the pipelinq client id claim, planned and retired environments left
	 * out, and every whitelisted field present on its schema.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-005-the-portal-reads-environment-data-scoped-to-the-client-of-the-signed-in-person
	 *
	 * @return void
	 */
	public function testClientManifestIsScopedToTheClient(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$this->assertIsArray($manifest);
		$ids = array_column($manifest['collections'], 'id');
		$this->assertSame(
			['clientEnvironments', 'clientEnvironmentChecks', 'clientEnvironmentAvailability', 'clientEnvironmentBackups', 'clientMaintenance', 'clientEnvironmentEvents'],
			$ids
		);
		$this->assertSame([], $manifest['actions']);

		$properties = [];
		foreach (glob(__DIR__ . '/../../../lib/Settings/register.d/*.json') as $fragment) {
			$decoded = json_decode((string)file_get_contents($fragment), true);
			foreach (($decoded['components']['schemas'] ?? []) as $slug => $schema) {
				$properties[$slug] = array_merge(($properties[$slug] ?? []), array_keys($schema['properties'] ?? []));
			}
		}

		foreach (($this->schemas['maintenanceWindow']['properties'] ?? []) as $name => $unused) {
			$properties['maintenanceWindow'][] = $name;
		}

		foreach ($manifest['collections'] as $collection) {
			$this->assertSame('client', $collection['scopeField'], $collection['id']);
			$this->assertSame('pipelinq.clientId', $collection['scopeClaim'], $collection['id']);
			$this->assertContains('client', $properties[$collection['schema']], $collection['id'] . ' rows must store client');
			foreach ($collection['fields'] as $field) {
				$this->assertContains($field, $properties[$collection['schema']], $collection['id'] . '.' . $field . ' is not on the schema');
			}

			foreach (['client', 'clientName', 'sourceRef', 'subscription', 'supportContract', 'organization'] as $hidden) {
				$this->assertNotContains($hidden, $collection['fields'], $collection['id'] . ' must not expose ' . $hidden);
			}
		}

		$this->assertSame(['status' => ['active', 'suspended']], $manifest['collections'][0]['filter']);
		// Design Q12: the portal shows serverinfo's 24-hour figure as "actief vandaag".
		$this->assertContains('usersActiveToday', $manifest['collections'][0]['fields']);
	}
	/**
	 * The client's pages keep every list route the portal synthesised before
	 * (same page ids), and one environment opens on its own record page with
	 * the host as heading, out of the menu.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-one-environment-on-its-own-page
	 *
	 * @return void
	 */
	public function testClientPagesKeepTheListRoutesAndAddTheEnvironmentPage(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$this->assertIsArray($manifest);
		$pages = array_column($manifest['pages'], null, 'id');

		foreach ($manifest['collections'] as $collection) {
			$this->assertArrayHasKey($collection['id'], $pages, 'the list route of ' . $collection['id'] . ' must survive');
			$this->assertSame($collection['label'], $pages[$collection['id']]['label']);
			$this->assertSame(['type' => 'collection', 'collection' => $collection['id']], $pages[$collection['id']]['blocks'][0]);
		}

		$this->assertSame('My environments', $pages['clientEnvironments']['label']);
		// The environment list has no inline detail: a row opens on its record page.
		$this->assertCount(1, $pages['clientEnvironments']['blocks']);
		$this->assertSame(['type' => 'detail', 'collection' => 'clientEnvironmentChecks'], $pages['clientEnvironmentChecks']['blocks'][1]);

		$this->assertSame(
			[
				'id' => 'environment',
				'label' => 'Environment',
				'menu' => false,
				'record' => ['collection' => 'clientEnvironments', 'titleFields' => ['host'], 'heading' => 'record'],
				'blocks' => [
					['type' => 'detail', 'collection' => 'clientEnvironments'],
					['type' => 'collection', 'collection' => 'clientEnvironmentAvailability', 'recordField' => 'environment', 'label' => 'Beschikbaarheid, laatste 30 dagen', 'display' => 'availability', 'days' => 30, 'empty' => 'Er zijn nog geen beschikbaarheidscijfers voor deze omgeving.', 'empties' => ['nl' => 'Er zijn nog geen beschikbaarheidscijfers voor deze omgeving.', 'en' => 'There are no availability figures for this environment yet.']],
					['type' => 'collection', 'collection' => 'clientMaintenance', 'recordField' => 'environment', 'label' => 'Onderhoudsvenster', 'limit' => 1, 'empty' => 'Er is geen onderhoud gepland.', 'empties' => ['nl' => 'Er is geen onderhoud gepland.', 'en' => 'No maintenance is planned.']],
					['type' => 'collection', 'collection' => 'clientEnvironmentBackups', 'recordField' => 'environment', 'label' => 'Back-ups', 'limit' => 3, 'empty' => 'Er zijn nog geen back-ups gemeld.', 'empties' => ['nl' => 'Er zijn nog geen back-ups gemeld.', 'en' => 'No back-ups have been reported yet.']],
					['type' => 'collection', 'collection' => 'clientEnvironmentEvents', 'recordField' => 'environment', 'label' => 'Laatste wijzigingen', 'limit' => 5, 'empty' => 'Er zijn nog geen wijzigingen gemeld.', 'empties' => ['nl' => 'Er zijn nog geen wijzigingen gemeld.', 'en' => 'No changes have been reported yet.']],
				],
			],
			$pages['environment']
		);

		// The other audiences still let the portal synthesise their pages.
		$this->assertArrayNotHasKey('pages', $this->provider->getContribution(['audience' => 'vendor-org']));
	}
	/**
	 * The back-ups and changes cards read in the client's words: one line per
	 * row with what it was and when, every field labelled in Dutch.
	 *
	 * @spec openspec/specs/portal-contribution/spec.md#requirement-a-client-opens-one-environment-on-its-own-page
	 *
	 * @return void
	 */
	/**
	 * Every card of the environment page says in Dutch and English what is
	 * missing, so no block falls back to the portal's generic empty sentence.
	 *
	 * @spec openspec/changes/environment-card-absence/specs/environment-card-absence/spec.md#requirement-every-environment-card-says-what-is-missing-req-eca-001
	 */
	public function testEveryEnvironmentCardSaysWhatIsMissing(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$this->assertIsArray($manifest);
		$pages = array_column($manifest['pages'], null, 'id');
		$cards = array_slice($pages['environment']['blocks'], 1);
		$this->assertCount(4, $cards);
		$sentences = [];
		foreach ($cards as $card) {
			foreach (['nl', 'en'] as $lang) {
				$text = $card['empties'][$lang] ?? '';
				$this->assertNotSame('', trim($text), $card['collection'] . ' needs an absence sentence in ' . $lang);
				$sentences[] = $text;
			}
			$this->assertSame($card['empties']['nl'], $card['empty'], $card['collection'] . ' falls back to its Dutch sentence');
		}
		$this->assertSame($sentences, array_unique($sentences), 'each card says what it misses in its own words');
	}//end testEveryEnvironmentCardSaysWhatIsMissing()

	public function testEnvironmentCardsReadInTheClientsWords(): void {
		$manifest = $this->provider->getContribution(['audience' => 'client']);
		$this->assertIsArray($manifest);
		$collections = array_column($manifest['collections'], null, 'id');

		$backups = $collections['clientEnvironmentBackups'];
		$this->assertContains('text', $backups['fields']);
		$this->assertSame([['field' => 'text'], ['field' => 'finishedAt', 'render' => 'datetime']], $backups['columns']);
		$this->assertSame('Gelukt', $backups['fieldConfigs']['result']['valueLabels']['succeeded']);

		$this->assertSame(
			['title', 'startsAt', 'endsAt', 'impact', 'agreement'],
			array_column($collections['clientMaintenance']['columns'], 'field')
		);

		$events = $collections['clientEnvironmentEvents'];
		$this->assertSame([['field' => 'label'], ['field' => 'occurredAt', 'render' => 'date']], $events['columns']);
		$this->assertSame('Storing', $events['fieldConfigs']['tone']['valueLabels']['incident']);

		foreach ([$backups, $events] as $collection) {
			foreach ($collection['fields'] as $field) {
				$this->assertArrayHasKey($field, $collection['fieldConfigs'], $collection['id'] . '.' . $field . ' needs a Dutch label');
			}
		}
	}
}
