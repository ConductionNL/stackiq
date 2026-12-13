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
}//end class
