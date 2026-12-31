<?php

/**
 * Unit tests for NoticeEmail: who a notice is addressed to and what its template receives.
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
 *
 * @spec openspec/specs/email-delivery/spec.md
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use Exception;
use OCA\Stackiq\Service\NoticeEmail;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A notice without an address is refused with a warning, and the template data names the recipient.
 */
#[CoversClass(NoticeEmail::class)]
class NoticeEmailTest extends TestCase {

	private const NOTICE = [
		'messagePrefix' => 'NoticeTest',
		'sendingKind' => 'welcome',
		'template' => 'welcome-user',
		'beoordeling' => 'pending',
	];

	/**
	 * An organisation without an email address is not sent to, and a warning says so.
	 *
	 * @return void
	 */
	public function testOrganizationWithoutEmailIsRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('NoticeTest: Cannot send without valid email address');
		$email = new NoticeEmail(notice: self::NOTICE, data: ['type' => 'Gemeente']);

		$this->assertFalse($email->addressOrganization($logger, null));
		$this->assertSame('', $email->recipientEmail);
	}//end testOrganizationWithoutEmailIsRefused()

	/**
	 * An organisation with an address records the recipient and the log and sending context.
	 *
	 * @return void
	 */
	public function testOrganizationWithEmailIsAddressed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$email = new NoticeEmail(notice: self::NOTICE, data: []);
		$email->recipientName = 'Gemeente Zuiddrecht';

		$this->assertTrue($email->addressOrganization($logger, 'info@zuiddrecht.example'));
		$this->assertSame('info@zuiddrecht.example', $email->recipientEmail);
		$this->assertSame(
			['organizationName' => 'Gemeente Zuiddrecht', 'recipientEmail' => 'info@zuiddrecht.example'],
			$email->sendingContext
		);
	}//end testOrganizationWithEmailIsAddressed()

	/**
	 * The organisation template data falls back to the notice rating and a default type.
	 *
	 * @return void
	 */
	public function testOrganizationTemplateDataDefaults(): void {
		$email = new NoticeEmail(notice: self::NOTICE, data: []);
		$email->recipientName = 'Acme';

		$this->assertSame(
			['organization' => ['name' => 'Acme', 'beoordeling' => 'pending', 'type' => 'Organisatie', 'website' => '']],
			$email->organizationTemplateData()
		);

		$given = new NoticeEmail(notice: self::NOTICE, data: ['beoordeling' => 'approved', 'type' => 'Leverancier', 'website' => 'https://acme.example']);
		$data = $given->organizationTemplateData()['organization'];
		$this->assertSame('approved', $data['beoordeling']);
		$this->assertSame('Leverancier', $data['type']);
		$this->assertSame('https://acme.example', $data['website']);
	}//end testOrganizationTemplateDataDefaults()

	/**
	 * A user without an email address is refused with a warning.
	 *
	 * @return void
	 */
	public function testUserWithoutEmailIsRefused(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('NoticeTest: Cannot send without email address');
		$email = new NoticeEmail(notice: self::NOTICE, data: ['name' => 'Sam']);

		$this->assertFalse($email->addressUser($logger));
	}//end testUserWithoutEmailIsRefused()

	/**
	 * A user is addressed by name, or by first and last name when there is no name, and the template data is described.
	 *
	 * @return void
	 */
	public function testUserIsAddressedAndDescribed(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$email = new NoticeEmail(notice: self::NOTICE, data: ['voornaam' => 'Sam', 'achternaam' => 'Jansen', 'email' => 'sam@example.org', 'role' => 'admin']);
		$email->organizationName = 'Acme';

		$this->assertTrue($email->addressUser($logger));
		$this->assertSame('sam@example.org', $email->recipientEmail);
		$this->assertSame(['userName' => 'Sam Jansen', 'userEmail' => 'sam@example.org'], $email->logContext);
		$this->assertSame('Acme', $email->sendingContext['organizationName']);

		$email->describeUserNotice();
		$this->assertSame('Sam Jansen', $email->recipientName);
		$this->assertSame(
			[
				'user' => ['name' => 'Sam Jansen', 'email' => 'sam@example.org', 'role' => 'admin'],
				'organization' => ['name' => 'Acme'],
			],
			$email->templateData
		);
	}//end testUserIsAddressedAndDescribed()

	/**
	 * A user with no name at all is called "Gebruiker" in the notice.
	 *
	 * @return void
	 */
	public function testNamelessUserIsCalledGebruiker(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$email = new NoticeEmail(notice: self::NOTICE, data: ['email' => 'x@example.org']);
		$email->addressUser($logger);
		$email->describeUserNotice();

		$this->assertSame('Gebruiker', $email->recipientName);
		$this->assertSame('', $email->templateData['user']['role']);
	}//end testNamelessUserIsCalledGebruiker()

	/**
	 * Sending is logged with the kind of notice and the transport; a failure logs the template and the error.
	 *
	 * @return void
	 */
	public function testSendingAndFailureAreLogged(): void {
		$email = new NoticeEmail(notice: self::NOTICE, data: ['email' => 'x@example.org']);
		$email->recipientEmail = 'x@example.org';
		$email->sendingContext = ['userName' => 'X'];

		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('info')
			->with('NoticeTest: Sending welcome email', ['userName' => 'X', 'transportType' => 'smtp']);
		$email->logSending($logger, ['transportType' => 'smtp']);

		$failed = $this->createMock(LoggerInterface::class);
		$failed->expects($this->once())->method('error')->with(
			'Failed to send templated email',
			$this->callback(static fn (array $c): bool => $c['recipient'] === 'x@example.org' && $c['template'] === 'welcome-user' && $c['error'] === 'boom')
		);
		$email->logTemplatedFailure($failed, new Exception('boom'));
	}//end testSendingAndFailureAreLogged()
}//end class
