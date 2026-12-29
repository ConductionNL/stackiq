<?php

/**
 * Stackiq Application
 *
 * This file contains the main application class for the Stackiq app.
 *
 * @category  Application
 * @package   OCA\Stackiq\AppInfo
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/method-decomposition/spec.md
 *
 * SPDX-FileCopyrightText: 2024 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\AppInfo;

use OCA\Stackiq\BackgroundJob\JobRegistrar;
use OCA\Stackiq\Controller\ControllerRegistrar;
use OCA\Stackiq\Controller\HealthController;
use OCA\Stackiq\Dashboard\ConceptOrganisatiesWidget;
use OCA\Stackiq\EventListener\ListenerRegistrar;
use OCA\Stackiq\Kernel\AppIdentity;
use OCA\Stackiq\Middleware\MiddlewareRegistrar;
use OCA\Stackiq\Service\ServiceRegistrar;
use OCA\Stackiq\Service\ViewDocumentGateway;
use OCP\AppFramework\App;
use OCP\AppFramework\Bootstrap\IBootContext;
use OCP\AppFramework\Bootstrap\IBootstrap;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\AppFramework\Services\IInitialState;
use OCP\IAppConfig;
use Override;
use Psr\Container\ContainerInterface;
use OCA\Stackiq\Listener\ClientEnvironmentsListener;
use OCA\Stackiq\Listener\McpToolProvidersListener;
use OCA\Stackiq\Listener\OrganisationPublicationListener;
use OCA\OpenRegister\Mcp\RegisterMcpToolProvidersEvent;

/**
 * Main Application class for Stackiq
 *
 * @category Application
 * @package  OCA\Stackiq\AppInfo
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects)
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * @spec openspec/specs/platform-properties/spec.md#requirement-the-catalogue-runs-on-the-customers-own-nextcloud-req-plat-001
 * @spec openspec/specs/platform-properties/spec.md#requirement-catalogue-data-is-read-and-written-through-a-rest-api-req-plat-002
 */
class Application extends App implements IBootstrap {
	/**
	 * The application ID, kept here for code that reads it from the bootstrap class
	 */
	public const APP_ID = AppIdentity::APP_ID;

	/**
	 * Application constructor
	 */
	public function __construct() {
		parent::__construct(appName: self::APP_ID);
	}//end __construct()

	/**
	 * Register event listeners and services
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/settings-service/spec.md
	 */
	#[Override]
	public function register(IRegistrationContext $context): void {
		include_once __DIR__ . '/../../vendor/autoload.php';

		// The service bindings and the handler factories (ADR-084 aliases included)
		// live with the Service component.
		(new ServiceRegistrar())->register(context: $context);

		// The event-listener bindings live with the EventListener component.
		(new ListenerRegistrar())->register(context: $context);

		$this->registerDomainServices(context: $context);

		// StackIQ's MCP tool provider, under the key OpenRegister enumerates.
		$this->registerMcpToolProvider(context: $context);

		// The middleware registrations live with the Middleware component.
		(new MiddlewareRegistrar())->register(context: $context);

		$this->registerObservabilityControllers(context: $context);
		$this->registerStoreController(context: $context);
	}//end register()

	/**
	 * Point the health and metrics controllers at the OpenRegister AppHost generics.
	 *
	 * Stackiq had no health or metrics endpoint: `/api/settings/status` reports
	 * whether the settings are configured, and a probe that read it as health
	 * was told "up" while OpenRegister was down. The generics answer from the
	 * manifest's `observability` block (openspec/specs/apphost-adoption).
	 *
	 * Only these two are registered rather than adopting the whole AppHost with
	 * `Bootstrap::register()`: that call also replaces this app's own
	 * SettingsService, ActionAuthService, repair step, admin panel and section
	 * with generics, which the change says to keep (task 2.6) until their
	 * responses are proven identical on a running instance (tasks 0.x and 3.2).
	 *
	 * The factories name OpenRegister classes by string, so nothing is
	 * autoloaded until a request reaches the route. With OpenRegister disabled
	 * the health route answers 503 with the OpenRegister check failed
	 * (HealthController), as ADR-006 asks of a failed
	 * critical check, instead of a 500 error page; metrics are not served then.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-req-aha-001-stackiq-shall-serve-an-adr-006-health-endpoint
	 *
	 * @psalm-suppress UndefinedClass The AppHost generics live in OpenRegister, which is not on the static-analysis path.
	 */
	private function registerObservabilityControllers(IRegistrationContext $context): void {
		$context->registerService(
			'OCA\\Stackiq\\Controller\\HealthController',
			static function (ContainerInterface $container) {
				return self::healthController(container: $container, class: 'OCA\\OpenRegister\\AppHost\\Controller\\GenericHealthController');
			}
		);

		$context->registerService(
			'OCA\\Stackiq\\Controller\\MetricsController',
			static function (ContainerInterface $container) {
				return self::metricsController(container: $container, class: 'OCA\\OpenRegister\\AppHost\\Controller\\GenericMetricsController');
			}
		);
	}//end registerObservabilityControllers()

	/**
	 * Build the health controller, preferring OpenRegister's generic one.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param string             $class     The OpenRegister generic controller class.
	 *
	 * @return object The health controller.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-req-aha-001-stackiq-shall-serve-an-adr-006-health-endpoint
	 *
	 * @psalm-suppress UndefinedClass The AppHost generics live in OpenRegister, which is not on the static-analysis path.
	 */
	private static function healthController(ContainerInterface $container, string $class): object {
		if (class_exists($class) === false) {
			return self::ownHealthController(container: $container);
		}

		return new $class(
			appName: self::APP_ID,
			request: $container->get('OCP\\IRequest'),
			manifestLoader: $container->get('OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'),
			executor: $container->get('OCA\\OpenRegister\\AppHost\\Observability\\HealthCheckExecutor')
		);
	}//end healthController()

	/**
	 * Build the app's own health controller, for when OpenRegister has no generic one.
	 *
	 * @param ContainerInterface $container The app container.
	 *
	 * @return HealthController The health controller.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-req-aha-001-stackiq-shall-serve-an-adr-006-health-endpoint
	 */
	private static function ownHealthController(ContainerInterface $container): HealthController {
		return new HealthController(
			appName: self::APP_ID,
			request: $container->get('OCP\\IRequest'),
			appManager: $container->get('OCP\\App\\IAppManager'),
			db: $container->get('OCP\\IDBConnection')
		);
	}//end ownHealthController()

	/**
	 * Build the metrics controller from OpenRegister's generic one.
	 *
	 * @param ContainerInterface $container The app container.
	 * @param string             $class     The OpenRegister generic controller class.
	 *
	 * @return object The metrics controller.
	 *
	 * @spec openspec/specs/apphost-adoption/spec.md#requirement-req-aha-001-stackiq-shall-serve-an-adr-006-health-endpoint
	 *
	 * @psalm-suppress UndefinedClass The AppHost generics live in OpenRegister, which is not on the static-analysis path.
	 */
	private static function metricsController(ContainerInterface $container, string $class): object {
		return new $class(
			appName: self::APP_ID,
			request: $container->get('OCP\\IRequest'),
			manifestLoader: $container->get('OCA\\OpenRegister\\AppHost\\Observability\\ManifestLoader'),
			engine: $container->get('OCA\\OpenRegister\\AppHost\\Observability\\MetricsEngine'),
			// Without the guard the controller refuses every caller
			// (403), the admin included: it fails closed by design.
			accessGuard: $container->get('OCA\\OpenRegister\\AppHost\\Observability\\MetricsAccessGuard')
		);
	}//end metricsController()

	/**
	 * Point the store routes at OpenRegister's generic store controller.
	 *
	 * The Extensions tab (CnStorePage) reads `/api/store/items`. Without this
	 * binding the route did not exist, the SPA catch-all answered HTML and the
	 * tab said the registry did not answer, with no built-in items. ADR-080
	 * keeps the store plane in OpenRegister: the leaf app aliases its route at
	 * the engine's controller and writes no store controller of its own.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/specs/platform-properties/spec.md
	 *
	 * @psalm-suppress UndefinedClass The AppHost generics live in OpenRegister, which is not on the static-analysis path.
	 */
	private function registerStoreController(IRegistrationContext $context): void {
		$appId = self::APP_ID;

		$context->registerService(
			'OCA\\Stackiq\\Controller\\StoreController',
			static function (ContainerInterface $container) use ($appId) {
				$class = 'OCA\\OpenRegister\\AppHost\\Controller\\GenericStoreController';
				return new $class(
					appName: $appId,
					request: $container->get('OCP\\IRequest'),
					services: $container->get('OCA\\OpenRegister\\AppHost\\Controller\\Support\\GenericStoreControllerServices')
				);
			}
		);
	}//end registerStoreController()

	/**
	 * Wire all domain-level services, the hand-built jobs and controllers, and the widget.
	 *
	 * Each component registers its own factories: the services in
	 * Service\ServiceRegistrar, the jobs in BackgroundJob\JobRegistrar and the
	 * controllers in Controller\ControllerRegistrar.
	 *
	 * @param IRegistrationContext $context Registration context
	 *
	 * @return void
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-9-1
	 */
	private function registerDomainServices(IRegistrationContext $context): void {
		(new ServiceRegistrar())->registerDomainServices(context: $context);
		(new JobRegistrar())->register(context: $context);
		(new ControllerRegistrar())->register(context: $context);

		// Dashboard widgets — see lib/Dashboard/*.php and src/*Widget.js.
		$context->registerDashboardWidget(ConceptOrganisatiesWidget::class);
	}//end registerDomainServices()

	/**
	 * Boot the application
	 *
	 * @param IBootContext $context Boot context
	 *
	 * @return void
	 *
	 * @SuppressWarnings(PHPMD.UnusedFormalParameter)
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	#[Override]
	public function boot(IBootContext $context): void {
		// Background jobs are registered declaratively in appinfo/info.xml.
		// Initialization is handled by the Repair step (InitializeSettings).
		// Provision IAppConfig keys referenced as `@resolve:<key>` sentinels in
		// src/manifest.json so @conduction/nextcloud-vue's resolver chain can
		// pick them up synchronously via @nextcloud/initial-state (Step 1)
		// without falling through to the deferred backend fetch (Step 2).
		// See node_modules/@conduction/nextcloud-vue/src/utils/resolveManifestSentinels.js
		// — readInitialState() calls loadState(appId, key, undefined).
		$container = $this->getContainer();
		$initialState = $container->get(IInitialState::class);
		$appConfig = $container->get(IAppConfig::class);

		$this->provideVoorzieningenRegister(initialState: $initialState, appConfig: $appConfig);
		$this->provideAmefRegister(initialState: $initialState, appConfig: $appConfig);
		$this->provideViewDocumentExport(initialState: $initialState, container: $container);
	}//end boot()

	/**
	 * Provide `voorzieningen_register` for the manifest sentinel.
	 *
	 * @param IInitialState $initialState The initial state service.
	 * @param IAppConfig    $appConfig    The app config.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function provideVoorzieningenRegister(IInitialState $initialState, IAppConfig $appConfig): void {
		// Keys must match every distinct `@resolve:<key>` sentinel in
		// src/manifest.json. Discover with:
		// grep -oE '@resolve:[a-z_]+' src/manifest.json | sort -u.
		//
		// The canonical home for the voorzieningen register id is the
		// `voorzieningen_config` JSON blob (`{"register":"11", ...}`) written
		// by the settings UI / auto-configure flow. The flat scalar key
		// `voorzieningen_register` is a legacy fallback that is usually unset.
		// We must provision the resolved numeric id from whichever source has
		// it, otherwise the manifest sentinel resolves to null and every index
		// page fires `GET .../objects/@resolve:voorzieningen_register/<schema>`
		// (404). See node_modules/@conduction/nextcloud-vue/src/utils/resolveManifestSentinels.js.
		$registerId = $this->resolveVoorzieningenRegisterId(appConfig: $appConfig);
		$provisioned = null;
		if ($registerId !== '') {
			$provisioned = $registerId;
		}

		$initialState->provideInitialState('voorzieningen_register', $provisioned);
	}//end provideVoorzieningenRegister()

	/**
	 * Provide `amef_register` for the manifest sentinel.
	 *
	 * @param IInitialState $initialState The initial state service.
	 * @param IAppConfig    $appConfig    The app config.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function provideAmefRegister(IInitialState $initialState, IAppConfig $appConfig): void {
		// The SECOND register this app owns. lib/Settings/softwarecatalogus_register.json
		// declares two: `voorzieningen` (15 schemas) and `vng-gemma` / AMEF
		// (element, model, property-definition, relation, view). A schema is only
		// fetchable through /api/objects/{register}/{schema} from a register that
		// ATTACHES it — OpenRegister's ObjectService::setSchema() resolves a slug
		// register-scoped and, since its 2026-08-16 change, THROWS on a scoped miss
		// instead of falling back to a global lookup. So the manifest pages whose
		// schema lives in the AMEF register (Standaarden / StandaardDetail, both
		// `schema: element`) need their OWN sentinel; pointing them at
		// `voorzieningen_register` yields `404 {"message":"Schema not found:
		// 'element'"}` on every fetch.
		//
		// Its canonical home is the `amef_config` JSON blob written by
		// SettingsService::configureAmef(), exactly as `voorzieningen_config` is for
		// the register above. configureAmef() detects the register by the PRESENCE of
		// the AMEF core schemas rather than by slug, which is the property this
		// sentinel needs — whatever it selects is by construction a register that
		// carries `element`.
		$amefRegisterId = $this->resolveAmefRegisterId(appConfig: $appConfig);
		$amefProvisioned = null;
		if ($amefRegisterId !== '') {
			$amefProvisioned = $amefRegisterId;
		}

		$initialState->provideInitialState('amef_register', $amefProvisioned);
	}//end provideAmefRegister()

	/**
	 * Provide `view_document_export`: whether filinq's document contract resolves.
	 *
	 * Lazy, so the gateway is only asked when a page renders, not on every
	 * request that boots the app. The view page's Export menu reads it to
	 * disable the Word and PowerPoint actions with the reason when it is false.
	 *
	 * @param IInitialState      $initialState The initial state service.
	 * @param ContainerInterface $container    The app container.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/architecture-view-office-export/spec.md#requirement-req-avo-003-the-document-actions-shall-say-why-they-are-unavailable-when-filinq-cannot-take-the-request
	 */
	private function provideViewDocumentExport(IInitialState $initialState, ContainerInterface $container): void {
		$initialState->provideLazyInitialState(
			'view_document_export',
			static fn (): bool => $container->get(ViewDocumentGateway::class)->isAvailable()
		);
	}//end provideViewDocumentExport()

	/**
	 * Resolve the numeric AMEF (vng-gemma) register id from the canonical config.
	 *
	 * Mirrors resolveVoorzieningenRegisterId() below, over the AMEF key family.
	 * Resolution order:
	 *  1. `amef_config` JSON blob's `register` field — the canonical home written
	 *     by SettingsService::setAmefConfig() from configureAmef().
	 *  2. The same blob's `register_id` field — the legacy shape
	 *     SettingsService::getAmefConfig() assembles when the blob is absent.
	 *  3. The flat `amef_register_id` scalar key — legacy fallback.
	 *
	 * @param IAppConfig $appConfig The app config service.
	 *
	 * @return string The numeric register id, or '' when none is configured.
	 */
	private function resolveAmefRegisterId(IAppConfig $appConfig): string {
		$configured = $this->registerIdFromConfig(configJson: $appConfig->getValueString(self::APP_ID, 'amef_config', ''));
		if ($configured !== '') {
			return $configured;
		}

		return $appConfig->getValueString(self::APP_ID, 'amef_register_id', '');
	}//end resolveAmefRegisterId()

	/**
	 * The register id named in the AMEF configuration JSON, or an empty string when it names none.
	 *
	 * @param string $configJson The stored AMEF configuration.
	 *
	 * @return string The register id, or an empty string.
	 */
	private function registerIdFromConfig(string $configJson): string {
		$decoded = json_decode($configJson, true);
		if (is_array($decoded) === false) {
			return '';
		}

		foreach (['register', 'register_id'] as $key) {
			if (isset($decoded[$key]) === true && $decoded[$key] !== '') {
				return (string)$decoded[$key];
			}
		}

		return '';
	}//end registerIdFromConfig()

	/**
	 * Resolve the numeric voorzieningen register id from the canonical config.
	 *
	 * Resolution order:
	 *  1. `voorzieningen_config` JSON blob's `register` field — the canonical
	 *     home written by the settings UI / auto-configure flow.
	 *  2. `voorzieningen` JSON blob's `configured.register` field — the legacy
	 *     auto-configure result envelope.
	 *  3. The flat `voorzieningen_register` scalar key — legacy fallback.
	 *
	 * @param IAppConfig $appConfig The app config service.
	 *
	 * @return string The numeric register id, or '' when none is configured.
	 */
	private function resolveVoorzieningenRegisterId(IAppConfig $appConfig): string {
		$fromConfig = $this->registerFromBlob(json: $appConfig->getValueString(self::APP_ID, 'voorzieningen_config', ''), envelope: false);
		if ($fromConfig !== '') {
			return $fromConfig;
		}

		$fromEnvelope = $this->registerFromBlob(json: $appConfig->getValueString(self::APP_ID, 'voorzieningen', ''), envelope: true);
		if ($fromEnvelope !== '') {
			return $fromEnvelope;
		}

		return $appConfig->getValueString(self::APP_ID, 'voorzieningen_register', '');
	}//end resolveVoorzieningenRegisterId()

	/**
	 * Read a register id out of one JSON config blob.
	 *
	 * @param string $json     The JSON blob ('' when the key is not set).
	 * @param bool   $envelope True when the id sits under `configured.register`.
	 *
	 * @return string The register id, or '' when the blob does not carry one.
	 */
	private function registerFromBlob(string $json, bool $envelope): string {
		$decoded = json_decode($json, true);
		if (is_array($decoded) === false) {
			return '';
		}

		$register = $decoded['register'] ?? '';
		if ($envelope === true) {
			$register = $decoded['configured']['register'] ?? '';
		}

		return (string)$register;
	}//end registerFromBlob()

	/**
	 * Announce this app's MCP tool provider to OpenRegister.
	 *
	 * OpenRegister dispatches RegisterMcpToolProvidersEvent when it builds its
	 * tool catalogue; the listener registers the provider on it. The event class
	 * is only named, never autoloaded, so an instance without OpenRegister boots
	 * as before and the listener never runs.
	 *
	 * @param IRegistrationContext $context The registration context.
	 *
	 * @return void
	 *
	 * @spec openspec/specs/mcp-tool-surface/spec.md
	 */
	private function registerMcpToolProvider(IRegistrationContext $context): void {
		$context->registerEventListener(
			event: RegisterMcpToolProvidersEvent::class,
			listener: McpToolProvidersListener::class
		);
		// OpenRegister asks which shared organisations this app publishes (REQ-ORP-108).
		$context->registerEventListener(
			event: 'OCA\\OpenRegister\\Event\\OrganisationPublicationRequestedEvent',
			listener: OrganisationPublicationListener::class
		);
		// Keepiq asks the environments of a client (environment-status-feed REQ-ESF-006).
		// The event class is keepiq's and only named here, so without keepiq this never fires.
		$context->registerEventListener(
			event: ClientEnvironmentsListener::EVENT,
			listener: ClientEnvironmentsListener::class
		);
	}//end registerMcpToolProvider()
}//end class
