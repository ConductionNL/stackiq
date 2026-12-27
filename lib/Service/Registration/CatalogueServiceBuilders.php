<?php

/**
 * The hand-built module, publication, review and SBOM services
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

use OCA\Stackiq\Service\ModuleVersionService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\PublicationService;
use OCA\Stackiq\Service\ReviewAggregateService;
use OCA\Stackiq\Service\ReviewService;
use OCA\Stackiq\Service\SbomImportService;
use OCA\Stackiq\Service\SbomParserService;
use OCA\Stackiq\Service\SettingsService;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The hand-built module, publication, review and SBOM services, each built from the app container.
 *
 * ServiceFactories registers them; one builder per group keeps each class
 * within the method-count threshold.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class CatalogueServiceBuilders {

	/**
	 * Build a service whose constructor takes only the container, the settings service and the logger.
	 *
	 * @param class-string<T>    $class     The service class.
	 * @param ContainerInterface $container The app container.
	 *
	 * @return T The service.
	 *
	 * @template T of object
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function storeService(string $class, ContainerInterface $container): object {
		return new $class(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end storeService()

	/**
	 * Build the open-data publication service with the organisation profile writer.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return PublicationService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function publicationService(ContainerInterface $container): PublicationService {
		return new PublicationService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			profiles: $container->get(OrganisationProfileWriter::class)
		);
	}//end publicationService()

	/**
	 * Build the authenticated review-submission service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ReviewService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function reviewService(ContainerInterface $container): ReviewService {
		return new ReviewService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			userSession: $container->get(\OCP\IUserSession::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end reviewService()

	/**
	 * Build the public approved-only review aggregate service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ReviewAggregateService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function reviewAggregateService(ContainerInterface $container): ReviewAggregateService {
		return new ReviewAggregateService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end reviewAggregateService()

	/**
	 * Build the module version service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ModuleVersionService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function moduleVersionService(ContainerInterface $container): ModuleVersionService {
		return new ModuleVersionService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end moduleVersionService()

	/**
	 * Build the SBOM import on the registered parser and progress tracker.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SbomImportService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function sbomImportService(ContainerInterface $container): SbomImportService {
		return new SbomImportService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			parser: $container->get(SbomParserService::class),
			progressTracker: $container->get(ProgressTracker::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end sbomImportService()
}//end class
