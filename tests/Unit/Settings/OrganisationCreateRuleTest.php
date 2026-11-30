<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * REQ-CLR-019: a generic create cannot skip the intake; the organisation schema grants no public create.
 *
 * @spec openspec/changes/capability-rows-the-code-does-not-yet-meet/specs/open-data-publishing/spec.md
 */
final class OrganisationCreateRuleTest extends TestCase {
	/**
	 * The organisation schema as the loader merges it (monolith, then every fragment in order).
	 *
	 * @return array<string, mixed>
	 */
	private function organisation(): array {
		$dir = __DIR__ . '/../../../lib/Settings';
		$merged = json_decode((string)file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$keep = new ReflectionMethod(SettingsService::class, 'keepHighestSchemaVersions');
		$files = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$before = $merged;
			$merged = $keep->invoke(null, $before, $merge->invoke(null, $merged, json_decode((string)file_get_contents($file), true)));
		}

		return $merged['components']['schemas']['organization'];
	}//end organisation()

	/**
	 * Anonymous callers cannot create an organisation through the objects API.
	 *
	 * @return void
	 */
	public function testTheOrganisationSchemaGrantsNoPublicCreate(): void {
		$create = $this->organisation()['authorization']['create'];

		$this->assertNotContains('public', $create);
		foreach ($create as $rule) {
			$this->assertIsString($rule, 'a create rule is a plain group, never a conditional public match');
		}

	}//end testTheOrganisationSchemaGrantsNoPublicCreate()

	/**
	 * Signed-in groups keep the create they had, so the app's own forms still save.
	 *
	 * @return void
	 */
	public function testSignedInGroupsKeepTheirCreate(): void {
		$create = $this->organisation()['authorization']['create'];

		foreach (['software-catalog-admins', 'organisatie-beheerder', 'functioneel-beheerder', 'aanbod-beheerder', 'ambtenaar'] as $group) {
			$this->assertContains($group, $create);
		}

	}//end testSignedInGroupsKeepTheirCreate()

	/**
	 * The change deploys: the effective organisation version moves past development's 0.5.7.
	 *
	 * @return void
	 */
	public function testTheSchemaVersionMovesSoTheRuleDeploys(): void {
		$this->assertTrue(version_compare((string)$this->organisation()['version'], '0.5.7', '>'));

	}//end testTheSchemaVersionMovesSoTheRuleDeploys()

	/**
	 * Public read of published organisations stays: only create changes.
	 *
	 * @return void
	 */
	public function testPublicReadOfPublishedOrganisationsStays(): void {
		$groups = array_map(
			static fn ($rule): string => is_array($rule) === true ? (string)($rule['group'] ?? '') : (string)$rule,
			$this->organisation()['authorization']['read']
		);

		$this->assertContains('public', $groups);

	}//end testPublicReadOfPublishedOrganisationsStays()
}//end class
