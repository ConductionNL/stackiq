<?php

/**
 * Tests for the preview of an export from the previous Softwarecatalogus.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-landscape-migrate-from-previous-catalogue/tasks.md#task-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

require_once __DIR__ . '/../Support/CmdbTestSupport.php';
require_once __DIR__ . '/../Support/BuildsLegacyCatalogueService.php';

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Service\Cmdb\CmdbWorkbookReader;
use OCA\Stackiq\Service\LegacyCatalogueMigrationService;
use OCA\Stackiq\Tests\Unit\Support\BuildsLegacyCatalogueService;
use OCA\Stackiq\Tests\Unit\Support\CmdbTestSupport;
use PHPUnit\Framework\TestCase;

/**
 * Who may preview, and what the preview decides per row.
 */
class LegacyCatalogueMigrationServiceTest extends TestCase {
	use BuildsLegacyCatalogueService;

	/**
	 * The objects stackiq holds, by schema id.
	 */
	private const OBJECTS = [
		11 => [
			['id' => 'org-1', 'name' => 'Voorbeeld Software B.V.', 'registrationNumber' => '12345678'],
			['id' => 'org-2', 'name' => 'Ander Leverancier B.V.'],
			['id' => 'org-3', 'name' => 'Ander Leverancier B.V.'],
		],
		12 => [['id' => 'mod-1', 'name' => 'Zaaksysteem Voorbeeld', 'provider' => 'org-1']],
		13 => [['id' => 'ver-1', 'version' => '4.2', 'module' => 'mod-1']],
	];


	/**
	 * The service on the in-memory catalogue of self::OBJECTS, unless `configured` is false.
	 *
	 * @param array<string, mixed> $options As legacyService(), plus `configured` (default true).
	 *
	 * @return LegacyCatalogueMigrationService
	 */
	private function service(array $options = []): LegacyCatalogueMigrationService {
		if (($options['configured'] ?? true) === true) {
			$options['objectService'] = $this->objectService();
		}

		return $this->legacyService(options: $options);
	}//end service()

	/**
	 * An object service that answers a search with every object of the schema, and nothing to an RBAC-scoped read.
	 *
	 * The candidate finder must check each filter itself.
	 *
	 * @return ObjectServiceInterface
	 */
	private function objectService(): ObjectServiceInterface {
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);
		$service->method('searchObjects')->willReturnCallback(
			static function (array $query = [], bool $_rbac = true, bool $_multitenancy = true): array {
				if ($_rbac === true || $_multitenancy === true) {
					return [];
				}

				return (self::OBJECTS[(int)$query['@self']['schema']] ?? []);
			}
		);
		return $service;
	}//end objectService()

	/**
	 * A reader row of the "Applicaties" sheet.
	 *
	 * @param int $row The row number.
	 * @param array<string, string> $cells The cells.
	 *
	 * @return array<string, mixed>
	 */
	private static function row(int $row, array $cells): array {
		return ['sheet' => 'Applicaties', 'row' => $row, 'cells' => $cells, 'uncached' => []];
	}//end row()

	/**
	 * No user, no active organisation or no right to create usages: 403 before the file is read.
	 *
	 * @return void
	 */
	public function testOnlyAMemberWhoMayCreateUsagesPreviews(): void {
		$cases = [
			'no user' => ['user' => false, 'organisation' => 'org-9', 'mayCreate' => true],
			'no active organisation' => ['user' => true, 'organisation' => null, 'mayCreate' => true],
			'no create right' => ['user' => true, 'organisation' => 'org-9', 'mayCreate' => false],
		];
		foreach ($cases as $case => $arguments) {
			$reader = $this->createMock(originalClassName: CmdbWorkbookReader::class);
			$reader->expects($this->never())->method('assertXlsx');
			$reader->expects($this->never())->method('read');
			try {
				$this->service(options: array_merge($arguments, ['reader' => $reader]))->preview(path: '/does/not/exist.xlsx', fileName: 'export.xlsx');
				$this->fail(message: $case . ' must be refused');
			} catch (CmdbImportException $exception) {
				$this->assertSame(expected: CmdbImportException::FORBIDDEN, actual: $exception->getErrorCode(), message: $case);
				$this->assertSame(expected: 403, actual: $exception->getHttpStatus(), message: $case);
			}
		}

		$this->assertSame(expected: 'org-9', actual: $this->service()->assertMayImport());
	}//end testOnlyAMemberWhoMayCreateUsagesPreviews()

	/**
	 * Each row gets a match or create decision for supplier, product and version; a row without a supplier is skipped.
	 *
	 * @return void
	 */
	public function testThePreviewDecidesMatchOrCreatePerRow(): void {
		$preview = $this->service()->previewRows(
			rows: [
				self::row(
					row: 2,
					cells: [
						'ID' => 'swc-1',
						'Leverancier' => 'Voorbeeld Software B.V.',
						'KvK-nummer leverancier' => '12345678',
						'Applicatie' => 'Zaaksysteem Voorbeeld',
						'Versie' => '4.2',
						'Status' => 'In gebruik',
					]
				),
				self::row(
					row: 3,
					cells: [
						'ID' => 'swc-2',
						'Leverancier' => 'Voorbeeld Software B.V.',
						'Applicatie' => 'Zaaksysteem Voorbeeld',
						'Versie' => '5.0',
						'Status' => 'Gepland',
					]
				),
				self::row(row: 4, cells: ['ID' => 'swc-3', 'Leverancier' => 'Ander Leverancier B.V.', 'Applicatie' => 'Burgerzaken', 'Versie' => '-']),
				self::row(row: 5, cells: ['ID' => 'swc-4', 'Leverancier' => '', 'Applicatie' => 'Zonder leverancier']),
			]
		);

		$decisions = array_map(
			static fn (array $row): array => [
				$row['legacyId'],
				$row['supplier']['decision'],
				$row['supplier']['id'],
				$row['product']['decision'],
				$row['product']['id'],
				$row['version']['decision'],
				$row['version']['id'],
				$row['skipped'],
			],
			$preview['rows']
		);
		$this->assertSame(
			expected: [
				['swc-1', 'matched', 'org-1', 'matched', 'mod-1', 'matched', 'ver-1', false],
				['swc-2', 'matched', 'org-1', 'matched', 'mod-1', 'create', null, false],
				['swc-3', 'create', null, 'create', null, 'none', null, false],
				['swc-4', 'none', null, 'none', null, 'none', null, true],
			],
			actual: $decisions,
			message: 'a name two organisations share matches neither; "-" is an empty version'
		);
		$this->assertSame(expected: ['status' => 'In production'], actual: $preview['rows'][0]['usage']);
		$this->assertSame(
			expected: ['Required source field "Leverancier" is missing or empty'],
			actual: $preview['rows'][3]['errors']
		);
		$this->assertSame(
			expected: [
				'rows' => 4,
				'skipped' => 1,
				'supplier' => ['matched' => 2, 'create' => 1],
				'product' => ['matched' => 2, 'create' => 1],
				'version' => ['matched' => 1, 'create' => 1],
			],
			actual: $preview['summary']
		);
	}//end testThePreviewDecidesMatchOrCreatePerRow()

	/**
	 * A member's preview checks the upload is an xlsx, reads it with the previous
	 * catalogue's profile, decides per row and passes the reader's warnings on as a list.
	 *
	 * @return void
	 */
	public function testThePreviewReadsTheUploadAndDecidesItsRows(): void {
		$reader = $this->createMock(originalClassName: CmdbWorkbookReader::class);
		$reader->expects($this->once())->method('assertXlsx')->with('/tmp/upload-1', 'export.xlsx');
		$reader->expects($this->once())->method('read')
			->with('/tmp/upload-1', $this->callback(static fn (object $profile): bool => $profile->maxFileBytes() > 0))
			->willReturn(
				[
					'rows' => [self::row(row: 4, cells: ['ID' => 'swc-3', 'Leverancier' => 'Ander Leverancier B.V.', 'Applicatie' => 'Burgerzaken'])],
					'warnings' => ['Applicaties' => 'Sheet "Applicaties": 2 empty rows skipped'],
				]
			);

		$preview = $this->service(options: ['reader' => $reader])->preview(path: '/tmp/upload-1', fileName: 'export.xlsx');

		$this->assertSame(expected: ['Sheet "Applicaties": 2 empty rows skipped'], actual: $preview['warnings']);
		$this->assertCount(expectedCount: 1, haystack: $preview['rows']);
		$this->assertSame(expected: 'swc-3', actual: $preview['rows'][0]['legacyId']);
		$this->assertSame(expected: 'create', actual: $preview['rows'][0]['supplier']['decision']);
		$this->assertSame(expected: 1, actual: $preview['summary']['rows']);
	}//end testThePreviewReadsTheUploadAndDecidesItsRows()

	/**
	 * Applying counts every row that is not written as skipped and lists it with its reason, without touching the writer.
	 *
	 * @return void
	 */
	public function testApplyListsTheRowsItSkipsWithTheirReasons(): void {
		$reader = $this->createMock(originalClassName: CmdbWorkbookReader::class);
		$reader->method('read')->willReturn(
			[
				'rows' => [
					self::row(row: 4, cells: ['ID' => 'swc-1', 'Leverancier' => 'Ander Leverancier B.V.', 'Applicatie' => 'Burgerzaken']),
					self::row(row: 5, cells: ['ID' => 'swc-1', 'Leverancier' => 'Ander Leverancier B.V.', 'Applicatie' => 'Burgerzaken']),
				],
				'warnings' => [],
			]
		);

		$result = $this->service(options: ['reader' => $reader])->apply(path: '/tmp/upload-1', fileName: 'export.xlsx', leftOut: ['swc-1']);

		$this->assertSame(expected: 0, actual: $result['created']);
		$this->assertSame(expected: 0, actual: $result['updated']);
		$this->assertSame(expected: 2, actual: $result['skipped']);
		$this->assertSame(expected: [4, 5], actual: array_column($result['skippedRows'], 'row'));
		$this->assertSame(expected: ['swc-1', 'swc-1'], actual: array_column($result['skippedRows'], 'legacyId'));
		$this->assertSame(expected: ['left-out', 'left-out'], actual: array_column($result['skippedRows'], 'reason'));
	}//end testApplyListsTheRowsItSkipsWithTheirReasons()

	/**
	 * A spreadsheet without the expected columns stops the preview and names the missing column.
	 *
	 * @return void
	 */
	public function testAFileWithoutTheExpectedColumnsStopsThePreview(): void {
		$reader = $this->createMock(originalClassName: CmdbWorkbookReader::class);
		$reader->expects($this->once())->method('assertXlsx');
		$reader->expects($this->once())->method('read')->willThrowException(
			new CmdbImportException(
				errorCode: CmdbImportException::MISSING_COLUMN,
				message: 'Sheet "Applicaties" has no column "Leverancier"',
				details: ['sheet' => 'Applicaties', 'column' => 'Leverancier']
			)
		);

		try {
			$this->service(options: ['reader' => $reader])->preview(path: '/tmp/upload-2', fileName: 'not-an-export.xlsx');
			$this->fail(message: 'a file without the expected columns must stop the preview');
		} catch (CmdbImportException $exception) {
			$this->assertSame(expected: CmdbImportException::MISSING_COLUMN, actual: $exception->getErrorCode());
			$this->assertSame(expected: 422, actual: $exception->getHttpStatus());
			$this->assertSame(expected: ['sheet' => 'Applicaties', 'column' => 'Leverancier'], actual: $exception->getDetails());
		}
	}//end testAFileWithoutTheExpectedColumnsStopsThePreview()

	/**
	 * The upload limit is the previous catalogue's profile limit.
	 *
	 * @return void
	 */
	public function testTheUploadLimitIsTheProfiles(): void {
		$profile = json_decode((string)file_get_contents(__DIR__ . '/../../../lib/Settings/cmdb-import/vng-swc-profile.json'), true);

		$this->assertSame(expected: $profile['maxFileBytes'], actual: $this->service()->maxFileBytes());
	}//end testTheUploadLimitIsTheProfiles()

	/**
	 * Without OpenRegister's object service the preview says the app is not configured.
	 *
	 * @return void
	 */
	public function testWithoutOpenRegisterThePreviewIsNotConfigured(): void {
		try {
			$rows = [self::row(row: 2, cells: ['ID' => 'swc-1', 'Leverancier' => 'X', 'Applicatie' => 'Y'])];
			$this->service(options: ['configured' => false])->previewRows(rows: $rows);
			$this->fail(message: 'must be refused');
		} catch (CmdbImportException $exception) {
			$this->assertSame(expected: CmdbImportException::NOT_CONFIGURED, actual: $exception->getErrorCode());
		}
	}//end testWithoutOpenRegisterThePreviewIsNotConfigured()

	/**
	 * The fixture previews to two rows; skipped where PhpSpreadsheet cannot be loaded.
	 *
	 * @return void
	 */
	public function testTheFixturePreviews(): void {
		if (CmdbTestSupport::loadPhpSpreadsheet() === false) {
			$this->markTestSkipped(message: 'PhpSpreadsheet not found: set OPENREGISTER_DIR to an OpenRegister app with vendor/.');
		}

		$preview = $this->service()->preview(path: CmdbTestSupport::fixtures() . '/vng-swc-export.xlsx', fileName: 'vng-swc-export.xlsx');

		$this->assertSame(expected: ['swc-usage-0001', 'swc-usage-0002'], actual: array_column($preview['rows'], 'legacyId'));
		$this->assertSame(expected: ['matched', 'create'], actual: array_column(array_column($preview['rows'], 'supplier'), 'decision'));
		$this->assertSame(expected: ['matched', 'none'], actual: array_column(array_column($preview['rows'], 'version'), 'decision'));
	}//end testTheFixturePreviews()

	/**
	 * Without an injected reader the service builds the CMDB workbook reader, which refuses a non-xlsx upload.
	 *
	 * @return void
	 */
	public function testWithoutAnInjectedReaderTheWorkbookReaderChecksTheUpload(): void {
		try {
			$this->service()->preview(path: '/does/not/exist.csv', fileName: 'export.csv');
			$this->fail('A .csv upload was read');
		} catch (CmdbImportException $e) {
			$this->assertSame(CmdbImportException::NOT_XLSX, $e->getErrorCode());
			$this->assertSame('The file name does not end in .xlsx', $e->getMessage());
		}
	}//end testWithoutAnInjectedReaderTheWorkbookReaderChecksTheUpload()
}//end class
