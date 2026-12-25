<?php
/**
 * Stackiq DemoDescriptorPreparation.
 *
 * Turns the shipped demo descriptor into what OpenRegister's importer can take:
 * relative dates become real dates of the import day and empty relation
 * placeholders are emptied.
 *
 * @category Service
 * @package  OCA\Stackiq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-25-insight-supplier-facet/tasks.md#task-4-seed-suppliers-and-document-the-facet
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Service;

use DateTimeImmutable;

/**
 * Prepares the demo descriptor for import.
 *
 * @spec openspec/changes/archive/2026-11-25-insight-supplier-facet/tasks.md#task-4-seed-suppliers-and-document-the-facet
 */
class DemoDescriptorPreparation {

	/**
	 * The descriptor with relative dates resolved and empty placeholders emptied.
	 *
	 * @param array<string, mixed> $data  The decoded descriptor.
	 * @param DateTimeImmutable    $today The import day.
	 *
	 * @return array<string, mixed> The prepared descriptor.
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) RelativeDemoDates::resolveDurations() is a pure function of the data and the clock.
	 *
	 * @spec openspec/changes/archive/2026-11-25-insight-supplier-facet/tasks.md#task-4-seed-suppliers-and-document-the-facet
	 */
	public function prepare(array $data, DateTimeImmutable $today): array {
		// Dates written as `{{today+45d}}` become real dates of the import day, so
		// a demo contract seeded to read Expiring still does months later.
		$data = (new RelativeDemoDates())->resolve(data: $data, today: $today);

		// Empty relation placeholders ({} and [{}]) would be created as blank
		// related objects, and the row holding them would not import.
		$data = (new EmptyDemoPlaceholders())->strip(data: $data);

		return RelativeDemoDates::resolveDurations(data: $data, now: new DateTimeImmutable());
	}//end prepare()
}//end class
