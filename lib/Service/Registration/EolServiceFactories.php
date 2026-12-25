<?php

/**
 * Hand-built factories of the EOL services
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

use OCA\Stackiq\Service\ConnectionReportService;
use OCA\Stackiq\Service\EolMatcherService;
use OCA\Stackiq\Service\EolSyncService;
use OCA\Stackiq\Service\Settings\EolSyncSettings;
use OCA\Stackiq\Service\SettingsService;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The EOL feed services, wired by hand and split out of ServiceFactories to
 * keep that class under the method-count limit.
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Registration
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class EolServiceFactories {

	/**
	 * Register the EOL matcher and sync services (eol-feed-integration).
	 *
	 * EolMatcherService has zero OCP dependencies by design: pure matching logic.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function registerEolServices(IRegistrationContext $context): void {
		$context->registerService(
			EolMatcherService::class,
			static fn (): EolMatcherService => new EolMatcherService()
		);
		$context->registerService(
			EolSyncService::class,
			static fn ($container): EolSyncService => self::makeEolSyncService(container: $container)
		);
	}//end registerEolServices()

	/**
	 * Build the EOL sync service (same connection-report reason as the federation service).
	 *
	 * @param ContainerInterface $container Service container
	 *
	 * @return EolSyncService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeEolSyncService(ContainerInterface $container): EolSyncService {
		return new EolSyncService(
			settingsService: $container->get(SettingsService::class),
			eolSyncSettings: $container->get(EolSyncSettings::class),
			matcher: $container->get(EolMatcherService::class),
			timeFactory: $container->get('OCP\AppFramework\Utility\ITimeFactory'),
			logger: $container->get(LoggerInterface::class),
			connectionReports: $container->get(ConnectionReportService::class)
		);
	}//end makeEolSyncService()
}//end class
