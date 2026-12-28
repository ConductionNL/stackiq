<?php

/**
 * Legacy Configured Id for Stackiq
 *
 * Reads the id stored under a generic `<type>_schema` / `<type>_register`
 * app-config key, moved out of CatalogueLocator.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use Closure;
use OCA\OpenRegister\Service\ConfigLookup;
use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Looks up an id under a generic app-config key.
 *
 * @spec openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
 */
class LegacyConfiguredId {

	/** @var boolean Whether the missing-resolver warning was logged already. */
	private bool $warned = false;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config   The app config holding the generic keys.
	 * @param Closure    $resolver Gives OpenRegister's RegisterResolverService, or null: fn (): ?object.
	 * @param LoggerInterface $logger  Receives the deprecation warning when the resolver is missing.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly Closure $resolver,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The id stored under a generic `<type>_schema` / `<type>_register` key, or null.
	 *
	 * Prefers the OR RegisterResolverService when available so per-install admin
	 * overrides go through the same resolution pipeline used by every other
	 * Conduction app (request-scoped caching + tenant-aware). Falls back to the
	 * bare IAppConfig read when OR is absent, the resolver pre-dates W21-B, or
	 * it answers nothing.
	 *
	 * @param string $configKey The app-config key.
	 *
	 * @return int|null The id, or null when the key is empty or absent.
	 * @spec   openspec/changes/softwarecatalog-adopt-or-abstractions/tasks.md#phase-2
	 */
	public function find(string $configKey): ?int {
		$configuredId = $this->resolvedId(configKey: $configKey);

		if ($configuredId === '') {
			$configuredId = $this->config->getValueString(AppIdentity::APP_ID, $configKey, '');
		}

		if (empty($configuredId) === false) {
			return (int)$configuredId;
		}

		return null;
	}//end find()

	/**
	 * The id the OpenRegister config resolver gives for a key, or '' when it has none.
	 *
	 * @param string $configKey The config key.
	 *
	 * @return mixed The id, or '' when there is no resolver or it fails.
	 */
	private function resolvedId(string $configKey): mixed {
		$resolver = ($this->resolver)();
		if ($resolver === null) {
			$this->warnOnce();
			return '';
		}

		try {
			return $resolver->lookupId(lookup: new ConfigLookup(appId: AppIdentity::APP_ID, configKey: $configKey, default: ''));
		} catch (\Throwable $e) {
			// MissingConfigException or transient resolver failure — fall through to legacy read.
			return '';
		}
	}//end resolvedId()

	/**
	 * Log once that the legacy register lookup is in use because the resolver is missing.
	 *
	 * @return void
	 * @spec   openspec/specs/softwarecatalog-adopt-or-abstractions/spec.md
	 */
	private function warnOnce(): void {
		if ($this->warned === true) {
			return;
		}

		$this->warned = true;
		$this->logger->warning(
			'Stackiq: RegisterResolverService is not available; falling back to the legacy register and schema ids. This is deprecated, upgrade OpenRegister.'
		);
	}//end warnOnce()
}//end class
