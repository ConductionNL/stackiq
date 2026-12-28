<?php

/**
 * The environment feed flow templates integriq runs.
 *
 * `lib/Settings/flows/environment-*.json` are static flow documents the
 * environment set-up fills and saves in OpenRegister's flow engine. Nothing in
 * stackiq runs them, so a broken edge or a write to a field staff own fails
 * nowhere in this repo. Every assertion here is a way those files could go
 * wrong without a sound.
 *
 * @category Tests
 * @package  OCA\Stackiq\Tests\Unit\Settings
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-001-integriq-feeds-environments-without-stackiq-holding-a-credential
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Guards the environment feed flow templates against REQ-ESF-001 and REQ-ESF-002.
 */
#[CoversNothing]
class EnvironmentFlowTemplatesTest extends TestCase {

	/**
	 * The templates and the environment kind each writes, null when it writes none.
	 *
	 * @var array<string, string|null>
	 */
	private const TEMPLATES = [
		'environment-platform-inventory.json' => 'platform',
		'environment-instance-inventory.json' => 'instance',
		'environment-probe.json'              => null,
		'environment-self-hosted-pull.json'   => 'self-hosted',
	];

	/**
	 * The step types these flows may use: OpenRegister's own and integriq's source steps.
	 *
	 * @var array<int, string>
	 */
	private const STEP_TYPES = [
		'openregister.trigger-schedule',
		'openregister.explode',
		'openregister.set-fields',
		'openregister.loop',
		'openregister.filter',
		'openregister.object-write',
		'openregister.end',
		'openconnector.source-call',
		'openconnector.source-probe',
	];

	/**
	 * The environment fields staff own; a feed never writes them (REQ-ESF-002).
	 *
	 * @var array<int, string>
	 */
	private const STAFF_FIELDS = [
		'client',
		'clientName',
		'status',
		'packageName',
		'subscription',
		'supportTier',
		'hostingParty',
	];

	/**
	 * The placeholders the environment set-up fills.
	 *
	 * @var array<int, string>
	 */
	private const PLACEHOLDERS = ['%CRON%', '%RUN_AS%', '%REGISTER%', '%SOURCE%', '%SOURCE_REF%', '%HOST%'];

	/**
	 * Every template, decoded.
	 *
	 * @return array<string, array{0: string, 1: string|null}>
	 */
	public static function templates(): array {
		$cases = [];
		foreach (self::TEMPLATES as $file => $kind) {
			$cases[$file] = [$file, $kind];
		}

		return $cases;
	}//end templates()

	/**
	 * A template is a scheduled stackiq flow whose edges join known steps into one chain.
	 *
	 * @param string      $file The template file.
	 * @param string|null $kind The environment kind it writes.
	 *
	 * @return void
	 */
	#[DataProvider('templates')]
	public function testTemplateIsAWellFormedScheduledFlow(string $file, ?string $kind): void {
		$flow = $this->load(file: $file);

		$this->assertSame('stackiq', $flow['app']);
		$this->assertSame('schedule', $flow['trigger']);
		$this->assertSame('%CRON%', $flow['cron']);

		$ids = [];
		foreach ($flow['nodes'] as $node) {
			$this->assertContains($node['type'], self::STEP_TYPES, $file . ': ' . $node['id']);
			$ids[] = $node['id'];
		}

		$this->assertSame(count($ids), count(array_unique($ids)), $file . ': step ids are unique');
		$this->assertSame('start', $ids[0]);
		$this->assertSame('end', $ids[(count($ids) - 1)]);
		$this->assertCount((count($ids) - 1), $flow['edges']);
		foreach ($flow['edges'] as $index => $edge) {
			$this->assertSame($ids[$index], $edge['from'], $file);
			$this->assertSame($ids[($index + 1)], $edge['to'], $file);
		}

		$this->assertNotNull($this->environmentWrite(flow: $flow), $file . ': writes the environment');
		unset($kind);

	}//end testTemplateIsAWellFormedScheduledFlow()

	/**
	 * The environment is matched on sourceRef alone, and a feed never writes what staff own.
	 *
	 * @param string      $file The template file.
	 * @param string|null $kind The environment kind it writes.
	 *
	 * @return void
	 */
	#[DataProvider('templates')]
	public function testEnvironmentIsMatchedOnSourceRefAndStaffFieldsStayUntouched(string $file, ?string $kind): void {
		$write = $this->environmentWrite(flow: $this->load(file: $file));

		// One platform source lists many tenants, so each is keyed by the source and its tenant id (design S1).
		$ref = '%SOURCE_REF%';
		if ($kind === 'platform') {
			$ref = '%SOURCE_REF%/{{ tenant.id }}';
		}

		$this->assertSame('upsert', $write['operation']);
		$this->assertSame([['property' => 'sourceRef', 'value' => $ref]], $write['match']);
		$this->assertSame($ref, $write['fields']['sourceRef']);
		foreach (self::STAFF_FIELDS as $field) {
			$this->assertArrayNotHasKey($field, $write['fields'], $file . ' writes staff field ' . $field);
		}

		if ($kind === null) {
			$this->assertArrayNotHasKey('kind', $write['fields']);
			$this->assertArrayNotHasKey('lastReportedAt', $write['fields'], $file . ': a probe does not stamp the inventory');
			return;
		}

		$this->assertSame($kind, $write['fields']['kind']);
		$this->assertArrayHasKey('lastReportedAt', $write['fields']);
		$this->assertNotSame('', (string) ($write['fields']['reportSource'] ?? ''));

	}//end testEnvironmentIsMatchedOnSourceRefAndStaffFieldsStayUntouched()

	/**
	 * A template holds no credential and no placeholder the set-up does not fill.
	 *
	 * @param string      $file The template file.
	 * @param string|null $kind The environment kind it writes.
	 *
	 * @return void
	 */
	#[DataProvider('templates')]
	public function testTemplateHoldsOnlyKnownPlaceholdersAndNoCredential(string $file, ?string $kind): void {
		$raw = (string) file_get_contents($this->path(file: $file));

		preg_match_all('/%[A-Z_]+%/', $raw, $found);
		$this->assertSame([], array_values(array_diff(array_unique($found[0]), self::PLACEHOLDERS)), $file);
		$this->assertDoesNotMatchRegularExpression('/"(password|secret|token|apiKey|authorization)"\s*:/i', $raw, $file);
		unset($kind);

	}//end testTemplateHoldsOnlyKnownPlaceholdersAndNoCredential()

	/**
	 * The probe writes a workplace and a certificate check of the environment it wrote.
	 *
	 * @return void
	 */
	public function testProbeWritesTheWorkplaceAndCertificateChecks(): void {
		$flow = $this->load(file: 'environment-probe.json');

		$services = [];
		foreach ($flow['nodes'] as $node) {
			if ($node['type'] !== 'openregister.object-write' || $node['config']['schema'] !== 'environmentCheck') {
				continue;
			}

			$this->assertSame('{{ environment.uuid }}', $node['config']['fields']['environment']);
			$this->assertSame(5, $node['config']['fields']['expectedIntervalMinutes']);
			$services[] = $node['config']['fields']['service'];
		}

		$this->assertSame(['workplace', 'certificate'], $services);

	}//end testProbeWritesTheWorkplaceAndCertificateChecks()

	/**
	 * The object-write step on the environment schema, or null.
	 *
	 * @param array<string, mixed> $flow The flow.
	 *
	 * @return array<string, mixed>|null The step's config.
	 */
	private function environmentWrite(array $flow): ?array {
		foreach ($flow['nodes'] as $node) {
			if ($node['type'] === 'openregister.object-write' && $node['config']['schema'] === 'clientEnvironment') {
				return $node['config'];
			}
		}

		return null;
	}//end environmentWrite()

	/**
	 * A template, decoded.
	 *
	 * @param string $file The template file.
	 *
	 * @return array<string, mixed> The flow.
	 */
	private function load(string $file): array {
		return json_decode((string) file_get_contents($this->path(file: $file)), true, 512, JSON_THROW_ON_ERROR);
	}//end load()

	/**
	 * The path of a template.
	 *
	 * @param string $file The template file.
	 *
	 * @return string The path.
	 */
	private function path(string $file): string {
		return __DIR__ . '/../../../lib/Settings/flows/' . $file;
	}//end path()
}//end class
