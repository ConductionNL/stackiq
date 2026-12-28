<?php

/**
 * Voorzieningen Register Lookup for Stackiq
 *
 * Finds the register the voorzieningen objects live in: the configured
 * organisation register, then the contactpersoon register, then the catalogue's
 * organization register kept for backward compatibility.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/settings-service/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Settings;

use Closure;
use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * Looks up the voorzieningen register id.
 *
 * @spec openspec/specs/settings-service/spec.md
 */
class VoorzieningenRegisterLookup {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig      $config The app config holding the register configuration.
	 * @param LoggerInterface $logger The logger.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * Gets the configured register ID for the voorzieningen register.
	 *
	 * @param Closure $organizationRegister Gives the catalogue's organization register id, or null.
	 *
	 * @return int|null The register ID or null if not configured
	 * @spec   openspec/specs/settings-service/spec.md
	 * @spec   openspec/specs/shared-organisation/spec.md#requirement-readers-see-one-organisation-across-the-shared-organisation-and-its-profile-req-sso-104
	 */
	public function find(Closure $organizationRegister): ?int {
		$startTime = microtime(true);

		$this->logger->debug('SettingsService: Starting voorzieningen register ID lookup', ['timestamp' => date('Y-m-d H:i:s')]);

		// Try voorzieningen-specific configuration first, then contactpersoon as fallback.
		foreach (['organisatie', 'contactpersoon'] as $kind) {
			$result = $this->configuredRegister(kind: $kind, startTime: $startTime);
			if ($result !== null) {
				return $result;
			}
		}

		$result = $this->legacyRegister(organizationRegister: $organizationRegister, startTime: $startTime);
		if ($result !== null) {
			return $result;
		}

		$this->warnNotFound(startTime: $startTime);

		return null;
	}//end find()

	/**
	 * The organization register, kept as a fallback for backward compatibility.
	 *
	 * @param Closure $organizationRegister Gives the catalogue's organization register id, or null.
	 * @param float   $startTime            When the lookup started.
	 *
	 * @return int|null The register id, or null when there is none.
	 */
	private function legacyRegister(Closure $organizationRegister, float $startTime): ?int {
		$this->logger->debug('SettingsService: Checking organization register for backward compatibility', ['configKey' => 'organization_register']);

		// The catalogue register, never the one serving the shared organisation projection.
		$result = $organizationRegister();
		if ($result === null) {
			return null;
		}

		return $this->foundRegister(found: 'organization register for backward compatibility', registerId: $result, startTime: $startTime);
	}//end legacyRegister()

	/**
	 * Warn that no register was found for voorzieningen, with the lookup time.
	 *
	 * @param float $startTime When the lookup started.
	 *
	 * @return void
	 */
	private function warnNotFound(float $startTime): void {
		$this->logger->warning(
			'SettingsService: No register ID found for voorzieningen',
			[
				'checkedConfigurations' => [
					'voorzieningen_organisatie_register' => true,
					'voorzieningen_contactpersoon_register' => true,
					'organization_register' => true,
				],
				'lookupTime' => (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms',
			]
		);
	}//end warnNotFound()

	/**
	 * The register configured under voorzieningen_<kind>_register, or null when it is empty.
	 *
	 * @param string $kind      'organisatie' or 'contactpersoon'.
	 * @param float  $startTime When the lookup started, for the logged lookup time.
	 *
	 * @return int|null
	 */
	private function configuredRegister(string $kind, float $startTime): ?int {
		$configKey = 'voorzieningen_'.$kind.'_register';
		$this->logger->debug('SettingsService: Checking voorzieningen '.$kind.' register', ['configKey' => $configKey]);

		$registerId = $this->config->getValueString(AppIdentity::APP_ID, $configKey, '');
		$isEmpty    = (empty($registerId) === true);

		$this->logger->debug(
			'SettingsService: Voorzieningen '.$kind.' register result',
			['configKey' => $configKey, 'rawValue' => $registerId, 'isEmpty' => $isEmpty]
		);

		if ($isEmpty === true) {
			return null;
		}

		return $this->foundRegister(found: 'voorzieningen '.$kind.' register', registerId: (int)$registerId, startTime: $startTime);
	}//end configuredRegister()

	/**
	 * Log a register the voorzieningen lookup found, with the lookup time, and return it.
	 *
	 * @param string $found      What was found, after "Found " in the log message.
	 * @param int    $registerId The register id.
	 * @param float  $startTime  When the lookup started.
	 *
	 * @return int The register id.
	 */
	private function foundRegister(string $found, int $registerId, float $startTime): int {
		$this->logger->info(
			'SettingsService: Found '.$found,
			[
				'registerId' => $registerId,
				'lookupTime' => (string) round((microtime(true) - $startTime) * 1000.0, 2) . 'ms',
			]
		);
		return $registerId;
	}//end foundRegister()
}//end class
