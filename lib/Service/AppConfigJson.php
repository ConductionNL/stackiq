<?php

/**
 * One JSON value in stackiq's app configuration.
 *
 * The small stored reports of the admin page (the last round-trip check, the
 * standards overdue count) are one lazy app config key each, written and read
 * as JSON here.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V. <info@conduction.nl>
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use JsonException;
use OCP\IAppConfig;

/**
 * Writes and reads one JSON object under one app config key.
 *
 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
 */
class AppConfigJson {

	/**
	 * Constructor.
	 *
	 * @param IAppConfig $config The app configuration.
	 * @param string     $key    The key the value lives under.
	 */
	public function __construct(
		private readonly IAppConfig $config,
		private readonly string $key,
	) {
	}//end __construct()

	/**
	 * Store the value.
	 *
	 * @param array<string, mixed> $value The value.
	 *
	 * @return void
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function write(array $value): void {
		$this->config->setValueString(
			app: 'stackiq',
			key: $this->key,
			value: json_encode($value, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
			lazy: true
		);
	}//end write()

	/**
	 * The stored value, or null when there is none or it is not a JSON object.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/changes/archive/2026-12-05-admin-settings-tabs/specs/fe-settings-ui/spec.md#requirement-the-bulk-update-card-names-the-overdue-applications-req-fe-314
	 */
	public function read(): ?array {
		$raw = $this->config->getValueString(app: 'stackiq', key: $this->key, default: '', lazy: true);
		if ($raw === '') {
			return null;
		}

		try {
			$decoded = json_decode($raw, true, 64, JSON_THROW_ON_ERROR);
		} catch (JsonException) {
			return null;
		}

		if (is_array($decoded) === false) {
			return null;
		}

		return $decoded;
	}//end read()
}//end class
