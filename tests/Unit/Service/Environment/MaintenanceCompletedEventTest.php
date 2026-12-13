<?php

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service\Environment;

use OCA\Stackiq\Service\Environment\MaintenanceCompletedEvent;
use PHPUnit\Framework\TestCase;

/**
 * @spec openspec/changes/environment-maintenance-windows/specs/maintenance-and-supplier-roadmap/spec.md#requirement-req-msr-008-a-completed-environment-window-is-logged
 */
class MaintenanceCompletedEventTest extends TestCase {

	private const NOW = '2026-12-19T09:00:00+00:00';

	private function window(string $status): array {
		return [
			'environment' => 'env-zuiddrecht',
			'release' => '2026.12',
			'status' => $status,
			'endsAt' => '2026-12-18T22:00:00+01:00',
			'changes' => [
				['target' => 'nextcloud', 'fromVersion' => '31.0.4', 'toVersion' => '32.0.0'],
				['target' => 'dossiq', 'fromVersion' => '2.4.1', 'toVersion' => '2.5.0'],
			],
		];
	}//end window()

	public function testTheUpgradeCompletes(): void {
		$this->assertSame(
			[
				'type' => 'maintenance-completed',
				'label' => 'Release 2026.12 completed: nextcloud 31.0.4 to 32.0.0, dossiq 2.4.1 to 2.5.0',
				'occurredAt' => '2026-12-18T22:00:00+01:00',
				'tone' => 'change',
				'source' => 'maintenance',
			],
			MaintenanceCompletedEvent::for(old: $this->window('in progress'), new: $this->window('completed'), now: self::NOW)
		);
	}//end testTheUpgradeCompletes()

	public function testOnlyTheSaveThatCompletesAnEnvironmentWindowCounts(): void {
		$this->assertNull(MaintenanceCompletedEvent::for(old: $this->window('completed'), new: $this->window('completed'), now: self::NOW), 'already completed');
		$this->assertNull(MaintenanceCompletedEvent::for(old: $this->window('planned'), new: $this->window('in progress'), now: self::NOW), 'not completed');

		$product = $this->window('completed');
		unset($product['environment']);
		$this->assertNull(MaintenanceCompletedEvent::for(old: [], new: $product, now: self::NOW), 'a product window');
	}//end testOnlyTheSaveThatCompletesAnEnvironmentWindowCounts()

	public function testAWindowWithoutReleaseOrEndUsesItsTitleAndNow(): void {
		$event = MaintenanceCompletedEvent::for(old: [], new: ['environment' => 'e', 'status' => 'completed', 'title' => 'Certificate renewal'], now: self::NOW);
		$this->assertSame('Certificate renewal completed', $event['label']);
		$this->assertSame(self::NOW, $event['occurredAt']);
	}//end testAWindowWithoutReleaseOrEndUsesItsTitleAndNow()
}//end class
