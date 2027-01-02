<?php

/**
 * The flow template that reads the platform portal's status for open provisioning requests.
 *
 * `lib/Settings/flows/environment-provisioning-status.json` is a static flow
 * document that OpenRegister's flow engine runs; nothing in stackiq executes
 * it, so these assertions are the only place a broken edge, a wrong status or
 * a credential in the file would show.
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
 * @spec openspec/changes/environment-provisioning/specs/environment-provisioning/spec.md#requirement-req-epr-002-the-portal-writes-the-tenant-file-stackiq-never-does
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Settings;

use PHPUnit\Framework\TestCase;

/**
 * The status flow template of change environment-provisioning (REQ-EPR-003, design D2).
 */
class ProvisioningStatusFlowTemplateTest extends TestCase {

	/**
	 * Placeholders the environment set-up fills in.
	 *
	 * @var string[]
	 */
	private const PLACEHOLDERS = ['%REGISTER%', '%SOURCE%', '%HOST%', '%CRON%', '%RUN_AS%'];

	/**
	 * The flow runs on a schedule and its steps form one chain from start to end.
	 *
	 * @return void
	 */
	public function testFlowRunsOnAScheduleAsOneChain(): void {
		$flow = $this->load();

		$this->assertSame('stackiq', $flow['app']);
		$this->assertSame('schedule', $flow['trigger']);
		$this->assertSame('%CRON%', $flow['cron']);
		$this->assertSame('openregister.trigger-schedule', $flow['nodes'][0]['type']);

		$ids = array_column($flow['nodes'], 'id');
		$this->assertSame(count($ids), count(array_unique($ids)), 'step ids are unique');
		$this->assertSame('start', $ids[0]);
		$this->assertSame('end', $ids[(count($ids) - 1)]);
		$this->assertCount((count($ids) - 1), $flow['edges']);
		foreach ($flow['edges'] as $index => $edge) {
			$this->assertSame($ids[$index], $edge['from']);
			$this->assertSame($ids[($index + 1)], $edge['to']);
		}

	}//end testFlowRunsOnAScheduleAsOneChain()

	/**
	 * Only requests that can still move are read: not ready and not failed.
	 *
	 * @return void
	 */
	public function testOnlyOpenRequestsAreRead(): void {
		$flow = $this->load();

		$read = $this->node(flow: $flow, id: 'requests');
		$this->assertSame('openregister.object-read', $read['type']);
		$this->assertSame('provisioningRequest', $read['config']['schema']);
		$this->assertTrue($read['config']['fanOut']);
		$this->assertSame(['status' => ['requested', 'pr-open', 'approved', 'syncing']], $read['config']['filters'], 'the read asks for open requests only, so a long list of finished ones never fills its page');

		$open = $this->node(flow: $flow, id: 'open');
		$this->assertSame(
			['in' => [['var' => 'json.status'], ['requested', 'pr-open', 'approved', 'syncing']]],
			$open['config']['condition']
		);

	}//end testOnlyOpenRequestsAreRead()

	/**
	 * The pull request and Argo status come from the portal source by GET and are stored on the request as signals.
	 *
	 * @return void
	 */
	public function testThePortalReadingIsStoredAsSignals(): void {
		$flow = $this->load();

		foreach (['pr-status' => '/tenant/pr-status', 'argo-status' => '/tenant/argo-status'] as $id => $endpoint) {
			$call = $this->node(flow: $flow, id: $id);
			$this->assertSame('openconnector.source-call', $call['type']);
			$this->assertSame('%SOURCE%', $call['config']['source']);
			$this->assertSame('GET', $call['config']['method']);
			$this->assertSame($endpoint, $call['config']['endpoint']);
			$this->assertSame('{{ host }}', $call['config']['query']['host']);
		}

		$set = $this->node(flow: $flow, id: 'signals')['config']['set'];
		$this->assertSame(['signals.pr.state', 'signals.pr.number', 'signals.argo.health', 'signals.argo.sync'], array_keys($set));

		$store = $this->node(flow: $flow, id: 'store');
		$this->assertSame('openregister.object-write', $store['type']);
		$this->assertSame('update', $store['config']['operation']);
		$this->assertSame([['property' => '@self.uuid', 'value' => '{{ requestId }}']], $store['config']['match']);
		$this->assertSame(['signals' => '{{ signals }}'], $store['config']['fields'], 'the flow stores the reading and never sets a status itself');

	}//end testThePortalReadingIsStoredAsSignals()

	/**
	 * The flow renders the pull request number as text, empty before the pull request exists, and the schema accepts that.
	 *
	 * @return void
	 */
	public function testThePullRequestNumberTheFlowWritesFitsTheSchema(): void {
		$register = json_decode((string) file_get_contents(__DIR__ . '/../../../lib/Settings/register.d/environment-provisioning.json'), true);
		$number   = $register['components']['schemas']['provisioningRequest']['properties']['signals']['properties']['pr']['properties']['number'];

		$this->assertSame('string', $number['type']);
		$this->assertSame('{{ prStatus.body.number }}', $this->node(flow: $this->load(), id: 'signals')['config']['set']['signals.pr.number']);
	}//end testThePullRequestNumberTheFlowWritesFitsTheSchema()

	/**
	 * The template holds only known placeholders, no credential and nothing that writes to GitHub.
	 *
	 * @return void
	 */
	public function testTemplateHoldsNoCredentialAndNoGitHubWrite(): void {
		$raw = (string) file_get_contents($this->path());

		preg_match_all('/%[A-Z_]+%/', $raw, $found);
		$this->assertSame([], array_values(array_diff(array_unique($found[0]), self::PLACEHOLDERS)));
		$this->assertDoesNotMatchRegularExpression('/"(password|secret|token|apiKey|authorization)"\s*:/i', $raw);
		$this->assertStringNotContainsString('github.com', $raw);

	}//end testTemplateHoldsNoCredentialAndNoGitHubWrite()

	/**
	 * Find one step by its id.
	 *
	 * @param array<string, mixed> $flow The flow document.
	 * @param string               $id   The step id.
	 *
	 * @return array<string, mixed>
	 */
	private function node(array $flow, string $id): array {
		foreach ($flow['nodes'] as $node) {
			if ($node['id'] === $id) {
				return $node;
			}
		}

		$this->fail('no step ' . $id);

	}//end node()

	/**
	 * Read the template.
	 *
	 * @return array<string, mixed>
	 */
	private function load(): array {
		return json_decode((string) file_get_contents($this->path()), true, 512, JSON_THROW_ON_ERROR);

	}//end load()

	/**
	 * The template's path.
	 *
	 * @return string
	 */
	private function path(): string {
		return __DIR__ . '/../../../lib/Settings/flows/environment-provisioning-status.json';

	}//end path()
}//end class
