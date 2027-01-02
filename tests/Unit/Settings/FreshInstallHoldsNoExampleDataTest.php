<?php

/**
 * A fresh install holds no example objects; the setup wizard offers them.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/first-time-setup/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * Asserts the example dataset is reachable only through the setup wizard's own action.
 */
class FreshInstallHoldsNoExampleDataTest extends TestCase {

	/**
	 * The repository root.
	 *
	 * @return string
	 */
	private function root(): string {
		return dirname(__DIR__, 3);
	}//end root()

	/**
	 * Every PHP file under lib/ and the app descriptor that names the example dataset or its service.
	 *
	 * @return array<int, string> Paths relative to the root.
	 */
	private function filesNamingTheDataset(): array {
		$found    = [];
		$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->root() . '/lib', \FilesystemIterator::SKIP_DOTS));
		$files    = [$this->root() . '/appinfo/info.xml'];
		foreach ($iterator as $file) {
			if ($file->getExtension() === 'php') {
				$files[] = $file->getPathname();
			}
		}

		foreach ($files as $path) {
			$text = (string) file_get_contents($path);
			if (str_contains($text, 'stackiq_mock_register') === true || preg_match('/\bDemoDataService(Interface)?\b/', $text) === 1) {
				$found[] = substr($path, strlen($this->root()) + 1);
			}
		}

		sort($found);

		return $found;
	}//end filesNamingTheDataset()

	/**
	 * No repair step, migration or the app descriptor imports the dataset; only the service, its contract, the wizard controller and the service wiring name it.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-fresh-install-holds-no-example-objects
	 */
	public function testNoInstallStepImportsTheExampleDataset(): void {
		$this->assertSame(
			[
				'lib/Controller/SetupController.php',
				'lib/Kernel/Contracts/DemoDataServiceInterface.php',
				'lib/Service/ContractBindings.php',
				'lib/Service/DemoDataService.php',
			],
			$this->filesNamingTheDataset()
		);
	}//end testNoInstallStepImportsTheExampleDataset()

	/**
	 * The setup wizard offers the example data as an optional step with its own load action.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/first-time-setup/spec.md#scenario-a-fresh-install-holds-no-example-objects
	 */
	public function testTheWizardOffersTheExampleDataAsAnOptionalStep(): void {
		$manifest = json_decode((string) file_get_contents($this->root() . '/src/manifest.json'), true);
		$steps    = array_column($manifest['setup']['steps'] ?? $manifest['setupWizard']['steps'] ?? [], null, 'id');

		$this->assertArrayHasKey('demo-data', $steps);
		$this->assertSame('load-demo-data', $steps['demo-data']['loadAction']);
		$this->assertFalse($steps['demo-data']['required']);
	}//end testTheWizardOffersTheExampleDataAsAnOptionalStep()
}//end class
