<?php

/**
 * Tests for EnvironmentReportSender.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-failed-report-does-not-break-the-cron-pass-req-ers-002
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\EnvironmentReportSender;
use OCP\App\IAppManager;
use OCP\Http\Client\IClient;
use OCP\Http\Client\IClientService;
use OCP\Http\Client\IResponse;
use OCP\IAppConfig;
use OCP\IConfig;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

class EnvironmentReportSenderTest extends TestCase {

	private IAppConfig&MockObject $appConfig;

	private IClient&MockObject $client;

	private LoggerInterface&MockObject $logger;

	private EnvironmentReportSender $sender;

	/** @var array<string, string> */
	private array $settings = [];

	protected function setUp(): void {
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->method('getValueString')->willReturnCallback(
			fn (string $app, string $key, string $default = ''): string => $this->settings[$key] ?? $default
		);

		$apps = $this->createMock(IAppManager::class);
		$apps->method('getInstalledApps')->willReturn(['pipelinq', 'keepiq']);
		$apps->method('getAppVersion')->willReturnCallback(static fn (string $id): string => ['keepiq' => '0.4.0', 'pipelinq' => '1.6.0'][$id]);
		$apps->method('isEnabledForAnyone')->willReturnCallback(static fn (string $id): bool => $id === 'pipelinq');

		$version = $this->createMock(IConfig::class);
		$version->method('getSystemValueString')->willReturnCallback(
			static fn (string $key, string $default = ''): string => $key === 'version' ? '32.0.3.2' : $default
		);

		$this->client = $this->createMock(IClient::class);
		$clients = $this->createMock(IClientService::class);
		$clients->method('newClient')->willReturn($this->client);

		$this->logger = $this->createMock(LoggerInterface::class);
		$this->sender = new EnvironmentReportSender($this->appConfig, $apps, $version, $clients, $this->logger);
	}//end setUp()

	private function configure(): void {
		$this->settings = [
			EnvironmentReportSender::KEY_URL => 'https://stackiq.example.org/apps/stackiq/api/environments/report',
			EnvironmentReportSender::KEY_TOKEN => 'secret-token',
		];
	}//end configure()

	private function answer(int $status): IResponse {
		$response = $this->createMock(IResponse::class);
		$response->method('getStatusCode')->willReturn($status);
		return $response;
	}//end answer()

	public function testAConfiguredInstanceReportsItsApps(): void {
		$this->configure();
		$sent = null;
		$this->client->expects($this->once())->method('post')->willReturnCallback(
			function (string $url, array $options) use (&$sent): IResponse {
				$sent = ['url' => $url, 'options' => $options];
				return $this->answer(200);
			}
		);

		$this->assertTrue($this->sender->send());

		$this->assertSame('https://stackiq.example.org/apps/stackiq/api/environments/report', $sent['url']);
		$this->assertSame('Bearer secret-token', $sent['options']['headers']['Authorization']);
		$this->assertSame(
			[
				'nextcloudVersion' => '32.0.3',
				'apps' => [
					['id' => 'keepiq', 'version' => '0.4.0', 'enabled' => false],
					['id' => 'pipelinq', 'version' => '1.6.0', 'enabled' => true],
				],
			],
			json_decode($sent['options']['body'], true)
		);
	}//end testAConfiguredInstanceReportsItsApps()

	public function testTheBodyCarriesOnlyTheReportFields(): void {
		$body = $this->sender->body();
		$this->assertSame(['nextcloudVersion', 'apps'], array_keys($body));
		foreach ($body['apps'] as $app) {
			$this->assertSame(['id', 'version', 'enabled'], array_keys($app));
		}
	}//end testTheBodyCarriesOnlyTheReportFields()

	public function testAnInstanceWithoutAUrlSendsNothing(): void {
		$this->settings = [EnvironmentReportSender::KEY_TOKEN => 'secret-token'];
		$this->client->expects($this->never())->method('post');
		$this->assertFalse($this->sender->send());
	}//end testAnInstanceWithoutAUrlSendsNothing()

	public function testAnInstanceWithoutATokenSendsNothing(): void {
		$this->settings = [EnvironmentReportSender::KEY_URL => 'https://stackiq.example.org/report'];
		$this->client->expects($this->never())->method('post');
		$this->assertFalse($this->sender->send());
	}//end testAnInstanceWithoutATokenSendsNothing()

	public function testAPlainHttpReportUrlIsRefusedAndNamed(): void {
		$this->configure();
		$this->settings[EnvironmentReportSender::KEY_URL] = 'http://stackiq.example.org/apps/stackiq/api/environments/report';
		$this->client->expects($this->never())->method('post');
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('must start with https://'),
			$this->callback(static fn (array $context): bool => $context['setting'] === EnvironmentReportSender::KEY_URL)
		);

		$this->assertFalse($this->sender->send());
	}//end testAPlainHttpReportUrlIsRefusedAndNamed()

	public function testAnHttpsReportUrlIsSentWithTheBearerToken(): void {
		$this->configure();
		$this->settings[EnvironmentReportSender::KEY_URL] = 'HTTPS://stackiq.example.org/report';
		$this->logger->expects($this->never())->method('warning');
		$this->client->expects($this->once())->method('post')->with(
			'HTTPS://stackiq.example.org/report',
			$this->callback(static fn (array $options): bool => $options['headers']['Authorization'] === 'Bearer secret-token')
		)->willReturn($this->answer(200));

		$this->assertTrue($this->sender->send());
	}//end testAnHttpsReportUrlIsSentWithTheBearerToken()

	public function testAUrlWithoutASchemeIsRefused(): void {
		$this->configure();
		$this->settings[EnvironmentReportSender::KEY_URL] = 'stackiq.example.org/report';
		$this->client->expects($this->never())->method('post');
		$this->logger->expects($this->once())->method('warning');

		$this->assertFalse($this->sender->send());
	}//end testAUrlWithoutASchemeIsRefused()

	public function testARefusedReportIsLoggedAndDoesNotThrow(): void {
		$this->configure();
		$this->client->method('post')->willReturn($this->answer(401));
		$this->logger->expects($this->once())->method('warning')->with(
			$this->stringContains('refused'),
			$this->callback(static fn (array $context): bool => $context['status'] === 401)
		);
		$this->assertFalse($this->sender->send());
	}//end testARefusedReportIsLoggedAndDoesNotThrow()

	public function testAnUnreachableOperatorIsLoggedAndDoesNotThrow(): void {
		$this->configure();
		$this->client->method('post')->willThrowException(new RuntimeException('connection refused'));
		$this->logger->expects($this->once())->method('warning');
		$this->assertFalse($this->sender->send());
	}//end testAnUnreachableOperatorIsLoggedAndDoesNotThrow()
}//end class
