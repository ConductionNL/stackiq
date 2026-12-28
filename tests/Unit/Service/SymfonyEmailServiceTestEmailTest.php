<?php

/**
 * Tests for SymfonyEmailService::sendTestEmail(): the address check, the
 * message it sends, a transport that fails, and the mailer it builds from
 * the stored settings.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/email-delivery/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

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
 * Pins what sendTestEmail() sends and answers.
 */
#[CoversClass(\OCA\Stackiq\Service\SymfonyEmailService::class)]
#[UsesClass(\OCA\Stackiq\Service\MailTransportFactory::class)]
final class SymfonyEmailServiceTestEmailTest extends TestCase {

	/**
	 * Every error logged, as [message, error].
	 *
	 * @var array<int, array{0: string, 1: mixed}>
	 */
	private array $errors = [];

	/**
	 * Build the service over these stored settings.
	 *
	 * @param array<string, mixed> $settings The stored email settings.
	 *
	 * @return SymfonyEmailService
	 */
	private function service(array $settings): SymfonyEmailService {
		$emailSettings = $this->createMock(EmailSettings::class);
		$emailSettings->method('getEmailSettings')->willReturn($settings);

		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('error')->willReturnCallback(
			function (string $message, array $context = []): void {
				$this->errors[] = [$message, $context['error'] ?? null];
			}
		);

		return new SymfonyEmailService($this->createMock(IAppConfig::class), $logger, $emailSettings);
	}//end service()

	/**
	 * A transport that records what it sends, or fails every send.
	 *
	 * @param boolean $fail Whether every send throws.
	 *
	 * @return TransportInterface&\stdClass
	 */
	private function transport(bool $fail = false): TransportInterface {
		return new class ($fail) implements TransportInterface {
			/**
			 * The messages sent.
			 *
			 * @var array<int, RawMessage>
			 */
			public array $sent = [];

			/**
			 * Constructor.
			 *
			 * @param boolean $fail Whether every send throws.
			 */
			public function __construct(private readonly bool $fail) {
			}

			/**
			 * Record or fail one send.
			 *
			 * @param RawMessage    $message  The message.
			 * @param Envelope|null $envelope The envelope.
			 *
			 * @return SentMessage|null
			 */
			public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage {
				if ($this->fail === true) {
					throw new \RuntimeException('transport down');
				}

				$this->sent[] = $message;
				return null;
			}

			/**
			 * The transport's name.
			 *
			 * @return string
			 */
			public function __toString(): string {
				return 'recording://';
			}
		};
	}//end transport()

	/**
	 * Give the service a mailer over this transport.
	 *
	 * @param SymfonyEmailService $service   The service.
	 * @param TransportInterface  $transport The transport.
	 *
	 * @return void
	 */
	private function useTransport(SymfonyEmailService $service, TransportInterface $transport): void {
		(new \ReflectionProperty(SymfonyEmailService::class, 'mailer'))->setValue($service, new Mailer($transport));
	}//end useTransport()

	/**
	 * An invalid address is refused and logged without sending.
	 *
	 * @return void
	 */
	public function testAnInvalidAddressIsRefusedWithoutSending(): void {
		$service = $this->service(['transportType' => 'smtp']);
		$transport = $this->transport();
		$this->useTransport($service, $transport);

		$this->assertFalse($service->sendTestEmail('not-an-address'));
		$this->assertSame([], $transport->sent);
		$this->assertSame([['Invalid test email address', null]], $this->errors);
	}//end testAnInvalidAddressIsRefusedWithoutSending()

	/**
	 * A valid address gets the test message, naming the transport type.
	 *
	 * @return void
	 */
	public function testAValidAddressGetsTheTestMessageNamingTheTransport(): void {
		$service = $this->service(['transportType' => 'sendgrid', 'senderEmail' => 'noreply@example.org', 'senderName' => 'Catalogus']);
		$transport = $this->transport();
		$this->useTransport($service, $transport);

		$this->assertTrue($service->sendTestEmail('beheer@example.org'));

		$this->assertCount(1, $transport->sent);
		$email = $transport->sent[0];
		$this->assertInstanceOf(Email::class, $email);
		$this->assertSame('Software Catalogus - Test Email (Symfony Mailer)', $email->getSubject());
		$this->assertSame('beheer@example.org', $email->getTo()[0]->getAddress());
		$this->assertSame('Test Recipient', $email->getTo()[0]->getName());
		$this->assertSame('noreply@example.org', $email->getFrom()[0]->getAddress());
		$this->assertStringContainsString('sendgrid', (string)$email->getHtmlBody());
		$this->assertStringContainsString('(SendGrid)', (string)$email->getHtmlBody());
		$this->assertSame([], $this->errors);
	}//end testAValidAddressGetsTheTestMessageNamingTheTransport()

	/**
	 * An unknown transport type is named Unknown in the message.
	 *
	 * @return void
	 */
	public function testAnUnknownTransportTypeIsNamedUnknown(): void {
		$service = $this->service(['transportType' => 'carrier-pigeon']);
		$transport = $this->transport();
		$this->useTransport($service, $transport);

		$this->assertTrue($service->sendTestEmail('beheer@example.org'));
		$this->assertStringContainsString('(Unknown)', (string)$transport->sent[0]->getHtmlBody());
	}//end testAnUnknownTransportTypeIsNamedUnknown()

	/**
	 * A transport that fails answers false and logs both the send and the test.
	 *
	 * @return void
	 */
	public function testAFailingTransportAnswersFalseAndIsLogged(): void {
		$service = $this->service(['transportType' => 'smtp']);
		$this->useTransport($service, $this->transport(fail: true));

		$this->assertFalse($service->sendTestEmail('beheer@example.org'));
		$this->assertSame(
			[['Failed to send email using Symfony Mailer', 'transport down'], ['Test email failed', 'transport down']],
			$this->errors
		);
	}//end testAFailingTransportAnswersFalseAndIsLogged()

	/**
	 * Without a mailer yet, one is built from the stored settings (here the null transport).
	 *
	 * @return void
	 */
	public function testTheMailerIsBuiltFromTheStoredSettings(): void {
		$service = $this->service(['transportType' => 'null']);

		$this->assertTrue($service->sendTestEmail('beheer@example.org'));
		$this->assertInstanceOf(Mailer::class, (new \ReflectionProperty(SymfonyEmailService::class, 'mailer'))->getValue($service));
		$this->assertSame([], $this->errors);
	}//end testTheMailerIsBuiltFromTheStoredSettings()
}//end class
