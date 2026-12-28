<?php

/**
 * The sign-in and first-password links in stackiq's mails.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Portal\PortalSignIn;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\IAppConfig;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Mailer;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\RawMessage;

/**
 * Keeps every message it is asked to send.
 */
class SignInLinksRecordingTransport implements TransportInterface {

	/**
	 * The sent messages.
	 *
	 * @var list<RawMessage>
	 */
	public array $sent = [];

	/**
	 * Keep one message.
	 *
	 * @param RawMessage    $message  The message.
	 * @param Envelope|null $envelope The envelope.
	 *
	 * @return SentMessage|null
	 */
	public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage {
		$this->sent[] = $message;
		return null;
	}//end send()

	/**
	 * The transport's name.
	 *
	 * @return string
	 */
	public function __toString(): string {
		return 'recording://';
	}//end __toString()
}//end class

/**
 * A new contact's mail leads to the portal sign-in and Nextcloud's first-password form.
 *
 *
 * @spec openspec/specs/email-delivery/spec.md#requirement-a-new-contacts-mail-leads-to-the-portal-sign-in-and-a-first-password-req-012
 */
#[CoversClass(\OCA\Stackiq\Service\SymfonyEmailService::class)]
#[UsesClass(\OCA\Stackiq\Service\NoticeEmail::class)]
class SymfonyEmailSignInLinksTest extends TestCase {

	private const LOGIN = 'https://cloud.example/index.php/apps/portaliq/portal/api/session/nextcloud?portal=softwarecatalogus&x=1';

	/**
	 * The service with a recording transport and the given templates.
	 *
	 * @param SignInLinksRecordingTransport $transport The transport.
	 * @param array<string, string>         $templates Custom templates.
	 *
	 * @return SymfonyEmailService
	 */
	private function service(SignInLinksRecordingTransport $transport, array $templates = []): SymfonyEmailService {
		$settings = $this->createMock(originalClassName: EmailSettings::class);
		$settings->method('getEmailSettings')->willReturn(
			[
				'enabled' => true,
				'transportType' => 'null',
				'senderEmail' => 'sender@example.org',
				'senderName' => 'Sender',
				'organizationActivationEnabled' => true,
				'userCreationEnabled' => true,
				'templates' => $templates,
			]
		);
		$signIn = $this->createMock(originalClassName: PortalSignIn::class);
		$signIn->method('loginUrl')->willReturn(self::LOGIN);

		$service = new SymfonyEmailService(
			config: $this->createMock(originalClassName: IAppConfig::class),
			logger: $this->createMock(originalClassName: LoggerInterface::class),
			emailSettings: $settings,
			portalSignIn: $signIn
		);
		$mailer = new \ReflectionProperty(SymfonyEmailService::class, 'mailer');
		$mailer->setValue($service, new Mailer($transport));

		return $service;
	}//end service()

	/**
	 * The HTML body of the only sent message.
	 *
	 * @param SignInLinksRecordingTransport $transport The transport.
	 *
	 * @return string
	 */
	private static function body(SignInLinksRecordingTransport $transport): string {
		self::assertCount(expectedCount: 1, haystack: $transport->sent);
		$email = $transport->sent[0];
		self::assertInstanceOf(expected: Email::class, actual: $email);
		return (string)$email->getHtmlBody();
	}//end body()

	/**
	 * The default new-account mail carries both links, escaped for HTML.
	 *
	 * @return void
	 */
	public function testTheNewAccountMailCarriesBothLinks(): void {
		$transport = new SignInLinksRecordingTransport();
		$reset = 'https://cloud.example/index.php/lostpassword/reset/form/tok123/carla';

		$sent = $this->service(transport: $transport)->sendUserCreationEmail(
			['username' => 'carla', 'email' => 'carla@centric.example', 'displayName' => 'Carla', 'passwordResetUrl' => $reset],
			['name' => 'Centric']
		);

		self::assertTrue(condition: $sent);
		$body = self::body(transport: $transport);
		self::assertStringContainsString(needle: '<a href="' . $reset . '">', haystack: $body);
		self::assertStringContainsString(needle: '<a href="' . htmlspecialchars(self::LOGIN, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '">', haystack: $body);
		self::assertStringNotContainsString(needle: '{{', haystack: $body);
	}//end testTheNewAccountMailCarriesBothLinks()

	/**
	 * A template an administrator saved fills the same variables, and the activation mail its sign-in address.
	 *
	 * @return void
	 */
	public function testSavedTemplatesAndTheActivationMailAreFilled(): void {
		$transport = new SignInLinksRecordingTransport();
		$this->service(transport: $transport, templates: ['user_creation' => '<p>{{ password_reset_url }} | {{ login_url }}</p>'])->sendUserCreationEmail(
			['username' => 'carla', 'email' => 'carla@centric.example', 'passwordResetUrl' => 'https://cloud.example/r']
		);
		self::assertSame(
			expected: '<p>https://cloud.example/r | ' . htmlspecialchars(self::LOGIN, ENT_QUOTES | ENT_HTML5, 'UTF-8') . '</p>',
			actual: self::body(transport: $transport)
		);

		$transport = new SignInLinksRecordingTransport();
		$service = $this->service(transport: $transport);
		$service->sendOrganizationActivationEmail(['name' => 'Centric', 'e-mailadres' => 'info@centric.example']);
		$login = htmlspecialchars(self::LOGIN, ENT_QUOTES | ENT_HTML5, 'UTF-8');
		self::assertStringContainsString(needle: $login, haystack: self::body(transport: $transport));
	}//end testSavedTemplatesAndTheActivationMailAreFilled()
}//end class
