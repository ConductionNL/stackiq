<?php

/**
 * A report carries only the whitelisted fields.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\Service\Environment
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-004-a-self-hosted-client-reports-its-versions-with-a-token
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\ReportPayload;
use PHPUnit\Framework\TestCase;

/**
 * REQ-ESF-004 field whitelist.
 */
class ReportPayloadTest extends TestCase {

	/**
	 * Scenario "Veldhuis reports": the version and the apps, nothing else.
	 *
	 * @return void
	 */
	public function testVeldhuisReports(): void {
		$parsed = ReportPayload::parse(body: [
			'nextcloudVersion' => '31.0.4',
			'apps' => [['id' => 'pipelinq', 'version' => '1.5.2', 'enabled' => true, 'secret' => 'x']],
			'client' => 'someone-else',
			'status' => 'retired',
		]);

		$this->assertNull($parsed['refusal']);
		$this->assertSame(['nextcloudVersion' => '31.0.4', 'apps' => [['appId' => 'pipelinq', 'installedVersion' => '1.5.2', 'enabled' => true]]], $parsed['inventory']);
		$this->assertNull($parsed['backupRun']);
	}//end testVeldhuisReports()

	/**
	 * A malformed version, app list or empty report is refused.
	 *
	 * @return void
	 */
	public function testMalformedReportsAreRefused(): void {
		$this->assertNotNull(ReportPayload::parse(body: ['nextcloudVersion' => '<script>'])['refusal']);
		$this->assertNotNull(ReportPayload::parse(body: ['apps' => [['id' => '../etc']]])['refusal']);
		$this->assertNotNull(ReportPayload::parse(body: ['apps' => 'pipelinq'])['refusal']);
		$this->assertNotNull(ReportPayload::parse(body: [])['refusal']);
	}//end testMalformedReportsAreRefused()

	/**
	 * A back-up run is accepted with its kind, result and start, and refused without them.
	 *
	 * @return void
	 */
	public function testABackupRun(): void {
		$parsed = ReportPayload::parse(body: ['backupRun' => ['kind' => 'daily', 'result' => 'succeeded', 'startedAt' => '2026-12-12T02:00:00+01:00', 'sizeBytes' => 1024, 'text' => 'ignored']]);
		$this->assertSame(['kind' => 'daily', 'result' => 'succeeded', 'startedAt' => '2026-12-12T02:00:00+01:00', 'sizeBytes' => 1024], $parsed['backupRun']);

		$this->assertNotNull(ReportPayload::parse(body: ['backupRun' => ['kind' => 'daily']])['refusal']);
	}//end testABackupRun()
}//end class
