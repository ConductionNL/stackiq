<?php

/**
 * The guard before an environment or one of its rows is stored.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-health-and-backups/specs/environment-health-and-backups/spec.md#requirement-req-ehb-006-a-self-hosted-environment-has-no-health-or-back-up-rows
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\OpenRegister\Db\ObjectEntity;
use OCA\OpenRegister\Event\ObjectCreatingEvent;
use OCA\OpenRegister\Event\ObjectUpdatingEvent;
use OCA\Stackiq\EventListener\EnvironmentRowGuard;
use OCA\Stackiq\Tests\Unit\Support\FakeEnvironmentRecords;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../Support/FakeEnvironmentRecords.php';

/**
 * REQ-EHB-006, REQ-CEI-002 (catalogue link), REQ-ESF-002 and the client stamp.
 */
class EnvironmentRowGuardTest extends TestCase {

	/**
	 * The records.
	 *
	 * @var FakeEnvironmentRecords
	 */
	private FakeEnvironmentRecords $records;

	/**
	 * Zuiddrecht's environment and Veldhuis's self-hosted one.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->records = new FakeEnvironmentRecords();
		$this->records->put('environment', 'env-zuiddrecht', ['host' => 'zuiddrecht.conduction.cloud', 'kind' => 'instance', 'status' => 'active', 'client' => 'client-zuiddrecht']);
		$this->records->put('environment', 'env-veldhuis', ['host' => 'cloud.veldhuis.nl', 'kind' => 'self-hosted', 'status' => 'active', 'client' => 'client-veldhuis']);
	}//end setUp()

	/**
	 * An entity double.
	 *
	 * @param string               $slug The schema slug.
	 * @param array<string, mixed> $data The data.
	 *
	 * @return ObjectEntity
	 */
	private function entity(string $slug, array $data): ObjectEntity {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getSchema')->willReturn((string) $this->records->ids[$slug]);
		$entity->method('getObject')->willReturn($data);
		$entity->method('getUuid')->willReturn('x');
		return $entity;
	}//end entity()

	/**
	 * Scenario "A back-up run for a self-hosted environment is refused": nothing is stored.
	 *
	 * @return void
	 */
	public function testABackupRunForASelfHostedEnvironmentIsRefused(): void {
		$event = new ObjectCreatingEvent($this->entity('backupRun', ['environment' => 'env-veldhuis', 'kind' => 'daily', 'result' => 'succeeded']));
		(new EnvironmentRowGuard($this->records))->handle($event);

		$this->assertTrue($event->isPropagationStopped());
		$this->assertStringContainsString('self-hosted', $event->getErrors()['message']);
	}//end testABackupRunForASelfHostedEnvironmentIsRefused()

	/**
	 * An event gets the environment's client, whatever the request sent.
	 *
	 * @return void
	 */
	public function testAnEventGetsTheEnvironmentsClient(): void {
		$event = new ObjectCreatingEvent($this->entity('environmentEvent', ['environment' => ['id' => 'env-zuiddrecht'], 'type' => 'app-installed', 'client' => 'client-other']));
		(new EnvironmentRowGuard($this->records))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame('client-zuiddrecht', $event->getModifiedData()['client']);
	}//end testAnEventGetsTheEnvironmentsClient()

	/**
	 * Scenario "A report sets the app list": each app links to its catalogue application.
	 *
	 * @return void
	 */
	public function testAppsLinkToTheirCatalogueApplication(): void {
		$this->records->modules = ['dossiq' => 'module-dossiq', 'openregister' => 'module-openregister', 'filinq' => 'module-filinq'];
		$apps  = [['appId' => 'dossiq', 'installedVersion' => '2.4.1'], ['appId' => 'openregister', 'installedVersion' => '3.1.0'], ['appId' => 'filinq', 'installedVersion' => '1.8.2']];
		$event = new ObjectUpdatingEvent($this->entity('environment', ['host' => 'zuiddrecht.conduction.cloud', 'apps' => $apps]), $this->entity('environment', ['apps' => []]));
		(new EnvironmentRowGuard($this->records))->handle($event);

		$stamped = $event->getModifiedData()['apps'];
		$this->assertSame(['module-dossiq', 'module-openregister', 'module-filinq'], array_column($stamped, 'module'));
		$this->assertCount(3, $stamped, 'exactly the three reported apps');
		$this->assertNotEmpty($stamped[0]['firstSeenAt']);
	}//end testAppsLinkToTheirCatalogueApplication()

	/**
	 * A check that starts failing remembers when.
	 *
	 * @return void
	 */
	public function testACheckRemembersWhenItStartedFailing(): void {
		$event = new ObjectUpdatingEvent(
			$this->entity('environmentCheck', ['environment' => 'env-zuiddrecht', 'service' => 'workplace', 'state' => 'failed', 'checkedAt' => '2026-11-26T14:10:00+01:00']),
			$this->entity('environmentCheck', ['state' => 'ok'])
		);
		(new EnvironmentRowGuard($this->records))->handle($event);

		$this->assertSame('2026-11-26T14:10:00+01:00', $event->getModifiedData()['failingSince']);
		$this->assertSame('client-zuiddrecht', $event->getModifiedData()['client']);
	}//end testACheckRemembersWhenItStartedFailing()

	/**
	 * An object of another schema is left alone.
	 *
	 * @return void
	 */
	public function testAnotherSchemaIsLeftAlone(): void {
		$entity = $this->createMock(ObjectEntity::class);
		$entity->method('getSchema')->willReturn('9');
		$entity->method('getObject')->willReturn(['environment' => 'gone']);
		$event = new ObjectCreatingEvent($entity);
		(new EnvironmentRowGuard($this->records))->handle($event);

		$this->assertFalse($event->isPropagationStopped());
		$this->assertSame([], $event->getModifiedData());
	}//end testAnotherSchemaIsLeftAlone()
}//end class
