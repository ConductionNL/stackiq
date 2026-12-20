<?php

/**
 * Tests for the user-facing messages of the CMDB import error codes.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Cmdb;

use OCA\Stackiq\Service\Cmdb\CmdbImportMessages;
use OCP\IL10N;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * CmdbImportMessages.
 */
class CmdbImportMessagesTest extends TestCase {

	/**
	 * Messages built over an IL10N that substitutes like Nextcloud's.
	 *
	 * @return CmdbImportMessages
	 */
	private function messages(): CmdbImportMessages {
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array $parameters = []): string => vsprintf($text, $parameters)
		);

		return new CmdbImportMessages(l10n: $l10n);
	}//end messages()

	/**
	 * Every code and the message it renders.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function codes(): array {
		return [
			'no file' => ['NO_FILE_UPLOADED', [], 'No file was uploaded.'],
			'not xlsx' => ['NOT_XLSX', [], 'The file is not an Excel workbook (.xlsx).'],
			'too large' => ['FILE_TOO_LARGE', [], 'The file is larger than the maximum of 2.5 MB.'],
			'missing unsupported' => ['MISSING_RECORDS_UNSUPPORTED', [], 'Applications missing from the export can only be archived or kept.'],
			'field invalid, no accepted' => ['FIELD_INVALID', ['field' => 'status'], 'Field "status" has an invalid value.'],
			'field invalid, accepted' => ['FIELD_INVALID', ['field' => 'status', 'accepted' => ['archive', 'keep']], 'Field "status" must be one of: archive, keep.'],
			'municipality required' => ['MUNICIPALITY_REQUIRED', [], 'Choose a municipality or enter the name of a new one.'],
			'municipality invalid' => ['MUNICIPALITY_INVALID', [], 'The chosen organisation is not a municipality.'],
			'no source sheet' => ['NO_SOURCE_SHEET', ['expected' => ['Applicaties', 'Applications']], 'The workbook has neither of the sheets Applicaties, Applications.'],
			'missing column' => ['MISSING_COLUMN', ['sheet' => 'Applicaties', 'column' => 'Naam'], 'Sheet "Applicaties" has no column "Naam".'],
			'too many rows' => ['TOO_MANY_ROWS', ['sheet' => 'Applicaties', 'limit' => 5000], 'Sheet "Applicaties" has more than 5000 rows.'],
			'mapping, no pack' => ['MAPPING_UNAVAILABLE', [], 'The import mapping cannot run: OpenRegister is missing, or a mapping pack is invalid or unavailable.'],
			'mapping, empty pack' => ['MAPPING_UNAVAILABLE', ['pack' => ''], 'The import mapping cannot run: OpenRegister is missing, or a mapping pack is invalid or unavailable.'],
			'mapping, pack' => ['MAPPING_UNAVAILABLE', ['pack' => 'cmdb-module'], 'The import mapping cannot run: the OpenRegister migration pack cmdb-module is invalid or cannot be read. The details are in the Nextcloud log.'],
			'mapping, pack with id' => ['MAPPING_UNAVAILABLE', ['pack' => 'cmdb-module', 'packId' => 42], 'The import mapping cannot run: the OpenRegister migration pack cmdb-module (id 42) is invalid or cannot be read. The details are in the Nextcloud log.'],
			'mapping, string id ignored' => ['MAPPING_UNAVAILABLE', ['pack' => 'cmdb-module', 'packId' => '42'], 'The import mapping cannot run: the OpenRegister migration pack cmdb-module is invalid or cannot be read. The details are in the Nextcloud log.'],
			'reader' => ['READER_UNAVAILABLE', [], 'The Excel reader is not available: OpenRegister is missing or incomplete.'],
			'not configured' => ['NOT_CONFIGURED', [], 'Stackiq is not configured: the register or its schemas cannot be found.'],
			'operation' => ['OPERATION_NOT_FOUND', [], 'No running CMDB import has this id.'],
			'upload' => ['UPLOAD_FAILED', [], 'The server could not store the uploaded file. The details are in the Nextcloud log.'],
			'workbook' => ['WORKBOOK_TOO_LARGE', [], 'The workbook is too large to read once unpacked.'],
			'schema' => ['SCHEMA_OUTDATED', [], 'The stackiq register is out of date; import its configuration again.'],
			'in progress' => ['IMPORT_IN_PROGRESS', [], 'Another CMDB import is running; try again when it has finished.'],
			'ambiguous' => ['MUNICIPALITY_AMBIGUOUS', [], 'Several municipalities have this name; choose one from the list.'],
			'archive' => ['ARCHIVE_UNAVAILABLE', [], 'Applications missing from the export cannot be archived: OpenRegister is missing or too old. Choose to keep them, or update OpenRegister.'],
			'unknown' => ['SOMETHING_ELSE', [], 'The import failed. The details are in the Nextcloud log.'],
		];
	}//end codes()

	/**
	 * Each code renders its own translated message with its details filled in.
	 *
	 * @param string               $code     The error code
	 * @param array<string, mixed> $details  The error details
	 * @param string               $expected The rendered message
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	#[DataProvider('codes')]
	public function testEachCodeRendersItsMessage(string $code, array $details, string $expected): void {
		$this->assertSame($expected, $this->messages()->message(code: $code, details: $details, maxBytes: 2621440));
	}//end testEachCodeRendersItsMessage()
}//end class
