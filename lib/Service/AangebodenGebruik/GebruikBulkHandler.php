<?php

/**
 * Gebruik Bulk Handler for Stackiq
 *
 * Handles bulk-create operations for AangebodenGebruik objects, extracted from
 * AangebodenGebruikService to reduce ExcessiveClassLength on that service.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\AangebodenGebruik
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-7
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\AangebodenGebruik;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Handles bulk-create lifecycle for AangebodenGebruik objects.
 *
 * Decomposes bulkCreate() into validateBulkInput → processBulkItem → aggregateBulkResults
 * so each step stays below PHPMD ExcessiveMethodLength and CyclomaticComplexity thresholds.
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-7
 */
class GebruikBulkHandler {
	/**
	 * Constructor.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param LoggerInterface $logger Logger instance.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	public function __construct(
		private readonly ObjectServiceInterface $objectService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Process a bulk-create request for AangebodenGebruik objects.
	 *
	 * @param array<int,array<string,mixed>> $items Array of item data arrays to create.
	 * @param string $register The target OpenRegister register slug.
	 * @param string $schema The target schema slug.
	 *
	 * @return array<string,mixed> Aggregate result with 'created', 'failed', and 'errors'.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-7
	 */
	public function bulkCreate(array $items, string $register, string $schema): array {
		$errors = $this->validateBulkInput(items: $items);
		if (empty($errors) === false) {
			return ['success' => false, 'created' => 0, 'failed' => count($items), 'errors' => $errors];
		}

		$results = [];
		foreach ($items as $index => $item) {
			$results[] = $this->processBulkItem(item: $item, index: $index, register: $register, schema: $schema);
		}

		return $this->aggregateBulkResults(results: $results);
	}//end bulkCreate()

	/**
	 * Validate the bulk-create input array.
	 *
	 * @param array<int,mixed> $items Items to validate (runtime check enforces each is array).
	 *
	 * @return string[] Validation error messages (empty on success).
	 */
	private function validateBulkInput(array $items): array {
		if (empty($items) === true) {
			return ['Bulk input may not be empty.'];
		}

		$errors = [];
		foreach ($items as $index => $item) {
			$error = $this->itemError(item: $item, index: $index);
			if ($error !== null) {
				$errors[] = $error;
			}
		}

		return $errors;
	}//end validateBulkInput()

	/**
	 * The validation message of one bulk item, or null when it is valid.
	 *
	 * @param mixed $item The item.
	 * @param int|string $index The item's index in the batch.
	 *
	 * @return string|null The message, or null.
	 */
	private function itemError(mixed $item, int|string $index): ?string {
		if (is_array($item) === false) {
			return sprintf('Item at index %d is not an array.', $index);
		}

		if (isset($item['consumer']) === false || isset($item['provider']) === false) {
			return sprintf('Item at index %d is missing required fields: afnemer, aanbieder.', $index);
		}

		return null;
	}//end itemError()

	/**
	 * Create a single gebruik item via ObjectService.
	 *
	 * @param array<string,mixed> $item The item data array.
	 * @param int $index The zero-based index in the batch.
	 * @param string $register The target register slug.
	 * @param string $schema The target schema slug.
	 *
	 * @return array<string,mixed> Per-item result with 'success', 'index', and optionally 'error'.
	 */
	private function processBulkItem(array $item, int $index, string $register, string $schema): array {
		try {
			$created = $this->objectService->saveObject(
				object: $item,
				options: new ObjectSaveOptions(target: new ObjectFindTarget(register: $register, schema: $schema))
			);

			return ['success' => true, 'index' => $index, 'uuid' => $created->getUuid()];
		} catch (\Exception $e) {
			return $this->failedItem(index: $index, error: $e->getMessage());
		}//end try
	}//end processBulkItem()

	/**
	 * Log and describe a bulk item that could not be created.
	 *
	 * @param int    $index The zero-based index in the batch.
	 * @param string $error The failure message.
	 *
	 * @return array<string,mixed> Per-item failure result.
	 */
	private function failedItem(int $index, string $error): array {
		$this->logger->warning('GebruikBulkHandler: Failed to create bulk item', ['index' => $index, 'exception' => $error]);

		return ['success' => false, 'index' => $index, 'error' => $error];
	}//end failedItem()

	/**
	 * Aggregate per-item results into a single summary.
	 *
	 * @param array<int,array<string,mixed>> $results Per-item result arrays.
	 *
	 * @return array<string,mixed> Summary with 'success', 'created', 'failed', and 'errors'.
	 */
	private function aggregateBulkResults(array $results): array {
		$failures = array_values(array: array_filter(array: $results, callback: static fn(array $result): bool => $result['success'] !== true));
		$errors = array_map(
			callback: static fn(array $result): string => sprintf('[%d] %s', $result['index'], $result['error'] ?? 'Unknown error'),
			array: $failures
		);
		$failed = count(value: $failures);

		return [
			'success' => $failed === 0,
			'created' => (count(value: $results) - $failed),
			'failed' => $failed,
			'errors' => $errors,
		];
	}//end aggregateBulkResults()
}//end class
