<?php

/**
 * SettingsService: which settings count as credentials for each email
 * transport, and the connection details reported per transport.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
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
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Credentials and connection details per transport.
 */
#[CoversClass(SettingsService::class)]
final class SettingsServiceEmailCredentialsTest extends TestCase {

	/**
	 * The has_credentials flag the connection test logged, or null.
	 *
	 * @var boolean|null
	 */
	private ?bool $hasCredentials = null;

	/**
	 * Build the service with a logger that keeps the has_credentials flag.
	 *
	 * @return SettingsService
	 */
	private function service(): SettingsService {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->method('info')->willReturnCallback(
			function (string $message, array $context = []): void {
				if ($message === 'Stackiq: Email configuration for connection test') {
					$this->hasCredentials = $context['has_credentials'];
				}
			}
		);

		return new SettingsService(
			catalogue: $this->createMock(CatalogueLocator::class),
			config: $this->createMock(IAppConfig::class),
			request: $this->createMock(IRequest::class),
			roleGroupSettings: $this->createMock(RoleGroupSettings::class),
			container: $this->createMock(ContainerInterface::class),
			appManager: $this->createMock(IAppManager::class),
			logger: $logger,
			groupManager: $this->createMock(IGroupManager::class),
			l10n: $this->createMock(IL10N::class),
			emailSettings: $this->createMock(EmailSettings::class)
		);
	}//end service()

	/**
	 * Settings per transport and whether they hold complete credentials.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: bool}>
	 */
	public static function credentialCases(): array {
		return [
			'mailgun with key and domain'     => [['transportType' => 'mailgun', 'mailgunApiKey' => 'k', 'mailgunDomain' => 'mg.example.org'], true],
			'mailgun without a domain'        => [['transportType' => 'mailgun', 'mailgunApiKey' => 'k'], false],
			'mailgun without a key'           => [['transportType' => 'mailgun', 'mailgunDomain' => 'mg.example.org'], false],
			'postmark with a key'             => [['transportType' => 'postmark', 'postmarkApiKey' => 'k'], true],
			'postmark without a key'          => [['transportType' => 'postmark'], false],
			'ses with both keys'              => [['transportType' => 'ses', 'sesAccessKey' => 'a', 'sesSecretKey' => 'key-value-1'], true],
			'ses without a secret'            => [['transportType' => 'ses', 'sesAccessKey' => 'a'], false],
			'ses without an access key'       => [['transportType' => 'ses', 'sesSecretKey' => 'key-value-1'], false],
			'an unknown transport never does' => [['transportType' => 'pigeon', 'pigeonKey' => 'k'], false],
		];
	}//end credentialCases()

	/**
	 * The connection test logs whether the transport's credentials are
	 * complete, before it stops on disabled notifications.
	 *
	 * @param array<string, mixed> $settings The transport settings.
	 * @param bool                 $expected Whether they count as credentials.
	 *
	 * @return void
	 */
	#[DataProvider('credentialCases')]
	public function testCredentialsAreJudgedPerTransport(array $settings, bool $expected): void {
		$result = $this->service()->testEmailConnection(['enabled' => false, 'senderEmail' => 'a@example.org'] + $settings);

		$this->assertSame(['success' => false, 'message' => 'Email notifications are disabled'], $result);
		$this->assertSame($expected, $this->hasCredentials);
	}//end testCredentialsAreJudgedPerTransport()

	/**
	 * Settings per transport and the details reported for them.
	 *
	 * @return array<string, array{0: array<string, mixed>, 1: array<string, mixed>}>
	 */
	public static function detailCases(): array {
		return [
			'sendgrid'               => [
				['transportType' => 'sendgrid', 'sendgridApiKey' => 'key-value-1'],
				['type' => 'SendGrid API', 'has_api_key' => true],
			],
			'mailgun'                => [
				['transportType' => 'mailgun', 'mailgunDomain' => 'mg.example.org'],
				['type' => 'Mailgun API', 'has_api_key' => false, 'domein' => 'mg.example.org'],
			],
			'mailgun without domain' => [
				['transportType' => 'mailgun', 'mailgunApiKey' => 'key-value-1'],
				['type' => 'Mailgun API', 'has_api_key' => true, 'domein' => ''],
			],
			'postmark'               => [
				['transportType' => 'postmark'],
				['type' => 'Postmark API', 'has_api_key' => false],
			],
			'ses with a region'      => [
				['transportType' => 'ses', 'sesAccessKey' => 'key-value-1', 'sesRegion' => 'eu-west-1'],
				['type' => 'Amazon SES', 'has_access_key' => true, 'has_secret_key' => false, 'region' => 'eu-west-1'],
			],
			'ses default region'     => [
				['transportType' => 'ses', 'sesSecretKey' => 'key-value-1'],
				['type' => 'Amazon SES', 'has_access_key' => false, 'has_secret_key' => true, 'region' => 'us-east-1'],
			],
			'unknown transport'      => [
				['transportType' => 'pigeon'],
				['type' => 'pigeon'],
			],
		];
	}//end detailCases()

	/**
	 * The details name the transport and say only whether keys are present,
	 * never their values. testEmailConnection() reaches this only for smtp and
	 * mailjet today (the other transports cannot be built yet), so the details
	 * of the others are pinned directly.
	 *
	 * @param array<string, mixed> $settings The transport settings.
	 * @param array<string, mixed> $expected The reported details.
	 *
	 * @return void
	 */
	#[DataProvider('detailCases')]
	public function testConnectionDetailsPerTransport(array $settings, array $expected): void {
		$service = $this->service();
		$method  = new ReflectionMethod($service, 'getConnectionDetails');

		$details = $method->invoke($service, $settings);

		$this->assertSame($expected, $details);
		$this->assertStringNotContainsString('key-value-1', json_encode($details));
	}//end testConnectionDetailsPerTransport()
}//end class
