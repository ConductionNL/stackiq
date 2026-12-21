<?php

/**
 * Module Compliance Subscriber.
 *
 * This file contains the subscriber class for handling module compliance updates
 * in the Stackiq application.
 *
 * @category  EventListener
 * @package   OCA\Stackiq\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2024 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2025 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\EventListener;

use OCA\Stackiq\Kernel\Contracts\ModuleComplianceServiceInterface;
use OCA\Stackiq\Kernel\Contracts\ModuleVersionServiceInterface;
use OCA\Stackiq\Service\Settings\ObjectTypeLocatorInterface;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use Override;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Event subscriber for handling module compliance updates.
 *
 * This subscriber listens for module object updates and automatically
 * synchronizes the 'standards' property based on linked compliance objects.
 *
 * @category EventListener
 * @package  OCA\Stackiq\EventListener
 * @author   Conduction b.v. <info@conduction.nl>
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version  GIT: <git_id>
 * @link     https://github.com/ConductionNL/stackiq
 */
class ModuleComplianceSubscriber implements IEventListener {
	use ObjectEventPayload;

	/**
	 * Constructor for ModuleComplianceSubscriber.
	 *
	 * @param ContainerInterface $container The DI container
	 */
	public function __construct(
		private readonly ContainerInterface $container,
	) {
	}//end __construct()

	/**
	 * Handle the event.
	 *
	 * On a module create/update event this derives the module's `standaarden`
	 * from its linked compliancy records (see ModuleComplianceService) and
	 * ensures the module has at least a default version.
	 *
	 * @param Event $event The event to handle
	 *
	 * @return void
	 *
	 * @spec openspec/specs/module-compliance-assessment/spec.md
	 */
	#[Override]
	public function handle(Event $event): void {
		$logger = $this->container->get(LoggerInterface::class);
		$logger->info(
			'ModuleComplianceSubscriber: SUBSCRIBER CALLED',
			[
				'eventType' => get_class($event),
				'timestamp' => date('Y-m-d H:i:s'),
			]
		);

		$object = $this->extractObjectFromEvent(event: $event);
		if ($object === null) {
			return;
		}

		if ($this->isModuleObject(object: $object, logger: $logger) === false) {
			return;
		}

		$this->dispatchComplianceUpdate(object: $object, logger: $logger);
		$this->dispatchEnsureDefaultVersion(object: $object, logger: $logger);
	}//end handle()

	/**
	 * Decide whether the given object is a module — i.e. its schema id
	 * matches the configured module schema id.
	 *
	 * @param object $object The object to check
	 * @param LoggerInterface $logger Logger for the not-configured branch
	 *
	 * @return bool True when the object is a module
	 */
	private function isModuleObject(object $object, LoggerInterface $logger): bool {
		$catalogue = $this->container->get(ObjectTypeLocatorInterface::class);
		$moduleSchemaId = $catalogue->getSchemaIdForObjectType('module');

		if ($moduleSchemaId === null) {
			$logger->debug(
				'ModuleComplianceSubscriber: Module schema not configured, skipping',
				[
					'objectId' => $object->getId(),
					'schemaId' => $object->getSchema(),
				]
			);
			return false;
		}

		return ((int)$object->getSchema()) === ((int)$moduleSchemaId);
	}//end isModuleObject()

	/**
	 * Dispatch the compliance-update flow with consistent error handling.
	 *
	 * @param object $object The module object
	 * @param LoggerInterface $logger Logger for success/error reporting
	 *
	 * @return void
	 */
	private function dispatchComplianceUpdate(object $object, LoggerInterface $logger): void {
		try {
			$complianceSvc = $this->container->get(ModuleComplianceServiceInterface::class);
			$complianceSvc->handleModuleComplianceUpdate($object);

			$logger->info(
				'ModuleComplianceSubscriber: Successfully processed module compliance update',
				[
					'objectId' => $object->getId(),
					'timestamp' => date('Y-m-d H:i:s'),
				]
			);
		} catch (\Exception $e) {
			$logger->error(
				'ModuleComplianceSubscriber: Failed to process module compliance update',
				[
					'objectId' => $object->getId(),
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
					'trace' => $e->getTraceAsString(),
				]
			);
		}//end try
	}//end dispatchComplianceUpdate()

	/**
	 * Ensure the module has at least one (default 1.0.0) version.
	 *
	 * @param object $object The module object
	 * @param LoggerInterface $logger Logger for error reporting
	 *
	 * @return void
	 */
	private function dispatchEnsureDefaultVersion(object $object, LoggerInterface $logger): void {
		try {
			$moduleVersionService = $this->container->get(ModuleVersionServiceInterface::class);
			$moduleVersionService->ensureDefaultVersion($object);
		} catch (\Exception $e) {
			$logger->error(
				'ModuleComplianceSubscriber: Failed to ensure default module version',
				[
					'objectId' => $object->getId(),
					'exception' => $e->getMessage(),
					'file' => $e->getFile(),
					'line' => $e->getLine(),
				]
			);
		}
	}//end dispatchEnsureDefaultVersion()
}//end class
