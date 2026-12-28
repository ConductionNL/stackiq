<?php

/**
 * Tests for AppConfigJson: one JSON object under one lazy app config key.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\AppConfigJson;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Pins how AppConfigJson writes and reads its value.
 */
#[CoversClass(\OCA\Stackiq\Service\AppConfigJson::class)]
final class AppConfigJsonTest extends TestCase {

	/**
	 * A store whose config answers this raw string.
	 *
	 * @param string $raw The stored string.
	 *
	 * @return AppConfigJson
	 */
	private function storeReading(string $raw): AppConfigJson {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('getValueString')
			->with('stackiq', 'report_key', '', true)
			->willReturn($raw);

		return new AppConfigJson(config: $config, key: 'report_key');
	}//end storeReading()

	/**
	 * Write stores the value as unescaped JSON, lazily, under the key.
	 *
	 * @return void
	 */
	public function testWriteStoresTheValueAsLazyJsonUnderTheKey(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')
			->with('stackiq', 'report_key', '{"title":"Één overzicht","count":3}', true)
			->willReturn(true);

		(new AppConfigJson(config: $config, key: 'report_key'))->write(value: ['title' => 'Één overzicht', 'count' => 3]);
	}//end testWriteStoresTheValueAsLazyJsonUnderTheKey()

	/**
	 * A stored JSON object comes back as an array.
	 *
	 * @return void
	 */
	public function testReadReturnsTheStoredObject(): void {
		$this->assertSame(['count' => 3, 'names' => ['a', 'b']], $this->storeReading('{"count":3,"names":["a","b"]}')->read());
	}//end testReadReturnsTheStoredObject()

	/**
	 * Nothing stored reads as null.
	 *
	 * @return void
	 */
	public function testReadReturnsNullWhenNothingIsStored(): void {
		$this->assertNull($this->storeReading('')->read());
	}//end testReadReturnsNullWhenNothingIsStored()

	/**
	 * A broken JSON string reads as null instead of throwing.
	 *
	 * @return void
	 */
	public function testReadReturnsNullForBrokenJson(): void {
		$this->assertNull($this->storeReading('{"count":')->read());
	}//end testReadReturnsNullForBrokenJson()

	/**
	 * A JSON scalar is not an object and reads as null.
	 *
	 * @return void
	 */
	public function testReadReturnsNullForAScalar(): void {
		$this->assertNull($this->storeReading('42')->read());
	}//end testReadReturnsNullForAScalar()
}//end class
