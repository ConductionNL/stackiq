<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Stackiq\EventListener\MaintenanceEnvironmentClientListener;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-005-the-operator-plans-a-maintenance-window-on-one-client-environment
 */
class MaintenanceEnvironmentClientListenerTest extends TestCase {

	public function testAnEnvironmentWindowTakesItsEnvironmentsClient(): void {
		$this->assertSame(
			['client' => 'client-zuiddrecht'],
			MaintenanceEnvironmentClientListener::patch(window: ['environment' => 'env-1'], envClient: 'client-zuiddrecht')
		);
	}//end testAnEnvironmentWindowTakesItsEnvironmentsClient()

	public function testAClientFromTheRequestIsOverwritten(): void {
		$this->assertSame(
			['client' => 'client-zuiddrecht'],
			MaintenanceEnvironmentClientListener::patch(window: ['environment' => 'env-1', 'client' => 'someone-else'], envClient: 'client-zuiddrecht')
		);
		$this->assertSame(
			['client' => null],
			MaintenanceEnvironmentClientListener::patch(window: ['environment' => 'env-1', 'client' => 'someone-else'], envClient: null),
			'an unreadable environment leaves no asserted client behind'
		);
	}//end testAClientFromTheRequestIsOverwritten()

	public function testAProductWindowAndAnUnchangedClientAreLeftAlone(): void {
		$this->assertSame([], MaintenanceEnvironmentClientListener::patch(window: ['module' => 'x', 'client' => 'kept'], envClient: 'c'));
		$this->assertSame([], MaintenanceEnvironmentClientListener::patch(window: ['environment' => 'env-1', 'client' => 'c'], envClient: 'c'));
	}//end testAProductWindowAndAnUnchangedClientAreLeftAlone()

	/**
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public function testAnAgreedWindowWithoutADateGetsNow(): void {
		$this->assertSame(
			['agreedAt' => '2026-12-13T20:00:00+00:00'],
			MaintenanceEnvironmentClientListener::agreementPatch(window: ['agreement' => 'agreed', 'agreedBy' => 'Sanne'], now: '2026-12-13T20:00:00+00:00')
		);
		$this->assertSame(
			['agreedAt' => '2026-12-13T20:00:00+00:00'],
			MaintenanceEnvironmentClientListener::agreementPatch(window: ['agreement' => 'agreed', 'agreedAt' => ''], now: '2026-12-13T20:00:00+00:00')
		);
	}//end testAnAgreedWindowWithoutADateGetsNow()

	/**
	 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-006-an-environment-window-records-the-clients-answer-through-a-ticket
	 */
	public function testARecordedDateAndOtherAnswersAreLeftAlone(): void {
		$now = '2026-12-13T20:00:00+00:00';
		$this->assertSame([], MaintenanceEnvironmentClientListener::agreementPatch(window: ['agreement' => 'agreed', 'agreedAt' => '2026-12-01T09:00:00+00:00'], now: $now));
		$this->assertSame([], MaintenanceEnvironmentClientListener::agreementPatch(window: ['agreement' => 'move-requested'], now: $now));
		$this->assertSame([], MaintenanceEnvironmentClientListener::agreementPatch(window: ['agreement' => 'awaiting'], now: $now));
		$this->assertSame([], MaintenanceEnvironmentClientListener::agreementPatch(window: [], now: $now));
	}//end testARecordedDateAndOtherAnswersAreLeftAlone()
}//end class
