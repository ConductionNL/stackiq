<?php

/**
 * Organisation merge — request blockers.
 *
 * Extracted from `MergeOrganisatieService` to keep that class's method count
 * under the project's PHPMD threshold.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/organisation-merge/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Decides whether a merge request may proceed, as a list of blockers shared by
 * dry-run and execute. Pure: no I/O.
 *
 * @spec openspec/specs/organisation-merge/spec.md#requirement-merge-requests-must-be-validated-and-rejected-with-blockers-before-any-write
 */
final class MergeBlockers {
	/**
	 * The message of each merge request blocker, by blocker type.
	 *
	 * @var array<string, string>
	 */
	private const BLOCKER_MESSAGES = [
		'self-merge' => 'Source and target organisation cannot be the same.',
		'source-not-found' => 'Source organisation not found.',
		'target-not-found' => 'Target organisation not found.',
		'source-already-merged' => 'Source organisation has already been merged into a different target.',
		'target-already-merged' => 'Target organisation has already been merged into another organisation.',
	];

	/**
	 * Validate a merge request, producing a `blockers` array shared by
	 * dry-run and execute so the two paths can never structurally disagree
	 * on whether a merge is legal.
	 *
	 * A source already tombstoned into the SAME requested target is
	 * deliberately NOT a blocker — it is the idempotent re-run case
	 * (execute reports `already_completed`; dry-run reports zero counts).
	 *
	 * @param MergeRun $run The run, with its source and target organisations resolved.
	 *
	 * @return array<int, array{type: string, message: string}> Blockers (empty when the merge may proceed).
	 *
	 * @spec openspec/specs/organisation-merge/spec.md#requirement-merge-requests-must-be-validated-and-rejected-with-blockers-before-any-write
	 */
	public function validate(MergeRun $run): array {
		if ($run->sourceUuid === $run->targetUuid) {
			return [self::blocker(type: 'self-merge')];
		}

		return array_merge(self::missingOrganisationBlockers(run: $run), $this->tombstoneBlockers(run: $run));
	}//end validate()

	/**
	 * The blockers for a source or target organisation that cannot be found.
	 *
	 * @param MergeRun $run The run, with its source and target organisations resolved.
	 *
	 * @return array<int, array{type: string, message: string}> The blockers.
	 */
	private static function missingOrganisationBlockers(MergeRun $run): array {
		$blockers = [];
		if ($run->sourceEntity === null) {
			$blockers[] = self::blocker(type: 'source-not-found');
		}

		if ($run->targetEntity === null) {
			$blockers[] = self::blocker(type: 'target-not-found');
		}

		return $blockers;
	}//end missingOrganisationBlockers()

	/**
	 * The blockers for a source merged into a different target, and a target that was merged itself.
	 *
	 * @param MergeRun $run The run, with its source and target organisations resolved.
	 *
	 * @return array<int, array{type: string, message: string}> The blockers.
	 */
	private function tombstoneBlockers(MergeRun $run): array {
		$blockers = [];
		if (self::isMergedElsewhere(run: $run) === true) {
			$blockers[] = self::blocker(type: 'source-already-merged');
		}

		if ($this->isTombstoned(organisation: $run->targetEntity) === true) {
			$blockers[] = self::blocker(type: 'target-already-merged');
		}

		return $blockers;
	}//end tombstoneBlockers()

	/**
	 * A blocker of a merge request.
	 *
	 * @param string $type The blocker type, a key of BLOCKER_MESSAGES.
	 *
	 * @return array{type: string, message: string} The blocker.
	 */
	private static function blocker(string $type): array {
		return ['type' => $type, 'message' => self::BLOCKER_MESSAGES[$type]];
	}//end blocker()

	/**
	 * Whether the source was already merged into another organisation than the target.
	 *
	 * @param MergeRun $run The run, with its source organisation resolved.
	 *
	 * @return bool False when there is no source.
	 */
	private static function isMergedElsewhere(MergeRun $run): bool {
		if ($run->sourceEntity === null) {
			return false;
		}

		$sourceData = $run->sourceEntity->getObject();
		return ($sourceData['status'] ?? null) === MergeOrganisatieService::TOMBSTONE_STATUS
			&& ($sourceData['mergedInto'] ?? null) !== $run->targetUuid;
	}//end isMergedElsewhere()

	/**
	 * Whether an organisation is tombstoned.
	 *
	 * @param object|null $organisation The organisation entity, or null.
	 *
	 * @return bool False when there is no organisation.
	 *
	 * @spec openspec/specs/organisation-merge/spec.md#requirement-the-source-organisation-must-be-tombstoned-never-hard-deleted
	 */
	public function isTombstoned(?object $organisation): bool {
		return $organisation !== null
			&& (($organisation->getObject()['status'] ?? null) === MergeOrganisatieService::TOMBSTONE_STATUS);
	}//end isTombstoned()
}//end class
