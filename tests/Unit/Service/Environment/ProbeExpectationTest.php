<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\ProbeExpectation;
use PHPUnit\Framework\TestCase;

/**
 * A probe answer becomes ok, warning or failed with a text naming the first
 * expectation that did not hold.
 *
 * @spec openspec/changes/environment-uptime-probe/specs/environment-uptime-probe/spec.md#requirement-req-eup-002-due-probes-run-in-the-background-and-write-the-workplace-check
 */
class ProbeExpectationTest extends TestCase {

	private const STATUS_PHP = 'https://zuiddrecht.commonground.nu/status.php';

	public function testAStatusPhpProbeGetsTheNextcloudExpectation(): void {
		$expect = (new ProbeExpectation())->resolve(url: self::STATUS_PHP, expect: []);
		$this->assertSame(['status' => 200, 'keyword' => null, 'json' => null, 'nextcloud' => true], $expect);
	}//end testAStatusPhpProbeGetsTheNextcloudExpectation()

	public function testAnInstalledNextcloudIsOk(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: self::STATUS_PHP, expect: []);
		$this->assertSame(
			['state' => 'ok', 'text' => 'HTTP 200'],
			$probe->judge(expect: $expect, status: 200, body: '{"installed":true,"maintenance":false,"version":"35.0.0"}')
		);
	}//end testAnInstalledNextcloudIsOk()

	public function testMaintenanceIsAWarningNotAnOutage(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: self::STATUS_PHP, expect: []);
		$this->assertSame(
			['state' => 'warning', 'text' => 'maintenance on'],
			$probe->judge(expect: $expect, status: 200, body: '{"installed":true,"maintenance":true}')
		);
	}//end testMaintenanceIsAWarningNotAnOutage()

	public function testAServerErrorFails(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: self::STATUS_PHP, expect: []);
		$this->assertSame(['state' => 'failed', 'text' => 'HTTP 500'], $probe->judge(expect: $expect, status: 500, body: ''));
	}//end testAServerErrorFails()

	public function testNoAnswerFailsWithTheReason(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: self::STATUS_PHP, expect: []);
		$this->assertSame(
			['state' => 'failed', 'text' => 'timeout after 10 s'],
			$probe->judge(expect: $expect, status: null, body: '', error: 'timeout after 10 s')
		);
	}//end testNoAnswerFailsWithTheReason()

	public function testANotInstalledNextcloudFails(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: self::STATUS_PHP, expect: []);
		$this->assertSame(['state' => 'failed', 'text' => 'not installed'], $probe->judge(expect: $expect, status: 200, body: '{"installed":false}'));
		$this->assertSame(['state' => 'failed', 'text' => 'status.php is not JSON'], $probe->judge(expect: $expect, status: 200, body: '<html>'));
	}//end testANotInstalledNextcloudFails()

	public function testAMissingKeywordFails(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: 'https://woo.example.nl/', expect: ['keyword' => 'Zoeken']);
		$this->assertSame(['state' => 'failed', 'text' => "keyword 'Zoeken' missing"], $probe->judge(expect: $expect, status: 200, body: '<h1>Home</h1>'));
		$this->assertSame(['state' => 'ok', 'text' => 'HTTP 200'], $probe->judge(expect: $expect, status: 200, body: '<h1>Zoeken</h1>'));
	}//end testAMissingKeywordFails()

	public function testAJsonPathIsCompared(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: 'https://api.example.nl/health', expect: ['json' => ['path' => 'status.db', 'equals' => 'up']]);
		$this->assertFalse($expect['nextcloud']);
		$this->assertSame(['state' => 'ok', 'text' => 'HTTP 200'], $probe->judge(expect: $expect, status: 200, body: '{"status":{"db":"up"}}'));
		$this->assertSame(['state' => 'failed', 'text' => 'status.db is "down"'], $probe->judge(expect: $expect, status: 200, body: '{"status":{"db":"down"}}'));
		$this->assertSame(['state' => 'failed', 'text' => 'status.db missing'], $probe->judge(expect: $expect, status: 200, body: '{"status":{}}'));
	}//end testAJsonPathIsCompared()

	public function testAnotherExpectedStatusIsHonoured(): void {
		$probe  = new ProbeExpectation();
		$expect = $probe->resolve(url: 'https://conduction.nl/', expect: ['status' => 301]);
		$this->assertSame('ok', $probe->judge(expect: $expect, status: 301, body: '')['state']);
		$this->assertSame('HTTP 200', $probe->judge(expect: $expect, status: 200, body: '')['text']);
	}//end testAnotherExpectedStatusIsHonoured()
}//end class
