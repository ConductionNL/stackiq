<?php

/**
 * Repair step that clears the `oc_jobs` rows orphaned by the namespace rename.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `oc_jobs` stores a background job's CLASS NAME as a string, so the four rows
 * this app registered under `OCA\SoftwareCatalog\BackgroundJob\` now name
 * classes that no longer exist. Nextcloud re-registers the new
 * `OCA\Stackiq\BackgroundJob\` classes from `appinfo/info.xml` on install, but
 * it never removes the old rows — they linger as jobs that can never be
 * constructed. Nothing reports that: the job simply never runs again, which
 * presents as "contract statuses stopped updating", not as an error.
 *
 * This step deregisters the legacy class names explicitly, so the only
 * surviving registration is the one Nextcloud just wrote.
 *
 * SAFE BY CONSTRUCTION: it removes ONLY the four literal legacy FQCNs listed
 * below. It cannot touch another app's jobs, and it cannot touch the app's own
 * new jobs, because none of them share those strings.
 *
 * All OCP service calls use POSITIONAL arguments (named args are FATAL on
 * `occ upgrade`).
 *
 * @category  Repair
 * @package   OCA\Stackiq\Repair
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-background-job-classes-survive-the-rename
 */

declare(strict_types=1);

namespace OCA\Stackiq\Repair;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\BackgroundJob\IJobList;
use OCP\Migration\IOutput;
use OCP\Migration\IRepairStep;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Removes background job registrations left behind by the namespace rename.
 *
 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-background-job-classes-survive-the-rename
 */
class MigrateBackgroundJobClasses implements IRepairStep {
	/**
	 * The exact job class strings written to `oc_jobs` before the rename.
	 *
	 * Written out in full rather than derived from the current class names,
	 * so that a later namespace change cannot silently widen what this step
	 * deletes. These four are the complete `<background-jobs>` list as it stood
	 * in `appinfo/info.xml` before the rename.
	 */
	public const LEGACY_JOB_CLASSES = [
		'OCA\SoftwareCatalog\BackgroundJob\OrganizationContactSyncJob',
		'OCA\SoftwareCatalog\BackgroundJob\ContractStatusJob',
		'OCA\SoftwareCatalog\BackgroundJob\FederationSyncJob',
		'OCA\SoftwareCatalog\BackgroundJob\EolSyncJob',
	];

	/**
	 * Constructor.
	 *
	 * @param IJobList $jobList The background job list.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IJobList $jobList,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Returns the name of this repair step.
	 *
	 * @return string The repair step name.
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-background-job-classes-survive-the-rename
	 */
	#[Override]
	public function getName(): string {
		return 'Deregister background jobs orphaned by the OCA\\SoftwareCatalog namespace rename';
	}//end getName()

	/**
	 * Remove every legacy job registration.
	 *
	 * The whole body sits inside the try. This step runs under `<install>` —
	 * the only hook that fires on the fresh install an app-id rename performs —
	 * so an escaping throw aborts the install and the app never enables at all.
	 *
	 * @param IOutput $output The output interface for progress reporting.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/app-id-rename/spec.md#requirement-stored-background-job-classes-survive-the-rename
	 */
	#[Override]
	public function run(IOutput $output): void {
		try {
			$removed = $this->removeLegacyJobs();

			$output->info(
				sprintf('Stackiq: deregistered %d orphaned background job(s) from the legacy namespace', $removed)
			);
		} catch (Throwable $e) {
			// Swallowed deliberately — see the docblock.
			$this->reportCleanupFailure(error: $e, output: $output);
		}//end try
	}//end run()

	/**
	 * Remove every legacy job registration that is present.
	 *
	 * @return int Number of registrations removed.
	 */
	private function removeLegacyJobs(): int {
		$removed = 0;

		foreach (self::LEGACY_JOB_CLASSES as $legacyClass) {
			// The remove() call is a no-op when the row is absent, so has() is
			// only an accounting call — it keeps the reported count honest on a
			// re-run rather than claiming work that did not happen.
			// PHPStan wants a class-string<IJob> here, which this method can
			// never supply: the whole point is to deregister jobs whose class
			// NO LONGER EXISTS after the namespace rename. A loadable
			// class-string would mean there was nothing to clean up. The
			// stored rows are matched by their literal class name, which is
			// exactly what IJobList compares against.
			// @phpstan-ignore argument.type
			if ($this->jobList->has($legacyClass, null) === false) {
				continue;
			}

			// @phpstan-ignore argument.type
			$this->jobList->remove($legacyClass, null);
			$removed++;
		}

		return $removed;
	}//end removeLegacyJobs()

	/**
	 * Log the failed cleanup and warn on the repair output.
	 *
	 * @param Throwable $error  What went wrong.
	 * @param IOutput   $output Repair output.
	 *
	 * @return void
	 */
	private function reportCleanupFailure(Throwable $error, IOutput $output): void {
		$this->logger->error(
			'Stackiq: failed to deregister legacy background jobs: ' . $error->getMessage(),
			[
				'app' => AppIdentity::APP_ID,
				'exception' => $error,
			]
		);
		$output->warning('Stackiq: legacy background job cleanup failed; see the log.');
	}//end reportCleanupFailure()
}//end class
