<?php

/**
 * The translated messages of the CMDB import's error codes.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * One message per error code of the import contract; a mapping pack or a
 * field is named when one is at fault.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Cmdb;

use OCP\IL10N;

/**
 * Words an import error code for the person who ran the import.
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */
final class CmdbImportMessages {

	/**
	 * Constructor.
	 *
	 * @param IL10N $l10n Translations of the error messages.
	 */
	public function __construct(
		private readonly IL10N $l10n,
	) {
	}//end __construct()

	/**
	 * The translated message of an error code.
	 *
	 * @param string               $code     The machine error code.
	 * @param array<string, mixed> $details  The details.
	 * @param int                  $maxBytes The largest upload accepted, for FILE_TOO_LARGE.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) One branch per contract error code.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	public function message(string $code, array $details, int $maxBytes): string {
		$megabytes = (string)round($maxBytes / 1048576, 1);
		$expected = implode(', ', array_map('strval', ($details['expected'] ?? [])));
		$accepted = implode(', ', array_map('strval', ($details['accepted'] ?? [])));

		return match ($code) {
			'NO_FILE_UPLOADED' => $this->l10n->t('No file was uploaded.'),
			'NOT_XLSX' => $this->l10n->t('The file is not an Excel workbook (.xlsx).'),
			'FILE_TOO_LARGE' => $this->l10n->t('The file is larger than the maximum of %s MB.', [$megabytes]),
			'MISSING_RECORDS_UNSUPPORTED' => $this->l10n->t('Applications missing from the export can only be archived or kept.'),
			'FIELD_INVALID' => $this->fieldMessage(field: (string)($details['field'] ?? ''), accepted: $accepted),
			'MUNICIPALITY_REQUIRED' => $this->l10n->t('Choose a municipality or enter the name of a new one.'),
			'MUNICIPALITY_INVALID' => $this->l10n->t('The chosen organisation is not a municipality.'),
			'NO_SOURCE_SHEET' => $this->l10n->t('The workbook has neither of the sheets %s.', [$expected]),
			'MISSING_COLUMN' => $this->l10n->t('Sheet "%1$s" has no column "%2$s".', [(string)($details['sheet'] ?? ''), (string)($details['column'] ?? '')]),
			'TOO_MANY_ROWS' => $this->l10n->t('Sheet "%1$s" has more than %2$s rows.', [(string)($details['sheet'] ?? ''), (string)($details['limit'] ?? '')]),
			'MAPPING_UNAVAILABLE' => $this->mappingMessage(details: $details),
			'READER_UNAVAILABLE' => $this->l10n->t('The Excel reader is not available: OpenRegister is missing or incomplete.'),
			'NOT_CONFIGURED' => $this->l10n->t('Stackiq is not configured: the register or its schemas cannot be found.'),
			'OPERATION_NOT_FOUND' => $this->l10n->t('No running CMDB import has this id.'),
			'UPLOAD_FAILED' => $this->l10n->t('The server could not store the uploaded file. The details are in the Nextcloud log.'),
			'WORKBOOK_TOO_LARGE' => $this->l10n->t('The workbook is too large to read once unpacked.'),
			'SCHEMA_OUTDATED' => $this->l10n->t('The stackiq register is out of date; import its configuration again.'),
			'IMPORT_IN_PROGRESS' => $this->l10n->t('Another CMDB import is running; try again when it has finished.'),
			'MUNICIPALITY_AMBIGUOUS' => $this->l10n->t('Several municipalities have this name; choose one from the list.'),
			'ARCHIVE_UNAVAILABLE' => $this->l10n->t(
				'Applications missing from the export cannot be archived: OpenRegister is missing or too old. Choose to keep them, or update OpenRegister.'
			),
			default => $this->l10n->t('The import failed. The details are in the Nextcloud log.'),
		};
	}//end message()

	/**
	 * The message of MAPPING_UNAVAILABLE, naming the OpenRegister migration pack when one is at fault.
	 *
	 * @param array<string, mixed> $details The details: `pack` and `packId` for a pack stored in OpenRegister.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function mappingMessage(array $details): string {
		$pack = ($details['pack'] ?? null);
		if (is_string($pack) === false || $pack === '') {
			return $this->l10n->t('The import mapping cannot run: OpenRegister is missing, or a mapping pack is invalid or unavailable.');
		}

		if (is_int($details['packId'] ?? null) === true) {
			$pack .= ' (id ' . $details['packId'] . ')';
		}

		return $this->l10n->t(
			'The import mapping cannot run: the OpenRegister migration pack %s is invalid or cannot be read. The details are in the Nextcloud log.',
			[$pack]
		);
	}//end mappingMessage()

	/**
	 * The message of FIELD_INVALID, naming the accepted values when the field has a fixed set.
	 *
	 * @param string $field The field.
	 * @param string $accepted The accepted values, comma-separated, or ''.
	 *
	 * @return string
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function fieldMessage(string $field, string $accepted): string {
		if ($accepted === '') {
			return $this->l10n->t('Field "%s" has an invalid value.', [$field]);
		}

		return $this->l10n->t('Field "%1$s" must be one of: %2$s.', [$field, $accepted]);
	}//end fieldMessage()
}//end class
