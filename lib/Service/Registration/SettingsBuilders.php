<?php

/**
 * The hand-built mail and settings services
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Registration
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Registration;

use OCA\Stackiq\Portal\PortalSignIn;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\IAppConfig;
use OCP\IGroupManager;
use Psr\Container\ContainerInterface;

/**
 * The hand-built mail and settings services, each built from the app container.
 *
 * ServiceFactories registers them; one builder per group keeps each class
 * within the method-count threshold.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class SettingsBuilders {

	/**
	 * Build the mail service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SymfonyEmailService The mail service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function emailService(ContainerInterface $container): SymfonyEmailService {
		return new SymfonyEmailService(
			config: $container->get(IAppConfig::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			emailSettings: $container->get(EmailSettings::class),
			portalSignIn: $container->get(PortalSignIn::class)
		);
	}//end emailService()

	/**
	 * Build the settings service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SettingsService The settings service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function settingsService(ContainerInterface $container): SettingsService {
		return new SettingsService(
			catalogue: $container->get(CatalogueLocator::class),
			config: $container->get(IAppConfig::class),
			request: $container->get('OCP\IRequest'),
			roleGroupSettings: $container->get(RoleGroupSettings::class),
			container: $container,
			appManager: $container->get('OCP\App\IAppManager'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			groupManager: $container->get(IGroupManager::class),
			l10n: $container->get('OCP\IL10N'),
			emailSettings: $container->get(EmailSettings::class)
		);
	}//end settingsService()
}//end class
