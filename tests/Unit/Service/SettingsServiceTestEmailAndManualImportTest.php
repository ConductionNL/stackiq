<?php

/**
 * Tests for SettingsService::sendTestEmail() and manualImport(): the guards
 * before a test mail is sent, how a transport failure is reported, and how a
 * manual import resets, imports, auto-configures and reports.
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

use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IL10N;
use OCP\IRequest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Pins the test-mail guards and the manual import flow.
 */
#[CoversClass(\OCA\Stackiq\Service\SettingsService::class)]
final class SettingsServiceTestEmailAndManualImportTest extends TestCase {

	/**
	 * The stored email settings.
	 *
	 * @var EmailSettings&MockObject
	 */
	private EmailSettings&MockObject $emailSettings;

	/**
	 * The app config the import flag is written to.
	 *
	 * @var IAppConfig&MockObject
	 */
	private IAppConfig&MockObject $config;

	/**
	 * Set up the collaborators.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->emailSettings = $this->createMock(EmailSettings::class);
		$this->config = $this->createMock(IAppConfig::class);
	}//end setUp()

	/**
	 * The service, with the given public steps replaced.
	 *
	 * @param array<int, string> $replaced Methods to replace with test doubles.
	 *
	 * @return SettingsService&MockObject
	 */
	private function service(array $replaced=[]): SettingsService&MockObject {
		return $this->getMockBuilder(SettingsService::class)
			->setConstructorArgs(
				[
					$this->createMock(CatalogueLocator::class),
					$this->config,
					$this->createMock(IRequest::class),
					$this->createMock(RoleGroupSettings::class),
					$this->createMock(ContainerInterface::class),
					$this->createMock(IAppManager::class),
					$this->createMock(LoggerInterface::class),
					$this->createMock(IGroupManager::class),
					$this->createMock(IL10N::class),
					$this->emailSettings,
				]
			)
			->onlyMethods($replaced)
			->getMock();
	}//end service()

	/**
	 * A localhost port nothing listens on.
	 *
	 * @return int
	 */
	private function closedPort(): int {
		$server = stream_socket_server('tcp://127.0.0.1:0');
		$this->assertNotFalse($server);
		$name = stream_socket_get_name($server, false);
		fclose($server);
		return (int)substr((string)$name, (strrpos((string)$name, ':') + 1));
	}//end closedPort()

	/**
	 * A test mail needs an address.
	 *
	 * @return void
	 */
	public function testATestMailNeedsAnAddress(): void {
		$this->emailSettings->expects($this->never())->method('getEmailSettings');

		$result = $this->service()->sendTestEmail('');

		$this->assertSame(['success' => false, 'message' => 'Email address is required'], $result);
	}//end testATestMailNeedsAnAddress()

	/**
	 * Without given settings the stored ones are used, and disabled mail sends nothing.
	 *
	 * @return void
	 */
	public function testStoredSettingsWithMailDisabledSendNothing(): void {
		$this->emailSettings->expects($this->once())->method('getEmailSettings')->willReturn(['enabled' => false]);

		$result = $this->service()->sendTestEmail('beheer@example.org');

		$this->assertSame(['success' => false, 'message' => 'Email notifications are disabled'], $result);
	}//end testStoredSettingsWithMailDisabledSendNothing()

	/**
	 * An unknown transport type is reported as a failure.
	 *
	 * @return void
	 */
	public function testAnUnknownTransportIsReported(): void {
		$this->emailSettings->expects($this->never())->method('getEmailSettings');

		$result = $this->service()->sendTestEmail(
			'beheer@example.org',
			['enabled' => true, 'transportType' => 'carrier-pigeon']
		);

		$this->assertSame(
			['success' => false, 'message' => 'Failed to send test email: Unsupported transport type: carrier-pigeon'],
			$result
		);
	}//end testAnUnknownTransportIsReported()

	/**
	 * An SMTP server that cannot be reached is reported with its host and port.
	 *
	 * @return void
	 */
	public function testAnUnreachableSmtpServerIsReported(): void {
		$port = $this->closedPort();

		$result = $this->service()->sendTestEmail(
			'beheer@example.org',
			[
				'enabled' => true,
				'transportType' => 'smtp',
				'smtpHost' => '127.0.0.1',
				'smtpPort' => $port,
				'smtpEncryption' => 'none',
				'senderEmail' => 'catalogus@example.org',
				'testReceiverOverride' => 'test@example.org',
			]
		);

		$this->assertFalse($result['success']);
		$this->assertStringStartsWith('Failed to send test email: ', $result['message']);
		$this->assertStringContainsString('127.0.0.1:' . $port, $result['message']);
	}//end testAnUnreachableSmtpServerIsReported()

	/**
	 * A reachable SMTP server gets the test mail: to the override address, from the
	 * configured sender, with the test subject, and the result says where it went.
	 *
	 * @return void
	 */
	public function testAReachableSmtpServerReceivesTheTestMail(): void {
		$transcript = tempnam(sys_get_temp_dir(), 'smtp-');
		$this->assertNotFalse($transcript);
		$server = proc_open(
			[PHP_BINARY, __DIR__ . '/../Support/fake-smtp-server.php', $transcript],
			[1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
			$pipes
		);
		$this->assertIsResource($server);
		$port = (int)trim((string)fgets($pipes[1]));
		$this->assertGreaterThan(0, $port, 'the fake server listens');

		try {
			$result = $this->service()->sendTestEmail(
				'beheer@example.org',
				[
					'enabled' => true,
					'transportType' => 'smtp',
					'smtpHost' => '127.0.0.1',
					'smtpPort' => $port,
					'smtpEncryption' => 'none',
					'senderEmail' => 'catalogus@example.org',
					'senderName' => 'Catalogus',
					'testReceiverOverride' => 'test@example.org',
				]
			);
		} finally {
			fclose($pipes[1]);
			fclose($pipes[2]);
			proc_close($server);
		}

		$sent = (string)file_get_contents($transcript);
		unlink($transcript);

		$this->assertSame(
			['success' => true, 'message' => 'Test email sent successfully to test@example.org via smtp'],
			$result
		);
		$this->assertStringContainsString('MAIL FROM:<catalogus@example.org>', $sent);
		$this->assertStringContainsString('RCPT TO:<test@example.org>', $sent);
		$this->assertStringNotContainsString('RCPT TO:<beheer@example.org>', $sent, 'the override replaces the address');
		$this->assertStringContainsString('Subject: Software Catalogus - Test Email', $sent);
		$this->assertStringContainsString('Transport Type:</strong> smtp', $sent);
	}//end testAReachableSmtpServerReceivesTheTestMail()

	/**
	 * A forced import resets the auto-configuration flag, imports with force,
	 * stores the auto-configuration and says so.
	 *
	 * @return void
	 */
	public function testAForcedImportResetsImportsAndAutoConfigures(): void {
		$service = $this->service(
			['getVersionInfo', 'loadSettings', 'autoConfigureAfterImport', 'updateSettings', 'getConfigurationStatus']
		);
		$service->method('getVersionInfo')->willReturnOnConsecutiveCalls(
			['autoConfigCompleted' => true, 'versionsMatch' => true, 'isFullyConfigured' => true, 'step' => 'before'],
			['step' => 'after']
		);
		$this->config->expects($this->once())->method('setValueString')->with('stackiq', 'auto_config_completed', 'false');
		$service->expects($this->once())->method('loadSettings')->with(true)->willReturn(['stackiq' => []]);
		$service->method('autoConfigureAfterImport')->willReturn(['register' => '4']);
		$service->expects($this->once())->method('updateSettings')->with(['register' => '4'])->willReturn([]);
		$service->method('getConfigurationStatus')->willReturn(['configured' => true]);

		$result = $service->manualImport(true);

		$this->assertTrue($result['success']);
		$this->assertSame('Configuration imported successfully and auto-configured (forced import)', $result['message']);
		$this->assertSame(['stackiq' => []], $result['importResult']);
		$this->assertSame(['register' => '4'], $result['autoConfigResult']);
		$this->assertSame(['step' => 'after'], $result['versionInfo']);
		$this->assertSame(['configured' => true], $result['configurationStatus']);
	}//end testAForcedImportResetsImportsAndAutoConfigures()

	/**
	 * An unforced import of a completed configuration keeps the flag, and a
	 * failing auto-configuration does not fail the import.
	 *
	 * @return void
	 */
	public function testAnUnforcedImportKeepsTheFlagAndSurvivesAFailingAutoConfiguration(): void {
		$service = $this->service(
			['getVersionInfo', 'loadSettings', 'autoConfigureAfterImport', 'updateSettings', 'getConfigurationStatus']
		);
		$service->method('getVersionInfo')->willReturn(
			['autoConfigCompleted' => true, 'versionsMatch' => false, 'isFullyConfigured' => false]
		);
		$this->config->expects($this->never())->method('setValueString');
		$service->expects($this->once())->method('loadSettings')->with(false)->willReturn([]);
		$service->method('autoConfigureAfterImport')->willThrowException(new \RuntimeException('no schemas'));
		$service->expects($this->never())->method('updateSettings');

		$result = $service->manualImport();

		$this->assertTrue($result['success']);
		$this->assertSame('Configuration imported successfully', $result['message']);
		$this->assertNull($result['autoConfigResult']);
	}//end testAnUnforcedImportKeepsTheFlagAndSurvivesAFailingAutoConfiguration()

	/**
	 * An incomplete auto-configuration resets the flag even without force, and
	 * an empty auto-configuration result is not stored.
	 *
	 * @return void
	 */
	public function testAnIncompleteAutoConfigurationResetsTheFlag(): void {
		$service = $this->service(
			['getVersionInfo', 'loadSettings', 'autoConfigureAfterImport', 'updateSettings', 'getConfigurationStatus']
		);
		$service->method('getVersionInfo')->willReturn(
			['autoConfigCompleted' => false, 'versionsMatch' => false, 'isFullyConfigured' => true]
		);
		$this->config->expects($this->once())->method('setValueString')->with('stackiq', 'auto_config_completed', 'false');
		$service->method('loadSettings')->willReturn([]);
		$service->method('autoConfigureAfterImport')->willReturn([]);
		$service->expects($this->never())->method('updateSettings');

		$result = $service->manualImport();

		$this->assertSame('Configuration imported successfully', $result['message']);
		$this->assertSame([], $result['autoConfigResult']);
	}//end testAnIncompleteAutoConfigurationResetsTheFlag()

	/**
	 * A failing import is reported with the current version info.
	 *
	 * @return void
	 */
	public function testAFailingImportIsReported(): void {
		$service = $this->service(['getVersionInfo', 'loadSettings']);
		$service->method('getVersionInfo')->willReturn(
			['autoConfigCompleted' => true, 'versionsMatch' => false, 'isFullyConfigured' => true]
		);
		$service->method('loadSettings')->willThrowException(new \RuntimeException('register file unreadable'));

		$result = $service->manualImport();

		$this->assertFalse($result['success']);
		$this->assertSame('Import failed: register file unreadable', $result['message']);
		$this->assertSame('register file unreadable', $result['error']);
		$this->assertFalse($result['versionInfo']['versionsMatch']);
	}//end testAFailingImportIsReported()

	/**
	 * An unforced import is skipped when the versions match and the app is configured.
	 *
	 * @return void
	 */
	public function testAnUnforcedImportIsSkippedWhenUpToDate(): void {
		$service = $this->service(['getVersionInfo', 'loadSettings']);
		$service->method('getVersionInfo')->willReturn(
			['autoConfigCompleted' => true, 'versionsMatch' => true, 'isFullyConfigured' => true]
		);
		$service->expects($this->never())->method('loadSettings');

		$result = $service->manualImport();

		$this->assertFalse($result['success']);
		$this->assertStringContainsString(needle: 'already up to date', haystack: $result['message']);
	}//end testAnUnforcedImportIsSkippedWhenUpToDate()
}//end class
