<?php

/**
 * Stackiq's part of the Conduction example set: the boards' client environments.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Settings
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/client-environment-installation/specs/client-environment-installation/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use DateTimeImmutable;
use OCA\Stackiq\Service\Environment\Availability;
use OCA\Stackiq\Tests\Unit\Support\MergedRegister;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/MergedRegister.php';

/**
 * The three environments of the boards, their references and the numbers the boards print.
 */
class ConductionExampleSetTest extends TestCase {

	/**
	 * The fragment.
	 *
	 * @return array<string, mixed>
	 */
	private static function fragment(): array {
		return json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/example-sets/conduction.json'), true);
	}//end fragment()

	/**
	 * The data of every object of one schema, by key.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<string, array<string, mixed>>
	 */
	private static function rows(string $schema): array {
		$rows = [];
		foreach (self::fragment()['objects'] as $object) {
			if ($object['schema'] === $schema) {
				$rows[$object['key']] = $object['data'];
			}
		}

		return $rows;
	}//end rows()

	/**
	 * The set is conduction, waits on pipelinq and makes Team Dienstverlening the staff group.
	 *
	 * @return void
	 */
	public function testTheSetWaitsOnPipelinq(): void {
		$fragment = self::fragment();
		$this->assertSame('conduction', $fragment['set']);
		$this->assertSame(['pipelinq'], $fragment['after']);
		$this->assertSame([['key' => 'environment_staff_groups', 'value' => '["{{cast:dienstverlening.gid}}"]']], $fragment['appConfig']);
	}//end testTheSetWaitsOnPipelinq()

	/**
	 * Every key is unique, every object reference points back, and every field is one the schema declares.
	 *
	 * @return void
	 */
	public function testEveryRowFitsItsSchemaAndPointsBack(): void {
		$schemas = MergedRegister::schemas();
		$seen    = [];
		foreach (self::fragment()['objects'] as $object) {
			$this->assertSame('stackiq', $object['register']);
			$this->assertArrayNotHasKey($object['key'], $seen, $object['key'] . ' is unique');
			$schema = $schemas[$object['schema']];
			foreach ($object['data'] as $field => $value) {
				$this->assertArrayHasKey($field, $schema['properties'], $object['key'] . '.' . $field);
				if (isset($schema['properties'][$field]['enum']) === true) {
					$this->assertContains($value, $schema['properties'][$field]['enum'], $object['key'] . '.' . $field);
				}
			}

			foreach ($schema['required'] as $required) {
				$this->assertArrayHasKey($required, $object['data'], $object['key'] . ' has ' . $required);
			}

			preg_match_all('/\{\{object:([a-z0-9\-]+)\./', json_encode($object['data']), $refs);
			foreach ($refs[1] as $ref) {
				$this->assertArrayHasKey($ref, $seen, $object['key'] . ' refers back to ' . $ref);
			}

			$seen[$object['key']] = true;
		}
	}//end testEveryRowFitsItsSchemaAndPointsBack()

	/**
	 * Each environment belongs to its pipelinq client, found by the client's customer number.
	 *
	 * @return void
	 */
	public function testEachEnvironmentFindsItsPipelinqClient(): void {
		$hosts = [];
		foreach (self::fragment()['objects'] as $object) {
			if ($object['schema'] !== 'environment') {
				continue;
			}

			$cast = explode('-', $object['key'])[2];
			$this->assertSame('{{lookup:client}}', $object['data']['client']);
			$this->assertSame(['register' => 'pipelinq', 'schema' => 'client', 'where' => ['customerNumber' => '{{cast:' . $cast . '.identifier}}']], $object['lookups']['client']);
			$hosts[$object['data']['host']] = $object['data']['kind'];
		}

		$this->assertSame(['zuiddrecht.conduction.cloud' => 'instance', 'cloud.veldhuis.nl' => 'self-hosted', 'noorderwaard.commonground.nu' => 'platform'], $hosts);
	}//end testEachEnvironmentFindsItsPipelinqClient()

	/**
	 * conduction/PtEnvironment: Nextcloud 31.0.4 Enterprise, seven apps, Procolix, 612 GB, 212 users.
	 *
	 * @return void
	 */
	public function testZuiddrechtMatchesItsBoard(): void {
		$zuiddrecht = self::rows('environment')['cd-env-zuiddrecht'];
		$this->assertSame(['31.0.4', 'Enterprise'], [$zuiddrecht['nextcloudVersion'], $zuiddrecht['nextcloudEdition']]);
		$this->assertCount(7, $zuiddrecht['apps']);
		$this->assertSame('Procolix, Ede', $zuiddrecht['hostingParty']);
		$this->assertSame([612000000000, 212], [$zuiddrecht['storageUsedBytes'], $zuiddrecht['usersTotal']]);
		$this->assertSame(4, $zuiddrecht['restoreTargetHours']);
	}//end testZuiddrechtMatchesItsBoard()

	/**
	 * conduction/PtEnvironment: 99,88% over the last 30 days with one incident of 50 minutes (D-N10).
	 *
	 * @return void
	 */
	public function testZuiddrechtsThirtyDaysAreNinetyNineEightyEight(): void {
		$days = [];
		$base = new DateTimeImmutable('2026-12-12');
		foreach (self::rows('availabilityDay') as $key => $day) {
			if (str_starts_with($key, 'cd-day-zd-') === true) {
				$offset      = (int) trim($day['date'], '{}date:');
				$day['date'] = $base->modify($offset . ' days')->format('Y-m-d');
				$days[]      = $day;
			}
		}

		$period = Availability::period(days: $days, from: $base->modify('-29 days'), to: $base);
		$this->assertSame(99.88, $period['uptimePercent']);
		$this->assertSame(30, $period['daysCounted']);
		$this->assertSame([50], array_column($period['incidents'], 'minutes'));
	}//end testZuiddrechtsThirtyDaysAreNinetyNineEightyEight()

	/**
	 * conduction/PtHomeMkb: a self-hosted environment has no hosting party, checks, days or back-up runs.
	 *
	 * @return void
	 */
	public function testVeldhuisHoldsOnlyWhatItReports(): void {
		$veldhuis = self::rows('environment')['cd-env-veldhuis'];
		$this->assertArrayNotHasKey('hostingParty', $veldhuis);
		$this->assertSame(['openregister', 'pipelinq', 'filinq', 'shillinq'], array_column($veldhuis['apps'], 'appId'));

		foreach (['environmentCheck', 'availabilityDay', 'backupRun'] as $schema) {
			foreach (self::rows($schema) as $key => $row) {
				$this->assertNotSame('{{object:cd-env-veldhuis.id}}', $row['environment'], $key);
			}
		}
	}//end testVeldhuisHoldsOnlyWhatItReports()

	/**
	 * commonground/PtEnvironment and PtStart: the 33.0.2 update awaits Sanne, the test environment went first.
	 *
	 * @return void
	 */
	public function testNoorderwaardsUpdateAwaitsAnAnswer(): void {
		$window = self::rows('maintenanceWindow')['cd-mw-nw-33-0-2'];
		$this->assertSame('awaiting', $window['agreement']);
		$this->assertSame('{{date:+1}}', $window['testedOnTestEnvironmentAt']);
		$this->assertSame([['target' => 'nextcloud', 'fromVersion' => '33.0.1', 'toVersion' => '33.0.2']], $window['changes']);

		$services = [];
		foreach (self::rows('environmentCheck') as $check) {
			if ($check['environment'] === '{{object:cd-env-noorderwaard.id}}') {
				$services[] = $check['service'];
			}
		}

		$this->assertSame(['workplace', 'sign-in', 'mail', 'backup', 'test-environment', 'certificate'], $services);
	}//end testNoorderwaardsUpdateAwaitsAnAnswer()
}//end class
