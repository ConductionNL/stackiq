<?php

/**
 * Unit tests for the ShapesGebruikRows trait: the pure row, page and log-context shaping.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service\AangebodenGebruik
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\AangebodenGebruik;

use OCA\Stackiq\Service\AangebodenGebruik\ShapesGebruikRows;
use PHPUnit\Framework\TestCase;

/**
 * Tests the shaping steps of the aangeboden-gebruik listings.
 */
class ShapesGebruikRowsTest extends TestCase {

	/**
	 * The trait's private methods, reached through public wrappers.
	 *
	 * @return object The host.
	 */
	private function host(): object {
		return new class {
			use ShapesGebruikRows;

			public function row(mixed $usage, mixed $schemaId): array {
				return $this->participantRow(usage: $usage, schemaId: $schemaId);
			}

			public function context(array $request, array $parties): array {
				return $this->partyLogContext(request: $request, parties: $parties);
			}

			public function pages(int $total, array $window): array {
				return $this->afnemerPages(totalFiltered: $total, window: $window);
			}

			public function links(array $result, array $window): array {
				return $this->withAfnemerPageLinks(searchResult: $result, window: $window);
			}
		};
	}//end host()

	public function testParticipantRowTagsAnArrayWithFilterTypeAndSchema(): void {
		$row = $this->host()->row(['id' => 'g1'], 12);

		$this->assertSame(['id' => 'g1', '_filter_type' => 'participants', '_schema_id' => 12], $row);
	}//end testParticipantRowTagsAnArrayWithFilterTypeAndSchema()

	public function testParticipantRowSerialisesAnEntity(): void {
		$entity = new class implements \JsonSerializable {
			public function jsonSerialize(): array {
				return ['id' => 'g2'];
			}
		};

		$row = $this->host()->row($entity, 'schema-a');

		$this->assertSame('g2', $row['id']);
		$this->assertSame('participants', $row['_filter_type']);
		$this->assertSame('schema-a', $row['_schema_id']);
	}//end testParticipantRowSerialisesAnEntity()

	public function testPartyLogContextNamesObjectOrganisationAndParties(): void {
		$context = $this->host()->context(
			['gebruikId' => 'g1', 'currentOrg' => 'org-1'],
			['isConsumer' => true, 'isProvider' => false, 'consumerId' => 'c1', 'providerId' => 'p1']
		);

		$this->assertSame(
			[
				'gebruik_id' => 'g1',
				'organisation' => 'org-1',
				'is_afnemer' => true,
				'is_aanbieder' => false,
				'afnemer_id' => 'c1',
				'aanbieder_id' => 'p1',
			],
			$context
		);
	}//end testPartyLogContextNamesObjectOrganisationAndParties()

	public function testPagesRoundUpTheTotalOverTheLimit(): void {
		$pages = $this->host()->pages(25, ['limit' => 10, 'page' => 2, 'offset' => 0]);

		$this->assertSame(['pages' => 3, 'page' => 2], $pages);
	}//end testPagesRoundUpTheTotalOverTheLimit()

	public function testPagesWithoutALimitIsOnePage(): void {
		$pages = $this->host()->pages(500, ['limit' => 0, 'page' => 1, 'offset' => 0]);

		$this->assertSame(['pages' => 1, 'page' => 1], $pages);
	}//end testPagesWithoutALimitIsOnePage()

	public function testAnOffsetOverridesTheRequestedPage(): void {
		$pages = $this->host()->pages(100, ['limit' => 10, 'page' => 1, 'offset' => 30]);

		$this->assertSame(['pages' => 10, 'page' => 4], $pages);
	}//end testAnOffsetOverridesTheRequestedPage()

	public function testMiddlePageGetsNextAndPreviousLinks(): void {
		$result = $this->host()->links(['page' => 2, 'pages' => 3], ['limit' => 10, 'page' => 2, 'offset' => 0]);

		$base = '/index.php/apps/stackiq/api/aangeboden-gebruik/afnemer?_limit=10&_source=database&page=';
		$this->assertSame($base . '3', $result['next']);
		$this->assertSame($base . '1', $result['previous']);
	}//end testMiddlePageGetsNextAndPreviousLinks()

	public function testFirstAndLastPagesOmitTheMissingLink(): void {
		$first = $this->host()->links(['page' => 1, 'pages' => 2], ['limit' => 5, 'page' => 1, 'offset' => 0]);
		$last  = $this->host()->links(['page' => 2, 'pages' => 2], ['limit' => 5, 'page' => 2, 'offset' => 0]);

		$this->assertArrayHasKey('next', $first);
		$this->assertArrayNotHasKey('previous', $first);
		$this->assertArrayNotHasKey('next', $last);
		$this->assertArrayHasKey('previous', $last);
	}//end testFirstAndLastPagesOmitTheMissingLink()
}//end class
