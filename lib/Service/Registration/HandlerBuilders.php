<?php

/**
 * The hand-built Stackiq handlers: organisation, contact person, group and hierarchy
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
use OCA\Stackiq\Service\RoleGrantSync;
use OCA\Stackiq\Service\RoleGroupMap;
use OCA\Stackiq\Service\Stackiq\ContactPersonCollaborators;
use OCA\Stackiq\Service\Stackiq\ContactPersonEmail;
use OCA\Stackiq\Service\Stackiq\ContactPersonHandler;
use OCA\Stackiq\Service\Stackiq\GroupHandler;
use OCA\Stackiq\Service\Stackiq\HierarchyHandler;
use OCA\Stackiq\Service\Stackiq\OrganizationHandler;
use OCA\Stackiq\Service\SymfonyEmailService;
use OCP\App\IAppManager;
use OCP\IAppConfig;
use OCP\IConfig;
use OCP\IGroupManager;
use OCP\IUserManager;
use OCP\Security\ISecureRandom;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The hand-built Stackiq handlers: organisation, contact person, group and hierarchy, each built from the app container.
 *
 * ServiceFactories registers them; one builder per group keeps each class
 * within the method-count threshold.
 *
 * @SuppressWarnings(PHPMD.CouplingBetweenObjects) -- a composition root names every class it builds and each of its dependencies.
 *
 * @spec openspec/specs/method-decomposition/spec.md
 */
final class HandlerBuilders {

	/**
	 * Build the organisation handler.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return OrganizationHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function organizationHandler(ContainerInterface $c): OrganizationHandler {
		return new OrganizationHandler(
			_groupManager: $c->get(IGroupManager::class),
			_userManager: $c->get(IUserManager::class),
			_container: $c,
			_appManager: $c->get(IAppManager::class),
			_logger: $c->get(LoggerInterface::class)
		);
	}//end organizationHandler()

	/**
	 * Build the contact person handler with its collaborators.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return ContactPersonHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function contactPersonHandler(ContainerInterface $c): ContactPersonHandler {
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
			collaborators: $this->contactPersonCollaborators(c: $c)
		);
	}//end contactPersonHandler()

	/**
	 * Build the contact person handler's collaborators: the role group map, the mail and the portal sign-in.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return ContactPersonCollaborators The collaborators.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	private function contactPersonCollaborators(ContainerInterface $c): ContactPersonCollaborators {
		return new ContactPersonCollaborators(
			roleGroupMap: $c->get(RoleGroupMap::class),
			contactPersonEmail: $c->get(ContactPersonEmail::class),
			portalSignIn: $c->get(PortalSignIn::class)
		);
	}//end contactPersonCollaborators()

	/**
	 * Build the group handler.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return GroupHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function groupHandler(ContainerInterface $c): GroupHandler {
		return new GroupHandler(
			_groupManager: $c->get(IGroupManager::class),
			_userManager: $c->get(IUserManager::class),
			_appConfig: $c->get(IAppConfig::class),
			_container: $c,
			_appManager: $c->get(IAppManager::class),
			_logger: $c->get(LoggerInterface::class),
			_roleGrantSync: $c->get(RoleGrantSync::class)
		);
	}//end groupHandler()

	/**
	 * Build the hierarchy handler on the registered organisation and contact person handlers.
	 *
	 * @param ContainerInterface $c The app container.
	 *
	 * @return HierarchyHandler The handler.
	 *
	 * @spec openspec/specs/method-decomposition/spec.md
	 */
	public function hierarchyHandler(ContainerInterface $c): HierarchyHandler {
		return new HierarchyHandler(
			_organizationHandler: $c->get('OCA\Stackiq\Service\Stackiq\OrganizationHandler'),
			_contactPersonHandler: $c->get('OCA\Stackiq\Service\Stackiq\ContactPersonHandler'),
			_logger: $c->get(LoggerInterface::class),
			_userManager: $c->get(IUserManager::class),
			_groupManager: $c->get(IGroupManager::class)
		);
	}//end hierarchyHandler()
}//end class
