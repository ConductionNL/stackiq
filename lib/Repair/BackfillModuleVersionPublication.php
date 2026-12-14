<?php

/**
 * Copies every module's publication onto its versions, once, on upgrade.
 *
 * Versions saved before publication-field-rules carry no mirrored publication,
 * so for anonymous readers they read as unpublished until their module is
 * saved again. That is the safe direction; this step makes the published ones
 * public again without waiting for an edit. It is idempotent: a version that
 * already holds its module's values is not written. It reads the modules page
 * by page, and after a pass in which nothing failed it records that in the app
 * config, so later upgrades skip it.
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\ModuleVersionPublicationServiceInterface;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Throwable;

/**
 * Backfills the mirrored publication on module versions.
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 */
class BackfillModuleVersionPublication implements IRepairStep {

	/**
	 * App-config key set after a pass in which every module and version was handled.
	 *
	 * @var string
	 */
	public const DONE_CONFIG_KEY = 'module_version_publication_backfilled';

	/**
	 * How many modules one read returns.
	 *
	 * @var integer
	 */
	public const PAGE_SIZE = 200;

	/**
	 * Constructor.
	 *
	 * @param IAppManager                     $appManager      Tells whether OpenRegister is installed.
	 * @param RegisterConfigReaderInterface                 $settingsService Resolves the module schema and the object service.
	 * @param ModuleVersionPublicationServiceInterface $publication     The mirror.
	 * @param IAppConfig                      $appConfig       Holds the done marker.
	 */
	public function __construct(
		private readonly IAppManager $appManager,
		private readonly RegisterConfigReaderInterface $settingsService,
		private readonly ModuleVersionPublicationServiceInterface $publication,
		private readonly IAppConfig $appConfig,
	) {
	}//end __construct()

	/**
	 * The step's name.
	 *
	 * @return string The name.
	 */
	#[Override]
	public function getName(): string {
		return 'Copy each application\'s publication onto its versions';
	}//end getName()

	/**
	 * Run the backfill.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	#[Override]
	public function run(IOutput $output): void {
		if ($this->appConfig->getValueBool(AppIdentity::APP_ID, self::DONE_CONFIG_KEY, false) === true) {
			return;
		}

		$source = $this->moduleSource(output: $output);
		if ($source !== null) {
			$this->backfillFrom(output: $output, source: $source);
		}
	}//end run()

	/**
	 * Backfill from the module source and report the pass.
	 *
	 * @param IOutput                                                                         $output The output.
	 * @param array{objects: ObjectServiceInterface, register: int|string, schema: int|string} $source Where the modules live.
	 *
	 * @return void
	 */
	private function backfillFrom(IOutput $output, array $source): void {
		try {
			$result = $this->backfillAll(source: $source);
		} catch (Throwable $e) {
			$output->warning('Could not read the applications: ' . $e->getMessage());
			return;
		}

		$this->report(output: $output, result: $result);
	}//end backfillFrom()

	/**
	 * Where the modules live, or null after saying why there is nothing to update.
	 *
	 * @param IOutput $output The output.
	 *
	 * @return array{objects: ObjectServiceInterface, register: int|string, schema: int|string}|null
	 */
	private function moduleSource(IOutput $output): ?array {
		if (in_array('openregister', $this->appManager->getInstalledApps(), true) === false) {
			$output->info('OpenRegister not installed, so there are no versions to update.');
			return null;
		}

		$source = $this->configuredSource();
		if ($source === null) {
			$output->info('The module schema is not configured yet, so there are no versions to update.');
		}

		return $source;
	}//end moduleSource()

	/**
	 * The configured module register, schema and object service, or null when one is missing.
	 *
	 * @return array{objects: ObjectServiceInterface, register: int|string, schema: int|string}|null
	 */
	private function configuredSource(): ?array {
		$register = $this->settingsService->getRegisterIdForObjectType('module');
		$schema   = $this->settingsService->getSchemaIdForObjectType('module');
		$objects  = $this->settingsService->getObjectService();
		if ($register === null || $schema === null || $objects === null) {
			return null;
		}

		return ['objects' => $objects, 'register' => $register, 'schema' => $schema];
	}//end configuredSource()

	/**
	 * Report the pass, and mark it done when nothing failed.
	 *
	 * @param IOutput                         $output The output.
	 * @param array{written: int, failed: int} $result The versions written, and the versions or searches that failed.
	 *
	 * @return void
	 */
	private function report(IOutput $output, array $result): void {
		$output->info($result['written'] . ' versions now follow their application\'s publication.');
		if ($result['failed'] > 0) {
			$output->warning($result['failed'] . ' versions or searches failed; the next upgrade tries again.');
			return;
		}

		$this->appConfig->setValueBool(AppIdentity::APP_ID, self::DONE_CONFIG_KEY, true);
	}//end report()

	/**
	 * Backfill every module, page by page.
	 *
	 * @param array{objects: ObjectServiceInterface, register: int|string, schema: int|string} $source Where the modules live.
	 *
	 * @return array{written: int, failed: int} The versions written, and the versions or searches that failed.
	 *
	 * @throws Throwable When a page of modules cannot be read.
	 */
	private function backfillAll(array $source): array {
		$total  = ['written' => 0, 'failed' => 0];
		$offset = 0;
		do {
			$modules = $this->modulePage(source: $source, offset: $offset);
			$total   = $this->addBackfilled(total: $total, modules: $modules);

			$offset  += self::PAGE_SIZE;
			$pageSize = count($modules);
		} while ($pageSize === self::PAGE_SIZE);

		return $total;
	}//end backfillAll()

	/**
	 * One page of modules, read without RBAC or multitenancy.
	 *
	 * @param array{objects: ObjectServiceInterface, register: int|string, schema: int|string} $source Where the modules live.
	 * @param int                                                                              $offset The page offset.
	 *
	 * @return array The modules on the page.
	 *
	 * @throws Throwable When the page cannot be read.
	 */
	private function modulePage(array $source, int $offset): array {
		return (array) $source['objects']->setRegister($source['register'])->setSchema($source['schema'])->findAll(
			config: ['limit' => self::PAGE_SIZE, 'offset' => $offset],
			_rbac: false,
			_multitenancy: false
		);
	}//end modulePage()

	/**
	 * Backfill the modules of one page and add their counts to the total.
	 *
	 * @param array{written: int, failed: int} $total   The counts so far.
	 * @param array                            $modules The modules on the page.
	 *
	 * @return array{written: int, failed: int} The counts with this page added.
	 */
	private function addBackfilled(array $total, array $modules): array {
		foreach ($modules as $module) {
			if (($module instanceof ObjectEntityInterface) === true) {
				$result            = $this->publication->backfillModule(module: $module);
				$total['written'] += $result['written'];
				$total['failed']  += $result['failed'];
			}
		}

		return $total;
	}//end addBackfilled()
}//end class
