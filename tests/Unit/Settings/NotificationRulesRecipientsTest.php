<?php

/**
 * The creation rules of the register notify the right people, in both languages.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-notifications/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * Asserts who each creation rule addresses and what its subject names.
 */
class NotificationRulesRecipientsTest extends TestCase {

	/**
	 * The base register with every fragment merged in file name order, as SettingsService::loadSettings does.
	 *
	 * @return array<string, mixed>
	 */
	private function register(): array {
		$deep   = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$keep   = new ReflectionMethod(SettingsService::class, 'keepHighestSchemaVersions');
		$merged = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/softwarecatalogus_register.json'), true);
		$files  = glob(__DIR__ . '/../../../lib/Settings/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$fragment = json_decode((string) file_get_contents($file), true);
			$merged   = $keep->invoke(null, $merged, $deep->invoke(null, $merged, $fragment));
		}

		return $merged;
	}//end register()

	/**
	 * One rule of a schema.
	 *
	 * @param string $schema The schema key.
	 * @param string $rule   The rule key.
	 *
	 * @return array<string, mixed>
	 */
	private function rule(string $schema, string $rule): array {
		$rules = $this->register()['components']['schemas'][$schema]['x-openregister-notifications'] ?? [];
		$this->assertArrayHasKey(key: $rule, array: $rules, message: "$schema declares no $rule rule");

		return $rules[$rule];
	}//end rule()

	/**
	 * The recipient kinds a rule uses, with the groups and the ACL permission it names.
	 *
	 * @param array<string, mixed> $rule The rule.
	 *
	 * @return array{kinds: list<string>, groups: list<string>, permissions: list<string>}
	 */
	private function recipients(array $rule): array {
		$out = ['kinds' => [], 'groups' => [], 'permissions' => []];
		foreach ($rule['recipients'] as $recipient) {
			$out['kinds'][] = $recipient['kind'];
			foreach ($recipient['groups'] ?? [] as $group) {
				$out['groups'][] = $group;
			}

			if (isset($recipient['permission']) === true) {
				$out['permissions'][] = $recipient['permission'];
			}
		}

		return $out;
	}//end recipients()

	/**
	 * A reported vulnerability goes out on the bell and by mail to the admins group and the record's managers, naming name, CVE and score.
	 *
	 * @return void
	 */
	public function testReportedVulnerabilityNotifiesAdminsAndRecordManagersUrgently(): void {
		$rule = $this->rule(schema: 'vulnerability', rule: 'vulnerability-reported');
		$this->assertSame(expected: ['type' => 'created'], actual: $rule['trigger']);
		$this->assertTrue(condition: $rule['enabled']);
		$this->assertSame(expected: ['nc-notification', 'email'], actual: $rule['channels']);

		$recipients = $this->recipients(rule: $rule);
		$this->assertSame(expected: ['software-catalog-admins'], actual: $recipients['groups']);
		$this->assertSame(expected: ['manage'], actual: $recipients['permissions']);

		foreach (['nl', 'en'] as $language) {
			$this->assertStringContainsString(needle: '{{name}}', haystack: $rule['subject'][$language]);
			$this->assertStringContainsString(needle: '{{cveCode}}', haystack: $rule['subject'][$language]);
			$this->assertStringContainsString(needle: '{{cvssScore}}', haystack: $rule['subject'][$language]);
		}
	}//end testReportedVulnerabilityNotifiesAdminsAndRecordManagersUrgently()

	/**
	 * A new review goes on the bell to the record's managers and the admins group, and not by mail.
	 *
	 * @return void
	 */
	public function testNewReviewNotifiesRecordManagersAndAdmins(): void {
		$rule = $this->rule(schema: 'software-review', rule: 'review-submitted');
		$this->assertSame(expected: ['type' => 'created'], actual: $rule['trigger']);
		$this->assertTrue(condition: $rule['enabled']);
		$this->assertSame(expected: ['nc-notification'], actual: $rule['channels']);

		$recipients = $this->recipients(rule: $rule);
		$this->assertSame(expected: ['software-catalog-admins'], actual: $recipients['groups']);
		$this->assertSame(expected: ['manage'], actual: $recipients['permissions']);
		$this->assertSame(expected: ['object-acl', 'groups'], actual: $recipients['kinds']);
	}//end testNewReviewNotifiesRecordManagersAndAdmins()

	/**
	 * A new module version notifies the users of the module, the record's managers and the admins group, naming the version.
	 *
	 * @return void
	 */
	public function testNewModuleVersionNotifiesUsersManagersAndAdmins(): void {
		$rule = $this->rule(schema: 'moduleVersion', rule: 'module-version-published');
		$this->assertSame(expected: ['type' => 'created'], actual: $rule['trigger']);
		$this->assertSame(expected: ['nc-notification'], actual: $rule['channels']);

		$recipients = $this->recipients(rule: $rule);
		$this->assertSame(expected: ['expression', 'object-acl', 'groups'], actual: $recipients['kinds']);
		$this->assertSame(expected: ['software-catalog-admins'], actual: $recipients['groups']);
		$this->assertSame(expected: ['manage'], actual: $recipients['permissions']);
		$this->assertStringContainsString(needle: '{{version}}', haystack: $rule['subject']['en']);
		$this->assertStringContainsString(needle: '{{version}}', haystack: $rule['subject']['nl']);
	}//end testNewModuleVersionNotifiesUsersManagersAndAdmins()
}//end class
