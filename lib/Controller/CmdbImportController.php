<?php

/**
 * Stackiq CmdbImportController.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Upload endpoint for a TOPdesk CMDB export (xlsx) and the cancel endpoint
 * of a running import (openspec/changes/cmdb-export-import/contract.md).
 *
 * AUTH (ADR-005): both methods carry no auth attribute at all: neither
 * `AuthorizedAdminSetting`, `NoAdminRequired`, `NoCSRFRequired` nor
 * `PublicPage`. Nextcloud's middleware therefore lets only a Nextcloud admin
 * with a valid CSRF token reach them (403 / 412 before the body runs). The
 * import reads and writes with `_rbac: false` and `_multitenancy: false`, for
 * any municipality whatever its tenant, so only a full Nextcloud admin may run
 * it: delegating stackiq's admin settings to a group does not admit that
 * group, and neither does membership of the app's own manager groups.
 *
 * The upload is checked before it is parsed, in the order of design D10:
 * present, size, xlsx, `missingRecords`, municipality. Every expected service
 * exception is translated here to the status contract.md gives it; anything
 * else is 500 `IMPORT_FAILED` with a generic message, and the log gets the
 * exception class and its sanitised first line, never the trace.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Exception\CmdbImportException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\CmdbExportImportServiceInterface;
use OCA\Stackiq\Kernel\LogSafeMessage;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IL10N;
use OCP\IRequest;
use Psr\Log\LoggerInterface;

/**
 * CMDB import and cancel, for Nextcloud admins only and CSRF-protected.
 *
 * @SuppressWarnings(PHPMD.ExcessiveClassComplexity) The complexity is one branch per
 * contract error code (message()) and per refused upload or field state, checked in
 * the order of design D10; spreading those checks over classes would hide that order.
 *
 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
 */
class CmdbImportController extends Controller {
	/**
	 * The multipart field of the export.
	 */
	public const FILE_FIELD = 'cmdbFile';

	/**
	 * The spellings a boolean form field accepts, trimmed and lowercased.
	 */
	private const BOOLEAN_VALUES = [
		'true' => true,
		'1' => true,
		'false' => false,
		'0' => false,
	];

	/**
	 * Constructor.
	 *
	 * @param IRequest $request The request.
	 * @param CmdbExportImportServiceInterface $importService The import service.
	 * @param IL10N $l10n Translations of the error messages.
	 * @param LoggerInterface $logger Logger.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	public function __construct(
		IRequest $request,
		private readonly CmdbExportImportServiceInterface $importService,
		private readonly IL10N $l10n,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Import a TOPdesk CMDB export for one municipality.
	 *
	 * Multipart fields: `cmdbFile`, `municipalityUuid` or `municipalityName`,
	 * `updateExisting` (default true), `publish` (default true), `missingRecords` (`keep` or `archive`,
	 * default `archive`) and
	 * `operationId` (pattern `cmdb-` plus 8 to 64 letters, digits or hyphens).
	 *
	 * @return JSONResponse The report (200), or an error envelope with the contract code.
	 *
	 * @auth admin-only the import writes with RBAC and multitenancy off, across tenants, so only a full Nextcloud admin may run it.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-records-missing-from-a-newer-export-shall-be-archived-by-default-or-kept-on-request-req-cmdb-012
	 */
	public function import(): JSONResponse {
		try {
			// The upload checks run inside the same boundary, so an unexpected
			// error from the ZIP check is IMPORT_FAILED too, not a bare 500.
			// The upload and the form fields are checked apart, so the stored file's
			// path never shares a value with what the client typed.
			$upload = $this->validateRequest();
			if ($upload instanceof JSONResponse) {
				return $upload;
			}

			$options = $this->readOptions(fileName: $upload['name']);
			if ($options instanceof JSONResponse) {
				return $options;
			}

			$report = $this->importService->import(path: $upload['tmpName'], options: $options);
		} catch (CmdbImportException $e) {
			$this->logger->info(
				'CmdbImportController: import refused',
				['error' => $e->getErrorCode(), 'details' => $e->getDetails(), 'reason' => $e->getMessage()]
			);
			return $this->fromException(e: $e);
		} catch (\Throwable $e) {
			$this->logger->error('CmdbImportController: import failed', $this->failureContext(e: $e));
			return $this->error(code: 'IMPORT_FAILED', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		return new JSONResponse(data: $report, statusCode: Http::STATUS_OK);
	}//end import()

	/**
	 * The log context of an unexpected failure: the class, the sanitised first line and where it was thrown.
	 *
	 * Deliberately not the exception object itself under the `exception` key,
	 * as usual elsewhere: Nextcloud would then log the whole message, the previous exceptions and the stack trace with its
	 * call arguments, and those can quote cell values of the export or an
	 * owner's e-mail address (personal data). The service already logs the run's
	 * failure the same way.
	 *
	 * @param \Throwable $e The exception.
	 *
	 * @return array{exception: string, error: string, file: string, line: int}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) logSafeMessage() is a pure function of the exception, shared with the service so
	 * both logs sanitise the same way.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function failureContext(\Throwable $e): array {
		return [
			'exception' => get_class($e),
			'error' => (new LogSafeMessage())->forLog(step: 'request', e: $e, values: []),
			'file' => $e->getFile(),
			'line' => $e->getLine(),
		];
	}//end failureContext()

	/**
	 * Check the request in the order of design D10, before anything is parsed.
	 *
	 * Present, size, xlsx; readOptions() then checks `missingRecords` and the municipality.
	 *
	 * @return array{tmpName: string, name: string, size: int, tooLarge: bool, serverError: int|null}|JSONResponse
	 *         The checked upload, or the first error.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function validateRequest(): array|JSONResponse {
		$maxBytes = $this->importService->maxFileBytes();
		$upload = $this->uploadedFile();
		if ($upload === null) {
			return $this->missingUpload(maxBytes: $maxBytes);
		}

		$rejection = $this->uploadRejection(upload: $upload, maxBytes: $maxBytes);
		if ($rejection !== null) {
			return $rejection;
		}

		$notXlsx = $this->xlsxRejection(upload: $upload);
		if ($notXlsx !== null) {
			return $notXlsx;
		}

		return $upload;
	}//end validateRequest()

	/**
	 * The error for an upload that was not stored or is too large, or null when it may be read.
	 *
	 * @param array<string, mixed> $upload The uploaded file, as uploadedFile() describes it.
	 * @param int $maxBytes The profile's maximum file size.
	 *
	 * @return JSONResponse|null The first error, or null.
	 */
	private function uploadRejection(array $upload, int $maxBytes): ?JSONResponse {
		if ($upload['serverError'] !== null) {
			// The upload reached PHP but could not be stored: a server problem, not the admin's.
			$this->logger->error('CmdbImportController: the upload could not be stored', ['uploadError' => $upload['serverError']]);
			return $this->error(code: 'UPLOAD_FAILED', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($upload['tooLarge'] === true) {
			// PHP's upload_max_filesize fired; it can be lower than the profile's maximum.
			$limit = min($maxBytes, ($this->iniBytes(name: 'upload_max_filesize') ?? $maxBytes));
			return $this->error(code: 'FILE_TOO_LARGE', status: Http::STATUS_REQUEST_ENTITY_TOO_LARGE, details: ['maxBytes' => $limit]);
		}

		if ($upload['size'] > $maxBytes) {
			return $this->error(code: 'FILE_TOO_LARGE', status: Http::STATUS_REQUEST_ENTITY_TOO_LARGE, details: ['maxBytes' => $maxBytes]);
		}

		return null;
	}//end uploadRejection()

	/**
	 * The error for an upload that is not an xlsx file, or null when it is one.
	 *
	 * @param array<string, mixed> $upload The uploaded file, as uploadedFile() describes it.
	 *
	 * @return JSONResponse|null The error, or null.
	 */
	private function xlsxRejection(array $upload): ?JSONResponse {
		try {
			$this->importService->assertXlsx(path: $upload['tmpName'], fileName: $upload['name']);
		} catch (CmdbImportException $e) {
			return $this->fromException(e: $e);
		}

		return null;
	}//end xlsxRejection()

	/**
	 * The answer when no upload arrived: 413 when the body was over post_max_size, else 400.
	 *
	 * PHP drops the whole body, files and fields alike, when it is larger than
	 * post_max_size, so such a request looks like one without a file.
	 *
	 * @param int $maxBytes The profile's maximum.
	 *
	 * @return JSONResponse
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function missingUpload(int $maxBytes): JSONResponse {
		$postLimit = $this->iniBytes(name: 'post_max_size');
		$length = (int)$this->request->getHeader('Content-Length');
		if ($postLimit !== null && $postLimit > 0 && $length > $postLimit) {
			return $this->error(
				code: 'FILE_TOO_LARGE',
				status: Http::STATUS_REQUEST_ENTITY_TOO_LARGE,
				details: ['maxBytes' => min($maxBytes, $postLimit)]
			);
		}

		return $this->error(code: 'NO_FILE_UPLOADED', status: Http::STATUS_BAD_REQUEST);
	}//end missingUpload()

	/**
	 * A PHP size setting such as `10M`, in bytes.
	 *
	 * Protected so a test can stand in for php.ini, whose size settings cannot
	 * be changed at run time.
	 *
	 * @param string $name The ini setting.
	 *
	 * @return int|null Null when it is unset or not a size; 0 means no limit.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	protected function iniBytes(string $name): ?int {
		$value = trim((string)ini_get($name));
		if (preg_match('/^(\d+)\s*([KMG]?)$/i', $value, $matches) !== 1) {
			return null;
		}

		$exponent = ['' => 0, 'K' => 1, 'M' => 2, 'G' => 3][strtoupper($matches[2])];
		return ((int)$matches[1] * (1024 ** $exponent));
	}//end iniBytes()

	/**
	 * Read and check the form fields, after the upload itself was checked.
	 *
	 * A field sent as an array (`municipalityName[]=x`) is refused instead of
	 * being cast to the string "Array".
	 *
	 * @param string $fileName The upload's name as the client sent it; its base name is passed on for the audit log.
	 *
	 * @return array<string, mixed>|JSONResponse The import options, or the first error.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-records-missing-from-a-newer-export-shall-be-archived-by-default-or-kept-on-request-req-cmdb-012
	 */
	private function readOptions(string $fileName): array|JSONResponse {
		$read = $this->missingRecordsOption();
		if ($read instanceof JSONResponse === false) {
			$read = $this->withWriteFlags(read: $read);
		}

		if ($read instanceof JSONResponse === false) {
			$read = $this->withMunicipality(read: $read);
		}

		if ($read instanceof JSONResponse) {
			return $read;
		}

		return $this->importOptions(read: $read, fileName: $fileName);
	}//end readOptions()

	/**
	 * The import options from the checked fields, the operation id and the upload's base name.
	 *
	 * @param array<string, mixed> $read The checked fields.
	 * @param string $fileName The upload's name as the client sent it.
	 *
	 * @return array<string, mixed>
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function importOptions(array $read, string $fileName): array {
		return [
			'municipalityUuid' => $read['municipalityUuid'],
			'municipalityName' => $read['municipalityName'],
			'updateExisting' => $read['updateExisting'],
			'publish' => $read['publish'],
			'missingRecords' => $read['missingRecords'],
			'operationId' => $this->request->getParam('operationId'),
			'fileName' => basename(str_replace('\\', '/', $fileName)),
		];
	}//end importOptions()

	/**
	 * The missingRecords mode, which must be one the import supports.
	 *
	 * @return array{missingRecords: string}|JSONResponse The option, or the error.
	 *
	 * @spec openspec/changes/archive/2026-11-24-cmdb-import-archive-reconciliation/specs/cmdb-export-import/spec.md#requirement-records-missing-from-a-newer-export-shall-be-archived-by-default-or-kept-on-request-req-cmdb-012
	 */
	private function missingRecordsOption(): array|JSONResponse {
		$missingRecords = $this->stringParam(name: 'missingRecords', default: CmdbExportImportServiceInterface::DEFAULT_MISSING_RECORDS);
		if ($missingRecords === null) {
			return $this->invalidField(field: 'missingRecords');
		}

		$accepted = $this->importService->missingRecordsModes();
		if (in_array($missingRecords, $accepted, true) === false) {
			return $this->error(
				code: 'MISSING_RECORDS_UNSUPPORTED',
				status: Http::STATUS_UNPROCESSABLE_ENTITY,
				details: ['accepted' => $accepted]
			);
		}

		return ['missingRecords' => $missingRecords];
	}//end missingRecordsOption()

	/**
	 * The fields read so far with the updateExisting and publish flags; an unrecognised value is refused.
	 *
	 * @param array<string, mixed> $read The fields read so far.
	 *
	 * @return array<string, mixed>|JSONResponse The fields, or the error.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function withWriteFlags(array $read): array|JSONResponse {
		// An unrecognised value is refused rather than read as true: true is the mode that overwrites.
		$updateExisting = $this->booleanParam(name: 'updateExisting', default: true);
		if ($updateExisting === null) {
			return $this->invalidField(field: 'updateExisting', accepted: ['true', 'false']);
		}

		// Read like updateExisting: a typo must not publish what the admin chose to keep unpublished.
		$publish = $this->booleanParam(name: 'publish', default: true);
		if ($publish === null) {
			return $this->invalidField(field: 'publish', accepted: ['true', 'false']);
		}

		return $read + ['updateExisting' => $updateExisting, 'publish' => $publish];
	}//end withWriteFlags()

	/**
	 * The fields read so far with the municipality the export belongs to: its uuid or its name; one is required.
	 *
	 * @param array<string, mixed> $read The fields read so far.
	 *
	 * @return array<string, mixed>|JSONResponse The fields, or the error.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function withMunicipality(array $read): array|JSONResponse {
		$municipalityUuid = $this->trimmedField(name: 'municipalityUuid');
		if ($municipalityUuid instanceof JSONResponse) {
			return $municipalityUuid;
		}

		$municipalityName = $this->trimmedField(name: 'municipalityName');
		if ($municipalityName instanceof JSONResponse) {
			return $municipalityName;
		}

		if ($municipalityUuid === '' && $municipalityName === '') {
			return $this->error(code: CmdbImportException::MUNICIPALITY_REQUIRED, status: Http::STATUS_UNPROCESSABLE_ENTITY);
		}

		return $read + ['municipalityUuid' => $municipalityUuid, 'municipalityName' => $municipalityName];
	}//end withMunicipality()

	/**
	 * A text field, trimmed; empty when it was not sent.
	 *
	 * @param string $name The field.
	 *
	 * @return string|JSONResponse The value, or the error for a field that is not text.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-8
	 */
	private function trimmedField(string $name): string|JSONResponse {
		$value = $this->stringParam(name: $name, default: '');
		if ($value === null) {
			return $this->invalidField(field: $name);
		}

		return trim($value);
	}//end trimmedField()


	/**
	 * Ask a running CMDB import to stop between rows.
	 *
	 * @param string $operationId The operation id.
	 *
	 * @return JSONResponse `{success, cancelRequested}`, 404 OPERATION_NOT_FOUND, or 500 IMPORT_FAILED.
	 *
	 * @auth admin-only cancelling is part of the import, which writes with RBAC and multitenancy off, so only a full Nextcloud admin may do it.
	 *
	 * @spec openspec/changes/cmdb-export-import/tasks.md#task-7
	 */
	public function cancel(string $operationId): JSONResponse {
		try {
			$requested = $this->importService->requestCancel(operationId: $operationId);
		} catch (\Throwable $e) {
			$this->logger->error('CmdbImportController: cancel failed', $this->failureContext(e: $e));
			return $this->error(code: 'IMPORT_FAILED', status: Http::STATUS_INTERNAL_SERVER_ERROR);
		}

		if ($requested === false) {
			return $this->error(code: 'OPERATION_NOT_FOUND', status: Http::STATUS_NOT_FOUND);
		}

		return new JSONResponse(data: ['success' => true, 'cancelRequested' => true], statusCode: Http::STATUS_OK);
	}//end cancel()

	/**
	 * The 400 FIELD_INVALID response for a malformed form field.
	 *
	 * @param string $field The field.
	 * @param array<int, string> $accepted The values the field accepts, when it has a fixed set.
	 *
	 * @return JSONResponse
	 */
	private function invalidField(string $field, array $accepted = []): JSONResponse {
		$details = ['field' => $field];
		if ($accepted !== []) {
			$details['accepted'] = $accepted;
		}

		return $this->error(code: 'FIELD_INVALID', status: Http::STATUS_BAD_REQUEST, details: $details);
	}//end invalidField()

	/**
	 * Translate a CmdbImportException into its contract response.
	 *
	 * @param CmdbImportException $e The exception.
	 *
	 * @return JSONResponse
	 */
	private function fromException(CmdbImportException $e): JSONResponse {
		return $this->error(code: $e->getErrorCode(), status: $e->getHttpStatus(), details: $e->getDetails());
	}//end fromException()

	/**
	 * The error envelope of contract.md.
	 *
	 * @param string $code The machine error code.
	 * @param int $status The HTTP status.
	 * @param array<string, mixed> $details Details, e.g. sheet and column.
	 *
	 * @return JSONResponse
	 */
	private function error(string $code, int $status, array $details = []): JSONResponse {
		return new JSONResponse(
			data: [
				'success' => false,
				'error' => $code,
				'message' => $this->message(code: $code, details: $details),
				'details' => (object)$details,
			],
			statusCode: $status
		);
	}//end error()

	/**
	 * The translated message of an error code.
	 *
	 * @param string $code The machine error code.
	 * @param array<string, mixed> $details The details.
	 *
	 * @return string
	 *
	 * @SuppressWarnings(PHPMD.CyclomaticComplexity) One branch per contract error code.
	 *
	 * @spec openspec/changes/archive/2026-11-20-cmdb-import-mapping-view/tasks.md#task-1
	 */
	private function message(string $code, array $details): string {
		$megabytes = (string)round((int)($details['maxBytes'] ?? $this->importService->maxFileBytes()) / 1048576, 1);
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
	 */
	private function fieldMessage(string $field, string $accepted): string {
		if ($accepted === '') {
			return $this->l10n->t('Field "%s" has an invalid value.', [$field]);
		}

		return $this->l10n->t('Field "%1$s" must be one of: %2$s.', [$field, $accepted]);
	}//end fieldMessage()

	/**
	 * A boolean form field: `true`/`false` or `1`/`0`, trimmed and in any case.
	 *
	 * @param string $name The field.
	 * @param bool $default The value when absent or empty.
	 *
	 * @return bool|null Null for any other value, which the caller refuses.
	 */
	private function booleanParam(string $name, bool $default): ?bool {
		$value = $this->request->getParam($name);
		if ($value === null || $value === '') {
			return $default;
		}

		return $this->booleanValue(value: $value);
	}//end booleanParam()

	/**
	 * A boolean, or a `true`/`false`/`1`/`0` string or integer, as a boolean.
	 *
	 * @param mixed $value The present, non-empty form value.
	 *
	 * @return bool|null Null for any other value.
	 */
	private function booleanValue(mixed $value): ?bool {
		if (is_bool($value) === true) {
			return $value;
		}

		if (is_string($value) === false && is_int($value) === false) {
			return null;
		}

		return self::BOOLEAN_VALUES[strtolower(trim((string)$value))] ?? null;
	}//end booleanValue()

	/**
	 * A text form field.
	 *
	 * @param string $name The field.
	 * @param string $default The value when absent.
	 *
	 * @return string|null Null when the field is not a single value, such as `name[]=x`.
	 */
	private function stringParam(string $name, string $default): ?string {
		$value = $this->request->getParam($name, $default);
		if (is_string($value) === true) {
			return $value;
		}

		if (is_int($value) === true || is_float($value) === true) {
			return (string)$value;
		}

		return null;
	}//end stringParam()

	/**
	 * The uploaded export, or null when none was sent.
	 *
	 * `serverError` is the PHP upload error when the file reached the server
	 * but could not be stored (no tmp dir, disk full, an extension stopped it).
	 *
	 * @return array{tmpName: string, name: string, size: int, tooLarge: bool, serverError: int|null}|null
	 */
	private function uploadedFile(): ?array {
		$file = $this->uploadEntry();
		if ($file === null) {
			return null;
		}

		// `cmdbFile[]` gives arrays for every key; that is no usable upload.
		$error = $file['error'] ?? UPLOAD_ERR_OK;
		if (is_int($error) === false) {
			return null;
		}

		if ($error !== UPLOAD_ERR_OK) {
			return $this->failedUpload(error: $error);
		}

		return $this->storedUpload(file: $file);
	}//end uploadedFile()

	/**
	 * The upload entry of the export field, or null when none was sent.
	 *
	 * @return array<string, mixed>|null
	 */
	private function uploadEntry(): ?array {
		$file = $this->request->getUploadedFile(self::FILE_FIELD);
		if (is_array($file) === false || $file === []) {
			return null;
		}

		return $file;
	}//end uploadEntry()

	/**
	 * An upload PHP refused: too large, or a server-side error; null for any other error.
	 *
	 * @param int $error The PHP upload error.
	 *
	 * @return array{tmpName: string, name: string, size: int, tooLarge: bool, serverError: int|null}|null
	 */
	private function failedUpload(int $error): ?array {
		if (in_array($error, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) === true) {
			return ['tmpName' => '', 'name' => '', 'size' => 0, 'tooLarge' => true, 'serverError' => null];
		}

		if (in_array($error, [UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION], true) === true) {
			return ['tmpName' => '', 'name' => '', 'size' => 0, 'tooLarge' => false, 'serverError' => $error];
		}

		return null;
	}//end failedUpload()

	/**
	 * An upload PHP stored, or null when it has no temporary file.
	 *
	 * @param array<string, mixed> $file The upload entry.
	 *
	 * @return array{tmpName: string, name: string, size: int, tooLarge: bool, serverError: int|null}|null
	 */
	private function storedUpload(array $file): ?array {
		$tmpName = $file['tmp_name'] ?? '';
		if (is_string($tmpName) === false || $tmpName === '') {
			return null;
		}

		return [
			'tmpName' => $tmpName,
			'name' => self::uploadName(file: $file),
			'size' => self::uploadSize(file: $file, tmpName: $tmpName),
			'tooLarge' => false,
			'serverError' => null,
		];
	}//end storedUpload()

	/**
	 * The client's file name of an upload, or '' when it is not a single name.
	 *
	 * @param array<string, mixed> $file The upload entry.
	 *
	 * @return string
	 */
	private static function uploadName(array $file): string {
		$name = $file['name'] ?? '';
		if (is_string($name) === false) {
			return '';
		}

		return $name;
	}//end uploadName()

	/**
	 * The size of an upload: the size PHP reported, or the stored file's when that is 0.
	 *
	 * @param array<string, mixed> $file The upload entry.
	 * @param string $tmpName The stored file.
	 *
	 * @return int
	 */
	private static function uploadSize(array $file, string $tmpName): int {
		$size = (int)($file['size'] ?? 0);
		if ($size === 0 && is_file($tmpName) === true) {
			$size = (int)filesize($tmpName);
		}

		return $size;
	}//end uploadSize()
}//end class
