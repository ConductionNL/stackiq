<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\EnvironmentHealthRowGuard;
use PHPUnit\Framework\TestCase;

/**
 * A health, availability or back-up row carries its environment's client and
 * is refused for a self-hosted environment.
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-006-a-self-hosted-environment-has-no-health-or-back-up-rows
 */
class EnvironmentHealthRowGuardTest extends TestCase {

	private const ZUIDDRECHT = '0b5f4c1e-6a59-4a0b-9d3f-3f6a2a2b1c01';

	public function testABackupRunForASelfHostedEnvironmentIsRefused(): void {
		$decision = EnvironmentHealthRowGuard::decide(
			row: ['environment' => 'veldhuis', 'kind' => 'daily'],
			environment: ['kind' => 'self-hosted', 'client' => self::ZUIDDRECHT]
		);
		$this->assertSame(EnvironmentHealthRowGuard::SELF_HOSTED_MESSAGE, $decision['error']);
		$this->assertSame([], $decision['patch']);
	}//end testABackupRunForASelfHostedEnvironmentIsRefused()

	public function testARowForAMissingEnvironmentIsRefused(): void {
		$this->assertSame(
			EnvironmentHealthRowGuard::UNKNOWN_ENVIRONMENT_MESSAGE,
			EnvironmentHealthRowGuard::decide(row: ['environment' => 'gone'], environment: null)['error']
		);
	}//end testARowForAMissingEnvironmentIsRefused()

	public function testTheClientIsStampedFromTheEnvironmentOverTheRequest(): void {
		$decision = EnvironmentHealthRowGuard::decide(
			row: ['environment' => 'zuiddrecht', 'client' => 'forged'],
			environment: ['kind' => 'instance', 'client' => self::ZUIDDRECHT]
		);
		$this->assertNull($decision['error']);
		$this->assertSame(['client' => self::ZUIDDRECHT], $decision['patch']);
	}//end testTheClientIsStampedFromTheEnvironmentOverTheRequest()

	public function testNothingChangesWhenTheClientAlreadyMatches(): void {
		$this->assertSame(
			['error' => null, 'patch' => []],
			EnvironmentHealthRowGuard::decide(
				row: ['environment' => 'zuiddrecht', 'client' => self::ZUIDDRECHT],
				environment: ['kind' => 'platform', 'client' => self::ZUIDDRECHT]
			)
		);
	}//end testNothingChangesWhenTheClientAlreadyMatches()

	public function testAPlannedEnvironmentWithoutAClientClearsAForgedOne(): void {
		$this->assertSame(
			['client' => null],
			EnvironmentHealthRowGuard::decide(row: ['environment' => 'new', 'client' => 'forged'], environment: ['kind' => 'instance'])['patch']
		);
	}//end testAPlannedEnvironmentWithoutAClientClearsAForgedOne()
}//end class
