<?php

/**
 * AskController
 *
 * `POST /api/ask`: a question about the catalogue, answered from the entries
 * the caller may read.
 *
 * @category  Controller
 * @package   OCA\Stackiq\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-11-24-insight-assistant-answers-and-action-trail/specs/assistant-insight/spec.md#requirement-req-ask-001-an-answer-lists-the-catalogue-entries-it-used
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Controller;

use OCA\Stackiq\Exception\AskUnavailableException;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\AskServiceInterface;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\UserRateLimit;
use OCP\AppFramework\Http\JSONResponse;
use OCP\IRequest;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Asks the catalogue; reads only, writes nothing.
 *
 * @spec openspec/changes/archive/2026-11-24-insight-assistant-answers-and-action-trail/specs/assistant-insight/spec.md#requirement-req-ask-001-an-answer-lists-the-catalogue-entries-it-used
 */
class AskController extends Controller {

	/**
	 * The longest question taken.
	 */
	private const MAX_QUESTION_LENGTH = 2000;

	/**
	 * Constructor.
	 *
	 * @param IRequest            $request     The request.
	 * @param AskServiceInterface $ask         Searches the catalogue and asks the assistant.
	 * @param IUserSession        $userSession The signed-in user.
	 * @param LoggerInterface     $logger      Reports an assistant failure.
	 *
	 * @spec openspec/changes/archive/2026-11-24-insight-assistant-answers-and-action-trail/specs/assistant-insight/spec.md#requirement-req-ask-001-an-answer-lists-the-catalogue-entries-it-used
	 */
	public function __construct(
		IRequest $request,
		private readonly AskServiceInterface $ask,
		private readonly IUserSession $userSession,
		private readonly LoggerInterface $logger,
	) {
		parent::__construct(appName: AppIdentity::APP_ID, request: $request);
	}//end __construct()

	/**
	 * Answer a question.
	 *
	 * @param string      $question  The question.
	 * @param string|null $sessionId An earlier conversation to continue.
	 *
	 * @return JSONResponse `{sessionId, reply, sources, searched}`; 400 without a question, 503 without the assistant.
	 *
	 * @spec openspec/changes/archive/2026-11-24-insight-assistant-answers-and-action-trail/specs/assistant-insight/spec.md#requirement-req-ask-001-an-answer-lists-the-catalogue-entries-it-used
	 */
	#[NoAdminRequired]
	#[UserRateLimit(limit: 20, period: 60)]
	public function ask(string $question = '', ?string $sessionId = null): JSONResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new JSONResponse(data: ['error' => 'Not authenticated'], statusCode: Http::STATUS_UNAUTHORIZED);
		}

		if ($this->isAskable(question: $question) === false) {
			return new JSONResponse(data: ['error' => 'Ask a question of at most 2000 characters.'], statusCode: Http::STATUS_BAD_REQUEST);
		}

		try {
			$answer = $this->ask->ask(question: trim($question), sessionId: $this->optionalSessionId(sessionId: $sessionId), userId: $user->getUID());
			return new JSONResponse(data: $answer);
		} catch (Throwable $e) {
			return $this->failureResponse(exception: $e);
		}
	}//end ask()

	/**
	 * Whether a question, trimmed, is neither empty nor longer than MAX_QUESTION_LENGTH.
	 *
	 * @param string $question The question as sent.
	 *
	 * @return bool True when it can be asked.
	 */
	private function isAskable(string $question): bool {
		$question = trim($question);
		return $question !== '' && mb_strlen($question) <= self::MAX_QUESTION_LENGTH;
	}//end isAskable()

	/**
	 * The session to continue, or null for a new conversation when none or only blanks were given.
	 *
	 * @param string|null $sessionId The session id the client sent.
	 *
	 * @return string|null The trimmed session id.
	 */
	private function optionalSessionId(?string $sessionId): string|null {
		$sessionId = trim((string)$sessionId);
		if ($sessionId === '') {
			return null;
		}

		return $sessionId;
	}//end optionalSessionId()

	/**
	 * The answer to a failure: 503 when hermiq is not available, else the failure status.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return JSONResponse The error response.
	 */
	private function failureResponse(Throwable $exception): JSONResponse {
		if ($exception instanceof AskUnavailableException) {
			return new JSONResponse(data: ['error' => 'The assistant is not available.'], statusCode: Http::STATUS_SERVICE_UNAVAILABLE);
		}

		$status = $this->failureStatus(exception: $exception);
		return new JSONResponse(data: ['error' => 'The assistant could not answer this question.'], statusCode: $status);
	}//end failureResponse()

	/**
	 * The status for a failed answer: hermiq's own 400, 403 or 404 for a refused or unknown
	 * conversation, else 502, which is logged.
	 *
	 * @param Throwable $exception The failure.
	 *
	 * @return int The HTTP status.
	 */
	private function failureStatus(Throwable $exception): int {
		$status = (int)$exception->getCode();
		if (in_array($status, [Http::STATUS_BAD_REQUEST, Http::STATUS_FORBIDDEN, Http::STATUS_NOT_FOUND], true) === true) {
			return $status;
		}

		$this->logger->error('AskController: the assistant could not answer', ['exception' => $exception]);
		return Http::STATUS_BAD_GATEWAY;
	}//end failureStatus()
}//end class
