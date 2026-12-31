<?php

/**
 * PublicationAccessCheck Test
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Controller
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/open-data-publishing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * phpcs:disable CustomSniffs.Functions.NamedParameters
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Controller;

use Error;
use OCA\Stackiq\Controller\PublicationAccessCheck;
use OCP\IUser;
use PHPUnit\Framework\TestCase;

/**
 * The entry a publish check names is fixed at construction; the caller and data come in later.
 */
final class PublicationAccessCheckTest extends TestCase {

	/**
	 * A new check names its entry and has no caller and no data yet.
	 *
	 * @return void
	 */
	public function testANewCheckNamesTheEntryAndHasNoCaller(): void {
		$check = new PublicationAccessCheck(objectType: 'module', uuid: 'abc-123');

		$this->assertSame('module', $check->objectType);
		$this->assertSame('abc-123', $check->uuid);
		$this->assertNull($check->user);
		$this->assertSame([], $check->data);
	}//end testANewCheckNamesTheEntryAndHasNoCaller()

	/**
	 * The caller and the resolved data can be set after construction.
	 *
	 * @return void
	 */
	public function testTheCallerAndDataAreSetAfterwards(): void {
		$user = $this->createMock(IUser::class);
		$check = new PublicationAccessCheck(objectType: 'application', uuid: 'u-1');
		$check->user = $user;
		$check->data = ['status' => 'published'];

		$this->assertSame($user, $check->user);
		$this->assertSame(['status' => 'published'], $check->data);
	}//end testTheCallerAndDataAreSetAfterwards()

	/**
	 * The entry cannot be swapped under a running check.
	 *
	 * @return void
	 */
	public function testTheEntryIsReadOnly(): void {
		$check = new PublicationAccessCheck(objectType: 'module', uuid: 'abc-123');

		$this->expectException(Error::class);
		$check->uuid = 'other';
	}//end testTheEntryIsReadOnly()
}//end class
