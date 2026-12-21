<?php

/**
 * EOL Version Writer.
 *
 * Saves one stamped `moduleVersie` back to OpenRegister for the EOL feed
 * sync: a PUT-semantic update that carries the complete object and the
 * existing uuid, so it is never a duplicate create.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Log\LoggerInterface;

/**
 * Writes a stamped `moduleVersie` for the EOL feed sync.
 *
 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
 */
class EolVersionWriter {

	/**
	 * Constructor.
	 *
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Save a stamped `moduleVersie` as an update of its existing uuid.
	 *
	 * @param ObjectServiceInterface $objectService The OpenRegister object service.
	 * @param int $moduleRegisterId The module register id.
	 * @param int $versionSchemaId The moduleVersie schema id.
	 * @param array $stampedVersion The complete stamped `moduleVersie` object.
	 *
	 * @return bool True when the version was saved, false when it was skipped or the save failed.
	 *
	 * @spec openspec/specs/eol-feed-integration/spec.md#requirement-stamping-preserves-every-other-field-and-records-provenance
	 */
	public function save(
		ObjectServiceInterface $objectService,
		int $moduleRegisterId,
		int $versionSchemaId,
		array $stampedVersion,
	): bool {
		$uuid = (string)($stampedVersion['id'] ?? '');
		if ($uuid === '') {
			$this->logger->warning('[EolSyncService] Stamped moduleVersie has no uuid — skipping save');
			return false;
		}

		try {
			$objectService->saveObject(
				object: $stampedVersion,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $moduleRegisterId, schema: $versionSchemaId),
					uuid: $uuid
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'[EolSyncService] Failed to save a stamped moduleVersie — left untouched',
				['uuid' => $uuid, 'error' => $e->getMessage()]
			);
			return false;
		}

		return true;
	}//end save()
}//end class
