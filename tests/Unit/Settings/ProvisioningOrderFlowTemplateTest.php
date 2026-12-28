<?php

/**
 * The flow template that sends an environment order to the platform portal.
 *
 * `lib/Settings/flows/environment-provisioning-order.json` is a static flow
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
 * Checks the order flow template's shape, its status write and its placeholders.
 */
class ProvisioningOrderFlowTemplateTest extends TestCase {

	/**
	 * Placeholders the environment set-up fills in.
	 *
	 * @var string[]
	 */
	private const PLACEHOLDERS = ['%REGISTER%', '%SOURCE%', '%HOST%'];

	/**
	 * The flow runs on a new provisioning request and its steps form one chain from start to end.
	 *
	 * @return void
	 */
	public function testFlowRunsOnANewRequestAsOneChain(): void {
		$flow = $this->load();

		$this->assertSame('stackiq', $flow['app']);
		$this->assertSame('object.created', $flow['trigger']);
		$this->assertSame('provisioningRequest', $flow['triggerSchema']);
		$this->assertSame('openregister.trigger-object', $flow['nodes'][0]['type']);
		$this->assertSame('object.created', $flow['nodes'][0]['config']['event']);

		$ids = array_column($flow['nodes'], 'id');
		$this->assertSame(count($ids), count(array_unique($ids)), 'step ids are unique');
		$this->assertSame('start', $ids[0]);
		$this->assertSame('end', $ids[(count($ids) - 1)]);
		$this->assertCount((count($ids) - 1), $flow['edges']);
		foreach ($flow['edges'] as $index => $edge) {
			$this->assertSame($ids[$index], $edge['from']);
			$this->assertSame($ids[($index + 1)], $edge['to']);
		}

	}//end testFlowRunsOnANewRequestAsOneChain()

	/**
	 * Only a request in status requested is sent, and the order goes to the portal source by POST.
	 *
	 * @return void
	 */
	public function testOnlyARequestedOrderIsPostedToThePortal(): void {
		$flow = $this->load();

		$filter = $this->node(flow: $flow, id: 'requested');
		$this->assertSame(['==' => [['var' => 'json.status'], 'requested']], $filter['config']['condition']);

		$send = $this->node(flow: $flow, id: 'send');
		$this->assertSame('openconnector.source-call', $send['type']);
		$this->assertSame('%SOURCE%', $send['config']['source']);
		$this->assertSame('POST', $send['config']['method']);
		$this->assertSame('order', $send['config']['bodyFrom']);

		$order = $this->node(flow: $flow, id: 'order')['config']['set'];
		foreach (['host', 'organisation', 'stage', 'apps', 'size', 'outgoingMail', 'contact', 'reference'] as $field) {
			$this->assertArrayHasKey('order.' . $field, $order, 'the order carries ' . $field);
		}

	}//end testOnlyARequestedOrderIsPostedToThePortal()

	/**
	 * Scenario "The portal opens the PR": an answer with a pull request number moves the request to pr-open with that number.
	 *
	 * @return void
	 */
	public function testThePortalsPullRequestMovesTheRequestToPrOpen(): void {
		$flow = $this->load();

		$guard = $this->node(flow: $flow, id: 'has-pull-request');
		$this->assertSame(['!!' => ['var' => 'json.response.body.pullRequest']], $guard['config']['condition']);

		$write = $this->node(flow: $flow, id: 'pr-open');
		$this->assertSame('openregister.object-write', $write['type']);
		$this->assertSame('provisioningRequest', $write['config']['schema']);
		$this->assertSame('update', $write['config']['operation']);
		$this->assertSame([['property' => '@self.uuid', 'value' => '{{ requestId }}']], $write['config']['match']);
		$this->assertSame(
			['status' => 'pr-open', 'pullRequest' => '{{ response.body.pullRequest }}'],
			$write['config']['fields']
		);

	}//end testThePortalsPullRequestMovesTheRequestToPrOpen()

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
		return __DIR__ . '/../../../lib/Settings/flows/environment-provisioning-order.json';

	}//end path()
}//end class
