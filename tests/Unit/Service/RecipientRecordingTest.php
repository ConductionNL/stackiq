<?php

/**
 * Unit tests for RecipientRecording.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Error;
use OCA\OpenRegister\Contract\ObjectEntityInterface;
use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\Stackiq\Service\RecipientRecording;
use PHPUnit\Framework\TestCase;

/**
 * A recipient recording starts empty and carries the window and object service it is given.
 *
 * @spec openspec/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-003-the-owners-of-every-usage-are-notified
 */
final class RecipientRecordingTest extends TestCase {

	/**
	 * Data and product id default to empty, so a half-built recording does not name a product.
	 *
	 * @return void
	 */
	public function testDataAndModuleIdStartEmpty(): void {
		$recording = new RecipientRecording();

		$this->assertSame(expected: [], actual: $recording->data);
		$this->assertSame(expected: '', actual: $recording->moduleId);
	}//end testDataAndModuleIdStartEmpty()

	/**
	 * Reading the window before it is set fails loudly instead of returning null.
	 *
	 * @return void
	 */
	public function testTheWindowMustBeSetBeforeItIsRead(): void {
		$recording = new RecipientRecording();

		$this->expectException(exception: Error::class);
		$this->expectExceptionMessage(message: 'must not be accessed before initialization');
		$recording->window;
	}//end testTheWindowMustBeSetBeforeItIsRead()

	/**
	 * The recording hands back the window, data, product id and object service it was filled with.
	 *
	 * @return void
	 */
	public function testItCarriesWhatItIsFilledWith(): void {
		$window  = $this->createMock(originalClassName: ObjectEntityInterface::class);
		$service = $this->createMock(originalClassName: ObjectServiceInterface::class);

		$recording                = new RecipientRecording();
		$recording->window        = $window;
		$recording->data          = ['title' => 'Patch night'];
		$recording->moduleId      = 'module-1';
		$recording->objectService = $service;

		$this->assertSame(expected: $window, actual: $recording->window);
		$this->assertSame(expected: ['title' => 'Patch night'], actual: $recording->data);
		$this->assertSame(expected: 'module-1', actual: $recording->moduleId);
		$this->assertSame(expected: $service, actual: $recording->objectService);
	}//end testItCarriesWhatItIsFilledWith()
}//end class
