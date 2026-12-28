<?php

/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * The recipient of a notice when the data has no direct e-mail address.
 */
#[CoversClass(\OCA\Stackiq\Service\SymfonyEmailService::class)]
final class SymfonyEmailServiceRecipientCoverageTest extends TestCase {
	/**
	 * Resolve the recipient of the data through the private helper.
	 *
	 * @param array $data The organisation or user data.
	 *
	 * @return string|null
	 */
	private function recipient(array $data): ?string {
		$settings = $this->createMock(EmailSettings::class);
		$settings->method('getEmailSettings')->willReturn([]);

		$service = new SymfonyEmailService(
			$this->createMock(IAppConfig::class),
			$this->createMock(LoggerInterface::class),
			$settings,
		);

		$method = new \ReflectionMethod($service, 'getRecipientEmail');
		return $method->invoke($service, $data);
	}//end recipient()

	/**
	 * Data without an address and without contact persons has no recipient.
	 *
	 * @return void
	 */
	public function testDataWithoutAddressOrContactsHasNoRecipient(): void {
		self::assertNull($this->recipient(['naam' => 'Gemeente Voorbeeld']));
		self::assertNull($this->recipient(['naam' => 'Gemeente Voorbeeld', 'contactpersonen' => 'not-a-list']));
	}//end testDataWithoutAddressOrContactsHasNoRecipient()

	/**
	 * Contact persons without an address leave the notice without a recipient.
	 *
	 * @return void
	 */
	public function testContactPersonsWithoutAddressHaveNoRecipient(): void {
		$data = ['contactpersonen' => [['naam' => 'Jan'], 'loose-string', ['e-mailadres' => '']]];

		self::assertNull($this->recipient($data));
	}//end testContactPersonsWithoutAddressHaveNoRecipient()

	/**
	 * The first contact person with an address is the recipient.
	 *
	 * @return void
	 */
	public function testFirstContactPersonWithAddressIsTheRecipient(): void {
		$data = ['contactpersonen' => [['naam' => 'Jan'], ['e-mailadres' => 'piet@example.nl'], ['e-mailadres' => 'klaas@example.nl']]];

		self::assertSame('piet@example.nl', $this->recipient($data));
	}//end testFirstContactPersonWithAddressIsTheRecipient()
}//end class
