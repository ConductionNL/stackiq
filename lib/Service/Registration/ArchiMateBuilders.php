<?php

/**
 * The hand-built ArchiMate, facet and progress tracking services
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

use OCA\OpenRegister\Service\OrganisationService as OpenRegisterOrganisationService;
use OCA\Stackiq\Service\ArchiMateExportService;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\ViewQueryBuilder;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The hand-built ArchiMate, facet and progress tracking services, each built from the app container.
 *
 * ServiceFactories registers them; one builder per group keeps each class
 * within the method-count threshold.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) -- a composition root names every class it builds and each of its dependencies.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class ArchiMateBuilders {

	/**
	 * Build the ArchiMate import service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ArchiMateImportService The import service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function archiMateImportService(ContainerInterface $container): ArchiMateImportService {
		return new ArchiMateImportService(
			...self::sharedArguments(container: $container),
			organisationService: $container->get(OpenRegisterOrganisationService::class),
			dbConnection: $container->get(IDBConnection::class),
			progressTracker: $container->get(ProgressTracker::class)
		);
	}//end archiMateImportService()

	/**
	 * Build the ArchiMate export service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ArchiMateExportService The export service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function archiMateExportService(ContainerInterface $container): ArchiMateExportService {
		return new ArchiMateExportService(logger: $container->get('Psr\Log\LoggerInterface'));
	}//end archiMateExportService()

	/**
	 * Build the ArchiMate import/export service on the registered import and export services.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ArchiMateService The import/export service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function archiMateService(ContainerInterface $container): ArchiMateService {
		// ArchiMateService takes no user session; the shared arguments carry one for the import service.
		$shared = self::sharedArguments(container: $container);
		unset($shared['userSession']);

		return new ArchiMateService(
			...$shared,
			importService: $container->get(ArchiMateImportService::class),
			exportService: $container->get(ArchiMateExportService::class),
			progressTracker: $container->get(ProgressTracker::class)
		);
	}//end archiMateService()

	/**
	 * The constructor arguments the ArchiMate import service and the import/export service share.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return array{config: IAppConfig, userSession: \OCP\IUserSession, appManager: IAppManager, container: ContainerInterface,
	 *     logger: LoggerInterface, settingsService: SettingsService} The arguments by name.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function sharedArguments(ContainerInterface $container): array {
		return [
			'config'          => $container->get(IAppConfig::class),
			'userSession'     => $container->get('OCP\IUserSession'),
			'appManager'      => $container->get('OCP\App\IAppManager'),
			'container'       => $container,
			'logger'          => $container->get('Psr\Log\LoggerInterface'),
			'settingsService' => $container->get(SettingsService::class),
		];
	}//end sharedArguments()

	/**
	 * Build the facet service on the registered ArchiMate service and view query builder.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return FacetService The facet service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function facetService(ContainerInterface $container): FacetService {
		return new FacetService(
			container: $container,
			catalogue: $container->get(CatalogueLocator::class),
			archiMateService: $container->get(ArchiMateService::class),
			queryBuilder: $container->get(ViewQueryBuilder::class),
			userSession: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			cacheFactory: $container->get(ICacheFactory::class)
		);
	}//end facetService()

	/**
	 * Build the progress tracker, whose progress lives in the distributed cache.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ProgressTracker The progress tracker.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function progressTracker(ContainerInterface $container): ProgressTracker {
		return new ProgressTracker(
			cacheFactory: $container->get(ICacheFactory::class),
			userSession: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			config: $container->get(IConfig::class),
			appConfig: $container->get(IAppConfig::class)
		);
	}//end progressTracker()
}//end class
