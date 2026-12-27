<?php

/**
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 *
 * @category Test
 * @package  OCA\Stackiq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <dev@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://stackiq.app
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;

/**
 * The SMTP and Mailjet transports: what each one builds, what it refuses, and what it logs without the secrets.
 */
final class SettingsServiceMailTransportTest extends TestCase {

	/**
	 * Messages the logger received, as level and message.
	 *
	 * @var array<int, array{0: string, 1: string, 2: array}>
	 */
	private array $logged = [];

	/**
	 * Call a private transport method on a service whose logger records its lines.
	 *
	 * @param string $method   The private method.
	 * @param array  $settings The email settings.
	 *
	 * @return TransportInterface
	 */
	private function transport(string $method, array $settings): TransportInterface {
		$this->logged = [];
		$logger       = $this->createMock(LoggerInterface::class);
		foreach (['info', 'error'] as $level) {
			$logger->method($level)->willReturnCallback(
				function (string|\Stringable $message, array $context = []) use ($level): void {
					$this->logged[] = [$level, (string) $message, $context];
				}
			);
		}

		$service = new SettingsService(
			$this->createMock(CatalogueLocator::class),
			$this->createMock(IAppConfig::class),
			$this->createMock(IRequest::class),
			$this->createMock(RoleGroupSettings::class),
			$this->createMock(ContainerInterface::class),
			$this->createMock(IAppManager::class),
			$logger,
			$this->createMock(IGroupManager::class),
			$this->createMock(IL10N::class),
			$this->createMock(EmailSettings::class)
		);

		return (new \ReflectionMethod(SettingsService::class, $method))->invoke($service, $settings);
	}//end transport()

	/**
	 * An SMTP transport is built from the settings and logs a DSN without the credentials.
	 *
	 * @return void
	 */
	public function testAnSmtpTransportIsBuiltAndItsDsnIsLoggedWithoutCredentials(): void {
		$transport = $this->transport(
			method: 'createSmtpTransport',
			settings: ['smtpHost' => 'mail.example.org', 'smtpPort' => 2525, 'smtpEncryption' => 'none', 'smtpUsername' => 'user', 'smtpPassword' => 's3cret']
		);

		$this->assertStringContainsString('mail.example.org:2525', (string) $transport);

		$lines = array_column($this->logged, 1);
		$this->assertContains('Stackiq: SMTP transport created successfully', $lines);
		$this->assertSame(
			['dsn_pattern' => 'smtp://***:***@mail.example.org:2525'],
			$this->logged[array_search('Stackiq: Creating SMTP transport with DSN', $lines, true)][2]
		);
		$this->assertStringNotContainsString('s3cret', json_encode($this->logged));
	}//end testAnSmtpTransportIsBuiltAndItsDsnIsLoggedWithoutCredentials()

	/**
	 * A failing DSN is logged as an error naming the transport and rethrown.
	 *
	 * @return void
	 */
	public function testABadSmtpDsnIsLoggedAndRethrown(): void {
		try {
			$this->transport(method: 'createSmtpTransport', settings: ['smtpHost' => '', 'smtpPort' => 25, 'smtpEncryption' => 'none', 'smtpUsername' => '', 'smtpPassword' => '']);
			$this->fail('a DSN without a host must not build a transport');
		} catch (\Exception $e) {
			$errors = array_values(array_filter($this->logged, static fn (array $line): bool => $line[0] === 'error'));
			$this->assertSame('Stackiq: Failed to create SMTP transport', $errors[0][1]);
			$this->assertSame($e->getMessage(), $errors[0][2]['exception_message']);
		}
	}//end testABadSmtpDsnIsLoggedAndRethrown()

	/**
	 * Mailjet needs both keys, and a transport built with them is logged by length, never by value.
	 *
	 * @return void
	 */
	public function testMailjetNeedsBothKeysAndNeverLogsThem(): void {
		try {
			$this->transport(method: 'createMailjetTransport', settings: ['mailjetApiKey' => 'only-a-key']);
			$this->fail('a missing secret key must be refused');
		} catch (\InvalidArgumentException $e) {
			$this->assertSame('Mailjet API key and secret key are required', $e->getMessage());
		}

		$transport = $this->transport(method: 'createMailjetTransport', settings: ['mailjetApiKey' => 'api-key-value', 'mailjetSecretKey' => 'secret-key-value']);

		$this->assertInstanceOf(TransportInterface::class, $transport);
		$this->assertContains('Stackiq: Mailjet transport created successfully', array_column($this->logged, 1));
		$this->assertStringNotContainsString('api-key-value', json_encode($this->logged));
		$this->assertStringNotContainsString('secret-key-value', json_encode($this->logged));
	}//end testMailjetNeedsBothKeysAndNeverLogsThem()
}//end class
