<?php

/**
 * Environment report intake.
 *
 * Checks a report's token, rate and body and stores it, answering with a status and a body.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use DateTimeImmutable;
use InvalidArgumentException;
use OCP\AppFramework\Http;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Throwable;

/**
 * The decisions of EnvironmentReportController::report() and issueToken(), moved out of it to keep its coupling down.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 */
final class EnvironmentReportIntake {

	/**
	 * Constructor.
	 *
	 * @param EnvironmentReportService $reports The reports.
	 * @param BackupReport             $backups The back-up reports of instances.
	 * @param LoggerInterface          $logger  The logger.
	 */
	public function __construct(
		private readonly EnvironmentReportService $reports,
		private readonly BackupReport $backups,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Take one report.
	 *
	 * @param string   $token The bearer token ('' when none).
	 * @param callable $param Reads a body parameter by name; called only once the token is known.
	 *
	 * @return array{status: int, body: array<string, mixed>, throttle: bool} The answer; throttle is true for an unknown token.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function take(string $token, callable $param): array {
		$environment = $this->reports->environmentOf(token: $token);
		if ($environment === null) {
			return ['status' => Http::STATUS_UNAUTHORIZED, 'body' => ['error' => 'Unknown report token'], 'throttle' => true];
		}

		$now = new DateTimeImmutable('now');
		if ($this->reports->tooSoon(environment: $environment, now: $now) === true) {
			return $this->answer(status: Http::STATUS_TOO_MANY_REQUESTS, body: ['error' => 'At most one report per hour']);
		}

		return $this->stored(environment: $environment, report: ['param' => $param, 'now' => $now]);
	}//end take()

	/**
	 * Store the report and answer with the status its outcome calls for.
	 *
	 * @param string                                        $environment The environment uuid.
	 * @param array{param: callable, now: DateTimeImmutable} $report      How to read a body parameter by name, and the time of the report.
	 *
	 * @return array{status: int, body: array<string, mixed>, throttle: bool} The answer.
	 */
	private function stored(string $environment, array $report): array {
		try {
			return $this->answer(status: Http::STATUS_OK, body: $this->store(environment: $environment, param: $report['param'], now: $report['now']));
		} catch (InvalidArgumentException $e) {
			return $this->answer(status: Http::STATUS_BAD_REQUEST, body: ['error' => $e->getMessage()]);
		} catch (RuntimeException $e) {
			return $this->answer(status: Http::STATUS_CONFLICT, body: ['error' => $e->getMessage()]);
		} catch (Throwable $e) {
			$this->logger->error('EnvironmentReportController: could not store a report', ['environment' => $environment, 'error' => $e->getMessage()]);
			return $this->answer(status: Http::STATUS_INTERNAL_SERVER_ERROR, body: ['error' => 'The report could not be stored']);
		}
	}//end stored()

	/**
	 * Issue a new report token for an environment, for a caller already known to be staff or not.
	 *
	 * @param bool   $staff       Whether the caller is environment staff.
	 * @param string $environment The environment uuid.
	 *
	 * @return array{status: int, body: array<string, mixed>, throttle: bool} 201 {token}, 403 outside the staff
	 *                                                                          groups, 404 when the environment takes no reports.
	 *
	 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
	 */
	public function issue(bool $staff, string $environment): array {
		if ($staff === false) {
			return $this->answer(status: Http::STATUS_FORBIDDEN, body: ['error' => 'Only environment staff may issue report tokens']);
		}

		$token = $this->reports->issueToken(environment: $environment);
		if ($token === null) {
			return $this->answer(status: Http::STATUS_NOT_FOUND, body: ['error' => 'No environment with this id takes reports']);
		}

		return $this->answer(status: Http::STATUS_CREATED, body: ['token' => $token]);
	}//end issue()

	/**
	 * Store the report of a known environment.
	 *
	 * @param string            $environment The environment uuid.
	 * @param callable          $param       Reads a body parameter by name.
	 * @param DateTimeImmutable $now         The time of the report.
	 *
	 * @return array<string, mixed> The body of the answer.
	 */
	private function store(string $environment, callable $param, DateTimeImmutable $now): array {
		if ($this->reports->kindOf(environment: $environment) === 'instance') {
			$this->backups->accept(environment: $environment, backup: $param('backup'), now: $now);
			return ['reportedAt' => $now->format(DATE_ATOM)];
		}

		$fields = $this->reports->accept(
			environment: $environment,
			nextcloudVersion: $param('nextcloudVersion'),
			apps: $param('apps'),
			now: $now
		);
		return ['reportedAt' => $fields['lastReportedAt']];
	}//end store()

	/**
	 * An answer that does not throttle.
	 *
	 * @param int                  $status The HTTP status.
	 * @param array<string, mixed> $body   The body.
	 *
	 * @return array{status: int, body: array<string, mixed>, throttle: bool} The answer.
	 */
	private function answer(int $status, array $body): array {
		return ['status' => $status, 'body' => $body, 'throttle' => false];
	}//end answer()
}//end class
