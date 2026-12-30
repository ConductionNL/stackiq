<?php

/**
 * View Document Controller for Stackiq
 *
 * Asks filinq for a Word document or a PowerPoint slide of an architecture
 * view (architecture-views-to-office-documents). Kept apart from the view
 * listing and drawing routes of ViewController.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-002-stackiq-shall-ask-filinq-for-a-word-document-or-a-powerpoint-slide-that-holds-the-view
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use InvalidArgumentException;
use OCA\Stackiq\Kernel\Contracts\ViewServiceInterface;
use OCA\Stackiq\Service\ViewDocumentContent;
use OCA\Stackiq\Service\ViewDocumentGateway;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use RuntimeException;

/**
 * The view document route, POST /api/views/{viewId}/document.
 *
 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-002-stackiq-shall-ask-filinq-for-a-word-document-or-a-powerpoint-slide-that-holds-the-view
 */
class ViewDocumentController extends Controller {

	/**
	 * Constructor.
	 *
	 * @param string               $appName         The app name.
	 * @param IRequest             $request         The request object.
	 * @param ViewServiceInterface $viewService     Reads the stored view with OpenRegister's RBAC on.
	 * @param IUserSession         $userSession     The user session service.
	 * @param ViewDocumentGateway  $documents       Asks filinq for a document of a view; it logs a refusal.
	 * @param ViewDocumentContent  $documentContent Builds the content of that document.
	 *
	 * @return void
	 */
	public function __construct(
		string $appName,
		IRequest $request,
		private readonly ViewServiceInterface $viewService,
		private readonly IUserSession $userSession,
		private readonly ViewDocumentGateway $documents,
		private readonly ViewDocumentContent $documentContent,
	) {
		parent::__construct(appName: $appName, request: $request);
	}//end __construct()

	/**
	 * Ask filinq for a Word document or a PowerPoint slide of the view.
	 *
	 * API Endpoint: POST /api/views/{viewId}/document, body `{format: "docx"|"pptx"}`
	 *
	 * The availability of filinq's document contract is checked before the
	 * view is read, so a request that cannot be carried out writes nothing.
	 * The view is read with OpenRegister's RBAC on, like the image route.
	 *
	 * @param string $viewId The view identifier.
	 *
	 * @NoAdminRequired
	 *
	 * @return JSONResponse 201 with the Files path, file id and name; 400 for another format, 401 without a user,
	 *                      404 when the view is not there for the caller, 502 when filinq refuses, 503 without filinq's contract.
	 *
	 * @no-admin-idor-exempt The view is read through ViewService::findStoredView() with OpenRegister's RBAC on, so a view the
	 *      caller cannot read is a 404, and the document is made for the caller's own user id.
	 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-002-stackiq-shall-ask-filinq-for-a-word-document-or-a-powerpoint-slide-that-holds-the-view
	 */
	#[NoAdminRequired]
	public function createViewDocument(string $viewId): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(['message' => 'Not authenticated'], Http::STATUS_UNAUTHORIZED);
		}

		$format = (string)$this->request->getParam('format', '');
		$refusal = $this->refusalFor(format: $format);
		if ($refusal !== null) {
			return $refusal;
		}

		return $this->documentForView(viewId: $viewId, ask: ['format' => $format, 'userId' => $user->getUID()]);
	}//end createViewDocument()

	/**
	 * Read the view with OpenRegister's RBAC on and answer with its document.
	 *
	 * @param string                                $viewId The view identifier.
	 * @param array{format: string, userId: string} $ask    The format (docx or pptx) and the caller's user id.
	 *
	 * @return JSONResponse 201 with the document; 404 when the view is not there for the caller; 502 when filinq refuses.
	 */
	private function documentForView(string $viewId, array $ask): JSONResponse {
		$view = $this->viewService->findStoredView(viewId: $viewId);
		if ($view === null) {
			return new JSONResponse(['success' => false, 'error' => 'View not found'], Http::STATUS_NOT_FOUND);
		}

		$content = $this->documentContent->contentFor(view: $view, viewId: $viewId);
		return $this->documentResponse(ask: $ask, content: $content);
	}//end documentForView()

	/**
	 * The answer for a request that cannot be carried out, checked before the view is read.
	 *
	 * @param string $format The requested format.
	 *
	 * @return JSONResponse|null 400 for another format, 503 without filinq's contract, null when it can go on.
	 */
	private function refusalFor(string $format): ?JSONResponse {
		if (in_array($format, ViewDocumentGateway::FORMATS, true) === false) {
			return new JSONResponse(['success' => false, 'error' => 'Choose the format docx or pptx.'], Http::STATUS_BAD_REQUEST);
		}

		if ($this->documents->isAvailable() === false) {
			return new JSONResponse(
				['success' => false, 'error' => 'Word and PowerPoint need the document app filinq.'],
				Http::STATUS_SERVICE_UNAVAILABLE
			);
		}

		return null;
	}//end refusalFor()

	/**
	 * Ask filinq for the document and answer with it.
	 *
	 * @param array{format: string, userId: string} $ask     The format (docx or pptx) and the caller's user id.
	 * @param array<string, mixed>                  $content The content of the view.
	 *
	 * @return JSONResponse 201 with the document; 502 when filinq refuses.
	 */
	private function documentResponse(array $ask, array $content): JSONResponse {
		try {
			$document = $this->documents->requestDocument(format: $ask['format'], content: $content, userId: $ask['userId']);
		} catch (InvalidArgumentException | RuntimeException) {
			return new JSONResponse(['success' => false, 'error' => 'filinq could not make the document.'], Http::STATUS_BAD_GATEWAY);
		}

		return new JSONResponse(['success' => true] + $document, Http::STATUS_CREATED);
	}//end documentResponse()
}//end class
