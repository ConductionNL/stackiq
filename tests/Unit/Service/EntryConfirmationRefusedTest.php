<?php

/**
 * Tests for EntryConfirmationRefused.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\EntryConfirmationRefused;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * A refused confirmation carries its reason, its HTTP status and the text the user reads.
 *
 * @spec openspec/changes/archive/2026-11-25-landscape-completeness-score/specs/catalogue-data-quality/spec.md#requirement-req-cdq-002-a-user-confirms-an-entry-is-current-and-its-freshness-resets
 */
#[CoversClass(EntryConfirmationRefused::class)]
class EntryConfirmationRefusedTest extends TestCase {
	/**
	 * The refusal keeps the reason, the status and the message it was thrown with.
	 *
	 * @return void
	 */
	public function testTheRefusalCarriesReasonStatusAndMessage(): void {
		$refusal = new EntryConfirmationRefused(reason: 'not-found', status: 404, message: 'This entry does not exist.');

		$this->assertSame(expected: 'not-found', actual: $refusal->reason);
		$this->assertSame(expected: 404, actual: $refusal->status);
		$this->assertSame(expected: 'This entry does not exist.', actual: $refusal->getMessage());
		$this->assertInstanceOf(expected: RuntimeException::class, actual: $refusal);
	}//end testTheRefusalCarriesReasonStatusAndMessage()

	/**
	 * Without a message the refusal still names its reason and status, with an empty text.
	 *
	 * @return void
	 */
	public function testTheMessageIsOptional(): void {
		$refusal = new EntryConfirmationRefused(reason: 'forbidden', status: 403);

		$this->assertSame(expected: '', actual: $refusal->getMessage());
		$this->assertSame(expected: 403, actual: $refusal->status);
	}//end testTheMessageIsOptional()

	/**
	 * A caller catches it as the refusal and answers with its status.
	 *
	 * @return void
	 */
	public function testItIsThrownAndCaughtWithItsStatus(): void {
		try {
			throw new EntryConfirmationRefused(reason: 'conflict', status: 409, message: 'Already confirmed.');
		} catch (EntryConfirmationRefused $refusal) {
			$this->assertSame(expected: [409, 'conflict'], actual: [$refusal->status, $refusal->reason]);
			return;
		}
	}//end testItIsThrownAndCaughtWithItsStatus()
}//end class
