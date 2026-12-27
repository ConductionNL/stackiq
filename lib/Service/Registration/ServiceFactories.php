<?php

/**
 * Hand-built factories of the services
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

use OCA\OpenRegister\Contract\ObjectServiceInterface;
use OCA\OpenRegister\Db\OrganisationMapper;
use OCA\OpenRegister\Service\OrganisationService as OpenRegisterOrganisationService;
use OCA\Stackiq\Portal\PortalSignIn;
use OCA\Stackiq\Service\ArchiMateExportService;
use OCA\Stackiq\Service\ArchiMateImportService;
use OCA\Stackiq\Service\ArchiMateService;
use OCA\Stackiq\Service\ConnectionReportService;
use OCA\Stackiq\Service\ContactpersoonService;
use OCA\Stackiq\Service\ContractApprovalService;
use OCA\Stackiq\Service\ContractStatusService;
use OCA\Stackiq\Service\FacetService;
use OCA\Stackiq\Service\Federation\FederationConfig;
use OCA\Stackiq\Service\Federation\FederationMerger;
use OCA\Stackiq\Service\Federation\FederationService;
use OCA\Stackiq\Service\Federation\PeerCatalogClient;
use OCA\Stackiq\Service\GebruikSyncService;
use OCA\Stackiq\Service\IntakeService;
use OCA\Stackiq\Service\MergeOrganisatieService;
use OCA\Stackiq\Service\ModerationService;
use OCA\Stackiq\Service\ModuleComplianceService;
use OCA\Stackiq\Service\ModuleRegistrationService;
use OCA\Stackiq\Service\ModuleVersionService;
use OCA\Stackiq\Service\OrganisatieService;
use OCA\Stackiq\Service\OrganisationMemberAdder;
use OCA\Stackiq\Service\OrganizationSyncService;
use OCA\Stackiq\Service\ProgressTracker;
use OCA\Stackiq\Service\Organisation\OrganisationProfileWriter;
use OCA\Stackiq\Service\PublicationService;
use OCA\Stackiq\Service\ReviewAggregateService;
use OCA\Stackiq\Service\ReviewService;
use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\RoleGroupMap;
use OCA\Stackiq\Service\SbomImportService;
use OCA\Stackiq\Service\SbomParserService;
use OCA\Stackiq\Service\Settings\CatalogueLocator;
use OCA\Stackiq\Service\Settings\EmailSettings;
use OCA\Stackiq\Service\Settings\RoleGroupSettings;
use OCA\Stackiq\Service\SettingsService;
use OCA\Stackiq\Service\Stackiq\ContactPersonCollaborators;
use OCA\Stackiq\Service\Stackiq\ContactPersonEmail;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCA\Stackiq\Service\Stackiq\HierarchyHandler;
use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCA\Stackiq\Service\StackiqContactSyncService;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCA\Stackiq\Service\ViewQueryBuilder;
use OCA\Stackiq\Service\ViewService;
use OCA\Stackiq\Service\ViewEnrichmentCache;
use OCA\Stackiq\Service\ViewOpenRegisterAccess;
use OCA\Stackiq\Service\ViewRegisterReader;
use OCP\App\IAppManager;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\IEventDispatcher;
use OCP\Http\Client\IClientService;
use OCP\IAppConfig;
use OCP\ICacheFactory;
use OCP\IConfig;
use OCP\IDBConnection;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use OCA\Stackiq\Service\Environment\ProbeRunner;

/**
 * The services whose constructor arguments are wired by hand, one method per
 * domain, in a fixed order.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 * @SuppressWarnings(PHPMD.ExcessiveClassLength)
 *
 * @category Service
 * @package  OCA\Stackiq\Service\Registration
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class ServiceFactories {

	/**
	 * Register the four Stackiq handler services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function registerHandlerServices(IRegistrationContext $context): void {
		$context->registerService('OCA\Stackiq\Service\Stackiq\OrganizationHandler', static fn ($c) => self::makeOrganizationHandler(c: $c));
		$context->registerService('OCA\Stackiq\Service\Stackiq\ContactPersonHandler', static fn ($c) => self::makeContactPersonHandler(c: $c));
		$context->registerService('OCA\Stackiq\Service\Stackiq\GroupHandler', static fn ($c) => self::makeGroupHandler(c: $c));
		// On the organisation and contact person handlers registered above.
		$context->registerService('OCA\Stackiq\Service\Stackiq\HierarchyHandler', static fn ($c) => self::makeHierarchyHandler(c: $c));
	}//end registerHandlerServices()

	/**
	 * Build the organisation handler.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return OrganizationHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeOrganizationHandler(ContainerInterface $c): OrganizationHandler {
		return new OrganizationHandler(
			_groupManager: $c->get(IGroupManager::class),
			_userManager: $c->get(IUserManager::class),
			_container: $c,
			_appManager: $c->get(IAppManager::class),
			_logger: $c->get(LoggerInterface::class)
		);
	}//end makeOrganizationHandler()

	/**
	 * Build the contact person handler with its collaborators.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return ContactPersonHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeContactPersonHandler(ContainerInterface $c): ContactPersonHandler {
		return new ContactPersonHandler(
			_userManager: $c->get(IUserManager::class),
			_secureRandom: $c->get(ISecureRandom::class),
			_groupManager: $c->get(IGroupManager::class),
			_config: $c->get(IAppConfig::class),
			_container: $c,
			_appManager: $c->get(IAppManager::class),
			_logger: $c->get(LoggerInterface::class),
			_emailService: $c->get(SymfonyEmailService::class),
			config: $c->get(IConfig::class),
			collaborators: new ContactPersonCollaborators(
				roleGroupMap: $c->get(RoleGroupMap::class),
				contactPersonEmail: $c->get(ContactPersonEmail::class),
				portalSignIn: $c->get(PortalSignIn::class)
			)
		);
	}//end makeContactPersonHandler()

	/**
	 * Build the group handler.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return GroupHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeGroupHandler(ContainerInterface $c): GroupHandler {
		return new GroupHandler(
			_groupManager: $c->get(IGroupManager::class),
			_userManager: $c->get(IUserManager::class),
			_appConfig: $c->get(IAppConfig::class),
			_container: $c,
			_appManager: $c->get(IAppManager::class),
			_logger: $c->get(LoggerInterface::class),
			_roleGrantSync: $c->get(RoleGrantSync::class)
		);
	}//end makeGroupHandler()

	/**
	 * Build the hierarchy handler on the registered organisation and contact person handlers.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return HierarchyHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeHierarchyHandler(ContainerInterface $c): HierarchyHandler {
		return new HierarchyHandler(
			_organizationHandler: $c->get('OCA\Stackiq\Service\Stackiq\OrganizationHandler'),
			_contactPersonHandler: $c->get('OCA\Stackiq\Service\Stackiq\ContactPersonHandler'),
			_logger: $c->get(LoggerInterface::class),
			_userManager: $c->get(IUserManager::class),
			_groupManager: $c->get(IGroupManager::class)
		);
	}//end makeHierarchyHandler()

	/**
	 * Register the domain services, one domain after the other.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function registerDomainServices(IRegistrationContext $context): void {
		$this->registerOrganisationServices(context: $context);
		$this->registerSettingsServices(context: $context);
		$this->registerSyncServices(context: $context);
		$this->registerModuleServices(context: $context);
		$this->registerReviewAndSbomServices(context: $context);
		$this->registerArchiMateServices(context: $context);
		$this->registerViewServices(context: $context);
		$this->registerContractServices(context: $context);
		$this->registerFederationServices(context: $context);
		(new EolServiceFactories())->register(context: $context);
		$this->registerProbeServices(context: $context);
	}//end registerDomainServices()

	/**
	 * Register the uptime probe runner with a user agent that names the app
	 * version, `Stackiq-Probe/<version>`, so a monitored site can tell the
	 * probe from a visitor.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
	 */
	private function registerProbeServices(IRegistrationContext $context): void {
		$context->registerService(
			ProbeRunner::class,
			static function ($container) {
				$version = (string) $container->get('OCP\App\IAppManager')->getAppVersion('stackiq');
				return new ProbeRunner(
					clientService: $container->get('OCP\Http\Client\IClientService'),
					container: $container,
					parts: $container->get('OCA\Stackiq\Service\Environment\ProbeCollaborators'),
					userAgent: rtrim('Stackiq-Probe/'.$version, '/'),
				);
			}
		);
	}//end registerProbeServices()

	/**
	 * Register the organisation, merge and contact person services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerOrganisationServices(IRegistrationContext $context): void {
		// Organization event listeners removed - now using cron job for organization synchronization.
		// Contact person event listeners are still active for real-time processing.
		$context->registerService(OrganisatieService::class, static fn ($container) => self::makeOrganisatieService(container: $container));

		// The organisation-merge service (VNG Softwarecatalogus #141, gemeentelijke herindeling / leveranciersovername).
		$context->registerService(MergeOrganisatieService::class, static fn ($container) => self::makeMergeService(container: $container));

		$context->registerService(ContactpersoonService::class, static fn ($container) => self::makeContactpersoonService(container: $container));
	}//end registerOrganisationServices()

	/**
	 * Build the organisation service.
	 *
	 * @param object $container The service container
	 *
	 * @return OrganisatieService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeOrganisatieService(object $container): OrganisatieService {
		return new OrganisatieService(
			logger: $container->get('Psr\Log\LoggerInterface'),
			container: $container,
			appManager: $container->get('OCP\App\IAppManager'),
			memberAdder: self::makeMemberAdder(container: $container),
		);
	}//end makeOrganisatieService()

	/**
	 * Build the organisation member adder.
	 *
	 * @param object $container The service container
	 *
	 * @return OrganisationMemberAdder
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeMemberAdder(object $container): OrganisationMemberAdder {
		return new OrganisationMemberAdder(
			logger: $container->get('Psr\Log\LoggerInterface'),
			container: $container,
			userManager: $container->get(IUserManager::class),
			emailService: $container->get(SymfonyEmailService::class),
		);
	}//end makeMemberAdder()

	/**
	 * Build the organisation-merge service.
	 *
	 * @param object $container The service container
	 *
	 * @return MergeOrganisatieService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeMergeService(object $container): MergeOrganisatieService {
		return new MergeOrganisatieService(
			container: $container,
			appManager: $container->get('OCP\App\IAppManager'),
			groupManager: $container->get(IGroupManager::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			eventDispatcher: $container->get(IEventDispatcher::class),
			settingsService: $container->get(SettingsService::class),
			organisationService: $container->get(OrganisatieService::class),
			progressTracker: $container->get(ProgressTracker::class),
			organizationHandler: $container->get(OrganizationHandler::class),
		);
	}//end makeMergeService()

	/**
	 * Build the contact person service.
	 *
	 * @param object $container The service container
	 *
	 * @return ContactpersoonService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeContactpersoonService(object $container): ContactpersoonService {
		return new ContactpersoonService(
			contactPersonHandler: $container->get(ContactPersonHandler::class),
			groupHandler: $container->get(GroupHandler::class),
			hierarchyHandler: $container->get(HierarchyHandler::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			container: $container,
			appManager: $container->get('OCP\App\IAppManager'),
			config: $container->get(IAppConfig::class),
			settingsService: $container->get(SettingsService::class),
			contactPersonEmail: $container->get(ContactPersonEmail::class),
		);
	}//end makeContactpersoonService()

	/**
	 * Register the email and settings services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerSettingsServices(IRegistrationContext $context): void {
		// Register email service.
		$context->registerService(
			SymfonyEmailService::class,
			function ($container) {
				return new SymfonyEmailService(
					config: $container->get(IAppConfig::class),
					logger: $container->get('Psr\Log\LoggerInterface'),
					emailSettings: $container->get(EmailSettings::class),
					portalSignIn: $container->get(PortalSignIn::class)
				);
			}
		);

		// Register settings service.
		$context->registerService(
			SettingsService::class,
			function ($container) {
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
			}
		);
	}//end registerSettingsServices()

	/**
	 * Register the organisation, contacts and gebruik sync services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerSyncServices(IRegistrationContext $context): void {
		// Register organization sync service.
		$context->registerService(
			OrganizationSyncService::class,
			function ($container) {
				return new OrganizationSyncService(
					organisationService: $container->get(OrganisatieService::class),
					contactPersonService: $container->get(ContactpersoonService::class),
					emailService: $container->get(SymfonyEmailService::class),
					config: $container->get(IAppConfig::class),
					logger: $container->get('Psr\Log\LoggerInterface'),
					settingsService: $container->get(SettingsService::class),
					db: $container->get(IDBConnection::class),
					contactpersonHandler: $container->get(ContactPersonHandler::class),
					container: $container,
					// ADR-084: the published contract, resolved through the alias
					// registered above, not the concrete OpenRegister class.
					objectService: $container->get(ObjectServiceInterface::class),
					organisationMapper: $container->get(OrganisationMapper::class),
				);
			}
		);

		// Register the Nextcloud-Contacts bridge (identity → NC addressbook,
		// relationship records keyed by contactsUid; ADR-019/ADR-022).
		$context->registerService(
			StackiqContactSyncService::class,
			function ($container) {
				return new StackiqContactSyncService(
					contactsManager: $container->get('OCP\Contacts\IManager'),
					logger: $container->get('Psr\Log\LoggerInterface'),
					container: $container,
					userSession: $container->get('OCP\IUserSession')
				);
			}
		);

		// Register gebruik sync service.
		$context->registerService(
			GebruikSyncService::class,
			function ($container) {
				return new GebruikSyncService(
					logger: $container->get('Psr\Log\LoggerInterface'),
					settingsService: $container->get(SettingsService::class),
					objectService: $container->get(ObjectServiceInterface::class),
				);
			}
		);
	}//end registerSyncServices()

	/**
	 * Register the module compliance, registration, publication, intake and moderation services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerModuleServices(IRegistrationContext $context): void {
		// Event listener uses direct service access like OpenCatalogi - no service registration needed.
		$context->registerService(
			ModuleComplianceService::class,
			static fn ($c) => self::storeService(class: ModuleComplianceService::class, container: $c)
		);
		// Auto-sets registeredBy.
		$context->registerService(
			ModuleRegistrationService::class,
			static fn ($c) => self::storeService(class: ModuleRegistrationService::class, container: $c)
		);
		// Sets or clears publicatiedatum, the live OR RBAC publish gate (no @self.published, no app-local flag).
		$context->registerService(PublicationService::class, static fn ($container) => self::makePublicationService(container: $container));
		// Anonymous registration intake: queued as registratiestatus=pending, no publicatiedatum, invisible until approved.
		$context->registerService(
			IntakeService::class,
			static fn ($c) => self::storeService(class: IntakeService::class, container: $c)
		);
		// The registration and review moderation queue (also moderates beoordeeling, stackiq#375).
		$context->registerService(
			ModerationService::class,
			static fn ($c) => self::storeService(class: ModerationService::class, container: $c)
		);
	}//end registerModuleServices()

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
	private static function storeService(string $class, ContainerInterface $container): object {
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
	private static function makePublicationService(ContainerInterface $container): PublicationService {
		return new PublicationService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface'),
			profiles: $container->get(OrganisationProfileWriter::class)
		);
	}//end makePublicationService()

	/**
	 * Register the review, module version and SBOM services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerReviewAndSbomServices(IRegistrationContext $context): void {
		// Authenticated review submission (catalog-ratings, stackiq#375); the author comes from IUserSession, never from client input.
		$context->registerService(ReviewService::class, static fn ($container) => self::makeReviewService(container: $container));
		// The public approved-only review aggregate, split from ReviewService to keep each class under the complexity budget.
		$context->registerService(ReviewAggregateService::class, static fn ($container) => self::makeReviewAggregateService(container: $container));
		// Creates the default 1.0.0 version for a new module.
		$context->registerService(ModuleVersionService::class, static fn ($container) => self::makeModuleVersionService(container: $container));
		// The pure SBOM parser (no OR/HTTP dependency, ADR-008).
		$context->registerService(SbomParserService::class, static fn () => new SbomParserService());
		// The SBOM import: parse, replace the previous component set, bulk-save the new set, record provenance.
		$context->registerService(SbomImportService::class, static fn ($container) => self::makeSbomImportService(container: $container));
	}//end registerReviewAndSbomServices()

	/**
	 * Build the authenticated review-submission service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ReviewService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeReviewService(ContainerInterface $container): ReviewService {
		return new ReviewService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			userSession: $container->get(\OCP\IUserSession::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end makeReviewService()

	/**
	 * Build the public approved-only review aggregate service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ReviewAggregateService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeReviewAggregateService(ContainerInterface $container): ReviewAggregateService {
		return new ReviewAggregateService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end makeReviewAggregateService()

	/**
	 * Build the module version service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ModuleVersionService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeModuleVersionService(ContainerInterface $container): ModuleVersionService {
		return new ModuleVersionService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end makeModuleVersionService()

	/**
	 * Build the SBOM import on the registered parser and progress tracker.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return SbomImportService The service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeSbomImportService(ContainerInterface $container): SbomImportService {
		return new SbomImportService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			parser: $container->get(SbomParserService::class),
			progressTracker: $container->get(ProgressTracker::class),
			logger: $container->get('Psr\Log\LoggerInterface')
		);
	}//end makeSbomImportService()

	/**
	 * Register the ArchiMate import and export services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerArchiMateServices(IRegistrationContext $context): void {
		$context->registerService(ArchiMateImportService::class, static fn ($container) => self::makeArchiMateImportService(container: $container));
		$context->registerService(ArchiMateExportService::class, static fn ($container) => self::makeArchiMateExportService(container: $container));
		// The import/export facade, on the import and export services registered above.
		$context->registerService(ArchiMateService::class, static fn ($container) => self::makeArchiMateService(container: $container));
	}//end registerArchiMateServices()

	/**
	 * Build the ArchiMate import service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ArchiMateImportService The import service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeArchiMateImportService(ContainerInterface $container): ArchiMateImportService {
		return new ArchiMateImportService(
			config: $container->get(IAppConfig::class),
			userSession: $container->get('OCP\IUserSession'),
			appManager: $container->get('OCP\App\IAppManager'),
			container: $container,
			logger: $container->get('Psr\Log\LoggerInterface'),
			settingsService: $container->get(SettingsService::class),
			organisationService: $container->get(OpenRegisterOrganisationService::class),
			dbConnection: $container->get(IDBConnection::class),
			progressTracker: $container->get(ProgressTracker::class)
		);
	}//end makeArchiMateImportService()

	/**
	 * Build the ArchiMate export service.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ArchiMateExportService The export service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeArchiMateExportService(ContainerInterface $container): ArchiMateExportService {
		return new ArchiMateExportService(logger: $container->get('Psr\Log\LoggerInterface'));
	}//end makeArchiMateExportService()

	/**
	 * Build the ArchiMate import/export service on the registered import and export services.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ArchiMateService The import/export service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeArchiMateService(ContainerInterface $container): ArchiMateService {
		return new ArchiMateService(
			config: $container->get(IAppConfig::class),
			userSession: $container->get('OCP\IUserSession'),
			appManager: $container->get('OCP\App\IAppManager'),
			container: $container,
			logger: $container->get('Psr\Log\LoggerInterface'),
			settingsService: $container->get(SettingsService::class),
			importService: $container->get(ArchiMateImportService::class),
			exportService: $container->get(ArchiMateExportService::class),
			progressTracker: $container->get(ProgressTracker::class)
		);
	}//end makeArchiMateService()

	/**
	 * Register the view, facet and progress tracking services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerViewServices(IRegistrationContext $context): void {
		// View service for ArchiMate views with enrichment capabilities.
		$context->registerService(ViewService::class, static fn ($container) => self::viewService(container: $container));
		// Facet aggregation over the GEMMA dimensions (gemma-faceted-search).
		$context->registerService(FacetService::class, static fn ($container) => self::makeFacetService(container: $container));
		$context->registerService(ProgressTracker::class, static fn ($container) => self::makeProgressTracker(container: $container));
	}//end registerViewServices()

	/**
	 * Build the facet service on the registered ArchiMate service and view query builder.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return FacetService The facet service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeFacetService(ContainerInterface $container): FacetService {
		return new FacetService(
			container: $container,
			catalogue: $container->get(CatalogueLocator::class),
			archiMateService: $container->get(ArchiMateService::class),
			queryBuilder: $container->get(ViewQueryBuilder::class),
			userSession: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			cacheFactory: $container->get(ICacheFactory::class)
		);
	}//end makeFacetService()

	/**
	 * Build the progress tracker, whose progress lives in the distributed cache.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ProgressTracker The progress tracker.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeProgressTracker(ContainerInterface $container): ProgressTracker {
		return new ProgressTracker(
			cacheFactory: $container->get(ICacheFactory::class),
			userSession: $container->get('OCP\IUserSession'),
			logger: $container->get('Psr\Log\LoggerInterface'),
			config: $container->get(IConfig::class),
			appConfig: $container->get(IAppConfig::class)
		);
	}//end makeProgressTracker()

	/**
	 * Build the view service with its OpenRegister reader.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return ViewService The view service.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function viewService(ContainerInterface $container): ViewService {
		$logger   = $container->get('Psr\Log\LoggerInterface');
		$settings = $container->get(SettingsService::class);
		// The shared instance, so the organisation ViewController picks for a request reaches every read.
		$access   = $container->get(ViewOpenRegisterAccess::class);
		$caches   = $container->get(ICacheFactory::class);
		$cache    = $caches->createDistributed(prefix: 'stackiq_views');
		$reader   = new ViewRegisterReader(access: $access, logger: $logger, settingsService: $settings, viewsCache: $cache);
		$answers  = new ViewEnrichmentCache(cacheFactory: $caches, access: $access);
		return new ViewService(logger: $logger, settingsService: $settings, reader: $reader, cache: $answers);
	}//end viewService()

	/**
	 * Register the contract status and approval services.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerContractServices(IRegistrationContext $context): void {
		$context->registerService(
			ContractStatusService::class,
			static fn ($container): ContractStatusService => self::makeContractStatusService(container: $container)
		);
		$context->registerService(
			ContractApprovalService::class,
			static fn ($container): ContractApprovalService => self::makeContractApprovalService(container: $container)
		);
	}//end registerContractServices()

	/**
	 * Build the contract-status maintenance service.
	 *
	 * @param ContainerInterface $container Service container
	 *
	 * @return ContractStatusService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeContractStatusService(ContainerInterface $container): ContractStatusService {
		return new ContractStatusService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			logger: $container->get(LoggerInterface::class),
			appConfig: $container->get(\OCP\IAppConfig::class)
		);
	}//end makeContractStatusService()

	/**
	 * Build the contract-approval delegation service.
	 *
	 * Delegation runs in-process via decidesk's DecisionRequestedEvent /
	 * DecisionConcludedEvent contract (IEventDispatcher): no HTTP client, no polling job.
	 *
	 * @param ContainerInterface $container Service container
	 *
	 * @return ContractApprovalService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeContractApprovalService(ContainerInterface $container): ContractApprovalService {
		return new ContractApprovalService(
			container: $container,
			settingsService: $container->get(SettingsService::class),
			eventDispatcher: $container->get('OCP\EventDispatcher\IEventDispatcher'),
			logger: $container->get(LoggerInterface::class)
		);
	}//end makeContractApprovalService()

	/**
	 * Register the federation configuration, merger and service.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function registerFederationServices(IRegistrationContext $context): void {
		$context->registerService(
			FederationConfig::class,
			static fn ($container): FederationConfig => new FederationConfig(appConfig: $container->get(IAppConfig::class))
		);
		$context->registerService(
			PeerCatalogClient::class,
			static fn ($container): PeerCatalogClient => self::makePeerCatalogClient(container: $container)
		);
		$context->registerService(
			FederationMerger::class,
			static fn (): FederationMerger => new FederationMerger()
		);
		$context->registerService(
			FederationService::class,
			static fn ($container): FederationService => self::makeFederationService(container: $container)
		);
	}//end registerFederationServices()

	/**
	 * Build the peer catalogue client.
	 *
	 * @param ContainerInterface $container Service container
	 *
	 * @return PeerCatalogClient
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makePeerCatalogClient(ContainerInterface $container): PeerCatalogClient {
		return new PeerCatalogClient(
			clientService: $container->get(IClientService::class),
			config: $container->get(FederationConfig::class),
			logger: $container->get(LoggerInterface::class)
		);
	}//end makePeerCatalogClient()

	/**
	 * Build the federation service.
	 *
	 * The integriq connection report (adopt-connection-registry) is passed by name:
	 * this factory is hand-built, so the constructor default of null would otherwise
	 * switch every federation report off without a sound.
	 *
	 * @param ContainerInterface $container Service container
	 *
	 * @return FederationService
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private static function makeFederationService(ContainerInterface $container): FederationService {
		return new FederationService(
			container: $container,
			appManager: $container->get(IAppManager::class),
			config: $container->get(FederationConfig::class),
			merger: $container->get(FederationMerger::class),
			settingsService: $container->get(SettingsService::class),
			logger: $container->get(LoggerInterface::class),
			connectionReports: $container->get(ConnectionReportService::class)
		);
	}//end makeFederationService()
}//end class
