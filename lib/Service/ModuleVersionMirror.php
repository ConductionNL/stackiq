<?php

/**
 * The values a module version mirrors from its module, read as the publication rule reads them.
 *
 * A mirrored text is a non-empty string or null; a reference is a uuid string
 * or an object with `id` or `uuid`; a version is public once its mirrored
 * publication date has passed. Pure.
 *
 * @category  Service
 * @package   OCA\Stackiq\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

/**
 * Reads mirrored module values.
 *
 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
 */
final class ModuleVersionMirror {

	/**
	 * A non-empty string, or null.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string|null The string, or null when it is empty or not a string.
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function text(mixed $value): ?string {
		if (is_string($value) === false || $value === '') {
			return null;
		}

		return $value;
	}//end text()

	/**
	 * Whether a version holding this mirror is public now, by the moduleVersion read rule.
	 *
	 * @param array<string, mixed> $mirror The mirrored fields.
	 *
	 * @return boolean True when an anonymous reader may read it.
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function isPublicNow(array $mirror): bool {
		// Only the publication date makes a version public; being registered by
		// a supplier no longer does (capability-rows-the-code-does-not-yet-meet task 20).
		$date = ($mirror['modulePublicationDate'] ?? null);
		if (is_string($date) === false || $date === '') {
			return false;
		}

		$time = strtotime($date);

		return $time !== false && $time <= time();
	}//end isPublicNow()

	/**
	 * The id a reference holds: a uuid string, or an object with `id` or `uuid`.
	 *
	 * @param mixed $value The reference.
	 *
	 * @return string|null The id, or null when there is none.
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function referenceOf(mixed $value): ?string {
		if (is_array($value) === true) {
			$value = ($value['id'] ?? ($value['uuid'] ?? null));
		}

		return $this->text(value: $value);
	}//end referenceOf()

	/**
	 * The two fields a version mirrors from its module.
	 *
	 * @param array<string, mixed> $module The module's data.
	 *
	 * @return array{modulePublicationDate: string|null, moduleRegisteredBy: string|null}
	 *
	 * @spec openspec/specs/publication-field-rules/spec.md#requirement-req-pfr-002-a-module-version-is-public-only-while-its-application-is
	 */
	public function mirrorOf(array $module): array {
		return [
			'modulePublicationDate' => $this->text(value: ($module['publicationDate'] ?? null)),
			'moduleRegisteredBy'    => $this->text(value: ($module['registeredBy'] ?? null)),
		];
	}//end mirrorOf()
}//end class
