<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use OCA\Stackiq\Service\Environment\EnvironmentStaffGroups;
use OCA\Stackiq\Service\SettingsService;
use PHPUnit\Framework\TestCase;
use ReflectionMethod;

/**
 * The environment-health-and-backups fragment, merged as the register import does.
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-001-each-service-of-an-environment-has-one-current-state
 */
class EnvironmentHealthFragmentTest extends TestCase {

	/**
	 * The register with every fragment merged in.
	 *
	 * @return array<string, mixed>
	 */
	private function merged(): array {
		$dir    = __DIR__ . '/../../../lib/Settings';
		$merged = json_decode((string) file_get_contents($dir . '/softwarecatalogus_register.json'), true);
		$merge  = new ReflectionMethod(SettingsService::class, 'deepMergeConfig');
		$files  = glob($dir . '/register.d/*.json');
		sort($files);
		foreach ($files as $file) {
			$merged = $merge->invoke(null, $merged, json_decode((string) file_get_contents($file), true));
		}

		return $merged;
	}//end merged()

	public function testTheThreeSchemasJoinTheStackiqRegisterNextToTheEnvironments(): void {
		$register = $this->merged()['components']['registers']['stackiq'];
		foreach (['environment', 'environmentEvent', 'environmentCheck', 'availabilityDay', 'backupRun'] as $slug) {
			$this->assertContains($slug, $register['schemas'], $slug);
		}
	}//end testTheThreeSchemasJoinTheStackiqRegisterNextToTheEnvironments()

	public function testACheckHoldsOneServiceWithItsStateAndTime(): void {
		$check = $this->merged()['components']['schemas']['environmentCheck'];
		$this->assertSame(['environment', 'service', 'state', 'checkedAt'], $check['required']);
		$this->assertSame(['workplace', 'sign-in', 'mail', 'backup', 'test-environment', 'certificate'], $check['properties']['service']['enum']);
		$this->assertSame(['ok', 'warning', 'failed', 'unknown'], $check['properties']['state']['enum']);
		foreach (['client', 'text', 'latencyMs', 'expectedIntervalMinutes'] as $field) {
			$this->assertArrayHasKey($field, $check['properties'], $field);
		}
	}//end testACheckHoldsOneServiceWithItsStateAndTime()

	public function testAnAvailabilityDayHoldsItsPercentageMinutesAndIncidents(): void {
		$day = $this->merged()['components']['schemas']['availabilityDay'];
		$this->assertSame(['environment', 'date', 'uptimePercent'], $day['required']);
		$this->assertSame(100, $day['properties']['uptimePercent']['maximum']);
		$this->assertSame(['startedAt', 'minutes', 'text', 'withinAgreement'], array_keys($day['properties']['incidents']['items']['properties']));
		$this->assertSame(['probe', 'platform'], $day['properties']['basis']['enum']);
	}//end testAnAvailabilityDayHoldsItsPercentageMinutesAndIncidents()

	public function testABackupRunHoldsItsKindResultAndSize(): void {
		$run = $this->merged()['components']['schemas']['backupRun'];
		$this->assertSame(['environment', 'kind', 'startedAt', 'result'], $run['required']);
		$this->assertSame(['daily', 'database', 'offsite-copy', 'restore-test'], $run['properties']['kind']['enum']);
		$this->assertSame(['succeeded', 'failed', 'running'], $run['properties']['result']['enum']);
		$this->assertGreaterThan(2 ** 31, $run['properties']['sizeBytes']['maximum'], 'sizes beyond 2 GB are stored as bigint');
	}//end testABackupRunHoldsItsKindResultAndSize()

	public function testTheEnvironmentHoldsItsBackupPolicy(): void {
		$environment = $this->merged()['components']['schemas']['environment'];
		$this->assertSame('0.1.4', $environment['version']);
		foreach (['backupSchedule', 'backupRetention', 'backupLocation', 'backupEncrypted', 'restoreTargetHours'] as $field) {
			$this->assertArrayHasKey($field, $environment['properties'], $field);
		}

		$this->assertSame('boolean', $environment['properties']['backupEncrypted']['type']);
		$this->assertContains('client', $environment['allOf'][0]['then']['required'], 'the environment keeps its own rules');
	}//end testTheEnvironmentHoldsItsBackupPolicy()

	public function testTheRowsStartAdminOnlyAndFollowTheStaffGroupsSetting(): void {
		$schemas = $this->merged()['components']['schemas'];
		foreach (['environmentCheck', 'availabilityDay', 'backupRun'] as $slug) {
			$this->assertSame(['admin'], $schemas[$slug]['authorization']['read'], $slug);
			$this->assertTrue($schemas[$slug]['hardValidation'], $slug);
			$this->assertContains($slug, EnvironmentStaffGroups::SCHEMAS, $slug);
		}
	}//end testTheRowsStartAdminOnlyAndFollowTheStaffGroupsSetting()
}//end class
