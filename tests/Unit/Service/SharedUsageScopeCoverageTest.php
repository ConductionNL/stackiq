<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\SharedUsageScope;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;

/**
 * Malformed rows and id-less usages in the shared-usage merge and connections.
 */
#[CoversClass(\OCA\Stackiq\Service\SharedUsageScope::class)]
#[UsesClass(\OCA\Stackiq\Service\RelationRefs::class)]
final class SharedUsageScopeCoverageTest extends TestCase {

	/**
	 * A non-array own row is kept but not indexed; shared usages without an id are always added.
	 *
	 * @return void
	 */
	public function testMergeKeepsJunkRowsAndAddsIdlessSharedUsages(): void {
		$merged = SharedUsageScope::merge(
			['results' => ['junk', ['id' => 'u-1']], 'total' => 2],
			[['id' => 'u-1'], ['name' => 'no id'], ['id' => ''], ['id' => ''], ['id' => 'u-2']]
		);

		self::assertSame(['junk', ['id' => 'u-1'], ['name' => 'no id'], ['id' => ''], ['id' => ''], ['id' => 'u-2']], $merged['results']);
		self::assertSame(6, $merged['total']);
	}//end testMergeKeepsJunkRowsAndAddsIdlessSharedUsages()

	/**
	 * A non-array usage contributes no connection.
	 *
	 * @return void
	 */
	public function testConnectionsSkipNonArrayUsages(): void {
		$connections = SharedUsageScope::connections(
			['junk', ['id' => 'u-1', 'consumer' => 'org-a', 'participants' => ['org-b'], 'koppelingen' => ['k-1']]],
			'org-b'
		);

		self::assertSame(['k-1' => ['sharedWith' => ['org-a'], 'usages' => ['u-1']]], $connections);
	}//end testConnectionsSkipNonArrayUsages()
}//end class
