<?php

/**
 * Organisation with contacts
 *
 * Reads one organisation with its contactpersonen extended.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-6
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use Exception;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindOptions;
use OCA\Stackiq\Service\Settings\RegisterConfigReaderInterface;
use OCP\App\IAppManager;
use Psr\Container\ContainerInterface;

/**
 * The organisation lifecycle handlers' read of an organisation with its contacts.
 *
 * @spec openspec/changes/method-decomposition/tasks.md#task-6
 */
final class OrganisationWithContacts {
	/**
	 * Constructor.
	 *
	 * @param ContainerInterface            $container DI container that holds OpenRegister's ObjectService.
	 * @param RegisterConfigReaderInterface $settings  Where the voorzieningen register and organisation schema are configured.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly RegisterConfigReaderInterface $settings,
	) {
	}//end __construct()

	/**
	 * The organisation with its contactpersonen extended, read without RBAC and multitenancy.
	 *
	 * @param string $objectId The organisation uuid.
	 *
	 * @return mixed What ObjectService::find() answers.
	 *
	 * @throws \Exception When ObjectService is missing or the read fails.
	 *
	 * @spec openspec/changes/method-decomposition/tasks.md#task-6
	 */
	public function find(string $objectId): mixed {
		$this->assertOpenRegisterInstalled();

		$voorzieningenConfig = $this->settings->getVoorzieningenConfig();

		return $this->container->get('OCA\OpenRegister\Service\ObjectService')->find(
			id: $objectId,
			options: new ObjectFindOptions(
				register: ($voorzieningenConfig['register'] ?? ''),
				schema: ($voorzieningenConfig['organisatie_schema'] ?? ''),
				extend: ['contactpersonen']
			),
			_rbac: false,
			_multitenancy: false
		);
	}//end find()

	/**
	 * Refuse to read when OpenRegister is not installed.
	 *
	 * @return void
	 *
	 * @throws Exception When OpenRegister is not installed.
	 */
	private function assertOpenRegisterInstalled(): void {
		if ($this->container->get(IAppManager::class)->isInstalled('openregister') === false) {
			throw new Exception('OpenRegister app is not installed');
		}
	}//end assertOpenRegisterInstalled()
}//end class
