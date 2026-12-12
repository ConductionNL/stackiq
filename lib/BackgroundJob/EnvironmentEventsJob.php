<?php

/**
 * Stackiq EnvironmentEventsJob
 *
 * @category  BackgroundJob
 * @package   OCA\Stackiq\BackgroundJob
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\BackgroundJob;

use OCA\Stackiq\Service\Environment\EnvironmentEventWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\QueuedJob;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * One deferred write after an environment, a workplace check or an environment window changed.
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
 */
class EnvironmentEventsJob extends QueuedJob {

	/**
	 * An environment's inventory changed.
	 */
	public const INVENTORY = 'inventory';

	/**
	 * A workplace check was written.
	 */
	public const WORKPLACE = 'workplace';

	/**
	 * An environment window was completed.
	 */
	public const WINDOW_COMPLETED = 'window-completed';

	/**
	 * Constructor.
	 *
	 * @param ITimeFactory           $time   The time factory.
	 * @param EnvironmentEventWriter $writer The deferred writes.
	 * @param LoggerInterface        $logger The logger.
	 */
	public function __construct(
		ITimeFactory $time,
		private readonly EnvironmentEventWriter $writer,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(time: $time);
	}//end __construct()

	/**
	 * Run the write the argument names.
	 *
	 * @param mixed $argument `{kind, id, before?, occurredAt?}`.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md#requirement-req-cei-003-every-change-to-apps-or-version-becomes-an-environment-event
	 */
	protected function run($argument): void {
		if (is_array($argument) === false || is_string($argument['id'] ?? null) === false) {
			return;
		}

		try {
			$this->dispatch(argument: $argument);
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentEventsJob: the deferred write failed', ['kind' => ($argument['kind'] ?? null), 'id' => $argument['id'], 'error' => $e->getMessage()]);
		}
	}//end run()

	/**
	 * Hand the argument to the writer.
	 *
	 * @param array<string, mixed> $argument The job argument.
	 *
	 * @return void
	 */
	private function dispatch(array $argument): void {
		$before = (is_array($argument['before'] ?? null) === true) ? $argument['before'] : null;
		switch ($argument['kind'] ?? '') {
			case self::INVENTORY:
				$this->writer->inventoryChanged(environmentId: $argument['id'], before: ($before ?? []), occurredAt: (string) ($argument['occurredAt'] ?? ''));
				break;
			case self::WORKPLACE:
				$this->writer->workplaceResult(checkId: $argument['id'], before: $before);
				break;
			case self::WINDOW_COMPLETED:
				$this->writer->windowCompleted(windowId: $argument['id']);
				break;
		}
	}//end dispatch()
}//end class
