<?php

/**
 * Text helpers for the connection reports sent to integriq.
 *
 * A reason is cut to REASON_LIMIT characters, and a peer URL is reduced to its
 * host, so a message never carries a path, a query or credentials. Pure.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 * @author   Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Shortens what a connection report says.
 *
 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
 */
final class ReportText {

	/**
	 * The longest reason a report carries.
	 *
	 * @var integer
	 */
	public const REASON_LIMIT = ConnectionReportService::REASON_LIMIT;

	/**
	 * A reason cut to REASON_LIMIT characters.
	 *
	 * @param string $text The reason.
	 *
	 * @return string The reason, cut and trimmed.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	public function shorten(string $text): string {
		$text = trim($text);
		if (mb_strlen($text) <= self::REASON_LIMIT) {
			return $text;
		}

		return rtrim(mb_substr($text, 0, self::REASON_LIMIT)) . '...';
	}//end shorten()

	/**
	 * The host of a peer URL, so a message never carries its path, query or credentials.
	 *
	 * @param string $url The peer URL.
	 *
	 * @return string The host, or "A peer" when the URL has none.
	 *
	 * @spec openspec/changes/adopt-connection-registry/specs/admin-integrations/spec.md#requirement-req-stackiq-conn-002-a-save-asks-integriq-to-look-again-and-a-run-reports-what-it-met
	 */
	public function peerHost(string $url): string {
		$host = parse_url($url, PHP_URL_HOST);
		if (is_string($host) === false || $host === '') {
			return 'A peer';
		}

		return $host;
	}//end peerHost()
}//end class
