<?php

/**
 * ItsmSendFrom: the chosen lifecycle state, what is refused, and the states sent.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/platform-properties/spec.md#requirement-entries-go-to-outside-systems-only-from-a-chosen-lifecycle-state-req-plat-004
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Itsm;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Service\Itsm\ItsmSendFrom;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The send-from setting of the service desk exchange.
 */
#[CoversClass(ItsmSendFrom::class)]
final class ItsmSendFromTest extends TestCase {

	/**
	 * Build the class over an app config that holds the given stored value.
	 *
	 * @param string $stored The stored state.
	 *
	 * @return ItsmSendFrom The class under test.
	 */
	private function with(string $stored): ItsmSendFrom {
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueString')->willReturnCallback(
			static function (string $app, string $key, string $default) use ($stored): string {
				if ($app === AppIdentity::APP_ID && $key === ItsmSendFrom::KEY) {
					return $stored;
				}

				return $default;
			}
		);
		return new ItsmSendFrom($config);
	}

	/**
	 * A stored lifecycle state is the current one.
	 *
	 * @return void
	 */
	public function testCurrentIsTheStoredState(): void {
		$this->assertSame('Planned', $this->with('Planned')->current());
	}

	/**
	 * A stored value that is no longer a state reads as the default.
	 *
	 * @return void
	 */
	public function testCurrentFallsBackToTheDefaultForAnUnknownValue(): void {
		$this->assertSame(ItsmSendFrom::DEFAULT, $this->with('Retired')->current());
	}

	/**
	 * A valid state is stored and accepted.
	 *
	 * @return void
	 */
	public function testChooseStoresAValidState(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')
			->with(AppIdentity::APP_ID, ItsmSendFrom::KEY, 'Acquisition');

		$this->assertNull((new ItsmSendFrom($config))->choose('Acquisition'));
	}

	/**
	 * An empty choice stores the default.
	 *
	 * @return void
	 */
	public function testChooseStoresTheDefaultForAnEmptyChoice(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->once())->method('setValueString')
			->with(AppIdentity::APP_ID, ItsmSendFrom::KEY, ItsmSendFrom::DEFAULT);

		$this->assertNull((new ItsmSendFrom($config))->choose(''));
	}

	/**
	 * An unknown state is refused with a message naming the choices, and nothing is stored.
	 *
	 * @return void
	 */
	public function testChooseRefusesAnUnknownState(): void {
		$config = $this->createMock(IAppConfig::class);
		$config->expects($this->never())->method('setValueString');

		$message = (new ItsmSendFrom($config))->choose('Retired');

		$this->assertStringContainsString('Unknown lifecycle state "Retired"', (string) $message);
		$this->assertStringContainsString('Acquisition, Planned, In production, To be phased out, Phased out', (string) $message);
	}

	/**
	 * The sent states are the chosen one and every later one, in order.
	 *
	 * @return void
	 */
	public function testStatesStartAtTheChosenState(): void {
		$this->assertSame(['In production', 'To be phased out', 'Phased out'], $this->with('In production')->states());
		$this->assertSame(ItsmSendFrom::STATES, $this->with('Acquisition')->states());
		$this->assertSame(['Phased out'], $this->with('Phased out')->states());
	}
}
