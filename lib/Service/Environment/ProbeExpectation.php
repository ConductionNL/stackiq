<?php

/**
 * Stackiq probe expectation.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

/**
 * What a probe answer means for the workplace check (design D2): ok when every
 * expectation holds, warning when a status.php answers maintenance on, failed
 * otherwise, with a text naming the first expectation that failed. Pure: the
 * runner does the HTTP call and hands the answer in.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeExpectation {

	/**
	 * The status code a probe expects when it names none.
	 */
	public const DEFAULT_STATUS = 200;

	/**
	 * The expectation a probe holds once its defaults are filled in.
	 *
	 * A URL ending in /status.php expects Nextcloud's own answer: installed
	 * true and maintenance false (REQ-EUP-001).
	 *
	 * @param string               $url    The probe URL.
	 * @param array<string, mixed> $expect The expectation as stored, possibly empty.
	 *
	 * @return array{status: int, keyword: string|null, json: array{path: string, equals: mixed}|null, nextcloud: bool}
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-001-an-environment-can-carry-one-http-probe
	 */
	public function resolve(string $url, array $expect): array {
		$json    = $this->jsonExpectation(expect: $expect);
		$keyword = null;
		if (is_string($expect['keyword'] ?? null) === true && $expect['keyword'] !== '') {
			$keyword = $expect['keyword'];
		}

		$path = (string) parse_url($url, PHP_URL_PATH);

		return [
			'status'    => (int) ($expect['status'] ?? self::DEFAULT_STATUS),
			'keyword'   => $keyword,
			'json'      => $json,
			'nextcloud' => (str_ends_with($path, '/status.php') === true && $json === null),
		];
	}//end resolve()

	/**
	 * The JSON path expectation of a probe, or null when it names no path.
	 *
	 * @param array<string, mixed> $expect The probe's expectation.
	 *
	 * @return array{path: string, equals: mixed}|null The JSON expectation.
	 */
	private function jsonExpectation(array $expect): ?array {
		if (is_array($expect['json'] ?? null) === true && is_string($expect['json']['path'] ?? null) === true) {
			return ['path' => $expect['json']['path'], 'equals' => ($expect['json']['equals'] ?? null)];
		}

		return null;
	}//end jsonExpectation()

	/**
	 * Judge one answer against the resolved expectation.
	 *
	 * @param array<string, mixed> $expect The expectation as resolve() returns it.
	 * @param int|null             $status The HTTP status, null when no answer came.
	 * @param string               $body   The response body.
	 * @param string|null          $error  Why no answer came (timeout, connection), if so.
	 *
	 * @return array{state: string, text: string}
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	public function judge(array $expect, ?int $status, string $body, ?string $error = null): array {
		$refusal = $this->refusal(expect: $expect, answer: ['status' => $status, 'body' => $body, 'error' => $error]);
		if ($refusal !== null) {
			return $refusal;
		}

		$verdict = $this->bodyVerdict(expect: $expect, body: $body);
		if ($verdict['state'] === 'ok') {
			$verdict['text'] = 'HTTP ' . $status;
		}

		return $verdict;
	}//end judge()

	/**
	 * The verdict on the body: the Nextcloud status check, the JSON value check, or ok when neither is expected.
	 *
	 * @param array<string, mixed> $expect The expectation as resolve() returns it.
	 * @param string               $body   The body.
	 *
	 * @return array{state: string, text: string} The verdict.
	 */
	private function bodyVerdict(array $expect, string $body): array {
		if ($expect['nextcloud'] === true) {
			return $this->nextcloud(body: $body);
		}

		if ($expect['json'] !== null) {
			return $this->jsonValue(body: $body, json: $expect['json']);
		}

		return ['state' => 'ok', 'text' => ''];
	}//end bodyVerdict()

	/**
	 * The failed verdict when there is no answer, the status is wrong or the keyword is missing.
	 *
	 * @param array<string, mixed> $expect The expectation as resolve() returns it.
	 * @param array{status: int|null, body: string, error: string|null} $answer The status (null when none came), the body and the error.
	 *
	 * @return array{state: string, text: string}|null The failure, or null when the answer passes these checks.
	 */
	private function refusal(array $expect, array $answer): ?array {
		['status' => $status, 'body' => $body, 'error' => $error] = $answer;
		if ($status === null) {
			return ['state' => 'failed', 'text' => ($error ?? 'no answer')];
		}

		if ($status !== $expect['status']) {
			return ['state' => 'failed', 'text' => 'HTTP ' . $status];
		}

		if (self::keywordMissing(expect: $expect, body: $body) === true) {
			return ['state' => 'failed', 'text' => "keyword '" . $expect['keyword'] . "' missing"];
		}

		return null;
	}//end refusal()

	/**
	 * Whether the expected keyword is set and missing from the body.
	 *
	 * @param array<string, mixed> $expect The expectation as resolve() returns it.
	 * @param string               $body   The body.
	 *
	 * @return bool True when the keyword is missing.
	 */
	private static function keywordMissing(array $expect, string $body): bool {
		return $expect['keyword'] !== null && str_contains($body, $expect['keyword']) === false;
	}//end keywordMissing()

	/**
	 * Judge a Nextcloud status.php answer.
	 *
	 * @param string $body The response body.
	 *
	 * @return array{state: string, text: string}
	 */
	private function nextcloud(string $body): array {
		$data = json_decode($body, true);
		if (is_array($data) === false) {
			return ['state' => 'failed', 'text' => 'status.php is not JSON'];
		}

		if (($data['installed'] ?? null) !== true) {
			return ['state' => 'failed', 'text' => 'not installed'];
		}

		if (($data['maintenance'] ?? null) === true) {
			return ['state' => 'warning', 'text' => 'maintenance on'];
		}

		return ['state' => 'ok', 'text' => ''];
	}//end nextcloud()

	/**
	 * Judge one value of a JSON answer, found by a dotted path.
	 *
	 * @param string                             $body The response body.
	 * @param array{path: string, equals: mixed} $json The dotted path (e.g. `status.database`) and the value it must have.
	 *
	 * @return array{state: string, text: string}
	 */
	private function jsonValue(string $body, array $json): array {
		['path' => $path, 'equals' => $equals] = $json;
		$value = json_decode($body, true);
		foreach (explode('.', $path) as $key) {
			if (is_array($value) === false || array_key_exists($key, $value) === false) {
				return ['state' => 'failed', 'text' => $path . ' missing'];
			}

			$value = $value[$key];
		}

		if ($value !== $equals) {
			return ['state' => 'failed', 'text' => $path . ' is ' . json_encode($value)];
		}

		return ['state' => 'ok', 'text' => ''];
	}//end jsonValue()
}//end class
