<?php

/**
 * RBAC publish-gate tests for open-data-publishing.
 *
 * Proves the LIVE OpenRegister anon-publication model: every publishable schema
 * (dienst/module/koppeling/organisatie) carries a public read rule
 * `{group:public, match:{publicatiedatum:{$lte:$now}}}`, and that rule makes an
 * object anonymously (public-group) readable ONCE `publicatiedatum <= now` and
 * NOT before. The deprecated/removed `@self.published` predicate is NOT used.
 *
 * The test evaluates the rule exactly as OpenRegister's RBAC filter does (`$now`
 * resolves to the current moment; `$lte` is a `<=` comparison) against the real
 * rule loaded from `lib/Settings/softwarecatalogus_register.json`.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/open-data-publishing/specs/open-data-publishing/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use PHPUnit\Framework\TestCase;

/**
 * Validates the publicatiedatum<=$now public read gate semantics.
 */
class PublishGateRbacTest extends TestCase {
	/**
	 * @var array<string,mixed> The decoded register configuration.
	 */
	private array $register;

	/**
	 * Load the register once.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$path = __DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json';
		$decoded = json_decode((string)file_get_contents($path), true);
		$this->assertIsArray(actual: $decoded);
		$this->register = $decoded;
	}//end setUp()

	/**
	 * Extract the public read rule that gates on publicatiedatum from a schema.
	 *
	 * @param string $schemaName The schema key.
	 *
	 * @return array<string,mixed>|null The match map, or null when absent.
	 */
	private function publicPublishGate(string $schemaName): ?array {
		$read = $this->register['components']['schemas'][$schemaName]['authorization']['read'] ?? [];
		foreach ($read as $rule) {
			if (is_array($rule) === true
				&& ($rule['group'] ?? null) === 'public'
				&& isset($rule['match']['publicationDate']) === true
			) {
				return $rule['match'];
			}
		}
		return null;
	}//end publicPublishGate()

	/**
	 * Evaluate the OR `match` predicate against object data exactly as the OR
	 * RBAC filter does: `$now` → current moment, `$lte` → object value <= bound.
	 *
	 * @param array<string,mixed> $match The match predicate (with $lte/$now).
	 * @param array<string,mixed> $object The candidate object data.
	 *
	 * @return bool Whether the public group may read the object.
	 */
	private function publicCanRead(array $match, array $object): bool {
		foreach ($match as $field => $condition) {
			$value = $object[$field] ?? null;
			if (is_array($condition) === true && array_key_exists('$lte', $condition) === true) {
				if ($value === null || $value === '') {
					// No publication date set → never matches (never visible).
					return false;
				}
				$bound = $condition['$lte'] === '$now' ? time() : strtotime((string)$condition['$lte']);
				$objectTs = strtotime((string)$value);
				if ($objectTs === false || $objectTs > $bound) {
					return false;
				}
				continue;
			}
			if ($value !== $condition) {
				return false;
			}
		}
		return true;
	}//end publicCanRead()

	/**
	 * Every publishable schema carries the public publicatiedatum<=$now gate.
	 *
	 * @return void
	 */
	public function testEveryPublishableSchemaHasTheGate(): void {
		foreach (['catalogService', 'module', 'connection', 'organization'] as $schema) {
			$match = $this->publicPublishGate(schemaName: $schema);
			$this->assertNotNull(actual: $match, message: $schema . ' must have a public publicatiedatum gate');
			$this->assertSame(expected: '$now', actual: $match['publicationDate']['$lte'], message: $schema . ' gate must be $lte $now');
		}
	}//end testEveryPublishableSchemaHasTheGate()

	/**
	 * An anonymous (public-group) read returns the object once publicatiedatum
	 * <= now, and NOT before (future date or absent).
	 *
	 * @return void
	 */
	public function testAnonReadVisibleOnlyWhenPublicatiedatumInThePast(): void {
		foreach (['catalogService', 'module', 'connection', 'organization'] as $schema) {
			$match = $this->publicPublishGate(schemaName: $schema);
			$this->assertNotNull(actual: $match);

			// Not published (no publicatiedatum) → invisible to public.
			$this->assertFalse(
				condition: $this->publicCanRead(match: $match, object: ['name' => 'Draft']),
				message: $schema . ': unpublished entry must NOT be anon-visible'
			);

			// Published in the future → still invisible until that moment.
			$future = gmdate('Y-m-d\TH:i:sP', (time() + 86400));
			$this->assertFalse(
				condition: $this->publicCanRead(match: $match, object: ['publicationDate' => $future]),
				message: $schema . ': future-dated entry must NOT be anon-visible yet'
			);

			// Published in the past → anon-visible.
			$past = gmdate('Y-m-d\TH:i:sP', (time() - 3600));
			$this->assertTrue(
				condition: $this->publicCanRead(match: $match, object: ['publicationDate' => $past]),
				message: $schema . ': past-published entry MUST be anon-visible'
			);
		}
	}//end testAnonReadVisibleOnlyWhenPublicatiedatumInThePast()

	/**
	 * Publishable schemas carry the publicatiedatum + depublicatiedatum fields.
	 *
	 * @return void
	 */
	public function testPublishGateFieldsPresent(): void {
		foreach (['catalogService', 'module', 'connection', 'organization'] as $schema) {
			$props = $this->register['components']['schemas'][$schema]['properties'] ?? [];
			$this->assertArrayHasKey(key: 'publicationDate', array: $props, message: $schema . ' needs publicatiedatum');
			$this->assertArrayHasKey(key: 'depublicationDate', array: $props, message: $schema . ' needs depublicatiedatum');
			$this->assertSame(expected: 'date-time', actual: $props['publicationDate']['format']);
		}
	}//end testPublishGateFieldsPresent()

	/**
	 * Every public read rule on module waits for the publication date: an
	 * unpublished supplier module is not returned to an anonymous reader
	 * (capability-rows-the-code-does-not-yet-meet task 20).
	 *
	 * @spec openspec/changes/archive/2026-11-30-capability-rows-the-code-does-not-yet-meet/tasks.md#task-20-anonymous-readers-get-only-published-applications
	 *
	 * @return void
	 */
	public function testAnUnpublishedSupplierModuleIsNotPublic(): void {
		$read   = $this->register['components']['schemas']['module']['authorization']['read'];
		$public = array_values(array_filter($read, static fn ($rule): bool => is_array($rule) === true && ($rule['group'] ?? null) === 'public'));

		$this->assertNotEmpty(actual: $public, message: 'published modules stay public');
		foreach ($public as $rule) {
			$this->assertFalse(
				condition: $this->publicCanRead(match: $rule['match'] ?? [], object: ['registeredBy' => 'Supplier', 'publicationDate' => null]),
				message: 'a public read rule returns an unpublished supplier module: ' . json_encode($rule)
			);
		}

		$this->assertTrue(
			condition: $this->publicCanRead(
				match: $public[0]['match'],
				object: ['registeredBy' => 'Supplier', 'publicationDate' => date('c', time() - 3600)]
			),
			message: 'a published supplier module is public'
		);

	}//end testAnUnpublishedSupplierModuleIsNotPublic()

}//end class
