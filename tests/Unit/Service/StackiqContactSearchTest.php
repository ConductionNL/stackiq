<?php

/**
 * Tests for StackiqContactSyncService::searchContacts(): the address book
 * search it sends and the contact rows it answers.
 *
 * @category  Test
 * @package   OCA\Stackiq\Tests\Unit\Service
 * @author    Conduction b.v. <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link      https://github.com/ConductionNL/stackiq
 *
 * @spec openspec/specs/softwarecatalog-contacts-to-nc/spec.md
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Stackiq\Tests\Unit\Service;

use OCA\Stackiq\Service\StackiqContactSyncService;
use OCP\Contacts\IManager as IContactsManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * Pins what searchContacts() asks the address books and answers.
 */
#[CoversClass(\OCA\Stackiq\Service\StackiqContactSyncService::class)]
#[UsesClass(\OCA\Stackiq\Service\RecordVCard::class)]
#[UsesClass(\OCA\Stackiq\Service\CardDavAddressBookReader::class)]
final class StackiqContactSearchTest extends TestCase {

	/**
	 * Without the contacts app the search answers nothing and asks nothing.
	 *
	 * @return void
	 */
	public function testWithoutContactsTheSearchAnswersNothing(): void {
		$contacts = $this->createMock(IContactsManager::class);
		$contacts->method('isEnabled')->willReturn(false);
		$contacts->expects($this->never())->method('search');

		$service = new StackiqContactSyncService($contacts, $this->createMock(LoggerInterface::class));

		$this->assertSame([], $service->searchContacts('Jansen'));
	}//end testWithoutContactsTheSearchAnswersNothing()

	/**
	 * The search asks name, mail, phone and organisation, bounded, and maps the rows; rows without a UID are skipped.
	 *
	 * @return void
	 */
	public function testTheSearchMapsRowsAndSkipsRowsWithoutAUid(): void {
		$contacts = $this->createMock(IContactsManager::class);
		$contacts->method('isEnabled')->willReturn(true);
		$contacts->expects($this->once())->method('search')
			->with('Jansen', ['FN', 'EMAIL', 'TEL', 'ORG'], ['limit' => 50])
			->willReturn(
				[
					[
						'UID' => 'c-1',
						'FN' => 'Pieter Jansen',
						'EMAIL' => [['type' => 'WORK', 'value' => 'p.jansen@example.org'], 'second@example.org'],
						'TEL' => ['06-12345678'],
						'ORG' => 'Gemeente Voorbeeld',
						'addressbook-key' => '7',
					],
					['FN' => 'No uid'],
					['UID' => 'c-2'],
				]
			);

		$service = new StackiqContactSyncService($contacts, $this->createMock(LoggerInterface::class));

		$this->assertSame(
			[
				[
					'uid' => 'c-1',
					'name' => 'Pieter Jansen',
					'email' => 'p.jansen@example.org',
					'phone' => '06-12345678',
					'org' => 'Gemeente Voorbeeld',
					'addressBookKey' => '7',
				],
				['uid' => 'c-2', 'name' => '', 'email' => '', 'phone' => '', 'org' => '', 'addressBookKey' => ''],
			],
			$service->searchContacts('Jansen')
		);
	}//end testTheSearchMapsRowsAndSkipsRowsWithoutAUid()
}//end class
