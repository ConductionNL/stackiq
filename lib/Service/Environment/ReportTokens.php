<?php

/**
 * Stackiq ReportTokens
 *
 * @category  Service
 * @package   OCA\Stackiq\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service\Environment;

use OCA\Stackiq\Kernel\AppIdentity;
use OCP\IAppConfig;
use OCP\Security\IHasher;
use OCP\Security\ISecureRandom;

/**
 * The per-environment report token: issued once, stored hashed.
 *
 * A token reads `<environment id>.<secret>`. The id says which hash to
 * check; the secret is checked with Nextcloud's hasher. The hash lives in
 * app config (sensitive), not on the environment object, so no OpenRegister
 * read can return it.
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-b-the-report-token-is-kept-secret-and-guessing-it-is-slowed-down
 */
class ReportTokens {

	/**
	 * The app config key prefix of a stored hash.
	 */
	public const KEY_PREFIX = 'environment_report_token_';

	/**
	 * The length of the secret part.
	 */
	private const SECRET_LENGTH = 48;

	/**
	 * Constructor.
	 *
	 * @param IAppConfig    $config The app config.
	 * @param IHasher       $hasher Nextcloud's hasher.
	 * @param ISecureRandom $random Nextcloud's random source.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly IHasher $hasher,
		private readonly ISecureRandom $random,
	) {
	}//end __construct()

	/**
	 * Issue a new token for an environment, replacing any earlier one. Shown once.
	 *
	 * @param string $environmentId The environment id.
	 *
	 * @return string The token.
	 */
	public function issue(string $environmentId): string {
		$secret = $this->random->generate(self::SECRET_LENGTH, ISecureRandom::CHAR_ALPHANUMERIC);
		$this->config->setValueString(AppIdentity::APP_ID, self::KEY_PREFIX . $environmentId, $this->hasher->hash($secret), sensitive: true);
		return $environmentId . '.' . $secret;
	}//end issue()

	/**
	 * The environment a token belongs to, or null when it matches none.
	 *
	 * @param string $token The presented token.
	 *
	 * @return string|null The environment id.
	 */
	public function verify(string $token): ?string {
		$parts = explode('.', trim($token), 2);
		if (count($parts) !== 2 || preg_match('/^[a-f0-9\-]{32,36}$/i', $parts[0]) !== 1 || strlen($parts[1]) !== self::SECRET_LENGTH) {
			return null;
		}

		$hash = $this->config->getValueString(AppIdentity::APP_ID, self::KEY_PREFIX . $parts[0], '');
		if ($hash === '' || $this->hasher->verify($parts[1], $hash) === false) {
			return null;
		}

		return $parts[0];
	}//end verify()

	/**
	 * Withdraw an environment's token.
	 *
	 * @param string $environmentId The environment id.
	 *
	 * @return void
	 */
	public function revoke(string $environmentId): void {
		$this->config->deleteKey(AppIdentity::APP_ID, self::KEY_PREFIX . $environmentId);
	}//end revoke()
}//end class
