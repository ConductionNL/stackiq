<?php

/**
 * The pure shaping steps of the aangeboden-gebruik listings and acts: page numbers and links,
 * found rows and log context.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\AangebodenGebruik
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\AangebodenGebruik;

/**
 * Shapes the pages, rows and log context of {@see \OCA\Stackiq\Service\AangebodenGebruikService}.
 * Pure: no state, no services.
 */
trait ShapesGebruikRows {

	/**
	 * One found gebruik as a row, tagged with the filter type and the schema it was found in.
	 *
	 * @param mixed $usage    The found object, an array or a serialisable entity.
	 * @param mixed $schemaId The schema it was found in.
	 *
	 * @return array The row.
	 */
	private function participantRow(mixed $usage, mixed $schemaId): array {
		$gebruikData = $usage;
		if (is_array(value: $usage) === false) {
			$gebruikData = $usage->jsonSerialize();
		}

		$gebruikData['_filter_type'] = 'participants';
		$gebruikData['_schema_id']   = $schemaId;
		return $gebruikData;
	}//end participantRow()

	/**
	 * What a log line about an act on a gebruik names: the object, the active organisation and its parties.
	 *
	 * @param array<string,mixed> $request The `gebruikId` and the active organisation (`currentOrg`).
	 * @param array<string,mixed> $parties Consumer and provider of the gebruik, as partiesOf() returns them.
	 *
	 * @return array<string,mixed> The log context.
	 */
	private function partyLogContext(array $request, array $parties): array {
		return [
			'gebruik_id' => $request['gebruikId'],
			'organisation' => $request['currentOrg'],
			'is_afnemer' => $parties['isConsumer'],
			'is_aanbieder' => $parties['isProvider'],
			'afnemer_id' => $parties['consumerId'],
			'aanbieder_id' => $parties['providerId'],
		];
	}//end partyLogContext()

	/**
	 * The number of pages and the current page of a filtered afnemer listing.
	 *
	 * @param int                                       $totalFiltered The number of filtered results.
	 * @param array{limit: int, page: int, offset: int} $window        The requested window.
	 *
	 * @return array{pages: int, page: int} The page count and the current page.
	 */
	private function afnemerPages(int $totalFiltered, array $window): array {
		$totalPages = 1;
		if ($window['limit'] > 0) {
			$totalPages = (int)ceil($totalFiltered / $window['limit']);
		}

		$currentPage = $window['page'];
		if ($window['offset'] > 0) {
			$currentPage = (int)floor($window['offset'] / max($window['limit'], 1)) + 1;
		}

		return ['pages' => $totalPages, 'page' => $currentPage];
	}//end afnemerPages()

	/**
	 * Add the next and previous links to a paginated afnemer listing.
	 *
	 * @param array                                     $searchResult The paginated result, with its `page` and `pages`.
	 * @param array{limit: int, page: int, offset: int} $window       The requested window.
	 *
	 * @return array The result with its links.
	 */
	private function withAfnemerPageLinks(array $searchResult, array $window): array {
		$base = "/index.php/apps/stackiq/api/aangeboden-gebruik/afnemer?_limit={$window['limit']}&_source=database&page=";
		if ($searchResult['page'] < $searchResult['pages']) {
			$searchResult['next'] = $base . ($searchResult['page'] + 1);
		}

		if ($searchResult['page'] > 1) {
			$searchResult['previous'] = $base . ($searchResult['page'] - 1);
		}

		return $searchResult;
	}//end withAfnemerPageLinks()
}//end trait
