<?php

/**
 * Environment report sender.
 *
 * On a self-hosted client's own Nextcloud, posts the instance's versions to the
 * operator's stackiq report endpoint with the per-environment token the operator
 * issued. Sends nothing while the report URL or the token is empty, so an
 * operator's own stackiq never reports anywhere.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use OCP\App\IAppManager;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\IConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Sends this instance's version report to the operator.
 *
 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
 */
class EnvironmentReportSender {

	public const APP_ID = 'stackiq';

	public const KEY_URL = 'report_target_url';

	public const KEY_TOKEN = 'report_target_token';

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $appConfig The app settings holding the URL and token.
	 * @param IAppManager $appManager The installed apps and their versions.
	 * @param IConfig $config The system config holding this instance's Nextcloud version.
	 * @param IClientService $clientService Nextcloud's HTTP client factory.
	 * @param LoggerInterface $logger Logs a failed send.
	 */
	public function __construct(
		private readonly IAppConfig $appConfig,
		private readonly IAppManager $appManager,
		private readonly IConfig $config,
		private readonly IClientService $clientService,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The report body: the Nextcloud version and every installed app.
	 *
	 * @return array{nextcloudVersion: string, apps: list<array{id: string, version: string, enabled: bool}>}
	 *
	 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-self-hosted-instance-sends-its-versions-to-the-operator-req-ers-001
	 */
	public function body(): array {
		$apps = array_map(
			fn ($appId): array => $this->appRow(appId: (string)$appId),
			$this->appManager->getInstalledApps()
		);
		usort($apps, static fn (array $a, array $b): int => strcmp($a['id'], $b['id']));

		return ['nextcloudVersion' => $this->nextcloudVersion(), 'apps' => $apps];
	}//end body()

	/**
	 * One installed app as the report lists it.
	 *
	 * @param string $appId The app id.
	 *
	 * @return array{id: string, version: string, enabled: bool}
	 */
	private function appRow(string $appId): array {
		return [
			'id' => $appId,
			'version' => $this->appManager->getAppVersion(appId: $appId),
			'enabled' => $this->appManager->isEnabledForAnyone(appId: $appId),
		];
	}//end appRow()

	/**
	 * This instance's Nextcloud version as major.minor.patch, as status.php shows it.
	 *
	 * @return string
	 */
	private function nextcloudVersion(): string {
		$parts = explode('.', $this->config->getSystemValueString('version', ''));
		return implode('.', array_slice($parts, 0, 3));
	}//end nextcloudVersion()

	/**
	 * Send the report when configured. Never throws.
	 *
	 * @return bool True when the operator accepted the report.
	 *
	 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-a-failed-report-does-not-break-the-cron-pass-req-ers-002
	 */
	public function send(): bool {
		$target = $this->target();
		if ($target === null) {
			return false;
		}

		$status = $this->post(url: $target['url'], token: $target['token']);
		if ($status >= 200 && $status < 300) {
			return true;
		}

		if ($status !== 0) {
			$this->logger->warning('Stackiq environment report refused with status {status}', ['app' => self::APP_ID, 'status' => $status]);
		}

		return false;
	}//end send()

	/**
	 * The operator's report URL and token, or null while either is empty or the URL is not https.
	 *
	 * The token travels as a bearer header, so a plain-http URL is refused with a warning
	 * naming the setting rather than sending the token in the clear.
	 *
	 * @return array{url: string, token: string}|null
	 *
	 * @spec openspec/changes/environment-report-sender/specs/environment-report-sender/spec.md#requirement-the-report-is-only-sent-over-https-req-ers-003
	 */
	private function target(): ?array {
		$url = trim($this->appConfig->getValueString(self::APP_ID, self::KEY_URL, ''));
		$token = trim($this->appConfig->getValueString(self::APP_ID, self::KEY_TOKEN, ''));
		if ($url === '' || $token === '') {
			return null;
		}

		if (strtolower((string) parse_url($url, PHP_URL_SCHEME)) !== 'https') {
			$this->logger->warning(
				'Stackiq did not send the environment report: the setting {setting} must be an https URL',
				['app' => self::APP_ID, 'setting' => self::KEY_URL]
			);
			return null;
		}

		return ['url' => $url, 'token' => $token];
	}//end target()

	/**
	 * Post the report; the HTTP status, or 0 after logging a failure to reach the operator.
	 *
	 * @param string $url The operator's report URL.
	 * @param string $token The report token.
	 *
	 * @return integer
	 */
	private function post(string $url, string $token): int {
		$options = [
			'headers' => ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json', 'Accept' => 'application/json'],
			'body' => json_encode($this->body(), JSON_THROW_ON_ERROR),
			'timeout' => 30,
			'http_errors' => false,
		];
		try {
			return $this->clientService->newClient()->post($url, $options)->getStatusCode();
		} catch (Throwable $e) {
			$this->logger->warning('Stackiq could not send the environment report: {message}', ['app' => self::APP_ID, 'message' => $e->getMessage()]);
			return 0;
		}
	}//end post()
}//end class
