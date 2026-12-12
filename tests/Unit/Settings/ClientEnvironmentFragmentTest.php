<?php

/**
 * The environment and environmentEvent schemas, as the app imports the merged register.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Tests\Unit\Support\MergedRegister;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/MergedRegister.php';

/**
 * Asserts the fields, the required-when rule on the client and the fail-closed authorization.
 */
class ClientEnvironmentFragmentTest extends TestCase {

	/**
	 * Both schemas are in the stackiq register with their own table.
	 *
	 * @return void
	 */
	public function testBothSchemasAreInTheRegister(): void {
		$register = MergedRegister::register()['components']['registers']['stackiq'];
		foreach (['environment', 'environmentEvent'] as $slug) {
			$this->assertContains($slug, $register['schemas']);
			$this->assertTrue($register['configuration']['schemas'][$slug]['magicMapping']);
		}
	}//end testBothSchemasAreInTheRegister()

	/**
	 * REQ-CEI-001: an environment holds its client, address, kind and hosting.
	 *
	 * @return void
	 */
	public function testAnEnvironmentHoldsItsClientAddressKindAndHosting(): void {
		$props = MergedRegister::schemas()['environment']['properties'];
		foreach (['host', 'otherHosts', 'testHost', 'kind', 'hostingParty', 'hostingLocation', 'packageName', 'supportTier', 'clientSince', 'client', 'clientName', 'status'] as $field) {
			$this->assertArrayHasKey($field, $props, $field);
			$this->assertNotEmpty($props[$field]['title'], $field);
			$this->assertNotEmpty($props[$field]['description'], $field);
		}

		$this->assertSame(['platform', 'instance', 'self-hosted'], $props['kind']['enum']);
		$this->assertSame(['NL', 'EU', 'US', 'Elsewhere'], $props['hostingLocation']['enum']);
		$this->assertSame(['planned', 'active', 'suspended', 'retired'], $props['status']['enum']);
		$this->assertSame('date', $props['clientSince']['format']);
	}//end testAnEnvironmentHoldsItsClientAddressKindAndHosting()

	/**
	 * REQ-CEI-001: an active environment is refused without a client; a planned one is not.
	 *
	 * @return void
	 */
	public function testAnActiveEnvironmentWithoutAClientIsRefused(): void {
		$schema = MergedRegister::schemas()['environment'];
		$this->assertNotContains('client', $schema['required']);
		$this->assertSame(
			['field' => 'status', 'op' => 'neq', 'value' => 'planned'],
			$schema['properties']['client']['x-openregister-required-when']
		);
		$this->assertSame('uuid', $schema['properties']['client']['format']);
	}//end testAnActiveEnvironmentWithoutAClientIsRefused()

	/**
	 * REQ-CEI-002 and 004: the apps with their versions and the numbers in use, without contracted numbers.
	 *
	 * @return void
	 */
	public function testAppsAndInUseNumbersWithoutContractedNumbers(): void {
		$props = MergedRegister::schemas()['environment']['properties'];
		$app   = $props['apps']['items']['properties'];
		foreach (['appId', 'name', 'installedVersion', 'enabled', 'module', 'firstSeenAt', 'updatedAt'] as $field) {
			$this->assertArrayHasKey($field, $app, $field);
		}

		foreach (['storageUsedBytes', 'usersTotal', 'usersActive30d', 'certificateValidUntil', 'identityProvider', 'groupSync', 'secondFactorForAdmins'] as $field) {
			$this->assertArrayHasKey($field, $props, $field);
		}

		foreach (array_keys($props) as $field) {
			$this->assertDoesNotMatchRegularExpression('/contracted|licen[cs]e|quota/i', $field, 'contracted numbers belong to the subscription');
		}
	}//end testAppsAndInUseNumbersWithoutContractedNumbers()

	/**
	 * REQ-CEI-003: an event carries its environment, client, type and versions.
	 *
	 * @return void
	 */
	public function testAnEventCarriesItsClientTypeAndVersions(): void {
		$schema = MergedRegister::schemas()['environmentEvent'];
		$this->assertSame(['environment', 'type', 'occurredAt'], $schema['required']);
		$this->assertSame(
			['app-installed', 'app-updated', 'app-removed', 'nextcloud-updated', 'setting-changed', 'incident', 'maintenance-completed', 'restore-test'],
			$schema['properties']['type']['enum']
		);
		foreach (['client', 'label', 'tone', 'appId', 'fromVersion', 'toVersion', 'durationMinutes'] as $field) {
			$this->assertArrayHasKey($field, $schema['properties'], $field);
		}

		$this->assertTrue($schema['properties']['client']['hideOnForm'], 'the client is stamped, never typed');
	}//end testAnEventCarriesItsClientTypeAndVersions()

	/**
	 * REQ-CEI-006: without staff groups only administrators read or write; nobody reads anonymously.
	 *
	 * @return void
	 */
	public function testOnlyAdministratorsUntilStaffGroupsAreSet(): void {
		foreach (['environment', 'environmentEvent'] as $slug) {
			$auth = MergedRegister::schemas()[$slug]['authorization'];
			$this->assertSame(['admin'], $auth['create'], $slug);
			$this->assertSame([['group' => 'admin', 'crossOrganisation' => true]], $auth['read'], $slug);
			$this->assertStringNotContainsString('public', json_encode($auth), $slug);
		}
	}//end testOnlyAdministratorsUntilStaffGroupsAreSet()

	/**
	 * REQ-CEI-002: an installed app links to the catalogue application by its Nextcloud app id.
	 *
	 * @return void
	 */
	public function testTheCatalogueApplicationCarriesItsNextcloudAppId(): void {
		$module = MergedRegister::schemas()['module'];
		$this->assertSame('string', $module['properties']['nextcloudAppId']['type']);
		$this->assertTrue(version_compare($module['version'], '0.3.16', '>'), 'module is ' . $module['version']);
	}//end testTheCatalogueApplicationCarriesItsNextcloudAppId()
}//end class
