<?php

/**
 * Email Settings for Stackiq
 *
 * Moved out of the general settings service: the stored e-mail settings (sender,
 * notification switches, transport and provider credentials), the
 * redaction of their secrets for HTTP responses, and the stored e-mail
 * templates.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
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

namespace OCA\Stackiq\Service\Settings;

use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Kernel\Contracts\EmailSettingsInterface;
use OCA\Stackiq\Portal\PortalSignIn;
use OCP\IAppConfig;
use Override;
use Psr\Log\LoggerInterface;

/**
 * Reads and writes the e-mail settings and templates.
 *
 * Not final, like the other settings handlers in this directory, so the
 * services that depend on it can be tested against a mock.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class EmailSettings implements EmailSettingsInterface {

	/**
	 * The email settings that carry a secret value.
	 *
	 * Single source of truth for three call sites that must agree, and previously
	 * did not: the two GET responses redact these, and updateEmailSettings() skips
	 * a value that comes back as the mask so a save cannot overwrite the real
	 * secret with the placeholder. Adding a provider means adding its secret here
	 * — not to a fourth private list.
	 *
	 * @var array<int, string>
	 */
	public const SECRET_EMAIL_FIELDS = [
		'smtpPassword',
		'sendgridApiKey',
		'mailgunApiKey',
		'postmarkApiKey',
		'sesSecretKey',
		'mailjetSecretKey',
	];

	/**
	 * The placeholder a redacted secret is rendered as.
	 *
	 * @var string
	 */
	public const SECRET_MASK = '••••••••';

	/**
	 * Posted email setting key => app config key.
	 *
	 * @var array<string, string>
	 */
	private const ALLOWED_SETTINGS = [
		'enabled' => 'email_enabled',
		'senderEmail' => 'sender_email',
		'senderName' => 'sender_name',
		'testReceiverOverride' => 'test_receiver_override',
		'organizationRegistrationEnabled' => 'email_org_registration_enabled',
		'organizationActivationEnabled' => 'email_org_activation_enabled',
		'userCreationEnabled' => 'email_user_creation_enabled',
		'userOrganisationEnabled' => 'email_user_organisation_enabled',
		'portalSignInPortal' => PortalSignIn::CONFIG_KEY,

		// Symfony Mailer transport configuration.
		'transportType' => 'email_transport_type',

		// SMTP configuration.
		'smtpHost' => 'email_smtp_host',
		'smtpPort' => 'email_smtp_port',
		'smtpEncryption' => 'email_smtp_encryption',
		'smtpUsername' => 'email_smtp_username',
		'smtpPassword' => 'email_smtp_password',

		// SendGrid configuration.
		'sendgridApiKey' => 'email_sendgrid_api_key',

		// Mailgun configuration.
		'mailgunApiKey' => 'email_mailgun_api_key',
		'mailgunDomain' => 'email_mailgun_domain',

		// Postmark configuration.
		'postmarkApiKey' => 'email_postmark_api_key',

		// Amazon SES configuration.
		'sesAccessKey' => 'email_ses_access_key',
		'sesSecretKey' => 'email_ses_secret_key',
		'sesRegion' => 'email_ses_region',

		// Mailjet configuration.
		'mailjetApiKey' => 'email_mailjet_api_key',
		'mailjetSecretKey' => 'email_mailjet_secret_key',
	];

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $config The app config holding the e-mail settings.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Redact every secret in an email-settings array for an HTTP response.
	 *
	 * `getEmailSettings()` itself must keep returning the REAL values — SymfonyEmailService
	 * reads it to actually send mail — so redaction belongs at the response boundary, not
	 * in the getter. A set secret becomes the mask; an unset one stays empty, so the UI can
	 * still tell "configured" from "not configured" without ever receiving the value.
	 *
	 * @param array<string, mixed> $settings Raw settings from getEmailSettings().
	 *
	 * @return array<string, mixed> The settings, safe to return over HTTP.
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function redactEmailSecrets(array $settings): array {
		foreach (self::SECRET_EMAIL_FIELDS as $field) {
			if (array_key_exists($field, $settings) === false) {
				continue;
			}

			$masked = '';
			if (empty($settings[$field]) === false) {
				$masked = self::SECRET_MASK;
			}

			$settings[$field] = $masked;
		}

		return $settings;
	}//end redactEmailSecrets()

	/**
	 * Gets email configuration settings
	 *
	 * WARNING: returns REAL secret values — it is what SymfonyEmailService uses to send
	 * mail. Never hand the result straight to an HTTP response; run it through
	 * redactEmailSecrets() first.
	 *
	 * @return array Email settings configuration
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getEmailSettings(): array {
		$this->logger->debug('Stackiq: Loading email settings from configuration');

		$settings = array_merge(
			$this->generalEmailSettings(),
			$this->transportEmailSettings(),
			$this->apiEmailSettings(),
			['templates' => $this->emailTemplates()]
		);

		$this->logLoaded(settings: $settings);

		return $settings;
	}//end getEmailSettings()

	/**
	 * The three email templates keyed by template name.
	 *
	 * @return array<string, mixed>
	 */
	private function emailTemplates(): array {
		$templates = [];
		foreach (['organization_registration', 'organization_activation', 'user_creation'] as $name) {
			$templates[$name] = $this->getEmailTemplate(templateName: $name);
		}

		return $templates;
	}//end emailTemplates()

	/**
	 * Logs which email settings were loaded, without any secret value.
	 *
	 * @param array<string, mixed> $settings The loaded email settings
	 *
	 * @return void
	 */
	private function logLoaded(array $settings): void {
		$this->logger->info(
			'Stackiq: Email settings loaded from configuration',
			[
				'enabled' => $settings['enabled'],
				'transport_type' => $settings['transportType'],
				'sender_email' => $settings['senderEmail'],
				'has_mailjet_api_key' => empty($settings['mailjetApiKey']) === false,
				'mailjet_api_key_length' => strlen($settings['mailjetApiKey']),
				'has_mailjet_secret_key' => empty($settings['mailjetSecretKey']) === false,
				'mailjet_secret_key_length' => strlen($settings['mailjetSecretKey']),
				'test_receiver_override' => $settings['testReceiverOverride'],
			]
		);
	}//end logLoaded()

	/**
	 * The sender, override, per-mail switches and portal of the email settings.
	 *
	 * @return array<string, mixed>
	 */
	private function generalEmailSettings(): array {
		return $this->readSettings(
			map: [
				'enabled' => ['email_enabled', 'false', 'bool'],
				'senderEmail' => ['sender_email', 'noreply@softwarecatalogus.nl', 'string'],
				'senderName' => ['sender_name', 'Software Catalogus', 'string'],
				'testReceiverOverride' => ['test_receiver_override', '', 'string'],
				'organizationRegistrationEnabled' => ['email_org_registration_enabled', 'true', 'bool'],
				'organizationActivationEnabled' => ['email_org_activation_enabled', 'true', 'bool'],
				'userCreationEnabled' => ['email_user_creation_enabled', 'true', 'bool'],
				'userOrganisationEnabled' => ['email_user_organisation_enabled', 'true', 'bool'],
				// The Portaliq portal new contacts sign in to (PortalSignIn::CONFIG_KEY).
				'portalSignInPortal' => [PortalSignIn::CONFIG_KEY, '', 'string'],
			]
		);
	}//end generalEmailSettings()

	/**
	 * The transport choice and the SMTP settings of the email settings.
	 *
	 * @return array<string, mixed>
	 */
	private function transportEmailSettings(): array {
		return $this->readSettings(
			map: [
				// Symfony Mailer transport configuration.
				'transportType' => ['email_transport_type', 'smtp', 'string'],
				// SMTP configuration.
				'smtpHost' => ['email_smtp_host', 'localhost', 'string'],
				'smtpPort' => ['email_smtp_port', '587', 'int'],
				'smtpEncryption' => ['email_smtp_encryption', 'tls', 'string'],
				'smtpUsername' => ['email_smtp_username', '', 'string'],
				'smtpPassword' => ['email_smtp_password', '', 'string'],
			]
		);
	}//end transportEmailSettings()

	/**
	 * The credentials of the API transports (SendGrid, Mailgun, Postmark, SES, Mailjet).
	 *
	 * @return array<string, mixed>
	 */
	private function apiEmailSettings(): array {
		return $this->readSettings(
			map: [
				'sendgridApiKey' => ['email_sendgrid_api_key', '', 'string'],
				'mailgunApiKey' => ['email_mailgun_api_key', '', 'string'],
				'mailgunDomain' => ['email_mailgun_domain', '', 'string'],
				'postmarkApiKey' => ['email_postmark_api_key', '', 'string'],
				'sesAccessKey' => ['email_ses_access_key', '', 'string'],
				'sesSecretKey' => ['email_ses_secret_key', '', 'string'],
				'sesRegion' => ['email_ses_region', 'us-east-1', 'string'],
				'mailjetApiKey' => ['email_mailjet_api_key', '', 'string'],
				'mailjetSecretKey' => ['email_mailjet_secret_key', '', 'string'],
			]
		);
	}//end apiEmailSettings()

	/**
	 * Reads one group of settings: setting name => [config key, default, type].
	 *
	 * @param array<string, array{0: string, 1: string, 2: string}> $map The settings to read.
	 *
	 * @return array<string, mixed>
	 */
	private function readSettings(array $map): array {
		$settings = [];
		foreach ($map as $name => [$key, $default, $type]) {
			$value = $this->config->getValueString(AppIdentity::APP_ID, $key, $default);
			$settings[$name] = match ($type) {
				'bool' => $value === 'true',
				'int' => (int)$value,
				default => $value,
			};
		}

		return $settings;
	}//end readSettings()

	/**
	 * Updates email configuration settings
	 *
	 * @param array $emailSettings Email settings to update
	 *
	 * @return array Updated email settings
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateEmailSettings(array $emailSettings): array {
		$updatedSettings = [];

		foreach (self::ALLOWED_SETTINGS as $settingKey => $configKey) {
			if (self::isPosted(settingKey: $settingKey, emailSettings: $emailSettings) === false) {
				continue;
			}

			$value = $this->storableValue(settingKey: $settingKey, value: $emailSettings[$settingKey]);
			$this->config->setValueString(AppIdentity::APP_ID, $configKey, $value);
			$updatedSettings[$settingKey] = $this->config->getValueString(AppIdentity::APP_ID, $configKey);
		}//end foreach

		$this->logger->info('Email settings updated successfully', ['updatedKeys' => array_keys($updatedSettings)]);

		return $updatedSettings;
	}//end updateEmailSettings()

	/**
	 * Whether a setting is in the post and is a real value to store.
	 *
	 * The masked placeholder is skipped: the client is echoing back the redacted value, and the
	 * real stored secret is kept. It is keyed off the same constant the GET responses redact
	 * with, so a new provider cannot be masked on read but clobbered on write.
	 *
	 * @param string $settingKey    The setting key
	 * @param array  $emailSettings The posted email settings
	 *
	 * @return bool True when the setting is posted and is not the masked placeholder
	 */
	private static function isPosted(string $settingKey, array $emailSettings): bool {
		if (array_key_exists($settingKey, $emailSettings) === false) {
			return false;
		}

		$masked = in_array($settingKey, self::SECRET_EMAIL_FIELDS, true) === true && $emailSettings[$settingKey] === self::SECRET_MASK;

		return $masked === false;
	}//end isPosted()

	/**
	 * The string a posted email setting is stored as.
	 *
	 * A portal slug is stored trimmed and anything that is not a slug clears it, so the
	 * mails fall back to Nextcloud's own login page; booleans are stored as 'true'/'false'.
	 *
	 * @param string $settingKey The posted setting key
	 * @param mixed  $value      The posted value
	 *
	 * @return string The value to store
	 */
	private function storableValue(string $settingKey, mixed $value): string {
		if ($settingKey === 'portalSignInPortal') {
			$slug = trim((string)$value);
			if (preg_match('/^[a-z0-9][a-z0-9_-]*$/i', $slug) !== 1) {
				return '';
			}

			return $slug;
		}

		if (is_bool($value) === true) {
			return var_export($value, true);
		}

		return (string)$value;
	}//end storableValue()

	/**
	 * Gets email template content for a specific template
	 *
	 * @param string $templateName The template name (organization_registration, organization_activation, user_creation)
	 *
	 * @return string The template content
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getEmailTemplate(string $templateName): string {
		$configKey = "email_template_{$templateName}";
		$defaultTemplate = $this->getDefaultEmailTemplate(templateName: $templateName);

		return $this->config->getValueString(AppIdentity::APP_ID, $configKey, $defaultTemplate);
	}//end getEmailTemplate()

	/**
	 * Updates email template content
	 *
	 * @param string $templateName The template name
	 * @param string $templateContent The template content
	 *
	 * @return bool True if update was successful
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function updateEmailTemplate(string $templateName, string $templateContent): bool {
		try {
			$configKey = "email_template_{$templateName}";
			$this->config->setValueString(AppIdentity::APP_ID, $configKey, $templateContent);

			$this->logger->info('Email template updated successfully', ['templateName' => $templateName]);

			return true;
		} catch (\Exception $e) {
			$this->logger->error('Failed to update email template: ' . $e->getMessage(), ['templateName' => $templateName]);
			return false;
		}//end try
	}//end updateEmailTemplate()

	/**
	 * Gets default email template content
	 *
	 * @param string $templateName The template name
	 *
	 * @return string Default template content
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getDefaultEmailTemplate(string $templateName): string {
		return (new EmailTemplateDefaults())->template(templateName: $templateName);
	}//end getDefaultEmailTemplate()

	/**
	 * Gets available email template variables for a specific template
	 *
	 * @param string $templateName The template name
	 *
	 * @return array Available template variables
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getEmailTemplateVariables(string $templateName): array {
		return (new EmailTemplateDefaults())->variables(templateName: $templateName);
	}//end getEmailTemplateVariables()

	/**
	 * Get all email templates with error handling
	 * This handles template iteration and individual failures
	 *
	 * @return array All email templates
	 * @spec   openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function getAllEmailTemplates(): array {
		$templateTypes = ['organization_registration', 'organization_activation', 'user_creation', 'user_organisation'];
		$templates = [];

		foreach ($templateTypes as $templateName) {
			try {
				$templates[$templateName] = $this->getEmailTemplate(templateName: $templateName);
			} catch (\Exception $e) {
				$this->logger->warning("Failed to get template {$templateName}", ['error' => $e->getMessage()]);
				$templates[$templateName] = null;
			}
		}

		return $templates;
	}//end getAllEmailTemplates()
}//end class
