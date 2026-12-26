<?php

/**
 * The declared lifecycle of an architecture view, as the merged register carries it.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/architecture-views-editor/spec.md#scenario-a-published-view-moves-through-the-declared-lifecycle
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * A view in review is published by the publish transition, and only from review.
 *
 * @covers \OCA\Stackiq\Service\SettingsService
 */
final class ArchitectureViewLifecycleDeclarationTest extends TestCase {

	/**
	 * The view schema of the register as SettingsService merges it: the monolith, then every fragment in name order.
	 *
	 * @return array<string, mixed> The schema.
	 */
	private function view(): array {
		$dir = __DIR__ . '/../../../lib/Settings';
		$register = json_decode((string) file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$merge = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$highest = new ReflectionMethod(SettingsService::class, 'keepHighestSchemaVersions');

		$files = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			$register = $highest->invoke(null, $register, $merge->invoke(null, $register, $fragment));
		}

		return $register['components']['schemas']['view'];
	}//end view()

	/**
	 * The publish transition takes a view in review to published.
	 *
	 * @return void
	 */
	public function testPublishMovesAViewInReviewToPublished(): void {
		$lifecycle = $this->view()['configuration']['x-openregister-lifecycle'];

		$this->assertSame('status', $lifecycle['field']);
		$this->assertSame(['in review'], $lifecycle['transitions']['publish']['from']);
		$this->assertSame('published', $lifecycle['transitions']['publish']['to']);
	}//end testPublishMovesAViewInReviewToPublished()

	/**
	 * A draft cannot be published without review, and the review state is reachable from a draft.
	 *
	 * @return void
	 */
	public function testAViewReachesReviewFromADraftOnly(): void {
		$lifecycle = $this->view()['configuration']['x-openregister-lifecycle'];

		$this->assertNotContains('draft', $lifecycle['transitions']['publish']['from']);
		$this->assertSame(['draft'], $lifecycle['transitions']['submit']['from']);
		$this->assertSame('in review', $lifecycle['transitions']['submit']['to']);
	}//end testAViewReachesReviewFromADraftOnly()

	/**
	 * Every state a transition names is an allowed value of the status property.
	 *
	 * @return void
	 */
	public function testEveryTransitionStateIsAStatusValue(): void {
		$view = $this->view();
		$lifecycle = $view['configuration']['x-openregister-lifecycle'];
		$enum = $view['properties']['status']['enum'] ?? null;
		if ($enum === null) {
			$this->markTestSkipped('The view status is not an enum in this register.');
		}

		foreach ($lifecycle['transitions'] as $name => $transition) {
			$this->assertContains($transition['to'], $enum, $name);
			foreach ($transition['from'] as $from) {
				$this->assertContains($from, $enum, $name);
			}
		}
	}//end testEveryTransitionStateIsAStatusValue()
}//end class
