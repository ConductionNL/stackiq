<?php

/**
 * Stackiq answers keepiq with the environments of a client.
 *
 * @category  Tests
 * @package   OCA\Stackiq\Tests\Unit\EventListener
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @version   GIT: <git_id>
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/changes/environment-status-feed/specs/environment-status-feed/spec.md#requirement-req-esf-006-stackiq-answers-keepiq-with-the-environments-of-a-client
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\EventListener;

use OCA\Keepiq\Event\ClientEnvironmentsRequestedEvent;
use OCA\Stackiq\EventListener\ClientEnvironmentsListener;
use OCA\Stackiq\EventListener\ListenerRegistrar;
use OCA\Stackiq\Tests\Unit\Support\FakeEnvironmentRecords;
use OCP\AppFramework\Bootstrap\IRegistrationContext;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;

require_once __DIR__ . '/../Support/FakeEnvironmentRecords.php';

/**
 * REQ-ESF-006 and REQ-ESF-002 (a planned environment is not offered).
 */
class ClientEnvironmentsListenerTest extends TestCase {

	/**
	 * Scenario "Noor hands over to Zuiddrecht": one row, the active environment; not the retired one, not another client's.
	 *
	 * @return void
	 */
	public function testNoorHandsOverToZuiddrecht(): void {
		require_once __DIR__ . '/../../Stubs/Keepiq/Event/ClientEnvironmentsRequestedEvent.php';
		$records = new FakeEnvironmentRecords();
		$records->put('environment', 'env-zuiddrecht', ['host' => 'zuiddrecht.conduction.cloud', 'status' => 'active', 'client' => 'client-zuiddrecht']);
		$records->put('environment', 'env-old', ['host' => 'oud.zuiddrecht.nl', 'status' => 'retired', 'client' => 'client-zuiddrecht']);
		$records->put('environment', 'env-new', ['host' => 'nieuw.commonground.nu', 'status' => 'planned', 'client' => null]);
		$records->put('environment', 'env-delft', ['host' => 'delft.conduction.cloud', 'status' => 'active', 'client' => 'client-delft']);

		$event = new ClientEnvironmentsRequestedEvent('client-zuiddrecht');
		(new ClientEnvironmentsListener($records, new NullLogger()))->handle($event);

		$this->assertSame([['ref' => 'env-zuiddrecht', 'label' => 'zuiddrecht.conduction.cloud']], $event->environments);
	}//end testNoorHandsOverToZuiddrecht()

	/**
	 * A store that ignores the filters still answers only the client's own live environments.
	 *
	 * @return void
	 */
	public function testTheRowsAreCheckedAgain(): void {
		$rows = ClientEnvironmentsListener::rows(
			environments: [
				['id' => 'a', 'host' => 'a.nl', 'status' => 'active', 'client' => 'c1'],
				['id' => 'b', 'host' => 'b.nl', 'status' => 'retired', 'client' => 'c1'],
				['id' => 'c', 'host' => 'c.nl', 'status' => 'active', 'client' => 'c2'],
				['id' => 'd', 'host' => '', 'status' => 'suspended', 'client' => 'c1'],
			],
			clientId: 'c1'
		);

		$this->assertSame([['ref' => 'a', 'label' => 'a.nl']], $rows);
	}//end testTheRowsAreCheckedAgain()

	/**
	 * Another event is ignored, and the listener is registered only when keepiq's class exists.
	 *
	 * @return void
	 */
	public function testRegisteredOnlyWhenKeepiqIsThere(): void {
		(new ClientEnvironmentsListener(new FakeEnvironmentRecords(), new NullLogger()))->handle(new Event());

		require_once __DIR__ . '/../../Stubs/Keepiq/Event/ClientEnvironmentsRequestedEvent.php';
		$pairs   = [];
		$context = $this->createMock(IRegistrationContext::class);
		$context->method('registerEventListener')->willReturnCallback(static function (string $event, string $listener) use (&$pairs): void {
			$pairs[] = [$event, $listener];
		});
		(new ListenerRegistrar())->register(context: $context);

		$this->assertContains([ClientEnvironmentsListener::EVENT_CLASS, ClientEnvironmentsListener::class], $pairs);
	}//end testRegisteredOnlyWhenKeepiqIsThere()
}//end class
