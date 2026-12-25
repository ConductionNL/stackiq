<?php

/**
 * Register-shape tests for application-lifecycle-tracking.
 *
 * Asserts the additive schema changes are well-formed and OPTIONAL (so an
 * import over existing data is non-destructive — existing gebruik objects
 * without the new fields stay valid), and that the two lifecycle notification
 * rules are declared in the canonical x-openregister-notifications dialect.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/application-lifecycle-tracking/specs/application-lifecycle-tracking/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Validates the softwarecatalogus register file shape for the lifecycle change.
 */
class LifecycleRegisterShapeTest extends TestCase {
	/**
	 * @var array<string,mixed>
	 */
	private array $register;

	/**
	 * Load and decode the register file once.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$path = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$this->assertFileExists($path);
		$decoded = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray($decoded, 'register file must be valid JSON');
		$this->register = $decoded;
	}//end setUp()

	/**
	 * Fetch a schema definition by slug.
	 *
	 * @param string $slug The schema slug.
	 *
	 * @return array<string,mixed> The schema definition.
	 */
	private function schema(string $slug): array {
		$schemas = $this->register['components']['schemas'] ?? [];
		$this->assertArrayHasKey($slug, $schemas, "schema $slug must exist");
		return $schemas[$slug];
	}//end schema()

	/**
	 * The gebruik schema gains the two optional replacement fields.
	 *
	 * @return void
	 */
	public function testGebruikHasOptionalReplacementFields(): void {
		$usage = $this->schema('usage');
		$props = $usage['properties'] ?? [];

		$this->assertArrayHasKey('plannedReplacement', $props);
		$this->assertArrayHasKey('plannedReplacementDate', $props);

		// Optional: not listed in `required` (import-over-existing is non-destructive).
		$required = $usage['required'] ?? [];
		$this->assertNotContains('plannedReplacement', $required);
		$this->assertNotContains('plannedReplacementDate', $required);

		// The replacement is a related-object reference to a module.
		$this->assertSame('related-object', $props['plannedReplacement']['objectConfiguration']['handling'] ?? null);
		$this->assertStringContainsString('module', $props['plannedReplacement']['$ref'] ?? '');
		$this->assertSame('date', $props['plannedReplacementDate']['format'] ?? null);
	}//end testGebruikHasOptionalReplacementFields()

	/**
	 * The phaseout-approaching rule is declared on gebruik in the canonical dialect.
	 *
	 * @return void
	 */
	public function testGebruikDeclaresPhaseoutRule(): void {
		$rules = $this->schema('usage')['x-openregister-notifications'] ?? [];
		$this->assertArrayHasKey('phaseout-approaching', $rules);

		$rule = $rules['phaseout-approaching'];
		$this->assertSame('scheduled', $rule['trigger']['type']);
		$filter = $rule['trigger']['filter']['startDateOutPhasing'] ?? [];
		$this->assertSame('withinNext', $filter['operator'] ?? null);
		$this->assertArrayHasKey('nl', $rule['subject']);
		$this->assertArrayHasKey('en', $rule['subject']);
	}//end testGebruikDeclaresPhaseoutRule()

	/**
	 * The eol-approaching rule is declared on moduleVersie in the canonical dialect.
	 *
	 * @return void
	 */
	public function testModuleVersieDeclaresEolRule(): void {
		$rules = $this->schema('moduleVersion')['x-openregister-notifications'] ?? [];
		$this->assertArrayHasKey('eol-approaching', $rules);

		$rule = $rules['eol-approaching'];
		$this->assertSame('scheduled', $rule['trigger']['type']);
		$filter = $rule['trigger']['filter']['dateEndSupport'] ?? [];
		$this->assertSame('withinNext', $filter['operator'] ?? null);
	}//end testModuleVersieDeclaresEolRule()

	/**
	 * Neither lifecycle rule is dispatched imperatively: no PHP under lib/ names them.
	 *
	 * @return void
	 */
	public function testLifecycleRulesAreNeverDispatchedFromPhp(): void {
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(__DIR__ . '/../../../lib', \FilesystemIterator::SKIP_DOTS));
		$offenders = [];
		foreach ($files as $file) {
			if ($file->getExtension() !== 'php') {
				continue;
			}
			$source = (string)file_get_contents($file->getPathname());
			if (str_contains($source, 'eol-approaching') === true || str_contains($source, 'phaseout-approaching') === true) {
				$offenders[] = $file->getPathname();
			}
		}
		$this->assertSame([], $offenders, 'lifecycle notifications must come from the OR engine rules, not app code');
	}//end testLifecycleRulesAreNeverDispatchedFromPhp()

	/**
	 * Both lifecycle rules carry the group and object-ACL recipients and nl + en subjects.
	 *
	 * @return void
	 */
	public function testLifecycleRulesCarryRecipientsAndBothLanguages(): void {
		$rules = [
			$this->schema('usage')['x-openregister-notifications']['phaseout-approaching'] ?? [],
			$this->schema('moduleVersion')['x-openregister-notifications']['eol-approaching'] ?? [],
		];
		foreach ($rules as $rule) {
			$kinds = array_column($rule['recipients'] ?? [], 'kind');
			$this->assertContains('groups', $kinds);
			$this->assertContains('object-acl', $kinds);
			$this->assertNotSame('', $rule['subject']['nl'] ?? '');
			$this->assertNotSame('', $rule['subject']['en'] ?? '');
		}
	}//end testLifecycleRulesCarryRecipientsAndBothLanguages()
}//end class
