<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\LegacyCatalogue;

use OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueMatcher;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * An organisation known only by its KvK number.
 */
#[CoversClass(\OCA\Stackiq\Service\LegacyCatalogue\LegacyCatalogueMatcher::class)]
final class LegacyCatalogueMatcherCoverageTest extends TestCase {

	/**
	 * A nameless organisation still matches by KvK number, and never by an empty name.
	 *
	 * @return void
	 */
	public function testANamelessOrganisationMatchesByKvkOnly(): void {
		$matcher = new LegacyCatalogueMatcher(
			organisations: [['id' => 'org-kvk', 'registrationNumber' => '1234 5678', 'name' => '  ']],
			modules: [],
			versions: [],
		);

		self::assertSame(['decision' => LegacyCatalogueMatcher::MATCHED, 'id' => 'org-kvk'], $matcher->decide(['supplierKvk' => '12345678'])['supplier']);
		self::assertSame(['decision' => LegacyCatalogueMatcher::CREATE, 'id' => null], $matcher->decide(['supplierName' => '  '])['supplier']);
	}//end testANamelessOrganisationMatchesByKvkOnly()
}//end class
