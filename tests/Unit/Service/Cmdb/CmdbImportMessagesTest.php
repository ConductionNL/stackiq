<?php

/**
 * Unit tests for CmdbImportMessages.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\Cmdb
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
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
 * Every CMDB import error code becomes its own readable message, with its details filled in.
 *
 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
 */
final class CmdbImportMessagesTest extends TestCase {

	/**
	 * The messages under test, with an l10n that fills in the parameters.
	 *
	 * @var CmdbImportMessages
	 */
	private CmdbImportMessages $messages;

	/**
	 * Set up the messages with a pass-through translator.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnCallback(
			static fn (string $text, array|string $parameters = []): string => vsprintf($text, (array)$parameters)
		);
		$this->messages = new CmdbImportMessages(l10n: $l10n);
	}//end setUp()

	/**
	 * The codes with their details and the message they give.
	 *
	 * @return array<string, array{0: string, 1: array<string, mixed>, 2: string}>
	 */
	public static function codes(): array {
		return [
			'no file' => ['NO_FILE_UPLOADED', [], 'No file was uploaded.'],
			'not xlsx' => ['NOT_XLSX', [], 'The file is not an Excel workbook (.xlsx).'],
			'too large' => ['FILE_TOO_LARGE', [], 'The file is larger than the maximum of 2.5 MB.'],
			'missing unsupported' => ['MISSING_RECORDS_UNSUPPORTED', [], 'Applications missing from the export can only be archived or kept.'],
			'field no list' => ['FIELD_INVALID', ['field' => 'onMissing'], 'Field "onMissing" has an invalid value.'],
			'field with list' => [
				'FIELD_INVALID',
				['field' => 'onMissing', 'accepted' => ['archive', 'keep']],
				'Field "onMissing" must be one of: archive, keep.',
			],
			'municipality required' => ['MUNICIPALITY_REQUIRED', [], 'Choose a municipality or enter the name of a new one.'],
			'municipality invalid' => ['MUNICIPALITY_INVALID', [], 'The chosen organisation is not a municipality.'],
			'no sheet' => [
				'NO_SOURCE_SHEET',
				['expected' => ['Applicaties', 'Applications']],
				'The workbook has neither of the sheets Applicaties, Applications.',
			],
			'missing column' => [
				'MISSING_COLUMN',
				['sheet' => 'Applicaties', 'column' => 'Naam'],
				'Sheet "Applicaties" has no column "Naam".',
			],
			'too many rows' => [
				'TOO_MANY_ROWS',
				['sheet' => 'Applicaties', 'limit' => 5000],
				'Sheet "Applicaties" has more than 5000 rows.',
			],
			'mapping no pack' => [
				'MAPPING_UNAVAILABLE',
				[],
				'The import mapping cannot run: OpenRegister is missing, or a mapping pack is invalid or unavailable.',
			],
			'mapping empty pack' => [
				'MAPPING_UNAVAILABLE',
				['pack' => ''],
				'The import mapping cannot run: OpenRegister is missing, or a mapping pack is invalid or unavailable.',
			],
			'mapping pack' => [
				'MAPPING_UNAVAILABLE',
				['pack' => 'vng-swc-module'],
				'The import mapping cannot run: the OpenRegister migration pack vng-swc-module is invalid or cannot be read. The details are in the Nextcloud log.',
			],
			'mapping pack with id' => [
				'MAPPING_UNAVAILABLE',
				['pack' => 'vng-swc-module', 'packId' => 7],
				'The import mapping cannot run: the OpenRegister migration pack vng-swc-module (id 7) is invalid or cannot be read. The details are in the Nextcloud log.',
			],
			'mapping pack with string id' => [
				'MAPPING_UNAVAILABLE',
				['pack' => 'vng-swc-module', 'packId' => '7'],
				'The import mapping cannot run: the OpenRegister migration pack vng-swc-module is invalid or cannot be read. The details are in the Nextcloud log.',
			],
			'reader' => ['READER_UNAVAILABLE', [], 'The Excel reader is not available: OpenRegister is missing or incomplete.'],
			'not configured' => ['NOT_CONFIGURED', [], 'Stackiq is not configured: the register or its schemas cannot be found.'],
			'operation' => ['OPERATION_NOT_FOUND', [], 'No running CMDB import has this id.'],
			'upload' => ['UPLOAD_FAILED', [], 'The server could not store the uploaded file. The details are in the Nextcloud log.'],
			'workbook' => ['WORKBOOK_TOO_LARGE', [], 'The workbook is too large to read once unpacked.'],
			'schema' => ['SCHEMA_OUTDATED', [], 'The stackiq register is out of date; import its configuration again.'],
			'in progress' => ['IMPORT_IN_PROGRESS', [], 'Another CMDB import is running; try again when it has finished.'],
			'ambiguous' => ['MUNICIPALITY_AMBIGUOUS', [], 'Several municipalities have this name; choose one from the list.'],
			'archive' => [
				'ARCHIVE_UNAVAILABLE',
				[],
				'Applications missing from the export cannot be archived: OpenRegister is missing or too old. Choose to keep them, or update OpenRegister.',
			],
			'unknown' => ['SOMETHING_ELSE', [], 'The import failed. The details are in the Nextcloud log.'],
		];
	}//end codes()

	/**
	 * Each code gives its own message.
	 *
	 * @param string               $code     The error code.
	 * @param array<string, mixed> $details  The error details.
	 * @param string               $expected The message.
	 *
	 * @return void
	 */
	#[DataProvider('codes')]
	public function testMessageForCode(string $code, array $details, string $expected): void {
		$this->assertSame($expected, $this->messages->message(code: $code, details: $details, maxBytes: 2621440));
	}//end testMessageForCode()
}//end class
