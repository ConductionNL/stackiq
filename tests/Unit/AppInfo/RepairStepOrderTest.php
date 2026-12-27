<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

/**
 * The app-id migration repair steps are declared first in both repair blocks.
 *
 * @spec openspec/specs/app-id-rename/spec.md
 */

namespace OCA\Stackiq\Tests\Unit\AppInfo;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SimpleXMLElement;

class RepairStepOrderTest extends TestCase {
	private const MIGRATION_STEPS = [
		'OCA\Stackiq\Repair\MigrateAppConfigKeys',
		'OCA\Stackiq\Repair\MigrateUserPreferences',
		'OCA\Stackiq\Repair\MigrateBackgroundJobClasses',
	];

	/**
	 * The block names whose first steps must be the migration steps.
	 *
	 * @return array<string, array{0: string}>
	 */
	public static function blocks(): array {
		return [
			'install' => ['install'],
			'post-migration' => ['post-migration'],
		];
	}

	#[DataProvider('blocks')]
	public function testMigrationStepsComeFirst(string $block): void {
		$xml = new SimpleXMLElement((string)file_get_contents(__DIR__ . '/../../../appinfo/info.xml'));
		$steps = [];
		foreach ($xml->{'repair-steps'}->{$block}->step as $step) {
			$steps[] = trim((string)$step);
		}

		$init = array_search('OCA\Stackiq\Repair\InitializeSettings', $steps, true);
		$this->assertNotFalse($init, 'InitializeSettings is declared in ' . $block);
		$this->assertSame(
			array_slice(self::MIGRATION_STEPS, 0, 2),
			array_slice($steps, 0, 2),
			'config-key and preference migrations are declared first'
		);
		foreach (self::MIGRATION_STEPS as $migration) {
			$pos = array_search($migration, $steps, true);
			$this->assertNotFalse($pos, $migration . ' is declared in ' . $block);
			$this->assertLessThan($init, $pos, $migration . ' runs before InitializeSettings');
		}
	}
}
